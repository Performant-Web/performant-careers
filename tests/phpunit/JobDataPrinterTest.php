<?php
/**
 * The one JSON-LD block on an open job page, and the owner filter (SPEC §8 F4, F5, F6, §10, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Fields;
use Performant\Careers\JobData\Printer;
use WP_UnitTestCase;

/**
 * Printer cases. Closed-state tests pass a frozen $now; none reads the clock for a boundary.
 */
class JobDataPrinterTest extends WP_UnitTestCase {

	/**
	 * Creates a job from the complete fixture, with overrides; a null override removes that field.
	 *
	 * @param array<string,mixed> $meta Meta overrides.
	 * @param array<string,mixed> $post Post overrides.
	 */
	private function job( array $meta = array(), array $post = array() ): \WP_Post {
		$fixture = require __DIR__ . '/fixtures/jobs.php';
		$meta    = array_filter( array_merge( $fixture['meta'], $meta ), static fn( $v ) => null !== $v );
		$id      = self::factory()->post->create( array_merge( $fixture['post'], $post, array( 'meta_input' => $meta ) ) );
		return get_post( $id );
	}

	/**
	 * Decodes the one block printed for a job, or fails the test when the output is not exactly one block.
	 *
	 * @param string $output Printer output.
	 * @return array<string,mixed>
	 */
	private function decode( string $output ): array {
		$this->assertSame( 1, preg_match_all( '#<script type="application/ld\+json">#', $output ) );
		$this->assertMatchesRegularExpression( '#^<script type="application/ld\+json">.*</script>$#s', $output );
		$body = preg_replace( '#^<script type="application/ld\+json">|</script>$#', '', $output );
		$data = json_decode( (string) $body, true, 512, JSON_THROW_ON_ERROR );
		$this->assertIsArray( $data );
		return $data;
	}

	public function test_open_complete_job_prints_one_jobposting_block(): void {
		$job  = $this->job();
		$data = $this->decode( Printer::block( $job, time() ) );
		$this->assertSame( 'JobPosting', $data['@type'] );
		$this->assertSame( 'Warehouse Lead', $data['title'] );
	}

	public function test_owner_filter_false_prints_nothing(): void {
		add_filter( 'perfcareers_owns_jobposting', '__return_false' );
		$this->assertSame( '', Printer::block( $this->job(), time() ) );
		remove_filter( 'perfcareers_owns_jobposting', '__return_false' );
	}

	public function test_jobposting_filter_can_change_the_data(): void {
		add_filter(
			'perfcareers_jobposting',
			static function ( array $data ): array {
				$data['title'] = 'Changed by a filter';
				return $data;
			}
		);
		$data = $this->decode( Printer::block( $this->job(), time() ) );
		$this->assertSame( 'Changed by a filter', $data['title'] );
		remove_all_filters( 'perfcareers_jobposting' );
	}

	public function test_jobposting_filter_returning_non_array_prints_nothing(): void {
		add_filter( 'perfcareers_jobposting', static fn() => 'nope' );
		$this->assertSame( '', Printer::block( $this->job(), time() ) );
		remove_all_filters( 'perfcareers_jobposting' );
	}

	public function test_hostile_values_cannot_end_the_script_early(): void {
		// Fields sanitise the stored text (a tag-only organisation becomes empty), so the hostile string goes in
		// through the filter: that is the path where JSON_HEX_TAG has to hold on its own.
		$hostile = '</script><script>alert(1)</script>';
		add_filter(
			'perfcareers_jobposting',
			static function ( array $data ) use ( $hostile ): array {
				$data['description'] = $hostile;
				return $data;
			}
		);
		$job    = $this->job( array(), array( 'post_content' => $hostile . ' Run the shift.' ) );
		$output = Printer::block( $job, time() );
		$data   = $this->decode( $output );
		$body   = preg_replace( '#^<script type="application/ld\+json">|</script>$#', '', $output );
		$this->assertStringNotContainsString( '<', (string) $body );
		$this->assertStringNotContainsString( '>', (string) $body );
		$this->assertSame( $hostile, $data['description'] );
		remove_all_filters( 'perfcareers_jobposting' );
	}

	public function test_closed_job_prints_nothing(): void {
		$job = $this->job( array( Fields::END_DATE => '2026-01-31' ) );
		$this->assertSame( '', Printer::block( $job, strtotime( '2026-06-01 12:00:00' ) ) );
	}

	public function test_draft_private_and_password_jobs_print_nothing(): void {
		$draft    = $this->job( array(), array( 'post_status' => 'draft' ) );
		$private  = $this->job( array(), array( 'post_status' => 'private' ) );
		$password = $this->job( array(), array( 'post_password' => 'secret' ) );
		$this->assertSame( '', Printer::block( $draft, time() ) );
		$this->assertSame( '', Printer::block( $private, time() ) );
		$this->assertSame( '', Printer::block( $password, time() ) );
	}

	public function test_missing_required_field_prints_nothing(): void {
		$job = $this->job( array( Fields::ORGANISATION => null ) );
		$this->assertSame( '', Printer::block( $job, time() ) );
	}

	public function test_a_page_that_is_not_a_job_prints_nothing_and_runs_no_query(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->go_to( get_permalink( $post_id ) );

		global $wpdb;
		$before = $wpdb->num_queries;
		ob_start();
		( new Printer() )->print_block();
		$output = ob_get_clean();

		$this->assertSame( '', $output );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_job_page_prints_one_block_within_budget(): void {
		$job = $this->job();
		$this->go_to( get_permalink( $job->ID ) );

		global $wpdb;
		$before = $wpdb->num_queries;
		ob_start();
		( new Printer() )->print_block();
		$output = ob_get_clean();

		$this->decode( $output );
		$this->assertLessThanOrEqual( 4096, strlen( $output ) ); // SPEC §10.
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before ); // SPEC §10: one query of ours beyond the post.
	}
}
