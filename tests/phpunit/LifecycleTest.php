<?php
/**
 * Activation and deactivation (SPEC §9 Lifecycle, §11, §14).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Expiry;
use Performant\Careers\Fields;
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
		wp_schedule_single_event( time() + 60, 'perfcareers_indexing_ping', array( $id ) );
		update_option( 'perfcareers_indexing_enabled', 1 );
		update_option( 'perfcareers_indexing_key', '{"private_key":"x"}' );
		update_post_meta( $id, 'perfcareers_indexing_status', 'sent' );
		$requests = 0;
		$count    = static function ( $pre ) use ( &$requests ) {
			++$requests;
			return $pre;
		};
		add_filter( 'pre_http_request', $count );

		Lifecycle::deactivate();

		remove_filter( 'pre_http_request', $count );
		$this->assertFalse( wp_next_scheduled( 'perfcareers_expire' ) );
		$this->assertFalse( wp_next_scheduled( 'perfcareers_indexing_ping', array( $id ) ) );
		$this->assertSame( 'perfcareers_job', get_post_type( $id ) );
		$this->assertSame( 'Leeds', get_post_meta( $id, 'perfcareers_location', true ) );
		$this->assertSame( 'sent', get_post_meta( $id, 'perfcareers_indexing_status', true ) );
		$this->assertSame( '1', (string) get_option( 'perfcareers_indexing_enabled' ) );
		$this->assertSame( '{"private_key":"x"}', get_option( 'perfcareers_indexing_key' ) );
		$this->assertSame( 0, $requests, 'deactivation sends nothing' );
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

	public function test_plugin_update_schedules_each_open_job_once_in_bulk(): void {
		$first  = $this->job( $this->future() );
		$second = $this->job( $this->future() );
		$this->clear_events( array( $first, $second ) );

		$this->finish_update(
			array(
				'action'  => 'update',
				'type'    => 'plugin',
				'plugins' => array( $this->basename() ),
			)
		);

		$this->assertSame( array( $this->closes( $first ) ), $this->event_times( $first ) );
		$this->assertSame( array( $this->closes( $second ) ), $this->event_times( $second ) );
	}

	public function test_plugin_update_schedules_a_single_plugin_update(): void {
		$id = $this->job( $this->future() );
		$this->clear_events( array( $id ) );

		$this->finish_update(
			array(
				'action' => 'update',
				'type'   => 'plugin',
				'plugin' => $this->basename(),
			)
		);

		$this->assertSame( array( $this->closes( $id ) ), $this->event_times( $id ) );
	}

	public function test_plugin_update_does_not_double_an_existing_event(): void {
		$id = $this->job( $this->future() );
		$this->clear_events( array( $id ) );
		Expiry::schedule( $id );

		$this->finish_update(
			array(
				'action' => 'update',
				'type'   => 'plugin',
				'plugin' => $this->basename(),
			)
		);

		$this->assertSame( array( $this->closes( $id ) ), $this->event_times( $id ) );
	}

	public function test_other_updates_schedule_nothing(): void {
		$id     = $this->job( $this->future() );
		$others = array(
			array(
				'action' => 'update',
				'type'   => 'theme',
				'themes' => array( 'twentytwentyfive' ),
			),
			array(
				'action' => 'update',
				'type'   => 'core',
			),
			array(
				'action' => 'install',
				'type'   => 'plugin',
				'plugin' => $this->basename(),
			),
			array(
				'action' => 'update',
				'type'   => 'plugin',
				'plugin' => 'hello/hello.php',
			),
		);
		foreach ( $others as $extra ) {
			$this->clear_events( array( $id ) );

			$this->finish_update( $extra );

			$this->assertSame( array(), $this->event_times( $id ), wp_json_encode( $extra ) );
		}
	}

	public function test_plugin_update_skips_jobs_without_an_open_event(): void {
		$draft   = $this->job( $this->future(), array( 'post_status' => 'draft' ) );
		$undated = $this->job( '' );
		$past    = $this->job( wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ) );
		$all     = array( $draft, $undated, $past );
		$this->clear_events( $all );

		$this->finish_update(
			array(
				'action' => 'update',
				'type'   => 'plugin',
				'plugin' => $this->basename(),
			)
		);

		foreach ( $all as $id ) {
			$this->assertSame( array(), $this->event_times( $id ), "Job $id" );
		}
	}

	public function test_network_plugin_update_schedules_every_site(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$sites = array( 1, self::factory()->blog->create() );
		$jobs  = array();
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$jobs[ $site ] = $this->job( $this->future() );
			$this->clear_events( array( $jobs[ $site ] ) );
			restore_current_blog();
		}
		update_site_option( 'active_sitewide_plugins', array( $this->basename() => time() ) );

		$this->finish_update(
			array(
				'action' => 'update',
				'type'   => 'plugin',
				'plugin' => $this->basename(),
			)
		);

		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$this->assertSame( array( $this->closes( $jobs[ $site ] ) ), $this->event_times( $jobs[ $site ] ), "Site $site" );
			restore_current_blog();
		}
	}

	public function tear_down(): void {
		_set_cron_array( array() );
		parent::tear_down();
	}

	private function basename(): string {
		return plugin_basename( PERFCAREERS_FILE );
	}

	private function future(): string {
		return wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS );
	}

	/**
	 * A job with the given end date ('' for none) and post fields.
	 *
	 * @param string               $end  End date.
	 * @param array<string,string> $args Post fields.
	 */
	private function job( string $end, array $args = array() ): int {
		$meta = '' === $end ? array() : array( Fields::END_DATE => $end );
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => 'perfcareers_job',
					'post_status' => 'publish',
					'meta_input'  => $meta,
				),
				$args
			)
		);
	}

	/**
	 * When a job's event should fire: the close of its end date.
	 *
	 * @param int $id Job id.
	 */
	private function closes( int $id ): int {
		return (int) Expiry::closes_at( get_post( $id ) );
	}

	/**
	 * Remove a job's events, so each test starts with none.
	 *
	 * @param int[] $ids Job ids.
	 */
	private function clear_events( array $ids ): void {
		foreach ( $ids as $id ) {
			wp_clear_scheduled_hook( Lifecycle::EXPIRE_HOOK, array( $id ) );
		}
	}

	/**
	 * Times of the expiry events that belong to a job.
	 *
	 * @param int $id Job id.
	 * @return int[]
	 */
	private function event_times( int $id ): array {
		$times = array();
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			foreach ( $hooks[ Lifecycle::EXPIRE_HOOK ] ?? array() as $event ) {
				if ( array( $id ) === $event['args'] ) {
					$times[] = (int) $time;
				}
			}
		}
		return $times;
	}

	/**
	 * Hands the handler what core passes after an update. Fired through do_action() instead, core's own listeners try to reach WordPress.org.
	 *
	 * @param array<string,mixed> $extra What was updated.
	 */
	private function finish_update( array $extra ): void {
		( new Lifecycle() )->plugin_updated( null, $extra );
	}

	public function test_plugin_update_is_hooked_to_the_upgrader(): void {
		$lifecycle = new Lifecycle();
		$lifecycle->hook();
		$this->assertNotFalse( has_action( 'upgrader_process_complete', array( $lifecycle, 'plugin_updated' ) ) );
	}
}
