<?php
/**
 * The Job list's employment-type filter, set by the page author (SPEC §8 F7, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Fields;
use Performant\Careers\ListBlock;
use WP_UnitTestCase;

/**
 * Every test passes a frozen $now.
 */
class ListFilterTest extends WP_UnitTestCase {

	/**
	 * Two open FULL_TIME jobs, one open PART_TIME job and one expired FULL_TIME job.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->job( 'Baker', '2025-12-01 10:00:00', 'FULL_TIME' );
		$this->job( 'Chef', '2025-12-20 10:00:00', 'FULL_TIME' );
		$this->job( 'Waiter', '2025-12-10 10:00:00', 'PART_TIME' );
		$this->job( 'Ended', '2025-12-30 10:00:00', 'FULL_TIME', array(), array( Fields::END_DATE => '2026-01-10' ) );
	}

	public function tear_down(): void {
		unset( $_GET['type'], $_REQUEST['type'] );
		set_query_var( 'type', '' );
		parent::tear_down();
	}

	/**
	 * A job of a type.
	 *
	 * @param string               $title Title.
	 * @param string               $date  post_date.
	 * @param string               $type  Employment type.
	 * @param array<string,mixed>  $extra Post fields.
	 * @param array<string,string> $meta  More job meta.
	 */
	private function job( string $title, string $date, string $type, array $extra = array(), array $meta = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => 'perfcareers_job',
					'post_status' => 'publish',
					'post_title'  => $title,
					'post_date'   => $date,
					'meta_input'  => array_merge( array( Fields::EMPLOYMENT_TYPE => $type ), $meta ),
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

	/**
	 * The linked titles, in the order listed.
	 *
	 * @param string $html The list.
	 * @return string[]
	 */
	private function titles( string $html ): array {
		preg_match_all( '#<li class="perfcareers-list__item"><a href="[^"]*">([^<]*)</a>#', $html, $matches );
		return $matches[1];
	}

	public function test_lists_only_open_jobs_of_the_type_newest_first(): void {
		$this->assertSame( array( 'Chef', 'Baker' ), $this->titles( ListBlock::render_list( array( 'employmentType' => 'FULL_TIME' ), $this->now() ) ) );
	}

	public function test_no_type_lists_every_open_job(): void {
		$this->assertSame( array( 'Chef', 'Waiter', 'Baker' ), $this->titles( ListBlock::render_list( array(), $this->now() ) ) );
		$this->assertSame( array( 'Chef', 'Waiter', 'Baker' ), $this->titles( ListBlock::render_list( array( 'employmentType' => '' ), $this->now() ) ) );
	}

	public function test_a_type_with_no_open_job_shows_the_empty_text(): void {
		$this->assertSame(
			'<p class="perfcareers-list__empty">No open positions.</p>',
			ListBlock::render_list( array( 'employmentType' => 'VOLUNTEER' ), $this->now() )
		);
	}

	public function test_an_unknown_type_shows_the_empty_text_and_runs_no_jobs_query(): void {
		global $wpdb;
		$before = $wpdb->num_queries;
		$html   = ListBlock::render_list(
			array(
				'employmentType' => 'BOGUS',
				'emptyText'      => 'None yet.',
			),
			$this->now()
		);

		$this->assertSame( '<p class="perfcareers-list__empty">None yet.</p>', $html );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_a_non_string_type_shows_the_empty_text(): void {
		$this->assertSame(
			'<p class="perfcareers-list__empty">No open positions.</p>',
			ListBlock::render_list( array( 'employmentType' => array( 'FULL_TIME' ) ), $this->now() )
		);
	}

	public function test_the_type_is_trimmed_and_upper_cased(): void {
		$this->assertSame( array( 'Chef', 'Baker' ), $this->titles( ListBlock::render_list( array( 'employmentType' => ' full_time ' ), $this->now() ) ) );
	}

	public function test_the_url_does_not_change_the_list(): void {
		$_GET['type'] = 'PART_TIME';
		$this->set_query_var_type();

		$this->assertSame( array( 'Chef', 'Baker' ), $this->titles( ListBlock::render_list( array( 'employmentType' => 'FULL_TIME' ), $this->now() ) ) );
		$this->assertSame( array( 'Chef', 'Waiter', 'Baker' ), $this->titles( ListBlock::render_list( array(), $this->now() ) ) );
	}

	public function test_draft_private_and_password_jobs_of_the_type_are_not_listed(): void {
		$this->job( 'Draft', '2025-12-25 10:00:00', 'INTERN', array( 'post_status' => 'draft' ) );
		$this->job( 'Private', '2025-12-25 10:00:00', 'INTERN', array( 'post_status' => 'private' ) );
		$this->job( 'Locked', '2025-12-25 10:00:00', 'INTERN', array( 'post_password' => 'secret' ) );
		$this->job( 'Intern', '2025-12-01 10:00:00', 'INTERN' );

		$this->assertSame( array( 'Intern' ), $this->titles( ListBlock::render_list( array( 'employmentType' => 'INTERN' ), $this->now() ) ) );
	}

	/**
	 * A visitor's ?type= also reaches the main query's vars; neither may be read.
	 */
	private function set_query_var_type(): void {
		set_query_var( 'type', 'PART_TIME' );
		$_REQUEST['type'] = 'PART_TIME';
	}
}
