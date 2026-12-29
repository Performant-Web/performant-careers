<?php
/**
 * The last Google ping result shown on the job's screen (SPEC §8 F10, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Indexing\Notifier;
use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Covers the plain-text line the Notifier builds and where the Job details panel prints it.
 */
class IndexingStatusTest extends WP_UnitTestCase {

	private function job( array $status = array() ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => PostType::TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Welder',
			)
		);
		if ( array() !== $status ) {
			update_post_meta( $id, Notifier::STATUS, $status );
		}
		return $id;
	}

	private function message( int $id ): string {
		return ( new Notifier() )->status_message( get_post( $id ) );
	}

	public function test_no_meta_gives_an_empty_line(): void {
		$this->assertSame( '', $this->message( $this->job() ) );
	}

	public function test_sent_update_says_published_or_changed_on_the_site_date(): void {
		$time = 1767225600;
		$id   = $this->job(
			array(
				'time'    => $time,
				'type'    => 'URL_UPDATED',
				'status'  => 'sent',
				'code'    => 200,
				'message' => '',
			)
		);
		$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
		$this->assertSame( 'Google was told on ' . $date . ' that this job was published or changed.', $this->message( $id ) );
	}

	public function test_sent_deleted_says_removed(): void {
		$id = $this->job(
			array(
				'time'    => 1767225600,
				'type'    => 'URL_DELETED',
				'status'  => 'sent',
				'code'    => 200,
				'message' => '',
			)
		);
		$this->assertStringEndsWith( 'that this job was removed.', $this->message( $id ) );
	}

	public function test_http_failure_gives_the_code_message_and_the_fix(): void {
		$time = 1767225600;
		$id   = $this->job(
			array(
				'time'    => $time,
				'type'    => 'URL_UPDATED',
				'status'  => 'http',
				'code'    => 403,
				'message' => 'Permission denied.',
			)
		);
		$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
		$this->assertSame(
			'Google did not accept the update on ' . $date . ' (HTTP 403: Permission denied.). Check that the service account is an owner of this site in Search Console. Saving the job tries again.',
			$this->message( $id )
		);
	}

	public function test_unreachable_says_could_not_reach_google(): void {
		$time = 1767225600;
		$id   = $this->job(
			array(
				'time'    => $time,
				'type'    => 'URL_UPDATED',
				'status'  => 'unreachable',
				'code'    => 0,
				'message' => '',
			)
		);
		$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
		$this->assertSame( 'Could not reach Google on ' . $date . '. Saving the job tries again.', $this->message( $id ) );
	}

	public function test_panel_prints_the_failure_escaped_in_its_paragraph(): void {
		$id = $this->job(
			array(
				'time'    => 1767225600,
				'type'    => 'URL_UPDATED',
				'status'  => 'http',
				'code'    => 403,
				'message' => '<script>alert(1)</script>',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		ob_start();
		( new PostType() )->render( get_post( $id ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<p class="perfcareers-indexing-status description">', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_panel_prints_no_status_line_for_a_job_never_pinged(): void {
		$id = $this->job();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		ob_start();
		( new PostType() )->render( get_post( $id ) );
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'perfcareers-indexing-status', $html );
	}
}
