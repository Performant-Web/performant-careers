<?php
/**
 * Uninstall and "Keep data" (SPEC §14).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Runs uninstall.php for real.
 */
class UninstallTest extends WP_UnitTestCase {

	private function job( string $status ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'perfcareers_job',
				'post_status' => $status,
				'meta_input'  => array( 'perfcareers_location' => 'Leeds' ),
			)
		);
	}

	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'performant-careers/performant-careers.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own constant.
		}
		include dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	public function tear_down(): void {
		// uninstall.php unregisters the taxonomy; later tests need the plugin's own registration back.
		if ( ! taxonomy_exists( PostType::CATEGORY ) || get_taxonomy( PostType::CATEGORY )->show_ui !== true ) {
			unregister_taxonomy( PostType::CATEGORY );
			( new PostType() )->register();
		}
		parent::tear_down();
	}

	/**
	 * A parent and a child category, both linked to the job.
	 *
	 * @param int $job The job ID.
	 * @return int[] The term IDs.
	 */
	private function categories( int $job ): array {
		$parent = self::factory()->term->create( array( 'taxonomy' => PostType::CATEGORY ) );
		$child  = self::factory()->term->create(
			array(
				'taxonomy' => PostType::CATEGORY,
				'parent'   => $parent,
			)
		);
		wp_set_object_terms( $job, array( $parent, $child ), PostType::CATEGORY );
		return array( $parent, $child );
	}

	private function count_term_taxonomy(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", PostType::CATEGORY ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Rows in a term table whose column is one of the IDs.
	 *
	 * @param string $table  The table.
	 * @param string $column The ID column.
	 * @param int[]  $ids    The IDs.
	 */
	private function count_rows( string $table, string $column, array $ids ): int {
		global $wpdb;
		$in = implode( ',', array_map( 'intval', $ids ) );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$column} IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- integers only.
	}

	/**
	 * Links from any object to these terms.
	 *
	 * @param int[] $terms Term IDs.
	 */
	private function count_links( array $terms ): int {
		global $wpdb;
		$in = implode( ',', array_map( 'intval', $terms ) );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- integers only.
	}

	/**
	 * F10's setting, key, a job's ping status and a pending ping (SPEC §9).
	 *
	 * @param int $job The job ID.
	 */
	private function indexing( int $job ): void {
		update_option( 'perfcareers_indexing_enabled', 1 );
		update_option( 'perfcareers_indexing_key', '{"private_key":"x"}' );
		update_post_meta( $job, 'perfcareers_indexing_status', 'sent' );
		wp_schedule_single_event( time() + 600, 'perfcareers_indexing_ping', array( $job ) );
	}

	private function count_jobs(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'perfcareers_job'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private function count_meta(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE 'perfcareers\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_removes_everything(): void {
		$ids   = array( $this->job( 'publish' ), $this->job( 'draft' ), $this->job( 'trash' ) );
		$terms = $this->categories( $ids[0] );
		$tt    = wp_list_pluck( wp_get_object_terms( $ids[0], PostType::CATEGORY ), 'term_taxonomy_id' );
		wp_update_post(
			array(
				'ID'         => $ids[0],
				'post_title' => 'Changed',
			)
		); // A revision.
		wp_schedule_single_event( time() + 600, 'perfcareers_expire', array( $ids[0] ) );
		$this->indexing( $ids[0] );
		update_option( 'perfcareers_keep_data', 0 );

		$this->uninstall();

		$this->assertSame( 0, $this->count_jobs() );
		$this->assertSame( 0, $this->count_meta() );
		$this->assertFalse( wp_next_scheduled( 'perfcareers_expire', array( $ids[0] ) ) );
		$this->assertFalse( get_option( 'perfcareers_keep_data' ) );
		$this->assertSame( 0, $this->count_term_taxonomy() );
		$this->assertSame( 0, $this->count_rows( $GLOBALS['wpdb']->terms, 'term_id', $terms ) );
		$this->assertFalse( get_option( 'perfcareers_category_children' ), 'the term hierarchy cache WordPress keeps in an option' );
		$this->assertSame( 0, $this->count_rows( $GLOBALS['wpdb']->term_relationships, 'term_taxonomy_id', $tt ) );
		$this->assertFalse( get_option( 'perfcareers_indexing_enabled' ) );
		$this->assertFalse( get_option( 'perfcareers_indexing_key' ) );
		$this->assertFalse( wp_next_scheduled( 'perfcareers_indexing_ping', array( $ids[0] ) ) );
	}

	public function test_keep_data_keeps_jobs_and_meta_but_clears_events(): void {
		$publish = $this->job( 'publish' );
		$this->job( 'draft' );
		$terms = $this->categories( $publish );
		wp_schedule_single_event( time() + 600, 'perfcareers_expire', array( $publish ) );
		$this->indexing( $publish );
		update_option( 'perfcareers_keep_data', 1 );

		$this->uninstall();

		$this->assertSame( 2, $this->count_jobs() );
		$this->assertSame( 3, $this->count_meta(), 'two locations and the indexing status' );
		$this->assertSame( 'sent', get_post_meta( $publish, 'perfcareers_indexing_status', true ) );
		$this->assertSame( '1', (string) get_option( 'perfcareers_indexing_enabled' ) );
		$this->assertFalse( get_option( 'perfcareers_indexing_key' ), 'the key goes even with Keep data' );
		$this->assertFalse( wp_next_scheduled( 'perfcareers_indexing_ping', array( $publish ) ) );
		$this->assertFalse( wp_next_scheduled( 'perfcareers_expire', array( $publish ) ) );
		$this->assertSame( '1', (string) get_option( 'perfcareers_keep_data' ) );
		$this->assertSame( 2, $this->count_term_taxonomy() );
		$this->assertSame( 2, $this->count_rows( $GLOBALS['wpdb']->terms, 'term_id', $terms ) );
		$this->assertSame( 2, $this->count_links( $terms ) );
	}

	public function test_each_site_follows_its_own_option(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$keep  = self::factory()->blog->create();
		$drop  = self::factory()->blog->create();
		$flags = array(
			$keep => 1,
			$drop => 0,
		);
		$terms = array();
		foreach ( $flags as $blog => $flag ) {
			switch_to_blog( $blog );
			$terms[ $blog ] = $this->categories( $this->job( 'publish' ) );
			update_option( 'perfcareers_keep_data', $flag );
			update_option( 'perfcareers_indexing_enabled', 1 );
			update_option( 'perfcareers_indexing_key', '{"private_key":"x"}' );
			restore_current_blog();
		}

		$this->uninstall();

		switch_to_blog( $keep );
		$this->assertSame( 1, $this->count_jobs() );
		$this->assertSame( 2, $this->count_term_taxonomy() );
		$this->assertSame( 2, $this->count_links( $terms[ $keep ] ) );
		$this->assertSame( '1', (string) get_option( 'perfcareers_indexing_enabled' ) );
		$this->assertFalse( get_option( 'perfcareers_indexing_key' ) );
		restore_current_blog();
		switch_to_blog( $drop );
		$this->assertSame( 0, $this->count_jobs() );
		$this->assertSame( 0, $this->count_meta() );
		$this->assertSame( 0, $this->count_term_taxonomy() );
		$this->assertSame( 0, $this->count_rows( $GLOBALS['wpdb']->terms, 'term_id', $terms[ $drop ] ) );
		$this->assertFalse( get_option( 'perfcareers_indexing_enabled' ) );
		$this->assertFalse( get_option( 'perfcareers_indexing_key' ) );
		restore_current_blog();
	}
}
