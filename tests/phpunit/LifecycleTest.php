<?php
/**
 * Activation and deactivation (SPEC §9 Lifecycle, §11, §14).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers the rewrite flush, event clearing and the network variants.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function test_activation_registers_the_jobs_rule(): void {
		$this->set_permalink_structure( '/%postname%/' );
		delete_option( 'rewrite_rules' );
		Lifecycle::activate();
		$rules = get_option( 'rewrite_rules' );
		$this->assertIsArray( $rules );
		$found = array_filter(
			array_keys( $rules ),
			static fn( $pattern ) => str_starts_with( (string) $pattern, 'jobs/' )
		);
		$this->assertNotEmpty( $found );
	}

	public function test_deactivation_clears_events_and_keeps_jobs(): void {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'perfcareers_job',
				'meta_input' => array( 'perfcareers_location' => 'Leeds' ),
			)
		);
		wp_schedule_event( time() + 60, 'daily', 'perfcareers_expire' );
		$this->assertNotFalse( wp_next_scheduled( 'perfcareers_expire' ) );

		Lifecycle::deactivate();

		$this->assertFalse( wp_next_scheduled( 'perfcareers_expire' ) );
		$this->assertSame( 'perfcareers_job', get_post_type( $id ) );
		$this->assertSame( 'Leeds', get_post_meta( $id, 'perfcareers_location', true ) );
	}

	public function test_network_activation_clears_rules_on_every_site(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$sites = array( 1, self::factory()->blog->create(), self::factory()->blog->create() );
		foreach ( $sites as $id ) {
			switch_to_blog( $id );
			update_option( 'rewrite_rules', array( 'x' => 'y' ) );
			restore_current_blog();
		}

		Lifecycle::activate( true );

		foreach ( $sites as $id ) {
			switch_to_blog( $id );
			$this->assertFalse( get_option( 'rewrite_rules' ), "Site $id" );
			restore_current_blog();
		}
	}

	public function test_network_deactivation_clears_events_on_every_site(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$sites = array( 1, self::factory()->blog->create() );
		foreach ( $sites as $id ) {
			switch_to_blog( $id );
			wp_schedule_event( time() + 60, 'daily', 'perfcareers_expire' );
			restore_current_blog();
		}

		Lifecycle::deactivate( true );

		foreach ( $sites as $id ) {
			switch_to_blog( $id );
			$this->assertFalse( wp_next_scheduled( 'perfcareers_expire' ), "Site $id" );
			restore_current_blog();
		}
	}
}
