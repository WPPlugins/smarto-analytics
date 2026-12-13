<?php
/**
 * Calls to Google's reporting APIs with the owner's service account.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signs a short JWT with the service account key, trades it for an access
 * token at Google's token address (never one taken from the key file) and
 * caches answers for six hours. Runs only in the dashboard, never on the
 * front end.
 */
final class Api {

	const TOKEN_URL = 'https://oauth2.googleapis.com/token';

	const SCOPES = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly';

	const TOKEN_CACHE = 'smarto_analytics_google_token';

	const CACHE_PREFIX = 'smarto_analytics_g_';

	const CACHE_TTL = 6 * HOUR_IN_SECONDS;

	/** Raised to drop every cached answer at once, also with an object cache. */
	const CACHE_VERSION = 'smarto_analytics_google_cache';

	/**
	 * Whether a key is saved.
	 *
	 * @return bool
	 */
	public static function connected() {
		return null !== Credentials::get();
	}

	/**
	 * Forgets the cached access token.
	 */
	public static function forget_token() {
		delete_transient( self::TOKEN_CACHE );
	}

	/**
	 * Base64url.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	private static function b64( $data ) {
		// Sodium is in PHP and also in WordPress's own fallback, so this works on every host.
		return sodium_bin2base64( (string) $data, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );
	}

	/**
	 * Signed JWT for the token request.
	 *
	 * @param array $creds email, key.
	 * @param int   $now   Unix time.
	 * @return string '' when signing fails.
	 */
	public static function jwt( array $creds, $now ) {
		$head  = self::b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claim = self::b64(
			wp_json_encode(
				array(
					'iss'   => $creds['email'],
					'scope' => self::SCOPES,
					'aud'   => self::TOKEN_URL,
					'iat'   => $now,
					'exp'   => $now + HOUR_IN_SECONDS,
				)
			)
		);
		$signature = '';
		if ( ! openssl_sign( $head . '.' . $claim, $signature, $creds['key'], OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}
		return $head . '.' . $claim . '.' . self::b64( $signature );
	}

	/**
	 * Access token.
	 *
	 * @return string|\WP_Error
	 */
	public static function token() {
		$cached = get_transient( self::TOKEN_CACHE );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$creds = Credentials::get();
		if ( ! $creds ) {
			return new \WP_Error( 'smarto_analytics_google', __( 'No Google key is saved. Add one in Analytics, Settings, Google data.', 'smarto-analytics' ) );
		}
		$jwt = self::jwt( $creds, time() );
		if ( '' === $jwt ) {
			return new \WP_Error( 'smarto_analytics_google', __( 'The Google key could not sign a request. Paste the key file again.', 'smarto-analytics' ) );
		}
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 15,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
			)
		);
		$data = self::decode( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['access_token'] ) ) {
			return new \WP_Error( 'smarto_analytics_google', __( 'Google did not accept the key. Check that the service account still exists and the key was not deleted.', 'smarto-analytics' ) );
		}
		set_transient( self::TOKEN_CACHE, (string) $data['access_token'], max( 60, (int) ( $data['expires_in'] ?? 3600 ) - 300 ) );
		return (string) $data['access_token'];
	}

	/**
	 * JSON body of a response, or an error in plain words.
	 *
	 * @param array|\WP_Error $response Response.
	 * @return array|\WP_Error
	 */
	private static function decode( $response ) {
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message. */
			return new \WP_Error( 'smarto_analytics_google', sprintf( __( 'Google could not be reached: %s', 'smarto-analytics' ), $response->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code >= 200 && $code < 300 && is_array( $data ) ) {
			return $data;
		}
		$google = is_array( $data ) ? (string) ( $data['error']['message'] ?? ( $data['error_description'] ?? ( is_string( $data['error'] ?? null ) ? $data['error'] : '' ) ) ) : '';
		if ( 403 === $code ) {
			$text = __( 'Google says this service account has no access. Add its email as a user in Search Console (Settings, Users and permissions) and in Google Analytics (Admin, Property access management, Viewer), and turn on the Search Console API and the Google Analytics Data API in Google Cloud.', 'smarto-analytics' );
		} elseif ( 404 === $code ) {
			$text = __( 'Google did not find this property. Check the Search Console property and the GA4 property ID in Settings.', 'smarto-analytics' );
		} elseif ( 429 === $code ) {
			$text = __( 'Google asks to slow down. Try again in a few minutes.', 'smarto-analytics' );
		} else {
			/* translators: %d: HTTP status code. */
			$text = sprintf( __( 'Google answered with an error (%d).', 'smarto-analytics' ), $code );
		}
		return new \WP_Error( 'smarto_analytics_google', '' !== $google ? $text . ' ' . sprintf( /* translators: %s: Google's own message. */ __( 'Google: %s', 'smarto-analytics' ), mb_substr( wp_strip_all_tags( $google ), 0, 300 ) ) : $text, array( 'status' => $code ) );
	}

	/**
	 * A cached request to a Google API.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $url    API address (googleapis.com only).
	 * @param array|null $body   JSON body.
	 * @param bool       $fresh  Skip the cache.
	 * @return array|\WP_Error
	 */
	public static function call( $method, $url, $body = null, $fresh = false ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! preg_match( '/(^|\.)googleapis\.com$/', $host ) ) {
			return new \WP_Error( 'smarto_analytics_google', __( 'Not a Google API address.', 'smarto-analytics' ) );
		}
		$key = self::CACHE_PREFIX . md5( (int) get_option( self::CACHE_VERSION, 1 ) . $method . $url . wp_json_encode( $body ) );
		if ( ! $fresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$token = self::token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$data = self::decode( wp_remote_request( $url, $args ) );
		if ( is_wp_error( $data ) ) {
			if ( 401 === (int) ( $data->get_error_data()['status'] ?? 0 ) ) {
				self::forget_token();
			}
			return $data;
		}
		set_transient( $key, $data, self::CACHE_TTL );
		return $data;
	}

	/**
	 * Forgets every cached Google answer (after the settings change).
	 */
	public static function forget_cache() {
		update_option( self::CACHE_VERSION, (int) get_option( self::CACHE_VERSION, 1 ) + 1, false );
	}
}
