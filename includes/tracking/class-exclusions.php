<?php
/**
 * Who and what is left out of the stats.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role, IP and path exclusions from the settings.
 */
final class Exclusions {

	/**
	 * Whether a user's visits are left out.
	 *
	 * @param int $user_id User id (0 for visitors).
	 * @return bool
	 */
	public static function user( $user_id ) {
		if ( ! $user_id ) {
			return false;
		}
		if ( Options::get( 'exclude_logged_in' ) ) {
			return true;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$roles = (array) Options::get( 'exclude_roles', array() );
		return (bool) array_intersect( $roles, (array) $user->roles );
	}

	/**
	 * Logged-in user id from the auth cookie, even on REST requests sent
	 * without a nonce (where WordPress resets the current user to 0).
	 *
	 * @return int
	 */
	public static function cookie_user() {
		$id = wp_validate_auth_cookie( '', 'logged_in' );
		return $id ? (int) $id : 0;
	}

	/**
	 * Whether an IP matches the excluded list (exact, * wildcard or CIDR).
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	public static function ip( $ip ) {
		$list = self::lines( (string) Options::get( 'exclude_ips', '' ) );
		if ( ! $list || '' === $ip ) {
			return false;
		}
		foreach ( $list as $rule ) {
			if ( false !== strpos( $rule, '/' ) ) {
				if ( self::in_cidr( $ip, $rule ) ) {
					return true;
				}
			} elseif ( false !== strpos( $rule, '*' ) ) {
				if ( preg_match( self::wildcard_regex( $rule ), $ip ) ) {
					return true;
				}
			} elseif ( $rule === $ip ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a path matches the excluded list (* wildcard).
	 *
	 * @param string $path Request path.
	 * @return bool
	 */
	public static function path( $path ) {
		foreach ( self::lines( (string) Options::get( 'exclude_paths', '' ) ) as $rule ) {
			if ( preg_match( self::wildcard_regex( $rule ), $path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Non-empty trimmed lines (commas also split).
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function lines( $text ) {
		$parts = preg_split( '/[\r\n,]+/', $text );
		return array_values( array_filter( array_map( 'trim', (array) $parts ), 'strlen' ) );
	}

	/**
	 * Regex for a pattern where * matches anything.
	 *
	 * @param string $pattern Pattern.
	 * @return string
	 */
	private static function wildcard_regex( $pattern ) {
		return '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
	}

	/**
	 * CIDR match for IPv4 and IPv6.
	 *
	 * @param string $ip   IP.
	 * @param string $cidr Range.
	 * @return bool
	 */
	public static function in_cidr( $ip, $cidr ) {
		list( $subnet, $bits ) = array_pad( explode( '/', $cidr, 2 ), 2, '' );
		$ip_bin                = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
		$net_bin               = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
		if ( false === $ip_bin || false === $net_bin || strlen( $ip_bin ) !== strlen( $net_bin ) || ! is_numeric( $bits ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $ip_bin, 0, $bytes ) !== substr( $net_bin, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;
		return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $net_bin[ $bytes ] ) & $mask );
	}
}
