<?php
/**
 * F10 cross-cutting checks: the key never leaks, and the front end makes no request (SPEC §6, 2; §10; §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Indexing\Notifier;
use Performant\Careers\Indexing\Settings;
use Performant\Careers\PostType;
use PHPUnit\Framework\ExpectationFailedException;
use WP_Error;
use WP_UnitTestCase;

/**
 * Searches every place the owner or a visitor could read for the private key.
 */
class IndexingSecretTest extends WP_UnitTestCase {

	/**
	 * The private key in PEM form.
	 *
	 * @var string
	 */
	private $pem = '';

	/**
	 * Strings that must appear nowhere: the base64 body and a 40-character slice of it.
	 *
	 * @var string[]
	 */
	private $needles = array();

	/**
	 * Outside requests seen.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * The error_log setting before the test.
	 *
	 * @var string
	 */
	private $old_log = '';

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$res = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $res, $this->pem );
		$body          = preg_replace( '/-----[A-Z ]+-----|\s+/', '', $this->pem );
		$this->needles = array( $body, substr( $body, 60, 40 ) );
		( new Settings() )->register();
		( new PostType() )->register_settings();
		$this->old_log = (string) ini_get( 'error_log' );
		$_POST         = array();
	}

	public function tear_down() {
		ini_set( 'error_log', $this->old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restoring what the test changed.
		$_POST = array();
		delete_option( Settings::KEY );
		delete_option( Settings::ENABLED );
		wp_unschedule_hook( Settings::PING_HOOK );
		parent::tear_down();
	}

	private function key_json(): string {
		return (string) wp_json_encode(
			array(
				'type'         => 'service_account',
				'client_email' => 'bot@example.iam.gserviceaccount.com',
				'private_key'  => $this->pem,
			)
		);
	}

	/**
	 * A key file with the given parts (the real private key unless overridden).
	 *
	 * @param array<string,string> $parts Fields to set; a null-ish key is dropped.
	 */
	private function key_text( array $parts ): string {
		return (string) wp_json_encode( array_merge( array( 'private_key' => $this->pem ), $parts ) );
	}

	/**
	 * A fake HTTP answer.
	 *
	 * @param int                 $code HTTP status.
	 * @param array<string,mixed> $body JSON body.
	 * @return array<string,mixed>
	 */
	private function answer( int $code, array $body ): array {
		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	private function job(): int {
		return self::factory()->post->create(
			array(
				'post_type'    => PostType::TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Welder',
				'post_content' => 'Weld things.',
			)
		);
	}

	private function assert_clean( string $text, string $where ): void {
		foreach ( $this->needles as $needle ) {
			$this->assertStringNotContainsString( $needle, $text, "The private key leaked in $where." );
		}
		$this->assertStringNotContainsString( 'PRIVATE KEY', $text, "A PEM header leaked in $where." );
	}

	/**
	 * Positive control: the scan must fail when the key is present, or every negative check above proves nothing.
	 */
	public function test_scan_fails_when_the_key_body_is_present(): void {
		$this->expectException( ExpectationFailedException::class );
		$this->assert_clean( '<p>' . $this->needles[1] . '</p>', 'the control' );
	}

	/**
	 * Positive control: the scan must fail when only the PEM header is present.
	 */
	public function test_scan_fails_when_a_pem_header_is_present(): void {
		$this->expectException( ExpectationFailedException::class );
		$this->assert_clean( '-----BEGIN PRIVATE KEY-----', 'the control' );
	}

	/**
	 * Positive control: the recorder used by the front-end test sees an outside request when one is made.
	 */
	public function test_request_recorder_sees_an_outside_request(): void {
		$seen = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$seen ) {
				$seen[] = (string) $url;
				return new WP_Error( 'blocked', 'control' );
			},
			10,
			3
		);
		wp_remote_get( 'https://example.invalid/' );
		$this->assertSame( array( 'https://example.invalid/' ), $seen );
	}

	public function test_settings_and_job_panel_html_do_not_hold_the_key(): void {
		update_option( Settings::KEY, $this->key_json() );
		$id = $this->job();
		update_post_meta(
			$id,
			Notifier::STATUS,
			array(
				'time'    => 1767225600,
				'type'    => 'URL_UPDATED',
				'status'  => 'http',
				'code'    => 403,
				'message' => 'Permission denied.',
			)
		);

		ob_start();
		( new PostType() )->render_settings();
		$this->assert_clean( (string) ob_get_clean(), 'the settings page' );

		ob_start();
		( new PostType() )->render( get_post( $id ) );
		$panel = (string) ob_get_clean();
		$this->assertStringContainsString( 'Google did not accept the update', $panel );
		$this->assert_clean( $panel, 'the job panel' );
	}

	public function test_rest_responses_do_not_hold_the_key(): void {
		update_option( Settings::KEY, $this->key_json() );
		$id = $this->job();
		update_post_meta(
			$id,
			Notifier::STATUS,
			array(
				'status'  => 'unreachable',
				'time'    => 1,
				'type'    => 'URL_UPDATED',
				'code'    => 0,
				'message' => '',
			)
		);
		foreach ( array( '/wp/v2/settings', '/wp/v2/perfcareers_job/' . $id, '/wp/v2/perfcareers_job' ) as $route ) {
			$request = new \WP_REST_Request( 'GET', $route );
			$request->set_param( 'context', 'edit' );
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status(), $route );
			$this->assert_clean( (string) wp_json_encode( $response->get_data() ), "REST $route" );
		}
	}

	public function test_error_messages_do_not_hold_the_key(): void {
		$bad = array(
			'x' . $this->pem,
			$this->key_text(
				array(
					'type'         => 'user',
					'client_email' => 'a@b.c',
				)
			),
			$this->key_text( array( 'type' => 'service_account' ) ),
			$this->key_text(
				array(
					'type'         => 'service_account',
					'client_email' => 'a@b.c',
					'private_key'  => substr( $this->pem, 0, 120 ),
				)
			),
		);

		$messages = array();
		foreach ( $bad as $text ) {
			global $wp_settings_errors;
			$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test isolation: clears the errors of the previous input.
			update_option( Settings::KEY, $text );
			$errors = get_settings_errors( Settings::KEY );
			$this->assertCount( 1, $errors, 'Each bad key adds exactly one settings error.' );
			$messages[] = (string) $errors[0]['message'];
		}
		$this->assertCount( 4, $messages );
		$this->assert_clean( implode( "\n", $messages ), 'a settings error' );
	}

	/**
	 * Failed pings (a 403 and an unreachable Google) write nothing with the key to the log.
	 */
	public function test_debug_log_does_not_hold_the_key_after_failed_pings(): void {
		$log = wp_tempnam( 'perfcareers-log' );
		ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Captures PHP's log for this test.
		error_log( 'perfcareers-control-marker' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Positive control: the capture must see this.
		update_option( Settings::KEY, $this->key_json() );
		update_option( Settings::ENABLED, true );
		$id      = $this->job();
		$answers = array(
			$this->answer( 200, array( 'access_token' => 'tok' ) ),
			$this->answer( 403, array( 'error' => array( 'message' => 'Permission denied.' ) ) ),
		);
		add_filter(
			'pre_http_request',
			static function () use ( &$answers ) {
				return array_shift( $answers ) ?? new WP_Error( 'down', 'unreachable' );
			}
		);
		$notifier = new Notifier();
		$notifier->run( $id );
		$this->assertSame( 'http', get_post_meta( $id, Notifier::STATUS, true )['status'] );
		$notifier->run( $id );
		$this->assertSame( 'unreachable', get_post_meta( $id, Notifier::STATUS, true )['status'] );

		$logged = (string) file_get_contents( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temp file.
		unlink( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A temp file.
		$this->assertStringContainsString( 'perfcareers-control-marker', $logged, 'The log capture recorded nothing.' );
		$this->assert_clean( $logged, 'debug.log' );
	}

	/**
	 * Setting on, a key saved, one job: no page makes a request or schedules a ping.
	 */
	public function test_front_end_pages_make_no_request_and_schedule_nothing(): void {
		$id   = $this->job();
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:performant-careers/job-list /-->',
			)
		);
		update_option( Settings::KEY, $this->key_json() );
		update_option( Settings::ENABLED, true );
		wp_unschedule_hook( Settings::PING_HOOK );
		$this->assertTrue( Settings::is_ready() );

		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = (string) $url;
				return new WP_Error( 'blocked', 'no requests expected' );
			},
			10,
			3
		);

		$this->go_to( home_url( '/' ) );
		ob_start();
		do_action( 'wp_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		do_action( 'wp_footer' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		ob_end_clean();

		$this->go_to( get_permalink( $page ) );
		the_post();
		$html = (string) apply_filters( 'the_content', get_post( $page )->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
		$this->assertStringContainsString( 'Welder', $html );

		$this->go_to( add_query_arg( 'perfcareers_job', get_post( $id )->post_name, home_url( '/' ) ) );
		the_post();
		ob_start();
		do_action( 'wp_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		ob_end_clean();
		apply_filters( 'the_content', 'Weld things.' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.

		$this->assertSame( array(), $this->requests );
		$this->assertFalse( wp_next_scheduled( Settings::PING_HOOK, array( $id ) ) );
		$pending = array_filter(
			(array) _get_cron_array(),
			static function ( $events ) {
				return isset( $events[ Settings::PING_HOOK ] );
			}
		);
		$this->assertSame( array(), $pending );
	}
}
