<?php
/**
 * The Indexing Notifier (SPEC §8 F10, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Indexing\Notifier;
use Performant\Careers\Indexing\Settings;
use Performant\Careers\Lifecycle;
use Performant\Careers\PostType;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers what schedules, the one-event rule and what the event sends.
 */
class IndexingNotifierTest extends WP_UnitTestCase {

	/**
	 * Every request made.
	 *
	 * @var string[]
	 */
	private $urls = array();

	/**
	 * Every ping body.
	 *
	 * @var array<int,array<string,string>>
	 */
	private $pings = array();

	/**
	 * HTTP code the ping answers with.
	 *
	 * @var int
	 */
	private $ping_code = 200;

	public function set_up() {
		parent::set_up();
		$this->urls      = array();
		$this->pings     = array();
		$this->ping_code = 200;
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->urls[] = $url;
				$response     = static function ( int $code, array $body ): array {
					return array(
						'headers'  => array(),
						'body'     => wp_json_encode( $body ),
						'response' => array(
							'code'    => $code,
							'message' => '',
						),
						'cookies'  => array(),
						'filename' => null,
					);
				};
				if ( false !== strpos( $url, 'oauth2' ) ) {
					return $response( 200, array( 'access_token' => 't' ) );
				}
				if ( false !== strpos( $url, 'indexing' ) ) {
					$this->pings[] = json_decode( $args['body'], true );
					return $response( $this->ping_code, array() );
				}
				return new WP_Error( 'none', 'unexpected' );
			},
			10,
			3
		);
		$this->turn_on();
	}

	private function turn_on(): void {
		$res = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $res, $pem );
		update_option(
			Settings::KEY,
			wp_json_encode(
				array(
					'type'         => 'service_account',
					'client_email' => 'svc@example.iam.gserviceaccount.com',
					'private_key'  => $pem,
				)
			),
			false
		);
		update_option( Settings::ENABLED, true );
	}

	private function turn_off(): void {
		update_option( Settings::ENABLED, false );
	}

	private function job( string $status = 'publish', array $extra = array() ): int {
		$id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => PostType::TYPE,
					'post_status' => $status,
					'post_title'  => 'Welder',
				),
				$extra
			)
		);
		wp_clear_scheduled_hook( Settings::PING_HOOK, array( $id ) );
		return $id;
	}

	private function pending(): int {
		$n = 0;
		foreach ( (array) _get_cron_array() as $events ) {
			$n += isset( $events[ Settings::PING_HOOK ] ) ? count( $events[ Settings::PING_HOOK ] ) : 0;
		}
		return $n;
	}

	private function run_event( int $id ): void {
		wp_clear_scheduled_hook( Settings::PING_HOOK, array( $id ) );
		do_action( 'perfcareers_indexing_ping', $id );
	}

	public function test_off_schedules_nothing_and_requests_nothing(): void {
		$this->turn_off();
		$id = self::factory()->post->create( array( 'post_type' => PostType::TYPE ) );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Edited',
			)
		);
		wp_trash_post( $id );
		$this->assertSame( 0, $this->pending() );
		$this->assertSame( array(), $this->urls );
	}

	public function test_off_adds_no_queries_to_a_save(): void {
		$this->turn_off();
		$id = $this->job();
		global $wpdb;
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Warm',
			)
		);
		$with = $wpdb->num_queries;
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'A',
			)
		);
		$with = $wpdb->num_queries - $with;

		$this->remove_notifier();
		$without = $wpdb->num_queries;
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'B',
			)
		);
		$this->assertSame( $wpdb->num_queries - $without, $with );
	}

	private function remove_notifier(): void {
		global $wp_filter;
		foreach ( array( 'wp_after_insert_post', 'before_delete_post', Lifecycle::EXPIRE_HOOK ) as $tag ) {
			foreach ( $wp_filter[ $tag ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $cb ) {
					if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof Notifier ) {
						remove_action( $tag, $cb['function'], $priority );
					}
				}
			}
		}
	}

	public function test_publish_schedules_one_event_and_the_event_sends_the_permalink(): void {
		$id = self::factory()->post->create( array( 'post_type' => PostType::TYPE ) );
		$this->assertSame( 1, $this->pending() );
		$this->assertNotFalse( wp_next_scheduled( Settings::PING_HOOK, array( $id ) ) );
		$this->assertSame( array(), $this->urls );

		$this->run_event( $id );
		$this->assertSame(
			array(
				'url'  => get_permalink( $id ),
				'type' => 'URL_UPDATED',
			),
			$this->pings[0]
		);
		$this->assertSame( 'sent', get_post_meta( $id, Notifier::STATUS, true )['status'] );
	}

	public function test_three_saves_leave_one_event(): void {
		$id = self::factory()->post->create( array( 'post_type' => PostType::TYPE ) );
		for ( $i = 0; $i < 3; $i++ ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => 'T' . $i,
				)
			);
		}
		$this->assertSame( 1, $this->pending() );
		$this->run_event( $id );
		$this->assertCount( 1, $this->pings );
	}

	public function test_close_and_password_send_updated(): void {
		$id = $this->job();
		do_action( 'perfcareers_expire', $id );
		$this->assertSame( 1, $this->pending() );
		$this->run_event( $id );
		$this->assertSame( 'URL_UPDATED', $this->pings[0]['type'] );

		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'secret',
			)
		);
		$this->assertSame( 1, $this->pending() );
		$this->run_event( $id );
		$this->assertSame( 'URL_UPDATED', $this->pings[1]['type'] );
	}

	public function test_draft_and_trash_send_deleted_with_the_published_address(): void {
		$id  = $this->job();
		$url = get_permalink( $id );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		$this->run_event( $id );
		$this->assertSame(
			array(
				'url'  => $url,
				'type' => 'URL_DELETED',
			),
			$this->pings[0]
		);

		$id2  = $this->job();
		$url2 = get_permalink( $id2 );
		wp_trash_post( $id2 );
		$this->assertSame( 1, $this->pending() );
		$this->run_event( $id2 );
		$this->assertSame(
			array(
				'url'  => $url2,
				'type' => 'URL_DELETED',
			),
			$this->pings[1]
		);
	}

	public function test_direct_delete_sends_deleted_with_the_old_address(): void {
		$id  = $this->job();
		$url = get_permalink( $id );
		wp_delete_post( $id, true );
		$this->assertFalse( wp_next_scheduled( Settings::PING_HOOK, array( $id ) ) );
		$this->assertNotFalse( wp_next_scheduled( Settings::PING_HOOK, array( $id, $url ) ) );
		do_action( 'perfcareers_indexing_ping', $id, $url );
		$this->assertSame(
			array(
				'url'  => $url,
				'type' => 'URL_DELETED',
			),
			$this->pings[0]
		);
	}

	public function test_other_saves_schedule_nothing(): void {
		$draft = $this->job( 'draft' );
		wp_update_post(
			array(
				'ID'         => $draft,
				'post_title' => 'x',
			)
		);
		self::factory()->post->create( array( 'post_type' => 'post' ) );
		$id = $this->job();
		wp_clear_scheduled_hook( Settings::PING_HOOK, array( $id ) );
		wp_create_post_autosave(
			array(
				'post_ID'      => $id,
				'post_title'   => 'auto',
				'post_content' => 'auto',
				'post_type'    => PostType::TYPE,
			)
		);
		wp_save_post_revision( $id );
		$this->assertSame( 0, $this->pending() );
	}

	public function test_turned_off_since_scheduling_sends_nothing(): void {
		$id = self::factory()->post->create( array( 'post_type' => PostType::TYPE ) );
		$this->turn_off();
		$this->run_event( $id );
		$this->assertSame( array(), $this->urls );
	}

	public function test_failure_is_recorded_and_next_save_schedules_again(): void {
		$id              = self::factory()->post->create( array( 'post_type' => PostType::TYPE ) );
		$this->ping_code = 403;
		$this->run_event( $id );
		$status = get_post_meta( $id, Notifier::STATUS, true );
		$this->assertSame( 'http', $status['status'] );
		$this->assertSame( 403, $status['code'] );
		$this->assertSame( 0, $this->pending() );

		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Again',
			)
		);
		$this->assertSame( 1, $this->pending() );
	}
}
