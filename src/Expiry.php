<?php
/**
 * Open or closed by end date, and the one scheduled event per job (SPEC §8 F5, §9 Expiry).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers;

use DateTimeImmutable;
use WP_Post;

/**
 * Decides whether a job is open. Templates, ListBlock and JobData\Printer ask here; nothing else reads the date.
 *
 * The event only clears the page cache at the close: the date alone decides, so no data changes when it runs.
 */
final class Expiry {

	/**
	 * Hook into WordPress. Saving runs after PostType::save (priority 10) so the new end date is stored.
	 */
	public function hook(): void {
		add_action( 'save_post_' . PostType::TYPE, array( self::class, 'schedule' ), 20 );
		add_action( 'added_post_meta', array( $this, 'meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'meta_changed' ), 10, 3 );
		add_action( 'deleted_post', array( self::class, 'unschedule' ) );
		add_action( Lifecycle::EXPIRE_HOOK, array( self::class, 'expire' ) );
	}

	/**
	 * Whether a job is open at a moment. Callers pass time(); tests pass a frozen value.
	 *
	 * @param WP_Post $post The job.
	 * @param int     $now  Unix time.
	 */
	public static function is_open( WP_Post $post, int $now ): bool {
		if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}
		$closes = self::closes_at( $post );
		return null === $closes || $now < $closes;
	}

	/**
	 * When a job closes: 00:00 the day after its end date, in the site time zone, so the end date is the last open day.
	 *
	 * @param WP_Post $post The job.
	 * @return int|null Unix time, or null when there is no (valid) end date.
	 */
	public static function closes_at( WP_Post $post ): ?int {
		$date = Fields::end_date( get_post_meta( $post->ID, Fields::END_DATE, true ) );
		if ( is_wp_error( $date ) || '' === $date ) {
			return null;
		}
		$close = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		return false === $close ? null : $close->modify( '+1 day' )->getTimestamp();
	}

	/**
	 * Replace a job's event: none, or one single event at its close when it is published and closes in the future.
	 *
	 * @param int $post_id Job id.
	 */
	public static function schedule( int $post_id ): void {
		self::unschedule( $post_id );
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || PostType::TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}
		$closes = self::closes_at( $post );
		if ( null !== $closes && $closes > time() ) {
			wp_schedule_single_event( $closes, Lifecycle::EXPIRE_HOOK, array( $post->ID ) );
		}
	}

	/**
	 * Remove a job's event.
	 *
	 * @param int $post_id Job id.
	 */
	public static function unschedule( int $post_id ): void {
		wp_clear_scheduled_hook( Lifecycle::EXPIRE_HOOK, array( $post_id ) );
	}

	/**
	 * Schedule every published job on the current site again (activation, after deactivation removed the events).
	 */
	public static function schedule_all(): void {
		$ids = get_posts(
			array(
				'post_type'     => PostType::TYPE,
				'post_status'   => 'publish',
				'fields'        => 'ids',
				'numberposts'   => -1,
				'no_found_rows' => true,
				'meta_key'      => Fields::END_DATE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once, on activation.
			)
		);
		foreach ( $ids as $id ) {
			self::schedule( (int) $id );
		}
	}

	/**
	 * The end date changed outside the panel (REST, WP-CLI, code): move the event.
	 *
	 * @param int|int[] $meta_id   Meta id(s).
	 * @param int       $object_id Post id.
	 * @param string    $meta_key  Meta key.
	 */
	public function meta_changed( $meta_id, $object_id, $meta_key ): void {
		if ( Fields::END_DATE === $meta_key && PostType::TYPE === get_post_type( (int) $object_id ) ) {
			self::schedule( (int) $object_id );
		}
	}

	/**
	 * The event: clear the job's cache so page-cache plugins drop the open page. Changes no data.
	 *
	 * @param int $post_id Job id.
	 */
	public static function expire( $post_id ): void {
		clean_post_cache( (int) $post_id );
	}
}
