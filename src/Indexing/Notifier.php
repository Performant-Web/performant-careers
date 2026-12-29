<?php
/**
 * Schedules one ping per changed job and runs it (SPEC §8 F10, §9).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Indexing;

use Performant\Careers\Lifecycle;
use Performant\Careers\PostType;
use WP_Post;

/**
 * Watches job changes and tells Google through Client, only from cron. A save makes no request.
 */
final class Notifier {

	const STATUS = 'perfcareers_indexing_status';

	/**
	 * Hook the watchers and the event.
	 */
	public function hook(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'wp_after_insert_post', array( $this, 'saved' ), 10, 4 );
		add_action( Lifecycle::EXPIRE_HOOK, array( $this, 'closed' ), 20 );
		add_action( 'before_delete_post', array( $this, 'deleting' ) );
		add_action( Settings::PING_HOOK, array( $this, 'run' ), 10, 2 );
	}

	/**
	 * The result meta: never in REST.
	 */
	public function register_meta(): void {
		register_post_meta(
			PostType::TYPE,
			self::STATUS,
			array(
				'type'         => 'object',
				'single'       => true,
				'show_in_rest' => false,
			)
		);
	}

	/**
	 * A job was saved: schedule when it is published now, or was before.
	 *
	 * @param int          $post_id     Job id.
	 * @param WP_Post      $post        After the save.
	 * @param bool         $update      Whether it is an update.
	 * @param WP_Post|null $post_before Before the save.
	 */
	public function saved( int $post_id, WP_Post $post, $update, $post_before = null ): void {
		unset( $update );
		if ( PostType::TYPE !== $post->post_type || ! Settings::is_ready() ) {
			return;
		}
		$was = $post_before instanceof WP_Post && 'publish' === $post_before->post_status;
		if ( 'publish' === $post->post_status || $was ) {
			$this->schedule( (int) $post_id );
		}
	}

	/**
	 * The F5 close: tell Google the job is closed.
	 *
	 * @param int $post_id Job id.
	 */
	public function closed( $post_id ): void {
		$post = get_post( (int) $post_id );
		if ( $post instanceof WP_Post && PostType::TYPE === $post->post_type && Settings::is_ready() ) {
			$this->schedule( $post->ID );
		}
	}

	/**
	 * A job is deleted straight from publish: keep its address for the event.
	 *
	 * @param int $post_id Job id.
	 */
	public function deleting( $post_id ): void {
		if ( ! Settings::is_ready() ) {
			return;
		}
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post || PostType::TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}
		wp_clear_scheduled_hook( Settings::PING_HOOK, array( $post->ID ) );
		wp_schedule_single_event( time(), Settings::PING_HOOK, array( $post->ID, $this->url( $post ) ) );
	}

	/**
	 * The event. Does nothing unless the setting is still on.
	 *
	 * @param int    $post_id Job id.
	 * @param string $url     Set only for a job deleted from publish.
	 */
	public function run( $post_id, string $url = '' ): void {
		$key = Settings::is_ready() ? Settings::key() : null;
		if ( null === $key ) {
			return;
		}
		$post = get_post( (int) $post_id );
		if ( $post instanceof WP_Post && PostType::TYPE === $post->post_type ) {
			$type = 'publish' === $post->post_status ? 'URL_UPDATED' : 'URL_DELETED';
			$url  = $this->url( $post );
		} else {
			$type = 'URL_DELETED';
			$post = null;
		}
		if ( '' === $url ) {
			return;
		}
		$result = Client::ping( $key, $url, $type, time() );
		if ( null !== $post ) {
			update_post_meta( $post->ID, self::STATUS, $result );
		}
	}

	/**
	 * The last ping result as one plain sentence for the Job details panel; '' when the job was never pinged.
	 * Plain words, and the cause with its fix (design-guidance 14, 15).
	 *
	 * @param WP_Post $post The job.
	 */
	public function status_message( WP_Post $post ): string {
		$status = get_post_meta( $post->ID, self::STATUS, true );
		if ( ! is_array( $status ) || ! isset( $status['status'] ) ) {
			return '';
		}
		$when = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $status['time'] ?? 0 ) );
		$text = trim( (string) ( $status['message'] ?? '' ) );
		$code = (int) ( $status['code'] ?? 0 );
		switch ( $status['status'] ) {
			case 'sent':
				$change = 'URL_DELETED' === ( $status['type'] ?? '' ) ? __( 'removed', 'performant-careers' ) : __( 'published or changed', 'performant-careers' );
				/* translators: 1: date and time, 2: "published or changed" or "removed". */
				return sprintf( __( 'Google was told on %1$s that this job was %2$s.', 'performant-careers' ), $when, $change );
			case 'http':
				$detail = '' === $text ? sprintf( 'HTTP %d', $code ) : sprintf( 'HTTP %1$d: %2$s', $code, $text );
				/* translators: 1: date and time, 2: HTTP status code and Google's message. */
				return sprintf( __( 'Google did not accept the update on %1$s (%2$s). Check that the service account is an owner of this site in Search Console. Saving the job tries again.', 'performant-careers' ), $when, $detail );
			case 'unreachable':
				/* translators: %s: date and time. */
				return sprintf( __( 'Could not reach Google on %s. Saving the job tries again.', 'performant-careers' ), $when );
		}
		return '';
	}

	/**
	 * Add one event for the job, unless one is pending.
	 *
	 * @param int $post_id Job id.
	 */
	private function schedule( int $post_id ): void {
		if ( ! wp_next_scheduled( Settings::PING_HOOK, array( $post_id ) ) ) {
			wp_schedule_single_event( time(), Settings::PING_HOOK, array( $post_id ) );
		}
	}

	/**
	 * The public address Google knows the job by, even when it is a draft or in the trash.
	 *
	 * @param WP_Post $post The job.
	 */
	private function url( WP_Post $post ): string {
		$copy              = clone $post;
		$copy->post_status = 'publish';
		if ( 'trash' === $post->post_status ) {
			$slug = get_post_meta( $post->ID, '_wp_desired_post_slug', true );
			if ( is_string( $slug ) && '' !== $slug ) {
				$copy->post_name = $slug;
			}
		}
		$link = get_permalink( $copy );
		return (string) $link;
	}
}
