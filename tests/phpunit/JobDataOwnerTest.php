<?php
/**
 * Exactly one JobPosting on a job page when another plugin also prints one and reads perfcareers_owns_jobposting (SPEC §8 F6).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Fields;
use Performant\Careers\JobData\Printer;
use Performant\Careers\PostType;
use WP_Post;
use WP_UnitTestCase;

/**
 * Runs the real wp_head path with a stand-in for another JobPosting printer (test code only, no Schema Markup).
 */
class JobDataOwnerTest extends WP_UnitTestCase {

	/**
	 * The stand-in's callback, so it can be removed after each test.
	 *
	 * @var callable|null
	 */
	private $standin = null;

	public function set_up(): void {
		parent::set_up();
		// The plugin hooks its own Printer at bootstrap; clear it so each test adds exactly the printers it counts.
		remove_all_actions( 'wp_head' );
	}

	public function tear_down(): void {
		if ( null !== $this->standin ) {
			remove_action( 'wp_head', $this->standin );
			$this->standin = null;
		}
		remove_all_filters( 'perfcareers_owns_jobposting' );
		parent::tear_down();
	}

	/**
	 * Creates a job from the complete fixture, with overrides; a null override removes that field.
	 *
	 * @param array<string,mixed> $meta Meta overrides.
	 */
	private function job( array $meta = array() ): WP_Post {
		$fixture = require __DIR__ . '/fixtures/jobs.php';
		$meta    = array_filter( array_merge( $fixture['meta'], $meta ), static fn( $v ) => null !== $v );
		$id      = self::factory()->post->create( array_merge( $fixture['post'], array( 'meta_input' => $meta ) ) );
		return get_post( $id );
	}

	/**
	 * Adds the stand-in another plugin would be: it prints a JobPosting on a job page unless the owner filter says we own it.
	 *
	 * @param bool $reads_filter False for a plugin that ignores perfcareers_owns_jobposting and always prints.
	 */
	private function add_standin( bool $reads_filter ): void {
		$this->standin = static function () use ( $reads_filter ): void {
			if ( ! is_singular( PostType::TYPE ) ) {
				return;
			}
			if ( $reads_filter && (bool) apply_filters( 'perfcareers_owns_jobposting', true ) ) {
				return;
			}
			$post = get_queried_object();
			echo '<script type="application/ld+json">' . wp_json_encode(
				array(
					'@context' => 'https://schema.org',
					'@type'    => 'JobPosting',
					'title'    => 'Stand-in: ' . $post->post_title,
				)
			) . '</script>';
		};
		add_action( 'wp_head', $this->standin );
	}

	/**
	 * Renders wp_head on the job's page through the real hook and returns every JobPosting object printed.
	 *
	 * @param WP_Post $job The job whose page is rendered.
	 * @return array<int,array<string,mixed>>
	 */
	private function head_jobpostings( WP_Post $job ): array {
		$this->go_to( get_permalink( $job->ID ) );
		$printer = new Printer();
		$printer->hook();
		ob_start();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, fired on purpose.
		do_action( 'wp_head' );
		$output = (string) ob_get_clean();
		remove_action( 'wp_head', array( $printer, 'print_block' ) );

		preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $output, $matches );
		$found = array();
		foreach ( $matches[1] as $body ) {
			$data = json_decode( $body, true );
			if ( is_array( $data ) && 'JobPosting' === ( $data['@type'] ?? null ) ) {
				$found[] = $data;
			}
		}
		return $found;
	}

	public function test_our_block_is_the_only_jobposting_when_the_other_plugin_reads_the_filter(): void {
		$job = $this->job();
		$this->add_standin( true );

		$found = $this->head_jobpostings( $job );

		$this->assertCount( 1, $found );
		$this->assertSame( 'Warehouse Lead', $found[0]['title'] );
	}

	public function test_the_other_plugin_is_the_only_jobposting_when_the_filter_hands_ownership_over(): void {
		$job = $this->job();
		$this->add_standin( true );
		add_filter( 'perfcareers_owns_jobposting', '__return_false' );

		$found = $this->head_jobpostings( $job );

		$this->assertCount( 1, $found );
		$this->assertSame( 'Stand-in: ' . $job->post_title, $found[0]['title'] );
	}

	public function test_a_closed_job_leaves_no_jobposting_from_either_plugin(): void {
		$job = $this->job( array( Fields::END_DATE => '2000-01-31' ) );
		$this->add_standin( true );

		$this->assertCount( 0, $this->head_jobpostings( $job ) );
	}

	public function test_a_job_missing_a_required_field_leaves_no_jobposting_from_either_plugin(): void {
		$job = $this->job( array( Fields::ORGANISATION => null ) );
		$this->add_standin( true );

		$this->assertCount( 0, $this->head_jobpostings( $job ) );
	}

	public function test_a_plugin_that_ignores_the_filter_gives_two_blocks(): void {
		// Known limit: a plugin that never reads perfcareers_owns_jobposting prints beside ours. This pins our side of it.
		$job = $this->job();
		$this->add_standin( false );

		$found = $this->head_jobpostings( $job );

		$titles = array_column( $found, 'title' );
		sort( $titles );
		$this->assertSame( array( 'Stand-in: Warehouse Lead', 'Warehouse Lead' ), $titles );
	}
}
