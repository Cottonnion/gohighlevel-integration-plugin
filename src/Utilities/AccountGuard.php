<?php
declare(strict_types=1);

namespace Syncly\Utilities;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps data coming from outside WordPress away from accounts and fields that
 * control the site.
 */
final class AccountGuard {

	/**
	 * Whether an account is too powerful to be changed by inbound CRM data.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool
	 */
	public static function is_privileged( int $user_id ): bool {
		$privileged = user_can( $user_id, 'manage_options' )
			|| user_can( $user_id, 'edit_users' )
			|| user_can( $user_id, 'manage_woocommerce' );

		return (bool) apply_filters( 'syncly_is_privileged_user', $privileged, $user_id );
	}

	/**
	 * Whether a user field or meta key holds credentials, sessions or roles.
	 *
	 * @param string $key Field or meta key.
	 * @return bool
	 */
	public static function is_protected_key( string $key ): bool {
		$key = strtolower( $key );

		if ( in_array( $key, [ 'user_pass', 'user_activation_key', 'session_tokens', '_ghl_autologin_token', '_application_passwords' ], true ) ) {
			return true;
		}

		return 1 === preg_match( '/(capabilities|user_level)$/', $key );
	}
}
