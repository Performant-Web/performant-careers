<?php
/**
 * The "Tell Google" setting and the owner's Google key (SPEC §8 F10, §9).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Indexing;

/**
 * Saves and checks the setting and the key. It never prints the key; other code reads it only through key().
 */
final class Settings {

	const ENABLED   = 'perfcareers_indexing_enabled';
	const KEY       = 'perfcareers_indexing_key';
	const PING_HOOK = 'perfcareers_indexing_ping';
	const PAGE      = 'perfcareers-settings';
	const GROUP     = 'perfcareers_settings';
	const REMOVE    = 'perfcareers_indexing_key_remove';

	/**
	 * Tests only: forces the OpenSSL answer so the no-OpenSSL screen can be checked. Null means detect.
	 *
	 * @internal
	 * @var bool|null
	 */
	public static ?bool $openssl_override = null;

	/**
	 * Hook the setting, its fields and the clean-up of pending pings.
	 */
	public function hook(): void {
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'update_option_' . self::ENABLED, array( $this, 'enabled_changed' ), 10, 2 );
		add_action( 'update_option_' . self::KEY, array( $this, 'key_changed' ), 10, 2 );
		add_action( 'delete_option_' . self::KEY, array( $this, 'clear_pending' ) );
	}

	/**
	 * Whether the owner ticked it. Reads the autoloaded options, so it costs no query.
	 */
	public static function is_enabled(): bool {
		$all = wp_load_alloptions();
		return ! empty( $all[ self::ENABLED ] );
	}

	/**
	 * Enabled, a key saved, and OpenSSL present.
	 */
	public static function is_ready(): bool {
		return self::is_enabled() && self::has_openssl() && null !== self::key();
	}

	/**
	 * The saved key (type, client_email, private_key), or null.
	 *
	 * @return array<string,string>|null
	 */
	public static function key(): ?array {
		$raw = get_option( self::KEY, '' );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || empty( $data['client_email'] ) || empty( $data['private_key'] ) ) {
			return null;
		}
		return array(
			'type'         => 'service_account',
			'client_email' => (string) $data['client_email'],
			'private_key'  => (string) $data['private_key'],
		);
	}

	/**
	 * Whether PHP can sign.
	 */
	private static function has_openssl(): bool {
		if ( null !== self::$openssl_override ) {
			return self::$openssl_override;
		}
		return function_exists( 'openssl_sign' );
	}

	/**
	 * Register both options, the section and the two fields.
	 */
	public function register(): void {
		register_setting(
			self::GROUP,
			self::ENABLED,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'autoload'          => true,
				'show_in_rest'      => false,
			)
		);
		register_setting(
			self::GROUP,
			self::KEY,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_key_value' ),
				'autoload'          => false,
				'show_in_rest'      => false,
			)
		);
		add_settings_section( 'perfcareers_indexing', __( 'Tell Google', 'performant-careers' ), '__return_false', self::PAGE );
		add_settings_field( self::ENABLED, __( 'Tell Google', 'performant-careers' ), array( $this, 'render_enabled' ), self::PAGE, 'perfcareers_indexing', array( 'label_for' => self::ENABLED ) );
		add_settings_field( self::KEY, __( 'Google service-account key (JSON)', 'performant-careers' ), array( $this, 'render_key' ), self::PAGE, 'perfcareers_indexing', array( 'label_for' => self::KEY ) );
	}

	/**
	 * Check a pasted key. Keeps the old value when the field is empty or the key is refused.
	 *
	 * @param mixed $value The pasted text.
	 * @return string The JSON to store.
	 */
	public function sanitize_key_value( $value ): string {
		$old = get_option( self::KEY, '' );
		$old = is_string( $old ) ? $old : '';

		if ( ! empty( $_POST[ self::REMOVE ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php verified the nonce.
			return '';
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return $old;
		}
		$clean = $this->check( $value );
		if ( $clean['json'] ) {
			add_option( self::KEY, '', '', false ); // Does nothing if it exists; else created first so autoload is off.
			return $clean['json'];
		}
		add_settings_error( self::KEY, 'perfcareers_key_invalid', $clean['error'], 'error' );
		return $old;
	}

	/**
	 * Validate the key file. Returns the JSON to store, or an error message (never echoing the input).
	 *
	 * @param string $text The pasted text.
	 * @return array{json:string,error:string}
	 */
	private function check( string $text ): array {
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) ) {
			return $this->refuse( __( 'That is not a Google service-account key file (JSON).', 'performant-careers' ) );
		}
		if ( ( $data['type'] ?? '' ) !== 'service_account' ) {
			return $this->refuse( __( 'The key file is not a service-account key.', 'performant-careers' ) );
		}
		$email = $data['client_email'] ?? '';
		$pem   = $data['private_key'] ?? '';
		if ( ! is_string( $email ) || '' === $email || ! is_string( $pem ) || '' === $pem ) {
			return $this->refuse( __( 'The key file has no client email or private key.', 'performant-careers' ) );
		}
		if ( ! self::has_openssl() || false === openssl_pkey_get_private( $pem ) ) {
			return $this->refuse( __( 'The private key in the file could not be read.', 'performant-careers' ) );
		}
		return array(
			'json'  => (string) wp_json_encode(
				array(
					'type'         => 'service_account',
					'client_email' => $email,
					'private_key'  => $pem,
				)
			),
			'error' => '',
		);
	}

	/**
	 * A refusal result.
	 *
	 * @param string $message What to tell the owner.
	 * @return array{json:string,error:string}
	 */
	private function refuse( string $message ): array {
		return array(
			'json'  => '',
			'error' => $message,
		);
	}

	/**
	 * Turning it off drops pending pings.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 */
	public function enabled_changed( $old_value, $value ): void {
		if ( ! $value ) {
			$this->clear_pending();
		}
	}

	/**
	 * Removing the key drops pending pings.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 */
	public function key_changed( $old_value, $value ): void {
		if ( '' === $value || ! is_string( $value ) ) {
			$this->clear_pending();
		}
	}

	/**
	 * Unschedule every pending ping.
	 */
	public function clear_pending(): void {
		wp_unschedule_hook( self::PING_HOOK );
	}

	/**
	 * The tick and its help text.
	 */
	public function render_enabled(): void {
		$off = self::has_openssl() ? '' : ' disabled';
		echo '<input type="hidden" name="' . esc_attr( self::ENABLED ) . '" value="0"' . esc_attr( $off ) . ' />';
		echo '<label><input type="checkbox" id="' . esc_attr( self::ENABLED ) . '" name="' . esc_attr( self::ENABLED ) . '" value="1" ' . checked( self::is_enabled(), true, false ) . esc_attr( $off ) . ' /> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked() returns a fixed attribute.
		echo esc_html__( 'Tell Google when a job is published, changed or closed', 'performant-careers' ) . '</label>';
		echo '<p class="description">' . esc_html__( "Your Google service account must be added as an owner of this site in Google Search Console. When a job is published, changed or closed, the plugin sends Google the job's web address and the kind of change, and nothing else. Off unless you tick it.", 'performant-careers' ) . '</p>';
		if ( ! self::has_openssl() ) {
			echo '<p class="description">' . esc_html__( 'This needs the PHP OpenSSL extension, which this server does not have.', 'performant-careers' ) . '</p>';
		}
	}

	/**
	 * The key box. Never pre-filled.
	 */
	public function render_key(): void {
		$off   = self::has_openssl() ? '' : ' disabled';
		$saved = null !== self::key();
		if ( $saved ) {
			echo '<p>' . esc_html__( 'A key is saved.', 'performant-careers' ) . '</p>';
			echo '<p><label><input type="checkbox" name="' . esc_attr( self::REMOVE ) . '" value="1"' . esc_attr( $off ) . ' /> ' . esc_html__( 'Remove key', 'performant-careers' ) . '</label></p>';
		} elseif ( self::is_enabled() ) {
			echo '<p>' . esc_html__( 'Add your Google key to start.', 'performant-careers' ) . '</p>';
		}
		echo '<textarea id="' . esc_attr( self::KEY ) . '" name="' . esc_attr( self::KEY ) . '" rows="6" class="large-text code" autocomplete="off"' . esc_attr( $off ) . '></textarea>';
	}
}
