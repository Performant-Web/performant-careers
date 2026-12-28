<?php
/**
 * The Job list block: open jobs, newest first, the empty text, the query budget (SPEC §8 F2, §10).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Fields;
use Performant\Careers\ListBlock;
use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Closed-job tests pass a frozen $now.
 */
class ListBlockTest extends WP_UnitTestCase {

	/**
	 * A job.
	 *
	 * @param string               $title  Title.
	 * @param string               $date   post_date.
	 * @param array<string,mixed>  $extra  Post fields.
	 * @param array<string,string> $meta   Job meta.
	 */
	private function job( string $title, string $date, array $extra = array(), array $meta = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => 'perfcareers_job',
					'post_status' => 'publish',
					'post_title'  => $title,
					'post_date'   => $date,
					'meta_input'  => $meta,
				),
				$extra
			)
		);
	}

	/**
	 * 2026-01-11 00:00 in the site time zone: a job ending 2026-01-10 is closed.
	 */
	private function now(): int {
		return ( new \DateTimeImmutable( '2026-01-11 00:00:00', wp_timezone() ) )->getTimestamp();
	}

	public function test_block_is_registered(): void {
		$this->assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( 'performant-careers/job-list' ) );
	}

	public function test_lists_open_jobs_newest_first_with_links(): void {
		$old    = $this->job( 'Old', '2025-12-01 10:00:00' );
		$newest = $this->job( 'Newest', '2025-12-20 10:00:00', array(), array( Fields::REMOTE => '1' ) );
		$middle = $this->job( 'Middle', '2025-12-10 10:00:00', array(), array( Fields::LOCATION => 'Leeds' ) );
		$this->job( 'Ended', '2025-12-30 10:00:00', array(), array( Fields::END_DATE => '2026-01-10' ) );

		$html = ListBlock::render_list( array(), $this->now() );

		$this->assertSame( 3, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertStringNotContainsString( 'Ended', $html );
		$this->assertStringStartsWith( '<ul class="perfcareers-list">', $html );
		$positions = array_map( static fn( string $title ): int => (int) strpos( $html, '>' . $title . '</a>' ), array( 'Newest', 'Middle', 'Old' ) );
		$this->assertNotContains( 0, $positions );
		$this->assertTrue( $positions[0] < $positions[1] && $positions[1] < $positions[2] );
		foreach ( array( $old, $newest, $middle ) as $id ) {
			$this->assertStringContainsString( '<a href="' . esc_url( get_permalink( $id ) ) . '">', $html );
		}
		$this->assertStringContainsString( '>Newest</a> <span class="perfcareers-list__place">Remote</span>', $html );
		$this->assertStringContainsString( '>Middle</a> <span class="perfcareers-list__place">Leeds</span>', $html );
	}

	public function test_draft_private_and_password_jobs_are_not_listed(): void {
		$this->job( 'Draft', '2025-12-01 10:00:00', array( 'post_status' => 'draft' ) );
		$this->job( 'Private', '2025-12-01 10:00:00', array( 'post_status' => 'private' ) );
		$this->job( 'Locked', '2025-12-01 10:00:00', array( 'post_password' => 'secret' ) );
		$this->job( 'Open', '2025-12-01 10:00:00' );

		$html = ListBlock::render_list( array(), $this->now() );

		$this->assertStringContainsString( '>Open</a>', $html );
		$this->assertStringNotContainsString( 'Draft', $html );
		$this->assertStringNotContainsString( 'Private', $html );
		$this->assertStringNotContainsString( 'Locked', $html );
	}

	public function test_no_open_jobs_shows_the_default_text(): void {
		$this->job( 'Ended', '2025-12-30 10:00:00', array(), array( Fields::END_DATE => '2026-01-10' ) );

		$this->assertSame( '<p class="perfcareers-list__empty">No open positions.</p>', ListBlock::render_list( array(), $this->now() ) );
	}

	public function test_custom_empty_text_is_escaped(): void {
		$html = ListBlock::render_list( array( 'emptyText' => 'Nothing <b>now</b>' ), $this->now() );

		$this->assertSame( '<p class="perfcareers-list__empty">Nothing &lt;b&gt;now&lt;/b&gt;</p>', $html );
	}

	public function test_rendering_the_block_enqueues_nothing(): void {
		$this->job( 'Open', '2025-12-01 10:00:00' );

		$html = do_blocks( '<!-- wp:performant-careers/job-list /-->' );

		$this->assertStringContainsString( '>Open</a>', $html );
		$this->assertSame( array(), array_values( array_filter( wp_scripts()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
		$this->assertSame( array(), array_values( array_filter( wp_styles()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
	}

	public function test_fifty_open_jobs_cost_two_queries_at_most(): void {
		global $wpdb;
		$ids = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$ids[] = $this->job( 'Job ' . $i, sprintf( '2025-11-%02d 10:00:00', ( $i % 28 ) + 1 ), array(), array( Fields::LOCATION => 'Leeds' ) );
		}
		// Cold post and meta caches, as on a first page view; options stay loaded as they are on any page.
		array_map( 'clean_post_cache', $ids );

		$before = $wpdb->num_queries;
		$html   = ListBlock::render_list( array(), $this->now() );

		$this->assertSame( 50, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before ); // SPEC §10.
	}

	/**
	 * Fifty open jobs, alternately FULL_TIME and PART_TIME, with cold post and meta caches as on a first page view.
	 */
	private function fifty_open_jobs_alternating_type(): void {
		$ids = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$type  = 0 === $i % 2 ? 'PART_TIME' : 'FULL_TIME';
			$ids[] = $this->job( 'Job ' . $i, sprintf( '2025-11-%02d 10:00:00', ( $i % 28 ) + 1 ), array(), array( Fields::EMPLOYMENT_TYPE => $type ) );
		}
		array_map( 'clean_post_cache', $ids );
	}

	public function test_fifty_open_jobs_filtered_by_type_cost_two_queries_at_most(): void {
		global $wpdb;
		$this->fifty_open_jobs_alternating_type();

		$before = $wpdb->num_queries;
		$html   = ListBlock::render_list( array( 'employmentType' => 'FULL_TIME' ), $this->now() );

		$this->assertSame( 25, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before ); // SPEC §10.
	}

	/**
	 * A job category.
	 *
	 * @param string $slug Slug, also its name.
	 */
	private function category( string $slug ): int {
		return (int) self::factory()->term->create(
			array(
				'taxonomy' => PostType::CATEGORY,
				'name'     => $slug,
				'slug'     => $slug,
			)
		);
	}

	/**
	 * Fifty open jobs: the odd ones in category A (the first ten of those FULL_TIME), the even ones in B, with cold
	 * post, meta and term caches as on a first page view.
	 *
	 * @return int[] The ids of the jobs in A.
	 */
	private function fifty_open_jobs_half_in_category_a(): array {
		$a    = $this->category( 'a' );
		$b    = $this->category( 'b' );
		$ids  = array();
		$in_a = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$is_a = 1 === $i % 2;
			$type = $is_a && count( $in_a ) < 10 ? 'FULL_TIME' : 'PART_TIME';
			$id   = $this->job( 'Job ' . $i, sprintf( '2025-11-%02d 10:00:00', ( $i % 28 ) + 1 ), array(), array( Fields::EMPLOYMENT_TYPE => $type ) );
			wp_set_object_terms( $id, $is_a ? $a : $b, PostType::CATEGORY );
			$ids[] = $id;
			if ( $is_a ) {
				$in_a[] = $id;
			}
		}
		array_map( 'clean_post_cache', $ids );
		clean_term_cache( array( $a, $b ), PostType::CATEGORY );
		wp_cache_delete( 'last_changed', 'terms' ); // A term lookup cannot hide in the cache.
		return $in_a;
	}

	/**
	 * Whether no plugin script or style is queued.
	 */
	private function assert_no_plugin_assets(): void {
		$this->assertSame( array(), array_values( array_filter( wp_scripts()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
		$this->assertSame( array(), array_values( array_filter( wp_styles()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
	}

	public function test_fifty_open_jobs_filtered_by_category_cost_two_queries_at_most(): void {
		global $wpdb;
		$in_a = $this->fifty_open_jobs_half_in_category_a();

		$before = $wpdb->num_queries;
		$html   = ListBlock::render_list( array( 'category' => 'a' ), $this->now() );

		$this->assertSame( 25, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before ); // SPEC §10 v0.3.
		foreach ( $in_a as $id ) {
			$this->assertFalse( wp_cache_get( $id, PostType::CATEGORY . '_relationships' ), 'No category term is loaded for the list.' );
		}
		$this->assert_no_plugin_assets();
	}

	public function test_fifty_open_jobs_filtered_by_category_and_type_cost_two_queries_at_most(): void {
		global $wpdb;
		$this->fifty_open_jobs_half_in_category_a();

		$before = $wpdb->num_queries;
		$html   = ListBlock::render_list(
			array(
				'category'       => 'a',
				'employmentType' => 'FULL_TIME',
			),
			$this->now()
		);

		$this->assertSame( 10, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before ); // SPEC §10 v0.3.
		$this->assert_no_plugin_assets();
	}

	public function test_filtered_list_enqueues_no_plugin_assets(): void {
		$this->fifty_open_jobs_alternating_type();

		ListBlock::render_list( array( 'employmentType' => 'FULL_TIME' ), $this->now() );

		$this->assertSame( array(), array_values( array_filter( wp_scripts()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
		$this->assertSame( array(), array_values( array_filter( wp_styles()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
	}
}
