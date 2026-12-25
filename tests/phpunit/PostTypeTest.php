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
}
