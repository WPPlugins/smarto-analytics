<?php
/**
 * Visitor identity without cookies.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the anonymous visitor id.
 *
 * Default: hash of a random salt that is replaced every day + IP + user agent.
 * The old salt is overwritten, so yesterday's ids cannot be rebuilt.
 */
final class Identity {

	const SALT_OPTION   = 'smarto_analytics_salt';
	const SECRET_OPTION = 'smarto_analytics_secret';

	/**
	 * Visitor IP address. Only ever hashed, never stored.
	 *
	 * @return string
	 */
	public static function ip() {
		$source = Options::get( 'ip_source', 'auto' );
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		$headers = array(
			'cloudflare' => array( 'HTTP_CF_CONNECTING_IP' ),
			'real_ip'    => array( 'HTTP_X_REAL_IP' ),
			'forwarded'  => array( 'HTTP_X_FORWARDED_FOR' ),
		);

		if ( 'remote' === $source ) {
			$candidates = array();
		} elseif ( isset( $headers[ $source ] ) ) {
			$candidates = $headers[ $source ];
		} else {
			$candidates = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' );
		}

		foreach ( $candidates as $header ) {
			if ( empty( $_SERVER[ $header ] ) ) {
				continue;
			}
			$value = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
			// Proxies often add their own private or loopback address; only a public one identifies the visitor.
			foreach ( array_map( 'trim', explode( ',', $value ) ) as $ip ) {
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return $ip;
				}
			}
		}

		return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
	}

	/**
	 * IP reduced for hashing: IPv6 keeps its /64 network so privacy
	 * extensions do not split one person into many.
	 *
	 * @param string $ip IP address.
	 * @return string
	 */
	public static function normalize_ip( $ip ) {
		if ( 0 === stripos( $ip, '::ffff:' ) && filter_var( substr( $ip, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return substr( $ip, 7 );
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$bin = inet_pton( $ip );
			return false === $bin ? $ip : bin2hex( substr( $bin, 0, 8 ) );
		}
		return $ip;
	}

	/**
	 * Today's salt, created on first use each local day.
	 *
	 * @return string
	 */
	public static function daily_salt() {
		$today = wp_date( 'Y-m-d' );
		$salt  = get_option( self::SALT_OPTION );
		if ( is_array( $salt ) && isset( $salt['date'], $salt['salt'] ) && $salt['date'] === $today ) {
			return $salt['salt'];
		}
		$new = array(
			'date' => $today,
			'salt' => bin2hex( random_bytes( 16 ) ),
		);
		update_option( self::SALT_OPTION, $new, true );
		return $new['salt'];
	}

	/**
	 * Long-lived site secret for consent-mode ids.
	 *
	 * @return string
	 */
	public static function secret() {
		$secret = get_option( self::SECRET_OPTION );
		if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
			$secret = bin2hex( random_bytes( 32 ) );
			update_option( self::SECRET_OPTION, $secret, false );
		}
		return $secret;
	}

	/**
	 * Anonymous visitor id for the current request.
	 *
	 * @param string $consent_id Random id the browser keeps after statistics consent, or ''.
	 * @return string 32 hex chars.
	 */
	public static function visitor( $consent_id = '' ) {
		if ( '' !== $consent_id && Options::get( 'consent_mode' ) ) {
			return substr( hash_hmac( 'sha256', $consent_id, self::secret() ), 0, 32 );
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return substr( hash( 'sha256', self::daily_salt() . '|' . self::normalize_ip( self::ip() ) . '|' . $ua ), 0, 32 );
	}

	/**
	 * Random 16-hex id.
	 *
	 * @return string
	 */
	public static function random_id() {
		return bin2hex( random_bytes( 8 ) );
	}
}
