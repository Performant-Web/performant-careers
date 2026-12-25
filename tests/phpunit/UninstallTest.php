<?php
/**
 * Uninstall and "Keep data" (SPEC §14).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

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

	private function count_jobs(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'perfcareers_job'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private function count_meta(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE 'perfcareers\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_removes_everything(): void {
		$ids = array( $this->job( 'publish' ), $this->job( 'draft' ), $this->job( 'trash' ) );
		wp_update_post(
			array(
				'ID'         => $ids[0],
				'post_title' => 'Changed',
			)
		); // A revision.
		wp_schedule_single_event( time() + 600, 'perfcareers_expire', array( $ids[0] ) );
		update_option( 'perfcareers_keep_data', 0 );

		$this->uninstall();

		$this->assertSame( 0, $this->count_jobs() );
		$this->assertSame( 0, $this->count_meta() );
		$this->assertFalse( wp_next_scheduled( 'perfcareers_expire', array( $ids[0] ) ) );
		$this->assertFalse( get_option( 'perfcareers_keep_data' ) );
	}

	public function test_keep_data_keeps_jobs_and_meta_but_clears_events(): void {
		$publish = $this->job( 'publish' );
		$this->job( 'draft' );
		wp_schedule_single_event( time() + 600, 'perfcareers_expire', array( $publish ) );
		update_option( 'perfcareers_keep_data', 1 );

		$this->uninstall();

		$this->assertSame( 2, $this->count_jobs() );
		$this->assertSame( 2, $this->count_meta() );
		$this->assertFalse( wp_next_scheduled( 'perfcareers_expire', array( $publish ) ) );
		$this->assertSame( '1', (string) get_option( 'perfcareers_keep_data' ) );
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
		foreach ( $flags as $blog => $flag ) {
			switch_to_blog( $blog );
			$this->job( 'publish' );
			update_option( 'perfcareers_keep_data', $flag );
			restore_current_blog();
		}

		$this->uninstall();

		switch_to_blog( $keep );
		$this->assertSame( 1, $this->count_jobs() );
		restore_current_blog();
		switch_to_blog( $drop );
		$this->assertSame( 0, $this->count_jobs() );
		$this->assertSame( 0, $this->count_meta() );
		restore_current_blog();
	}
}
