<?php
/**
 * The query budget on a careers site with years of jobs: 500 jobs, 50 open (SPEC §10, QUALITY §4).
 *
 * The nightly large fixture holds no jobs, so this test is the one that measures the budget on real volume.
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Fields;
use Performant\Careers\JobData\Printer;
use Performant\Careers\ListBlock;
use WP_Post;
use WP_UnitTestCase;

/**
 * Large-data budget cases. Every test passes a frozen $now, so the open set does not drift with the clock.
 */
class ListBlockLargeTest extends WP_UnitTestCase {

	const JOBS       = 500;
	const OPEN_EVERY = 10; // Every tenth job is open: 50 open, 450 closed.

	/**
	 * 2026-01-11 00:00 in the site time zone. Every closed job ended in 2025, so it is closed at this moment.
	 */
	private function now(): int {
		return ( new \DateTimeImmutable( '2026-01-11 00:00:00', wp_timezone() ) )->getTimestamp();
	}

	/**
	 * Builds the large site: 500 jobs spread over 2024 by post date, every tenth one open, the rest ended with mixed
	 * 2025 end dates. Returns the titles of the open jobs, newest first.
	 *
	 * @return string[]
	 */
	private function large_site(): array {
		$base = strtotime( '2024-01-01 00:00:00 UTC' );
		$ids  = array();
		$open = array();
		for ( $i = 1; $i <= self::JOBS; $i++ ) {
			$meta = array( Fields::LOCATION => 'Leeds' );
			if ( 0 !== $i % self::OPEN_EVERY ) {
				$meta[ Fields::END_DATE ] = sprintf( '2025-%02d-%02d', ( $i % 12 ) + 1, ( $i % 27 ) + 1 );
			} else {
				$open[] = 'Job ' . $i;
			}
			$ids[] = self::factory()->post->create(
				array(
					'post_type'   => 'perfcareers_job',
					'post_status' => 'publish',
					'post_title'  => 'Job ' . $i,
					'post_date'   => gmdate( 'Y-m-d H:i:s', $base + $i * HOUR_IN_SECONDS ),
					'meta_input'  => $meta,
				)
			);
		}
		// Cold post and meta caches, as on a first page view.
		array_map( 'clean_post_cache', $ids );

		return array_reverse( $open );
	}

	/**
	 * The title links in a list, in output order.
	 *
	 * @param string $html Rendered list.
	 * @return string[]
	 */
	private function listed_titles( string $html ): array {
		preg_match_all( '#<a href="[^"]*">([^<]+)</a>#', $html, $matches );
		return $matches[1];
	}

	public function test_list_of_fifty_open_jobs_among_five_hundred_costs_two_queries_at_most(): void {
		global $wpdb;
		$expected = $this->large_site();

		$before = $wpdb->num_queries;
		$html   = ListBlock::render_list( array(), $this->now() );
		$used   = $wpdb->num_queries - $before;

		$this->assertSame(
			$expected,
			$this->listed_titles( $html ),
			'The list must hold the 50 open jobs, newest first by post_date.'
		);
		$this->assertLessThanOrEqual(
			2,
			$used,
			sprintf( 'List block used %d queries of ours with 500 jobs; SPEC §10 allows 2.', $used )
		);
	}

	public function test_single_open_job_page_costs_one_query_beyond_the_post_at_most(): void {
		global $wpdb;
		$fixture = require __DIR__ . '/fixtures/jobs.php';
		$id      = self::factory()->post->create( array_merge( $fixture['post'], array( 'meta_input' => $fixture['meta'] ) ) );
		// Fill the site around it so the job sits among years of others, then load the post on its own.
		$this->large_site();
		clean_post_cache( $id );
		$post = get_post( $id );
		$this->assertInstanceOf( WP_Post::class, $post );
		clean_post_cache( $id );

		$before = $wpdb->num_queries;
		$output = Printer::block( $post, time() );
		$used   = $wpdb->num_queries - $before;

		$this->assertNotSame( '', $output, 'The complete open job must print its JobPosting block.' );
		$this->assertLessThanOrEqual(
			1,
			$used,
			sprintf( 'Single job page used %d queries of ours beyond the post; SPEC §10 allows 1.', $used )
		);
	}
}
