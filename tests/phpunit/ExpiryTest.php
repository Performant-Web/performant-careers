<?php
/**
 * Open or closed by end date, and the one scheduled event per job (SPEC §8 F5, §9 Expiry, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Performant\Careers\Expiry;
use Performant\Careers\Fields;
use Performant\Careers\Lifecycle;
use WP_UnitTestCase;

/**
 * Every time is a frozen value: no test reads the clock for a boundary.
 */
class ExpiryTest extends WP_UnitTestCase {

	public function tear_down(): void {
		_set_cron_array( array() );
		parent::tear_down();
	}

	/**
	 * Unix time of a wall-clock moment in a zone.
	 *
	 * @param string $local Y-m-d H:i:s.
	 * @param string $zone  Time zone name.
	 */
	private function moment( string $local, string $zone ): int {
		return ( new DateTimeImmutable( $local, new DateTimeZone( $zone ) ) )->getTimestamp();
	}

	/**
	 * A job with the given end date and post fields.
	 *
	 * @param string               $end  End date, or '' for none.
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
	 * The perfcareers_expire events, as lists of args.
	 *
	 * @return array<int,array{0:int,1:array<int,mixed>}>
	 */
	private function events(): array {
		$found = array();
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			foreach ( $hooks[ Lifecycle::EXPIRE_HOOK ] ?? array() as $event ) {
				$found[] = array( (int) $time, $event['args'] );
			}
		}
		return $found;
	}

	/**
	 * Time zones the boundary is checked in.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function zones(): array {
		return array(
			'Toronto'  => array( 'America/Toronto' ),
			'Auckland' => array( 'Pacific/Auckland' ),
		);
	}

	/**
	 * The end date is the last open day; it closes at the next midnight, site time.
	 *
	 * @dataProvider zones
	 *
	 * @param string $zone Site time zone.
	 */
	public function test_open_until_midnight_after_the_end_date( string $zone ): void {
		update_option( 'timezone_string', $zone );
		$post = get_post( $this->job( '2030-03-10' ) );

		$this->assertSame( $this->moment( '2030-03-11 00:00:00', $zone ), Expiry::closes_at( $post ) );
		$this->assertTrue( Expiry::is_open( $post, $this->moment( '2030-03-01 12:00:00', $zone ) ) );
		$this->assertTrue( Expiry::is_open( $post, $this->moment( '2030-03-10 23:59:59', $zone ) ) );
		$this->assertFalse( Expiry::is_open( $post, $this->moment( '2030-03-11 00:00:00', $zone ) ) );
		$this->assertFalse( Expiry::is_open( $post, $this->moment( '2030-04-01 00:00:00', $zone ) ) );
	}

	public function test_no_end_date_stays_open(): void {
		$post = get_post( $this->job( '' ) );
		$this->assertNull( Expiry::closes_at( $post ) );
		$this->assertTrue( Expiry::is_open( $post, PHP_INT_MAX ) );
	}

	public function test_draft_private_and_password_protected_are_not_open(): void {
		$now = $this->moment( '2030-01-01 00:00:00', 'UTC' );
		$this->assertFalse( Expiry::is_open( get_post( $this->job( '', array( 'post_status' => 'draft' ) ) ), $now ) );
		$this->assertFalse( Expiry::is_open( get_post( $this->job( '', array( 'post_status' => 'private' ) ) ), $now ) );
		$this->assertFalse( Expiry::is_open( get_post( $this->job( '', array( 'post_password' => 'secret' ) ) ), $now ) );
	}

	public function test_saving_schedules_one_event_at_the_close(): void {
		$id   = $this->job( '2099-06-01' );
		$post = get_post( $id );
		$this->assertSame( array( array( Expiry::closes_at( $post ), array( $id ) ) ), $this->events() );
	}

	public function test_changing_the_date_moves_the_event(): void {
		$id = $this->job( '2099-06-01' );
		update_post_meta( $id, Fields::END_DATE, '2099-07-01' );
		wp_update_post( array( 'ID' => $id ) );

		$this->assertSame( array( array( Expiry::closes_at( get_post( $id ) ), array( $id ) ) ), $this->events() );
		$this->assertSame( $this->moment( '2099-07-02 00:00:00', wp_timezone_string() ), $this->events()[0][0] );
	}

	public function test_clearing_the_date_removes_the_event(): void {
		$id = $this->job( '2099-06-01' );
		delete_post_meta( $id, Fields::END_DATE );
		wp_update_post( array( 'ID' => $id ) );
		$this->assertSame( array(), $this->events() );
	}

	public function test_trash_draft_and_delete_remove_the_event(): void {
		$trashed = $this->job( '2099-06-01' );
		wp_trash_post( $trashed );
		$this->assertSame( array(), $this->events() );

		$drafted = $this->job( '2099-06-01' );
		wp_update_post(
			array(
				'ID'          => $drafted,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( array(), $this->events() );

		$deleted = $this->job( '2099-06-01' );
		wp_delete_post( $deleted, true );
		$this->assertSame( array(), $this->events() );
	}

	public function test_past_end_date_schedules_nothing(): void {
		$this->job( '2000-01-01' );
		$this->assertSame( array(), $this->events() );
	}

	public function test_handler_changes_no_data(): void {
		$id     = $this->job( '2000-01-01' );
		$before = array( get_post( $id )->to_array(), get_post_meta( $id ) );

		do_action( 'perfcareers_expire', $id );

		$this->assertSame( $before, array( get_post( $id )->to_array(), get_post_meta( $id ) ) );
	}

	public function test_handler_clears_the_post_cache(): void {
		$id    = $this->job( '2000-01-01' );
		$clean = 0;
		add_action(
			'clean_post_cache',
			static function ( $post_id ) use ( $id, &$clean ) {
				if ( $id === (int) $post_id ) {
					++$clean;
				}
			}
		);
		do_action( 'perfcareers_expire', $id );
		$this->assertSame( 1, $clean );
	}

	public function test_deactivate_then_activate_leaves_one_event_per_future_job(): void {
		$first  = $this->job( '2099-06-01' );
		$second = $this->job( '2099-08-01' );
		$this->job( '2000-01-01' );
		$this->job( '2099-06-01', array( 'post_status' => 'draft' ) );

		Lifecycle::deactivate();
		$this->assertSame( array(), $this->events() );

		Lifecycle::activate();
		$ids = array_map( static fn( $event ) => $event[1][0], $this->events() );
		sort( $ids );
		$this->assertSame( array( $first, $second ), $ids );
	}
}
