<?php
/**
 * The "Tell Google" setting and the key field (SPEC §8 F10, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Indexing\Settings;
use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Covers saving, the key check, masking and clean-up.
 */
class IndexingSettingsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		( new Settings() )->register();
		$_POST = array();
	}

	public function tear_down() {
		$_POST = array();
		delete_option( Settings::KEY );
		delete_option( Settings::ENABLED );
		wp_unschedule_hook( Settings::PING_HOOK );
		parent::tear_down();
	}

	private function key_json( array $over = array() ): string {
		$res = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $res, $pem );
		return (string) wp_json_encode(
			array_merge(
				array(
					'type'         => 'service_account',
					'client_email' => 'bot@example.iam.gserviceaccount.com',
					'private_key'  => $pem,
					'project_id'   => 'extra',
				),
				$over
			)
		);
	}

	public function test_fresh_site_is_not_ready_and_costs_no_query(): void {
		global $wpdb;
		wp_load_alloptions(); // Loaded on every request anyway.
		$before = $wpdb->num_queries;
		$this->assertFalse( Settings::is_ready() );
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertFalse( get_option( Settings::ENABLED, false ) );
	}

	public function test_valid_key_is_saved_off_autoload_and_not_in_rest(): void {
		global $wpdb;
		update_option( Settings::KEY, $this->key_json() );
		$key = Settings::key();
		$this->assertSame( 'bot@example.iam.gserviceaccount.com', $key['client_email'] );
		$stored = (string) get_option( Settings::KEY );
		$this->assertStringNotContainsString( 'project_id', $stored );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the test checks the autoload column.
		$this->assertContains( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings::KEY ) ), array( 'no', 'off' ) );

		$data = rest_do_request( new \WP_REST_Request( 'GET', '/wp/v2/settings' ) )->get_data();
		$this->assertArrayNotHasKey( Settings::KEY, $data );
	}

	public function test_ready_needs_flag_and_key(): void {
		update_option( Settings::KEY, $this->key_json() );
		$this->assertFalse( Settings::is_ready() );
		update_option( Settings::ENABLED, true );
		$this->assertTrue( Settings::is_ready() );
	}

	/**
	 * Each bad key is refused with its own message.
	 *
	 * @dataProvider bad_keys
	 * @param string $text    The pasted text.
	 * @param string $message The expected message.
	 */
	public function test_bad_keys_are_refused( string $text, string $message ): void {
		update_option( Settings::KEY, $this->key_json() );
		$before = get_option( Settings::KEY );
		update_option( Settings::KEY, $text );
		$this->assertSame( $before, get_option( Settings::KEY ) );
		$errors = wp_list_pluck( get_settings_errors( Settings::KEY ), 'message' );
		$this->assertContains( $message, $errors );
		foreach ( $errors as $e ) {
			$this->assertStringNotContainsString( 'SECRETBITS', $e );
		}
	}

	public function bad_keys(): array {
		return array(
			'not json'      => array( 'SECRETBITS {nope', 'That is not a Google service-account key file (JSON).' ),
			'wrong type'    => array( '{"type":"user","client_email":"SECRETBITS","private_key":"x"}', 'The key file is not a service-account key.' ),
			'no email'      => array( '{"type":"service_account","private_key":"SECRETBITS"}', 'The key file has no client email or private key.' ),
			'unreadable pk' => array( '{"type":"service_account","client_email":"a@b.c","private_key":"SECRETBITS"}', 'The private key in the file could not be read.' ),
		);
	}

	public function test_empty_submit_keeps_key_and_remove_clears_it(): void {
		update_option( Settings::KEY, $this->key_json() );
		$saved = get_option( Settings::KEY );
		update_option( Settings::KEY, '' );
		$this->assertSame( $saved, get_option( Settings::KEY ) );
		$_POST[ Settings::REMOVE ] = '1';
		update_option( Settings::KEY, '' );
		$this->assertNull( Settings::key() );
	}

	public function test_page_does_not_print_the_key(): void {
		$json = $this->key_json();
		update_option( Settings::KEY, $json );
		( new PostType() )->register_settings();
		ob_start();
		( new PostType() )->render_settings();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'A key is saved.', $html );
		$this->assertStringContainsString( 'Remove key', $html );
		$this->assertStringNotContainsString( 'PRIVATE KEY', $html );
		$this->assertStringNotContainsString( 'iam.gserviceaccount.com', $html );
	}

	public function test_turning_off_clears_pending_pings(): void {
		( new Settings() )->hook();
		update_option( Settings::ENABLED, true );
		wp_schedule_single_event( time() + 60, Settings::PING_HOOK, array( 1 ) );
		update_option( Settings::ENABLED, false );
		$this->assertFalse( wp_next_scheduled( Settings::PING_HOOK, array( 1 ) ) );
	}
}
