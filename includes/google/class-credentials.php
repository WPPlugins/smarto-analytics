<?php
/**
 * The owner's Google service account key, stored encrypted.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only the service account email and private key are kept, encrypted with a
 * key made from this site's WordPress salts (wp-config.php), so a copy of the
 * database alone does not reveal the key. Changing the salts means pasting
 * the key again.
 */
final class Credentials {

	const OPTION = 'smarto_analytics_google_key';

	/**
	 * Cleans a pasted key file.
	 *
	 * @param string $json Contents of the service account JSON file.
	 * @return array|\WP_Error [ email, key ].
	 */
	public static function parse( $json ) {
		$data = json_decode( trim( (string) $json ), true );
		if ( ! is_array( $data ) || 'service_account' !== ( $data['type'] ?? '' ) ) {
			return new \WP_Error( 'smarto_analytics_google_key', __( 'This is not a service account key. In Google Cloud, open the service account, Keys, Add key, Create new key, JSON, and paste the whole file.', 'smarto-analytics' ) );
		}
		$email = sanitize_email( (string) ( $data['client_email'] ?? '' ) );
		$key   = (string) ( $data['private_key'] ?? '' );
		if ( ! is_email( $email ) || ! function_exists( 'openssl_pkey_get_private' ) || ! openssl_pkey_get_private( $key ) ) {
			return new \WP_Error( 'smarto_analytics_google_key', __( 'The key file is missing its email or private key. Paste the whole JSON file from Google Cloud.', 'smarto-analytics' ) );
		}
		return array(
			'email' => $email,
			'key'   => $key,
		);
	}

	/**
	 * Saves a parsed key.
	 *
	 * @param array $creds email, key.
	 * @return bool
	 */
	public static function save( array $creds ) {
		$sealed = self::seal( wp_json_encode( $creds ) );
		if ( '' === $sealed ) {
			return false;
		}
		update_option( self::OPTION, $sealed, false );
		Api::forget_token();
		return true;
	}

	/**
	 * Removes the key.
	 */
	public static function clear() {
		delete_option( self::OPTION );
		Api::forget_token();
	}

	/**
	 * The saved key, or null.
	 *
	 * @return array|null email, key.
	 */
	public static function get() {
		$sealed = (string) get_option( self::OPTION, '' );
		if ( '' === $sealed ) {
			return null;
		}
		$data = json_decode( self::open( $sealed ), true );
		return is_array( $data ) && ! empty( $data['email'] ) && ! empty( $data['key'] ) ? $data : null;
	}

	/**
	 * Whether a key is saved but cannot be read (the salts changed).
	 *
	 * @return bool
	 */
	public static function unreadable() {
		return '' !== (string) get_option( self::OPTION, '' ) && null === self::get();
	}

	/**
	 * The service account email, for the settings screen.
	 *
	 * @return string
	 */
	public static function email() {
		$creds = self::get();
		return $creds ? $creds['email'] : '';
	}

	/**
	 * Encryption key from the site's salts.
	 *
	 * @return string
	 */
	private static function secret() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|smarto-analytics-google', true );
	}

	/**
	 * Encrypts (AES-256-GCM).
	 *
	 * @param string $plain Text.
	 * @return string "v1:" + hex of iv, tag and data, or '' when OpenSSL is missing.
	 */
	private static function seal( $plain ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}
		$iv   = random_bytes( 12 );
		$tag  = '';
		$data = openssl_encrypt( $plain, 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, $iv, $tag );
		return false === $data ? '' : 'v1:' . bin2hex( $iv . $tag . $data );
	}

	/**
	 * Decrypts.
	 *
	 * @param string $sealed Stored value.
	 * @return string '' when it cannot be read.
	 */
	private static function open( $sealed ) {
		if ( 0 !== strpos( $sealed, 'v1:' ) || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$hex = substr( $sealed, 3 );
		$raw = ( '' !== $hex && ctype_xdigit( $hex ) && 0 === strlen( $hex ) % 2 ) ? hex2bin( $hex ) : false;
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}
}
