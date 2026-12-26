<?php
/**
 * The editor message for missing job data (SPEC §9 Admin\Notice, F1 third criterion).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Admin\Notice;
use Performant\Careers\Fields;
use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Covers what the editor sees for each missing field, and that a job still publishes.
 */
class NoticeTest extends WP_UnitTestCase {

	/**
	 * Creates the fixture job with overrides; a null meta override removes that field.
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

	private function notice_for( \WP_Post $post ): string {
		ob_start();
		Notice::render( $post );
		return (string) ob_get_clean();
	}

	public function test_each_missing_key_has_its_own_sentence(): void {
		$expected = array(
			'title'        => 'Job data not printed: add a title',
			'description'  => 'Job data not printed: add a description',
			'organisation' => 'Job data not printed: add the organisation',
			'location'     => 'Job data not printed: add a location or mark remote',
			'country'      => 'Job data not printed: add the country (two letters, such as GB)',
		);
		foreach ( $expected as $key => $sentence ) {
			$this->assertSame( array( $sentence ), Notice::messages( array( $key ) ), $key );
		}
	}

	public function test_unknown_key_falls_back_to_a_generic_sentence(): void {
		$this->assertSame(
			array( 'Job data not printed: a required field is empty' ),
			Notice::messages( array( 'salary' ) )
		);
	}

	public function test_no_message_contains_a_raw_key(): void {
		foreach ( Notice::messages( array( 'title', 'description', 'organisation', 'location', 'country' ) ) as $message ) {
			$this->assertStringNotContainsString( 'add organisation', $message );
			$this->assertStringNotContainsString( 'add country', $message );
			$this->assertStringNotContainsString( 'add title', $message );
			$this->assertStringNotContainsString( 'add description', $message );
		}
	}

	public function test_missing_location_says_so_in_the_editor(): void {
		$job  = $this->job( array( Fields::LOCATION => null ) );
		$html = $this->notice_for( $job );
		$this->assertStringContainsString( 'Job data not printed: add a location or mark remote', $html );
		$this->assertStringContainsString( 'notice-warning', $html );
	}

	public function test_published_job_with_no_location_still_publishes(): void {
		$job = $this->job( array( Fields::LOCATION => null ) );
		$this->assertSame( 'publish', get_post_status( $job ) );
		$this->assertStringContainsString( 'Job data not printed', $this->notice_for( $job ) );
	}

	public function test_message_is_inside_the_job_details_panel(): void {
		$job = $this->job( array( Fields::LOCATION => null ) );
		ob_start();
		( new PostType() )->render( $job );
		$panel = (string) ob_get_clean();
		$this->assertStringContainsString( 'Job data not printed: add a location or mark remote', $panel );
		$this->assertStringContainsString( 'name="perfcareers_organisation"', $panel );
	}

	public function test_complete_job_renders_nothing(): void {
		$this->assertSame( '', $this->notice_for( $this->job() ) );
	}

	public function test_missing_organisation_renders_its_line(): void {
		$html = $this->notice_for( $this->job( array( Fields::ORGANISATION => null ) ) );
		$this->assertStringContainsString( 'Job data not printed: add the organisation', $html );
		$this->assertStringNotContainsString( 'a location or mark remote', $html );
	}

	public function test_draft_job_shows_the_message_too(): void {
		$html = $this->notice_for(
			$this->job(
				array(
					Fields::REMOTE   => '1',
					Fields::LOCATION => null,
					Fields::COUNTRY  => null,
				),
				array( 'post_status' => 'draft' )
			)
		);
		$this->assertStringContainsString( 'Job data not printed: add the country (two letters, such as GB)', $html );
	}

	public function test_auto_draft_shows_nothing(): void {
		$html = $this->notice_for(
			$this->job(
				array(),
				array(
					'post_status' => 'auto-draft',
					'post_title'  => '',
				)
			)
		);
		$this->assertSame( '', $html );
	}

	public function test_each_missing_field_gets_its_own_line(): void {
		$html = $this->notice_for(
			$this->job(
				array(
					Fields::ORGANISATION => null,
					Fields::REMOTE       => '1',
					Fields::LOCATION     => null,
					Fields::COUNTRY      => null,
				)
			)
		);
		$this->assertSame( 2, substr_count( $html, '<p>' ) );
	}
}
