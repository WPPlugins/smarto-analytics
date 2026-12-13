<?php
/**
 * Counts crawlers that never run JavaScript.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Looks at the user agent of front-end page requests that reach PHP.
 * Pages served from a page cache never reach it, so these are lower bounds.
 */
final class Crawler_Observer {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'llms_txt' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'observe' ), 0 );
	}

	/**
	 * Current request path.
	 *
	 * @return string
	 */
	private static function request_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return Collector::path_from_url( home_url( $uri ) );
	}

	/**
	 * Request method.
	 *
	 * @return string
	 */
	private static function method() {
		return isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	}

	/**
	 * Records machines that read llms.txt when WordPress serves it.
	 */
	public static function llms_txt() {
		if ( ! Options::get( 'enabled' ) || is_admin() || ! in_array( self::method(), array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( ! preg_match( '#/llms(-full)?\.txt$#i', $path ) ) {
			return;
		}
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$bot = Bot_Detector::classify( $ua );
		Recorder::bot( 'llms', $bot ? $bot['label'] : 'Unnamed fetcher', basename( $path ) );
	}

	/**
	 * Counts a named crawler for this page request.
	 */
	public static function observe() {
		if ( ! Options::get( 'enabled' ) || is_admin() || wp_doing_ajax() || wp_doing_cron() || is_user_logged_in() ) {
			return;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! in_array( self::method(), array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$bot = Bot_Detector::classify( $ua );
		if ( null === $bot ) {
			return;
		}
		Recorder::bot( $bot['kind'], $bot['label'], self::request_path() );
	}
}
