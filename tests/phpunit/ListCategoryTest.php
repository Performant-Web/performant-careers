<?php
/**
 * The Job list's category setting, fixed by the page author (SPEC §8 F9, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Fields;
use Performant\Careers\ListBlock;
use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Every test passes a frozen $now.
 */
class ListCategoryTest extends WP_UnitTestCase {

	/**
	 * Term ids by slug.
	 *
	 * @var array<string,int>
	 */
	private array $terms = array();

	/**
	 * Categories A (with child A1), B and Empty; two open jobs in A, one open in B, one expired in A.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->terms['a']     = $this->term( 'A', 'a' );
		$this->terms['a1']    = $this->term( 'A child', 'a1', $this->terms['a'] );
		$this->terms['b']     = $this->term( 'B', 'b' );
		$this->terms['empty'] = $this->term( 'Empty', 'empty' );
		$this->job( 'Baker', '2025-12-01 10:00:00', array( 'a' ), 'FULL_TIME' );
		$this->job( 'Chef', '2025-12-20 10:00:00', array( 'a' ), 'PART_TIME' );
		$this->job( 'Waiter', '2025-12-10 10:00:00', array( 'b' ), 'FULL_TIME' );
		$this->job( 'Ended', '2025-12-30 10:00:00', array( 'a' ), 'FULL_TIME', array( Fields::END_DATE => '2026-01-10' ) );
	}

	public function tear_down(): void {
		unset( $_GET['category'], $_REQUEST['category'] );
		parent::tear_down();
	}

	/**
	 * A category term.
	 *
	 * @param string $name      Name.
	 * @param string $slug      Slug.
	 * @param int    $parent_id Parent term id.
	 */
	private function term( string $name, string $slug, int $parent_id = 0 ): int {
		return (int) self::factory()->term->create(
			array(
				'taxonomy' => PostType::CATEGORY,
				'name'     => $name,
				'slug'     => $slug,
				'parent'   => $parent_id,
			)
		);
	}

	/**
	 * A job in some categories.
	 *
	 * @param string               $title Title.
	 * @param string               $date  post_date.
	 * @param string[]             $slugs Category slugs.
	 * @param string               $type  Employment type.
	 * @param array<string,string> $meta  More job meta.
	 */
	private function job( string $title, string $date, array $slugs, string $type = 'FULL_TIME', array $meta = array() ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => PostType::TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_date'   => $date,
				'meta_input'  => array_merge( array( Fields::EMPLOYMENT_TYPE => $type ), $meta ),
			)
		);
		wp_set_object_terms( $id, array_map( fn( string $slug ): int => $this->terms[ $slug ], $slugs ), PostType::CATEGORY );
		return $id;
	}

	/**
	 * 2026-01-11 00:00 in the site time zone: a job ending 2026-01-10 is closed.
	 */
	private function now(): int {
		return ( new \DateTimeImmutable( '2026-01-11 00:00:00', wp_timezone() ) )->getTimestamp();
	}

	/**
	 * The linked titles, in the order listed.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @return string[]
	 */
	private function titles( array $attributes ): array {
		preg_match_all( '#<li class="perfcareers-list__item"><a href="[^"]*">([^<]*)</a>#', ListBlock::render_list( $attributes, $this->now() ), $matches );
		return $matches[1];
	}

	public function test_lists_only_open_jobs_of_the_category_newest_first(): void {
		$this->assertSame( array( 'Chef', 'Baker' ), $this->titles( array( 'category' => 'a' ) ) );
	}

	public function test_a_job_in_two_categories_is_listed_under_each(): void {
		$this->job( 'Both', '2025-12-15 10:00:00', array( 'a', 'b' ) );

		$this->assertSame( array( 'Both', 'Waiter' ), $this->titles( array( 'category' => 'b' ) ) );
		$this->assertSame( array( 'Chef', 'Both', 'Baker' ), $this->titles( array( 'category' => 'a' ) ) );
	}

	public function test_a_job_only_in_a_child_category_is_not_listed_under_the_parent(): void {
		$this->job( 'Child only', '2025-12-25 10:00:00', array( 'a1' ) );

		$this->assertSame( array( 'Chef', 'Baker' ), $this->titles( array( 'category' => 'a' ) ) );
		$this->assertSame( array( 'Child only' ), $this->titles( array( 'category' => 'a1' ) ) );
	}

	public function test_a_category_with_no_open_job_shows_the_empty_text(): void {
		$this->assertSame(
			'<p class="perfcareers-list__empty">No open positions.</p>',
			ListBlock::render_list( array( 'category' => 'empty' ), $this->now() )
		);
	}

	public function test_a_deleted_term_slug_shows_the_empty_text(): void {
		wp_delete_term( $this->terms['b'], PostType::CATEGORY );

		$this->assertSame(
			'<p class="perfcareers-list__empty">None here.</p>',
			ListBlock::render_list(
				array(
					'category'  => 'b',
					'emptyText' => 'None here.',
				),
				$this->now()
			)
		);
	}

	public function test_a_misspelt_or_unusable_slug_shows_the_empty_text(): void {
		foreach ( array( 'aa', '!!!', array( 'a' ) ) as $category ) {
			$this->assertSame(
				'<p class="perfcareers-list__empty">No open positions.</p>',
				ListBlock::render_list( array( 'category' => $category ), $this->now() )
			);
		}
	}

	public function test_the_slug_is_trimmed_and_lower_cased(): void {
		$this->assertSame( array( 'Chef', 'Baker' ), $this->titles( array( 'category' => ' A ' ) ) );
	}

	public function test_no_category_gives_the_unfiltered_list(): void {
		$all = ListBlock::render_list( array(), $this->now() );

		$this->assertSame( array( 'Chef', 'Waiter', 'Baker' ), $this->titles( array() ) );
		$this->assertSame( $all, ListBlock::render_list( array( 'category' => '' ), $this->now() ) );
	}

	public function test_the_url_does_not_change_the_list(): void {
		$all                  = ListBlock::render_list( array(), $this->now() );
		$_GET['category']     = 'a';
		$_REQUEST['category'] = 'a';

		$this->assertSame( $all, ListBlock::render_list( array(), $this->now() ) );
		$this->assertSame( array( 'Waiter' ), $this->titles( array( 'category' => 'b' ) ) );
	}

	public function test_category_and_employment_type_combine(): void {
		$this->assertSame(
			array( 'Baker' ),
			$this->titles(
				array(
					'category'       => 'a',
					'employmentType' => 'FULL_TIME',
				)
			)
		);
	}

	public function test_a_category_costs_two_queries_at_most_on_cold_caches(): void {
		global $wpdb;
		// Cold post, meta and term caches, as on a first page view; options stay loaded as they are on any page.
		$ids = get_posts(
			array(
				'post_type' => PostType::TYPE,
				'fields'    => 'ids',
			)
		);
		array_map( 'clean_post_cache', $ids );
		clean_term_cache( array_values( $this->terms ), PostType::CATEGORY );
		$before = $wpdb->num_queries;
		$html   = ListBlock::render_list( array( 'category' => 'a' ), $this->now() );

		$this->assertSame( 2, substr_count( $html, '<li class="perfcareers-list__item">' ) );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before ); // SPEC §10 v0.3.
	}

	public function test_the_filter_is_removed_after_the_list(): void {
		ListBlock::render_list( array( 'category' => 'a' ), $this->now() );

		$this->assertCount( 4, get_posts( array( 'post_type' => PostType::TYPE ) ) );
	}
}
