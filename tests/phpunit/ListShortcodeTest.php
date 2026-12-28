<?php
/**
 * The [perfcareers_jobs] shortcode: the same list as the Job list block, with its attributes (SPEC §8 F8, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\ListBlock;
use Performant\Careers\ListShortcode;
use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Shortcode tests run on the current date: each job is dated well inside its open window.
 */
class ListShortcodeTest extends WP_UnitTestCase {

	/**
	 * A job.
	 *
	 * @param string               $title Title.
	 * @param string               $date  post_date.
	 * @param array<string,mixed>  $extra Post fields.
	 * @param array<string,string> $meta  Job meta.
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

	public function setUp(): void {
		parent::setUp();
		( new ListShortcode() )->register();
	}

	public function test_shortcode_is_registered(): void {
		$this->assertTrue( shortcode_exists( 'perfcareers_jobs' ) );
	}

	public function test_output_equals_the_block_output(): void {
		$this->job( 'Alpha', '2025-12-01 10:00:00' );
		$this->job( 'Beta', '2025-12-10 10:00:00', array(), array( \Performant\Careers\Fields::REMOTE => '1' ) );

		$this->assertSame(
			do_blocks( '<!-- wp:performant-careers/job-list /-->' ),
			do_shortcode( '[perfcareers_jobs]' )
		);
	}

	public function test_type_lists_only_that_employment_type(): void {
		$this->job( 'Full', '2025-12-10 10:00:00', array(), array( \Performant\Careers\Fields::EMPLOYMENT_TYPE => 'FULL_TIME' ) );
		$this->job( 'Part', '2025-12-11 10:00:00', array(), array( \Performant\Careers\Fields::EMPLOYMENT_TYPE => 'PART_TIME' ) );

		$html = do_shortcode( '[perfcareers_jobs type="FULL_TIME"]' );

		$this->assertStringContainsString( '>Full</a>', $html );
		$this->assertStringNotContainsString( 'Part', $html );
	}

	public function test_type_is_trimmed_and_upper_cased(): void {
		$this->job( 'Full', '2025-12-10 10:00:00', array(), array( \Performant\Careers\Fields::EMPLOYMENT_TYPE => 'FULL_TIME' ) );

		$this->assertStringContainsString( '>Full</a>', do_shortcode( '[perfcareers_jobs type=" full_time "]' ) );
	}

	public function test_unknown_type_renders_the_empty_text_and_does_not_fail(): void {
		$this->job( 'Full', '2025-12-10 10:00:00', array(), array( \Performant\Careers\Fields::EMPLOYMENT_TYPE => 'FULL_TIME' ) );

		$html = do_shortcode( '[perfcareers_jobs type="NOT_A_TYPE"]' );

		$this->assertSame( '<p class="perfcareers-list__empty">No open positions.</p>', $html );
	}

	public function test_empty_attribute_sets_the_empty_text(): void {
		$this->assertSame(
			'<p class="perfcareers-list__empty">Nothing now.</p>',
			do_shortcode( '[perfcareers_jobs empty="Nothing now."]' )
		);
	}

	public function test_empty_attribute_is_escaped(): void {
		$this->assertSame(
			'<p class="perfcareers-list__empty">&lt;b&gt;x&lt;/b&gt;</p>',
			do_shortcode( '[perfcareers_jobs empty="<b>x</b>"]' )
		);
	}

	public function test_unknown_attribute_changes_nothing(): void {
		$this->job( 'Alpha', '2025-12-01 10:00:00' );

		$this->assertSame( do_shortcode( '[perfcareers_jobs]' ), do_shortcode( '[perfcareers_jobs foo="bar"]' ) );
	}

	public function test_draft_private_password_and_expired_jobs_are_not_listed(): void {
		$this->job( 'Draft', '2025-12-01 10:00:00', array( 'post_status' => 'draft' ) );
		$this->job( 'Private', '2025-12-01 10:00:00', array( 'post_status' => 'private' ) );
		$this->job( 'Locked', '2025-12-01 10:00:00', array( 'post_password' => 'secret' ) );
		$this->job( 'Ended', '2025-12-01 10:00:00', array(), array( \Performant\Careers\Fields::END_DATE => '2020-01-01' ) );
		$this->job( 'Open', '2025-12-01 10:00:00' );

		$html = do_shortcode( '[perfcareers_jobs]' );

		$this->assertSame( 1, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertStringContainsString( '>Open</a>', $html );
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
	 * Categories A and B: two open jobs in A (one FULL_TIME, one PART_TIME), one open in B, one expired in A.
	 */
	private function jobs_in_categories(): void {
		$a = $this->category( 'a' );
		$b = $this->category( 'b' );
		wp_set_object_terms( $this->job( 'Baker', '2025-12-01 10:00:00', array(), array( \Performant\Careers\Fields::EMPLOYMENT_TYPE => 'FULL_TIME' ) ), $a, PostType::CATEGORY );
		wp_set_object_terms( $this->job( 'Chef', '2025-12-20 10:00:00', array(), array( \Performant\Careers\Fields::EMPLOYMENT_TYPE => 'PART_TIME' ) ), $a, PostType::CATEGORY );
		wp_set_object_terms( $this->job( 'Waiter', '2025-12-10 10:00:00' ), $b, PostType::CATEGORY );
		wp_set_object_terms( $this->job( 'Ended', '2025-12-05 10:00:00', array(), array( \Performant\Careers\Fields::END_DATE => '2020-01-01' ) ), $a, PostType::CATEGORY );
	}

	public function test_category_equals_the_block_with_that_category(): void {
		$this->jobs_in_categories();

		$html = do_shortcode( '[perfcareers_jobs category="a"]' );

		$this->assertSame( ListBlock::render_list( array( 'category' => 'a' ), time() ), $html );
		$this->assertSame( 2, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertStringContainsString( '>Baker</a>', $html );
		$this->assertStringContainsString( '>Chef</a>', $html );
		$this->assertStringNotContainsString( 'Waiter', $html );
		$this->assertStringNotContainsString( 'Ended', $html );
	}

	public function test_unknown_category_renders_the_empty_text(): void {
		$this->jobs_in_categories();

		$this->assertSame(
			'<p class="perfcareers-list__empty">No open positions.</p>',
			do_shortcode( '[perfcareers_jobs category="no-such-slug"]' )
		);
	}

	public function test_category_combines_with_type_and_empty_as_the_block_does(): void {
		$this->jobs_in_categories();

		$html = do_shortcode( '[perfcareers_jobs category="a" type="FULL_TIME" empty="Nothing now."]' );

		$this->assertSame(
			ListBlock::render_list(
				array(
					'category'       => 'a',
					'employmentType' => 'FULL_TIME',
					'emptyText'      => 'Nothing now.',
				),
				time()
			),
			$html
		);
		$this->assertStringContainsString( '>Baker</a>', $html );
		$this->assertStringNotContainsString( 'Chef', $html );
		$this->assertSame(
			'<p class="perfcareers-list__empty">Nothing now.</p>',
			do_shortcode( '[perfcareers_jobs category="b" type="PART_TIME" empty="Nothing now."]' )
		);
	}

	public function test_category_lists_no_draft_private_password_or_expired_job(): void {
		$a   = $this->category( 'a' );
		$ids = array(
			$this->job( 'Draft', '2025-12-01 10:00:00', array( 'post_status' => 'draft' ) ),
			$this->job( 'Private', '2025-12-01 10:00:00', array( 'post_status' => 'private' ) ),
			$this->job( 'Locked', '2025-12-01 10:00:00', array( 'post_password' => 'secret' ) ),
			$this->job( 'Ended', '2025-12-01 10:00:00', array(), array( \Performant\Careers\Fields::END_DATE => '2020-01-01' ) ),
			$this->job( 'Open', '2025-12-01 10:00:00' ),
		);
		foreach ( $ids as $id ) {
			wp_set_object_terms( $id, $a, PostType::CATEGORY );
		}

		$html = do_shortcode( '[perfcareers_jobs category="a"]' );

		$this->assertSame( 1, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertStringContainsString( '>Open</a>', $html );
	}

	public function test_registering_enqueues_no_plugin_assets(): void {
		do_shortcode( '[perfcareers_jobs]' );

		foreach ( array_merge( wp_scripts()->queue, wp_styles()->queue ) as $handle ) {
			$this->assertStringNotContainsString( 'performant-careers', (string) $handle );
		}
	}

	/**
	 * Fifty open jobs, alternately FULL_TIME and PART_TIME, with cold post and meta caches as on a first page view.
	 */
	private function fifty_open_jobs_alternating_type(): void {
		$ids = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$type  = 0 === $i % 2 ? 'PART_TIME' : 'FULL_TIME';
			$ids[] = $this->job( 'Job ' . $i, sprintf( '2025-11-%02d 10:00:00', ( $i % 28 ) + 1 ), array(), array( \Performant\Careers\Fields::EMPLOYMENT_TYPE => $type ) );
		}
		array_map( 'clean_post_cache', $ids );
	}

	public function test_fifty_open_jobs_shortcode_cost_two_queries_at_most(): void {
		global $wpdb;
		$this->fifty_open_jobs_alternating_type();

		$before = $wpdb->num_queries;
		$html   = do_shortcode( '[perfcareers_jobs]' );

		$this->assertSame( 50, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before ); // SPEC §10.
	}

	public function test_fifty_open_jobs_shortcode_type_cost_two_queries_at_most(): void {
		global $wpdb;
		$this->fifty_open_jobs_alternating_type();

		$before = $wpdb->num_queries;
		$html   = do_shortcode( '[perfcareers_jobs type="FULL_TIME"]' );

		$this->assertSame( 25, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before ); // SPEC §10.
	}

	public function test_fifty_open_jobs_shortcode_category_cost_two_queries_at_most(): void {
		global $wpdb;
		$a   = $this->category( 'a' );
		$b   = $this->category( 'b' );
		$ids = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$ids[] = $this->job( 'Job ' . $i, sprintf( '2025-11-%02d 10:00:00', ( $i % 28 ) + 1 ) );
			wp_set_object_terms( (int) end( $ids ), 1 === $i % 2 ? $a : $b, PostType::CATEGORY );
		}
		// Cold post, meta and term caches, as on a first page view: a term lookup cannot hide in the cache.
		array_map( 'clean_post_cache', $ids );
		clean_term_cache( array( $a, $b ), PostType::CATEGORY );
		wp_cache_delete( 'last_changed', 'terms' );

		$before = $wpdb->num_queries;
		$html   = do_shortcode( '[perfcareers_jobs category="a"]' );

		$this->assertSame( 25, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before ); // SPEC §10 v0.3.
		$this->assertSame( array(), array_values( array_filter( wp_scripts()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
		$this->assertSame( array(), array_values( array_filter( wp_styles()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
	}

	public function test_shortcode_with_fifty_jobs_enqueues_no_plugin_assets(): void {
		$this->fifty_open_jobs_alternating_type();

		do_shortcode( '[perfcareers_jobs type="FULL_TIME"]' );

		$this->assertSame( array(), array_values( array_filter( wp_scripts()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
		$this->assertSame( array(), array_values( array_filter( wp_styles()->queue, static fn( string $handle ): bool => str_contains( $handle, 'performant-careers' ) ) ) );
	}
}
