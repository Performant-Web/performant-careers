<?php
/**
 * The job post type and its fields panel (SPEC §9 PostType, §12 F1).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Covers registration, capabilities and saving.
 */
class PostTypeTest extends WP_UnitTestCase {

	/**
	 * Register the type and its meta for every test. The WordPress 6.8 test suite removes every registered
	 * meta key after each test (newer suites restore them), so the registration made at init is gone after the first test.
	 */
	public function set_up() {
		parent::set_up();
		( new PostType() )->register();
	}

	public function tear_down() {
		remove_all_filters( 'perfcareers_capability' );
		( new PostType() )->register();
		$_POST = array();
		parent::tear_down();
	}

	private function user( string $role ): int {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}

	private function save_as( int $user, array $fields, bool $nonce = true, int $post_id = 0 ): int {
		wp_set_current_user( $user );
		$_POST = $fields;
		if ( $nonce ) {
			$_POST['perfcareers_job_fields'] = wp_create_nonce( 'perfcareers_job_fields' );
		}
		$args = array(
			'post_type'   => 'perfcareers_job',
			'post_title'  => 'Gardener',
			'post_status' => 'publish',
		);
		if ( $post_id ) {
			$args['ID'] = $post_id;
		}
		return wp_insert_post( $args );
	}

	public function test_type_is_registered_for_rest() {
		$type = get_post_type_object( 'perfcareers_job' );
		$this->assertNotNull( $type );
		$this->assertTrue( $type->show_in_rest );
		$this->assertFalse( $type->has_archive );
		$this->assertTrue( registered_meta_key_exists( 'post', 'perfcareers_apply', 'perfcareers_job' ) );
	}

	public function test_editor_can_add_jobs_and_subscriber_cannot() {
		$cap = get_post_type_object( 'perfcareers_job' )->cap->edit_posts;
		$this->user( 'editor' );
		$this->assertTrue( current_user_can( $cap ) );
		$this->user( 'subscriber' );
		$this->assertFalse( current_user_can( $cap ) );
	}

	public function test_capability_filter_changes_the_base() {
		add_filter(
			'perfcareers_capability',
			static function () {
				return 'page';
			}
		);
		( new PostType() )->register();
		$this->user( 'author' );
		$this->assertFalse( current_user_can( get_post_type_object( 'perfcareers_job' )->cap->create_posts ) );
	}

	public function test_valid_save_stores_the_fields() {
		$editor = $this->user( 'editor' );
		$id     = $this->save_as(
			$editor,
			array(
				'perfcareers_organisation' => 'Acme',
				'perfcareers_location'     => 'Leeds',
				'perfcareers_apply'        => 'https://example.com/apply',
			)
		);
		$this->assertSame( 'Gardener', get_post( $id )->post_title );
		$this->assertSame( 'Acme', get_post_meta( $id, 'perfcareers_organisation', true ) );
		$this->assertSame( 'Leeds', get_post_meta( $id, 'perfcareers_location', true ) );
		$this->assertSame( 'https://example.com/apply', get_post_meta( $id, 'perfcareers_apply', true ) );
	}

	public function test_save_without_nonce_stores_nothing() {
		$editor = $this->user( 'editor' );
		$id     = $this->save_as( $editor, array( 'perfcareers_organisation' => 'Acme' ), false );
		$this->assertSame( '', get_post_meta( $id, 'perfcareers_organisation', true ) );
	}

	public function test_save_by_user_without_edit_post_stores_nothing() {
		$owner = $this->user( 'editor' );
		$id    = $this->save_as( $owner, array( 'perfcareers_organisation' => 'Acme' ) );
		$other = $this->user( 'contributor' );
		$this->save_as( $other, array( 'perfcareers_organisation' => 'Evil' ), true, $id );
		$this->assertSame( 'Acme', get_post_meta( $id, 'perfcareers_organisation', true ) );
	}

	public function test_invalid_apply_link_is_not_stored_and_old_one_goes() {
		$editor = $this->user( 'editor' );
		$id     = $this->save_as( $editor, array( 'perfcareers_apply' => 'https://example.com/apply' ) );
		$this->save_as( $editor, array( 'perfcareers_apply' => 'javascript:alert(1)' ), true, $id );
		$this->assertSame( '', get_post_meta( $id, 'perfcareers_apply', true ) );
		$this->assertFalse( metadata_exists( 'post', $id, 'perfcareers_apply' ) );
	}

	public function test_keep_data_setting_is_registered_off_by_default(): void {
		( new PostType() )->register_settings();
		$settings = get_registered_settings();
		$this->assertArrayHasKey( 'perfcareers_keep_data', $settings );
		$this->assertFalse( $settings['perfcareers_keep_data']['default'] );
		$this->assertFalse( get_option( 'perfcareers_keep_data', false ) );
	}

	/**
	 * A value that is valid for each meta key, and one that the sanitiser clears.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public function meta_keys(): array {
		$out = array();
		foreach ( \Performant\Careers\Fields::keys() as $key ) {
			$out[ $key ] = array( $key );
		}
		return $out;
	}

	private function good_value( string $key ): string {
		$values = array(
			'perfcareers_remote'          => '1',
			'perfcareers_country'         => 'GB',
			'perfcareers_employment_type' => 'FULL_TIME',
			'perfcareers_end_date'        => '2030-01-31',
			'perfcareers_apply'           => 'https://example.com/apply',
			'perfcareers_salary_min'      => '100',
			'perfcareers_salary_max'      => '200',
			'perfcareers_salary_currency' => 'GBP',
			'perfcareers_salary_unit'     => 'YEAR',
		);
		return $values[ $key ] ?? 'Acme';
	}

	private function rest_write( int $id, string $key, string $value ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/wp/v2/perfcareers_job/' . $id );
		$request->set_body_params( array( 'meta' => array( $key => $value ) ) );
		return rest_do_request( $request );
	}

	/**
	 * Subscriber and signed-out writes, and the editor's, per meta key.
	 *
	 * @dataProvider meta_keys
	 * @param string $key Meta key.
	 */
	public function test_rest_meta_write_by_subscriber_is_refused_with_403( string $key ): void {
		$editor = $this->user( 'editor' );
		$id     = $this->save_as( $editor, array( $key => $this->good_value( $key ) ) );
		$before = get_post_meta( $id, $key, true );
		$this->user( 'subscriber' );
		$response = $this->rest_write( $id, $key, 'Evil' );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( $before, get_post_meta( $id, $key, true ) );
	}

	/**
	 * Subscriber and signed-out writes, and the editor's, per meta key.
	 *
	 * @dataProvider meta_keys
	 * @param string $key Meta key.
	 */
	public function test_rest_meta_write_signed_out_is_refused_with_401( string $key ): void {
		$editor = $this->user( 'editor' );
		$id     = $this->save_as( $editor, array( $key => $this->good_value( $key ) ) );
		$before = get_post_meta( $id, $key, true );
		wp_set_current_user( 0 );
		$response = $this->rest_write( $id, $key, 'Evil' );
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( $before, get_post_meta( $id, $key, true ) );
	}

	/**
	 * Subscriber and signed-out writes, and the editor's, per meta key.
	 *
	 * @dataProvider meta_keys
	 * @param string $key Meta key.
	 */
	public function test_rest_meta_write_by_editor_is_accepted_and_sanitised( string $key ): void {
		$editor = $this->user( 'editor' );
		$id     = $this->save_as( $editor, array() );
		$good   = $this->good_value( $key );
		$this->assertSame( 200, $this->rest_write( $id, $key, $good )->get_status() );
		$this->assertSame( $good, get_post_meta( $id, $key, true ) );
	}

	public function test_rest_invalid_apply_link_from_editor_is_stored_empty(): void {
		$editor = $this->user( 'editor' );
		$id     = $this->save_as( $editor, array( 'perfcareers_apply' => 'https://example.com/apply' ) );
		$this->rest_write( $id, 'perfcareers_apply', 'javascript:alert(1)' );
		$this->assertSame( '', get_post_meta( $id, 'perfcareers_apply', true ) );
	}

	public function test_keep_data_option_needs_manage_options_on_options_php(): void {
		( new PostType() )->register_settings();
		// options.php asks for this capability for the settings group, then refuses with a 403 page.
		$capability = apply_filters( 'option_page_capability_' . PostType::GROUP, 'manage_options' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook.
		$this->assertSame( 'manage_options', $capability );
		$this->user( 'editor' );
		$this->assertFalse( current_user_can( $capability ) );
		update_option( PostType::KEEP, false );
		// Without the capability options.php stops before update_option(); nothing else writes the option.
		$this->assertFalse( (bool) get_option( PostType::KEEP ) );
		$this->user( 'administrator' );
		$this->assertTrue( current_user_can( $capability ) );
	}
}
