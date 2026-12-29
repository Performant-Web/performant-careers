<?php
/**
 * Sends one ping to Google's Indexing API (SPEC §8 F10, §9).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Indexing;

/**
 * Gets a one-time access token with the owner's key and sends one ping. Pure: no options, no hooks, nothing stored.
 * Only two fixed hosts are ever called; a token_uri in the key is ignored (SPEC §6, 2).
 */
final class Client {

	const TOKEN_URL = 'https://oauth2.googleapis.com/token';
	const PING_URL  = 'https://indexing.googleapis.com/v3/urlNotifications:publish';
	const SCOPE     = 'https://www.googleapis.com/auth/indexing';

	/**
	 * Send one ping. Never throws, never logs; every failure is a result.
	 *
	 * @param array<string,string> $key  client_email and private_key.
	 * @param string               $url  The job URL.
	 * @param string               $type URL_UPDATED or URL_DELETED.
	 * @param int                  $now  Current Unix time.
	 * @return array<string,int|string> time, type, status (sent, http or unreachable), code, message.
	 */
	public static function ping( array $key, string $url, string $type, int $now ): array {
		if ( ! in_array( $type, array( 'URL_UPDATED', 'URL_DELETED' ), true ) ) {
			return self::result( $now, $type, 'http', 0, 'Unknown notification type.' );
		}
		$assertion = self::assertion( $key, $now );
		if ( null === $assertion ) {
			return self::result( $now, $type, 'http', 0, 'The key could not sign a request.' );
		}

		$response = wp_safe_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 10,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $assertion,
				),
			)
		);
		$failure  = self::failure( $response, 'error_description', $now, $type );
		if ( null !== $failure ) {
			return $failure;
		}
		$token = json_decode( wp_remote_retrieve_body( $response ), true );
		$token = is_array( $token ) && is_string( $token['access_token'] ?? null ) ? $token['access_token'] : '';
		if ( '' === $token ) {
			return self::result( $now, $type, 'http', (int) wp_remote_retrieve_response_code( $response ), 'No access token in the answer.' );
		}

		$response = wp_safe_remote_post(
			self::PING_URL,
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => (string) wp_json_encode(
					array(
						'url'  => $url,
						'type' => $type,
					)
				),
			)
		);
		$failure  = self::failure( $response, 'message', $now, $type );
		if ( null !== $failure ) {
			return $failure;
		}
		return self::result( $now, $type, 'sent', 200, '' );
	}

	/**
	 * A signed RS256 JWT, or null when the private key is unusable.
	 *
	 * @param array<string,string> $key Key data.
	 * @param int                  $now Current Unix time.
	 */
	private static function assertion( array $key, int $now ): ?string {
		$email = $key['client_email'] ?? '';
		$pem   = $key['private_key'] ?? '';
		if ( '' === $email || '' === $pem ) {
			return null;
		}
		$header  = array(
			'alg' => 'RS256',
			'typ' => 'JWT',
		);
		$claims  = array(
			'iss'   => $email,
			'scope' => self::SCOPE,
			'aud'   => self::TOKEN_URL,
			'iat'   => $now,
			'exp'   => $now + 3600,
		);
		$signing = self::b64( (string) wp_json_encode( $header ) ) . '.' . self::b64( (string) wp_json_encode( $claims ) );
		$sig     = '';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A bad key must become a result, not a warning.
		if ( ! @openssl_sign( $signing, $sig, $pem, OPENSSL_ALGO_SHA256 ) ) {
			return null;
		}
		return $signing . '.' . self::b64( $sig );
	}

	/**
	 * A result for a WP_Error or a non-200 answer, else null.
	 *
	 * @param array<string,mixed>|\WP_Error $response    The response.
	 * @param string                        $message_key Where Google puts its text.
	 * @param int                           $now         Current Unix time.
	 * @param string                        $type        Notification type.
	 * @return array<string,int|string>|null
	 */
	private static function failure( $response, string $message_key, int $now, string $type ): ?array {
		if ( is_wp_error( $response ) ) {
			return self::result( $now, $type, 'unreachable', 0, '' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $code ) {
			return null;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$text = '';
		if ( is_array( $body ) ) {
			$text = $body[ $message_key ] ?? ( $body['error']['message'] ?? ( $body['error_description'] ?? '' ) );
		}
		return self::result( $now, $type, 'http', $code, is_string( $text ) ? $text : '' );
	}

	/**
	 * Build a result; the message is stripped of tags and cut to 200 characters.
	 *
	 * @param int    $now     Current Unix time.
	 * @param string $type    Notification type.
	 * @param string $status  sent, http or unreachable.
	 * @param int    $code    HTTP status, or 0.
	 * @param string $message Google's text.
	 * @return array<string,int|string>
	 */
	private static function result( int $now, string $type, string $status, int $code, string $message ): array {
		return array(
			'time'    => $now,
			'type'    => $type,
			'status'  => $status,
			'code'    => $code,
			'message' => mb_substr( trim( wp_strip_all_tags( $message ) ), 0, 200 ),
		);
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $data Raw bytes.
	 */
	private static function b64( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- JWT encoding.
	}
}
