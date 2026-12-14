<?php
declare(strict_types=1);

namespace Syncly\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings Repository
 *
 * Handles saving and retrieving settings from the database
 *
 * @package    Syncly
 * @subpackage Core\Settings
 */
class SettingsRepository {
	/**
	 * Settings option name (per-site)
	 *
	 * @var string
	 */
	private const OPTION_NAME = 'syncly_settings';

	private const OAUTH_OPTION = 'syncly_oauth_state';
	private const OAUTH_KEYS   = [ 'oauth_access_token', 'oauth_refresh_token', 'oauth_expires_at', 'oauth_connected_at', 'oauth_health_status', 'oauth_health_message', 'oauth_health_checked_at', 'oauth_revision', 'oauth_failure_count', 'oauth_failure_category', 'oauth_last_failure', 'oauth_next_attempt', 'oauth_error_code' ];

	/**
	 * Read or migrate the encrypted credential source without stale option caches.
	 *
	 * @return array Decrypted OAuth state.
	 */
	public function get_oauth_state(): array {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OAUTH_OPTION ) );
		if ( null === $raw ) {
			$legacy = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION_NAME ) );
			$legacy = null === $legacy ? [] : maybe_unserialize( $legacy );
			$state  = array_intersect_key( is_array( $legacy ) ? $legacy : [], array_flip( self::OAUTH_KEYS ) );
			$state  = array_merge(
				[
					'oauth_access_token'  => '',
					'oauth_refresh_token' => '',
					'oauth_expires_at'    => 0,
					'oauth_revision'      => 0,
				],
				$state
			);
			$state  = $this->encrypt_sensitive_settings( $this->decrypt_sensitive_settings( $state ) );
			add_option( self::OAUTH_OPTION, $state, '', false );
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OAUTH_OPTION ) );
		}
		return $this->decrypt_sensitive_settings( (array) maybe_unserialize( $raw ) );
	}

	/**
	 * Atomically replace the encrypted credential and health bundle.
	 *
	 * @param array $state Complete decrypted state.
	 * @param int   $expected_revision Revision originally loaded by this writer.
	 * @return bool Whether the compare-and-swap succeeded.
	 */
	public function save_oauth_state( array $state, int $expected_revision ): bool {
		global $wpdb;
		$raw     = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OAUTH_OPTION ) );
		$current = (array) maybe_unserialize( $raw );
		if ( null === $raw || (int) ( $current['oauth_revision'] ?? 0 ) !== $expected_revision ) {
			return false;
		}
		$state                   = array_intersect_key( $state, array_flip( self::OAUTH_KEYS ) );
		$state['oauth_revision'] = $expected_revision + 1;
		$stored                  = maybe_serialize( $this->encrypt_sensitive_settings( $state ) );
		$saved                   = 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s", $stored, self::OAUTH_OPTION, $raw ) );
		wp_cache_delete( self::OAUTH_OPTION, 'options' );
		return $saved;
	}

	/**
	 * Marks values written in the authenticated format.
	 */
	private const CIPHER_PREFIX = 'syncly2:';

	/**
	 * Sensitive keys that should be encrypted at rest.
	 *
	 * @var string[]
	 */
	private const SENSITIVE_KEYS = [
		'oauth_access_token',
		'oauth_refresh_token',
		'api_token',
	];

	/**
	 * Network-wide settings option name
	 *
	 * @var string
	 */
	private const NETWORK_OPTION_NAME = 'syncly_network_settings';

	/**
	 * Verification option name
	 *
	 * @var string
	 */
	private const VERIFICATION_OPTION_NAME = 'syncly_connection_verified';

	/**
	 * Singleton instance
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get instance
	 *
	 * @return self
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {}

	/**
	 * Get settings array (multisite aware)
	 *
	 * @param int|null $site_id Optional. Site ID for multisite.
	 * @return array
	 */
	public function get_settings_array( ?int $site_id = null ): array {
		if ( is_multisite() && null !== $site_id && $site_id !== get_current_blog_id() ) {
			switch_to_blog( $site_id );
			$settings = $this->decrypt_sensitive_settings( get_option( self::OPTION_NAME, [] ) );
			$settings = array_merge( $settings, $this->get_oauth_state() );
			restore_current_blog();
		} else {
			$settings = $this->decrypt_sensitive_settings( get_option( self::OPTION_NAME, [] ) );
			$settings = array_merge( $settings, $this->get_oauth_state() );
		}

		// Return with defaults
		return wp_parse_args(
			$settings,
			[
				'webhook_secret'                => '',
				'api_token'                     => '',
				'location_id'                   => '',
				'api_version'                   => '2021-07-28',
				'oauth_access_token'            => '',
				'oauth_refresh_token'           => '',
				'oauth_expires_at'              => 0,
				'oauth_connected_at'            => '',
				'oauth_health_status'           => 'unknown',
				'oauth_health_message'          => '',
				'oauth_health_checked_at'       => '',
				'enable_user_sync'              => false,
				'user_sync_actions'             => [],
				'delete_contact_on_user_delete' => false,
				'user_field_mapping'            => [],
				'enable_sync_logging'           => true, // Default to enabled for logging
				'enable_telemetry_reporting'    => false,
				'webhook_inbound_mode'          => 'both',
				'updated_at'                    => '',
				'site_id'                       => get_current_blog_id(),
			]
		);
	}

	/**
	 * Save site settings (multisite aware)
	 *
	 * @param array    $settings Settings array.
	 * @param int|null $site_id  Optional. Site ID for multisite.
	 * @return bool
	 */
	public function save_site_settings( array $settings, ?int $site_id = null ): bool {
		if ( is_multisite() && null !== $site_id && $site_id !== get_current_blog_id() ) {
			switch_to_blog( $site_id );
			try {
				return $this->save_site_settings( $settings );
			} finally {
				restore_current_blog();
			}
		}
		// Migrate before a general save can remove the legacy credential fields.
		$this->get_oauth_state();
		// General settings snapshots cannot write credentials or OAuth health.
		$settings          = array_diff_key( $settings, array_flip( self::OAUTH_KEYS ) );
		$settings_to_store = $this->encrypt_sensitive_settings( $settings );

		$old   = get_option( self::OPTION_NAME );
		$saved = update_option( self::OPTION_NAME, $settings_to_store, false );
		return $saved || $old === $settings_to_store;
	}

	/**
	 * Get network-wide settings
	 *
	 * @return array
	 */
	public function get_network_settings(): array {
		if ( ! is_multisite() ) {
			return [];
		}

		$settings = get_site_option( self::NETWORK_OPTION_NAME, [] );

		return wp_parse_args(
			$settings,
			[
				'enable_network_wide' => false,
				'default_api_version' => '2021-07-28',
			]
		);
	}

	/**
	 * Save network-wide settings
	 *
	 * @param array $settings Network settings array.
	 * @return bool
	 */
	public function save_network_settings( array $settings ): bool {
		if ( ! is_multisite() ) {
			return false;
		}

		return update_site_option( self::NETWORK_OPTION_NAME, $settings );
	}

	/**
	 * Get a single setting value
	 *
	 * @param string   $key     Setting key.
	 * @param mixed    $default Default value if key doesn't exist.
	 * @param int|null $site_id Optional. Site ID for multisite.
	 * @return mixed
	 */
	public function get_setting( string $key, $default = '', ?int $site_id = null ) {
		$settings = $this->get_settings_array( $site_id );
		return $settings[ $key ] ?? $default;
	}

	/**
	 * Update a single setting value
	 *
	 * @param string   $key     Setting key.
	 * @param mixed    $value   Setting value.
	 * @param int|null $site_id Optional. Site ID for multisite.
	 * @return bool True on success, false on failure.
	 */
	public function update_setting( string $key, $value, ?int $site_id = null ): bool {
		if ( in_array( $key, self::OAUTH_KEYS, true ) ) {
			return false; // Credentials require a complete revision-checked bundle.
		}
		// Get current settings
		$settings = $this->get_settings_array( $site_id );

		// Update the specific key
		$settings[ $key ] = $value;

		// Save back to database
		return $this->save_site_settings( $settings, $site_id );
	}

	/**
	 * Delete a single setting value
	 *
	 * @param string   $key     Setting key.
	 * @param int|null $site_id Optional. Site ID for multisite.
	 * @return bool True on success, false on failure.
	 */
	public function delete_setting( string $key, ?int $site_id = null ): bool {
		if ( in_array( $key, self::OAUTH_KEYS, true ) ) {
			return false; // Credentials require a complete revision-checked bundle.
		}
		// Get current settings
		$settings = $this->get_settings_array( $site_id );

		// Check if key exists in stored settings (not defaults from wp_parse_args)
		$raw_settings = $this->get_raw_settings( $site_id );
		if ( ! array_key_exists( $key, $raw_settings ) ) {
			return true; // Key doesn't exist in stored data — already deleted, treat as success.
		}

		// Remove the specific key
		unset( $settings[ $key ] );

		// Save back to database
		return $this->save_site_settings( $settings, $site_id );
	}

	/**
	 * Get raw settings without defaults (for checking if a key actually exists in stored data).
	 *
	 * @param int|null $site_id Optional. Site ID for multisite.
	 * @return array Raw stored settings.
	 */
	private function get_raw_settings( ?int $site_id = null ): array {
		if ( is_multisite() && null !== $site_id && $site_id !== get_current_blog_id() ) {
			switch_to_blog( $site_id );
			$settings = get_option( self::OPTION_NAME, [] );
			restore_current_blog();
		} else {
			$settings = get_option( self::OPTION_NAME, [] );
		}

		return is_array( $settings ) ? $settings : [];
	}

	/**
	 * Get option (multisite-aware wrapper)
	 *
	 * @param string   $option_name Option name
	 * @param mixed    $default     Default value
	 * @param int|null $site_id     Optional. Site ID for multisite.
	 * @return mixed Option value
	 */
	public function get_option( string $option_name, $default = false, ?int $site_id = null ) {
		if ( is_multisite() && null !== $site_id && $site_id !== get_current_blog_id() ) {
			switch_to_blog( $site_id );
			$value = get_option( $option_name, $default );
			restore_current_blog();
			return $value;
		}

		return get_option( $option_name, $default );
	}

	/**
	 * Update option (multisite-aware wrapper)
	 *
	 * @param string   $option_name Option name
	 * @param mixed    $value       Option value
	 * @param int|null $site_id     Optional. Site ID for multisite.
	 * @return bool True on success, false on failure
	 */
	public function update_option( string $option_name, $value, ?int $site_id = null ): bool {
		$autoload = ( self::VERIFICATION_OPTION_NAME === $option_name ) ? false : null;

		if ( is_multisite() && null !== $site_id && $site_id !== get_current_blog_id() ) {
			switch_to_blog( $site_id );
			$result = update_option( $option_name, $value, $autoload );
			restore_current_blog();
			return $result;
		}

		return update_option( $option_name, $value, $autoload );
	}

	/**
	 * Check if multisite is enabled
	 *
	 * @return bool
	 */
	public function is_multisite(): bool {
		return is_multisite();
	}

	/**
	 * Check if API connection is verified
	 * Supports OAuth (oauth_access_token) connections
	 *
	 * @param int|null $site_id Optional. Site ID for multisite.
	 * @return bool
	 */
	public function is_connection_verified( ?int $site_id = null ): bool {
		// Get current settings
		$settings = $this->get_settings_array( $site_id );

		if ( ! \Syncly\API\OAuth\OAuthFailure::allows_attempt( $settings ) ) {
			return false;
		}

		$has_oauth = ! empty( $settings['oauth_access_token'] ) && ! empty( $settings['location_id'] );

		if ( ! $has_oauth ) {
			return false;
		}

		// Check verification status
		if ( is_multisite() && null !== $site_id && $site_id !== get_current_blog_id() ) {
			switch_to_blog( $site_id );
			$verified = get_option( self::VERIFICATION_OPTION_NAME, false );
			restore_current_blog();
			return (bool) $verified;
		}

		return (bool) get_option( self::VERIFICATION_OPTION_NAME, false );
	}

	/**
	 * Mark connection as verified
	 *
	 * @param int|null $site_id Optional. Site ID for multisite.
	 * @return bool
	 */
	public function mark_connection_verified( ?int $site_id = null ): bool {
		$verification_data = [
			'verified'    => true,
			'verified_at' => current_time( 'mysql' ),
			'site_id'     => $site_id ?? get_current_blog_id(),
		];

		if ( is_multisite() && null !== $site_id && $site_id !== get_current_blog_id() ) {
			switch_to_blog( $site_id );
			$saved = update_option( self::VERIFICATION_OPTION_NAME, $verification_data, false );
			restore_current_blog();
			return $saved;
		}

		return update_option( self::VERIFICATION_OPTION_NAME, $verification_data, false );
	}

	/**
	 * Encrypt sensitive settings before persisting.
	 *
	 * @param array $settings Raw settings array.
	 * @return array
	 */
	private function encrypt_sensitive_settings( array $settings ): array {
		foreach ( self::SENSITIVE_KEYS as $key ) {
			if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) && '' !== $settings[ $key ] ) {
				$settings[ $key ] = $this->encrypt_value( $settings[ $key ] );
			}
		}

		return $settings;
	}

	/**
	 * Decrypt sensitive settings after retrieval.
	 *
	 * @param array $settings Settings array from storage.
	 * @return array
	 */
	private function decrypt_sensitive_settings( array $settings ): array {
		foreach ( self::SENSITIVE_KEYS as $key ) {
			if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) && '' !== $settings[ $key ] ) {
				$settings[ $key ] = $this->decrypt_value( $settings[ $key ] );
			}
		}

		return $settings;
	}

	/**
	 * Encrypt a single value with a random IV and an authentication tag.
	 *
	 * @param string $value Plain value.
	 * @return string Prefixed, base64-encoded IV, tag and ciphertext.
	 * @throws \RuntimeException When encryption fails.
	 */
	private function encrypt_value( string $value ): string {
		$iv        = random_bytes( 12 );
		$tag       = '';
		$encrypted = openssl_encrypt( $value, 'aes-256-gcm', $this->get_encryption_key(), OPENSSL_RAW_DATA, $iv, $tag );

		if ( false === $encrypted ) {
			throw new \RuntimeException( 'Unable to encrypt Syncly credentials.' );
		}

		return self::CIPHER_PREFIX . base64_encode( $iv . $tag . $encrypted );
	}

	/**
	 * Decrypt a single value encrypted by encrypt_value().
	 *
	 * Also reads values stored by earlier versions (AES-256-CBC or plaintext);
	 * those are upgraded the next time they are saved.
	 *
	 * @param string $value Stored value.
	 * @return string Plain value, or an empty string if it was altered.
	 */
	private function decrypt_value( string $value ): string {
		$key = $this->get_encryption_key();

		if ( 0 === strpos( $value, self::CIPHER_PREFIX ) ) {
			$raw = base64_decode( substr( $value, strlen( self::CIPHER_PREFIX ) ), true );

			if ( false === $raw || strlen( $raw ) <= 28 ) {
				return '';
			}

			$decrypted = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );

			return false === $decrypted ? '' : $decrypted;
		}

		$decoded = base64_decode( $value, true );
		if ( false === $decoded ) {
			return $value;
		}

		$decrypted = openssl_decrypt( $decoded, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, substr( $key, 0, 16 ) );

		return false === $decrypted ? $value : $decrypted; // Likely plaintext legacy value.
	}

	/**
	 * Derive the encryption key from the site salts.
	 *
	 * @return string
	 */
	private function get_encryption_key(): string {
		return hash( 'sha256', wp_salt( 'secure_auth' ), true );
	}

	/**
	 * Mark connection as not verified
	 *
	 * @param int|null $site_id Optional. Site ID for multisite.
	 * @return bool
	 */
	public function mark_connection_unverified( ?int $site_id = null ): bool {
		if ( is_multisite() && null !== $site_id && $site_id !== get_current_blog_id() ) {
			switch_to_blog( $site_id );
			$deleted = delete_option( self::VERIFICATION_OPTION_NAME );
			restore_current_blog();
			return $deleted;
		}

		return delete_option( self::VERIFICATION_OPTION_NAME );
	}
}
