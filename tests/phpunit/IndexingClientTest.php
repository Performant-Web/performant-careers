<?php
/**
 * The Google Indexing client (SPEC §8 F10, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Indexing\Client;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers the token request, the ping and every failure.
 */
class IndexingClientTest extends WP_UnitTestCase {

	/**
	 * Every request made.
	 *
	 * @var array<int,array{url:string,args:array<string,mixed>}>
	 */
	private $requests = array();

	/**
	 * Queued answers.
	 *
	 * @var array<int,mixed>
	 */
	private $answers = array();

	/**
	 * The test key.
	 *
	 * @var array{client_email:string,private_key:string}
	 */
	private $key;

	/**
	 * Its public half.
	 *
	 * @var string
	 */
	private $public;

	public function set_up() {
		parent::set_up();
		$res = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $res, $pem );
		$this->public   = openssl_pkey_get_details( $res )['key'];
		$this->key      = array(
			'client_email' => 'svc@example.iam.gserviceaccount.com',
			'private_key'  => $pem,
		);
		$this->requests = array();
		$this->answers  = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = array(
					'url'  => $url,
					'args' => $args,
				);
				return array_shift( $this->answers ) ?? new WP_Error( 'none', 'no answer queued' );
			},
			10,
			3
		);
	}

	private function answer( int $code, array $body ): array {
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
	}

	public function test_sends_token_then_ping(): void {
		$this->answers = array( $this->answer( 200, array( 'access_token' => 'tok123' ) ), $this->answer( 200, array() ) );
		$result        = Client::ping( $this->key, 'https://example.com/job/1', 'URL_UPDATED', 1000 );

		$this->assertSame( 'sent', $result['status'] );
		$this->assertCount( 2, $this->requests );
		$this->assertSame( 'https://oauth2.googleapis.com/token', $this->requests[0]['url'] );
		$this->assertSame( 'https://indexing.googleapis.com/v3/urlNotifications:publish', $this->requests[1]['url'] );
		$this->assertSame( 10, $this->requests[0]['args']['timeout'] );
		$this->assertSame( 10, $this->requests[1]['args']['timeout'] );
		$this->assertSame( 'Bearer tok123', $this->requests[1]['args']['headers']['Authorization'] );
		$this->assertSame(
			array(
				'url'  => 'https://example.com/job/1',
				'type' => 'URL_UPDATED',
			),
			json_decode( $this->requests[1]['args']['body'], true )
		);
	}

	public function test_assertion_is_signed_with_the_claims(): void {
		$this->answers = array( $this->answer( 400, array() ) );
		Client::ping( $this->key, 'https://example.com/j', 'URL_DELETED', 5000 );

		$body = $this->requests[0]['args']['body'];
		$this->assertSame( 'urn:ietf:params:oauth:grant-type:jwt-bearer', $body['grant_type'] );
		list( $h, $c, $s ) = explode( '.', $body['assertion'] );
		$dec               = function ( $v ) {
			return base64_decode( strtr( $v, '-_', '+/' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		};
		$this->assertSame(
			array(
				'alg' => 'RS256',
				'typ' => 'JWT',
			),
			json_decode( $dec( $h ), true )
		);
		$this->assertSame(
			array(
				'iss'   => 'svc@example.iam.gserviceaccount.com',
				'scope' => 'https://www.googleapis.com/auth/indexing',
				'aud'   => 'https://oauth2.googleapis.com/token',
				'iat'   => 5000,
				'exp'   => 8600,
			),
			json_decode( $dec( $c ), true )
		);
		$this->assertSame( 1, openssl_verify( $h . '.' . $c, $dec( $s ), $this->public, OPENSSL_ALGO_SHA256 ) );
	}

	/**
	 * A 403 and a 429 each give an http result.
	 *
	 * @dataProvider ping_failures
	 * @param int $code The status.
	 */
	public function test_ping_http_errors( int $code ): void {
		$this->answers = array(
			$this->answer( 200, array( 'access_token' => 'tok123' ) ),
			$this->answer( $code, array( 'error' => array( 'message' => '<b>Nope</b> ' . $code ) ) ),
		);
		$result        = Client::ping( $this->key, 'https://example.com/j', 'URL_UPDATED', 1 );
		$this->assertSame( 'http', $result['status'] );
		$this->assertSame( $code, $result['code'] );
		$this->assertSame( 'Nope ' . $code, $result['message'] );
		$this->assertCount( 2, $this->requests );
	}

	public function ping_failures(): array {
		return array(
			'forbidden'    => array( 403 ),
			'rate limited' => array( 429 ),
		);
	}

	public function test_token_error_makes_no_ping(): void {
		$this->answers = array( $this->answer( 400, array( 'error_description' => 'Invalid grant' ) ) );
		$result        = Client::ping( $this->key, 'https://example.com/j', 'URL_UPDATED', 1 );
		$this->assertSame( 'http', $result['status'] );
		$this->assertSame( 400, $result['code'] );
		$this->assertSame( 'Invalid grant', $result['message'] );
		$this->assertCount( 1, $this->requests );
	}

	public function test_wp_error_is_unreachable(): void {
		$this->answers = array( new WP_Error( 'http_request_failed', 'timeout' ) );
		$result        = Client::ping( $this->key, 'https://example.com/j', 'URL_UPDATED', 1 );
		$this->assertSame( 'unreachable', $result['status'] );
		$this->assertCount( 1, $this->requests );

		$this->requests = array();
		$this->answers  = array( $this->answer( 200, array( 'access_token' => 't' ) ), new WP_Error( 'x', 'down' ) );
		$result         = Client::ping( $this->key, 'https://example.com/j', 'URL_UPDATED', 1 );
		$this->assertSame( 'unreachable', $result['status'] );
		$this->assertCount( 2, $this->requests );
	}

	public function test_token_uri_in_key_is_ignored(): void {
		$this->answers = array( $this->answer( 400, array() ) );
		Client::ping( $this->key + array( 'token_uri' => 'https://evil.example/token' ), 'https://example.com/j', 'URL_UPDATED', 1 );
		$this->assertSame( 'https://oauth2.googleapis.com/token', $this->requests[0]['url'] );
	}

	public function test_unknown_type_makes_no_request(): void {
		$result = Client::ping( $this->key, 'https://example.com/j', 'URL_FOO', 1 );
		$this->assertSame( 'http', $result['status'] );
		$this->assertCount( 0, $this->requests );
	}

	public function test_messages_never_hold_secrets(): void {
		$this->answers = array(
			$this->answer( 200, array( 'access_token' => 'secret-token-xyz' ) ),
			$this->answer( 403, array( 'error' => array( 'message' => 'Denied' ) ) ),
		);
		$result        = Client::ping( $this->key, 'https://example.com/j', 'URL_UPDATED', 1 );
		$this->assertStringNotContainsString( 'secret-token-xyz', wp_json_encode( $result ) );
		$this->assertStringNotContainsString( 'PRIVATE KEY', wp_json_encode( $result ) );
	}
}
