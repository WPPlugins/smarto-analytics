<?php
/**
 * Prints the tracker script on the front end.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the tracker and keeps optimization plugins from delaying it.
 */
final class Tracker {

	const HANDLE = 'smarto-analytics';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'tag' ), 10, 2 );

		// Tells the WP Consent API this plugin asks for statistics consent before storing anything.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( SMARTO_ANALYTICS_FILE ), '__return_true' );
		add_action( 'init', array( __CLASS__, 'consent_info' ) );

		// Keep cache and speed plugins from delaying or combining the tracker.
		add_filter( 'rocket_delay_js_exclusions', array( __CLASS__, 'exclude_list' ) );
		add_filter( 'rocket_exclude_js', array( __CLASS__, 'exclude_list' ) );
		add_filter( 'rocket_exclude_defer_js', array( __CLASS__, 'exclude_list' ) );
		add_filter( 'litespeed_optm_js_defer_exc', array( __CLASS__, 'exclude_list' ) );
		add_filter( 'litespeed_optimize_js_excludes', array( __CLASS__, 'exclude_list' ) );
		add_filter( 'sgo_js_minify_exclude', array( __CLASS__, 'exclude_handle' ) );
		add_filter( 'sgo_javascript_combine_exclude', array( __CLASS__, 'exclude_handle' ) );
		add_filter( 'sgo_js_async_exclude', array( __CLASS__, 'exclude_handle' ) );
		add_filter( 'autoptimize_filter_js_exclude', array( __CLASS__, 'exclude_string' ) );
		add_filter( 'perfmatters_delay_js_exclusions', array( __CLASS__, 'exclude_list' ) );
		add_filter( 'w3tc_minify_js_do_tag_minification', array( __CLASS__, 'w3tc_skip' ), 10, 3 );
	}

	/**
	 * Describes the consent-mode id to cookie banners that read the WP Consent API.
	 */
	public static function consent_info() {
		if ( ! Options::get( 'consent_mode' ) || ! function_exists( 'wp_add_cookie_info' ) ) {
			return;
		}
		wp_add_cookie_info(
			'smarto_analytics_id',
			'Smarto Analytics',
			'statistics',
			__( 'Until consent is withdrawn', 'smarto-analytics' ),
			__( 'Recognizes returning visitors for website statistics.', 'smarto-analytics' ),
			false,
			false,
			false,
			'localstorage'
		);
	}

	/**
	 * Whether this request should carry the tracker.
	 *
	 * @return bool
	 */
	public static function should_track() {
		if ( ! Options::get( 'enabled' ) || is_admin() || is_preview() || is_customize_preview() || is_feed() || is_robots() || is_trackback() ) {
			return false;
		}
		if ( is_user_logged_in() && Exclusions::user( get_current_user_id() ) ) {
			return false;
		}
		if ( is_singular() && get_post_meta( (int) get_queried_object_id(), \WPSmarto\Analytics\Admin\Exclude_Box::META, true ) ) {
			return false;
		}
		return (bool) apply_filters( 'smarto_analytics_should_track', true );
	}

	/**
	 * Enqueues the script with its settings.
	 */
	public static function enqueue() {
		if ( ! self::should_track() ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			SMARTO_ANALYTICS_URL . 'assets/js/tracker.js',
			array(),
			smarto_analytics_asset_version( 'assets/js/tracker.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$page = array(
			'id' => is_singular() ? (int) get_queried_object_id() : 0,
		);
		if ( is_404() ) {
			$page['nf'] = 1;
		}
		if ( is_search() ) {
			global $wp_query;
			$page['s']  = get_search_query( false );
			$page['sf'] = $wp_query && $wp_query->found_posts > 0 ? 1 : 0;
		}
		$shop = \WPSmarto\Analytics\Integrations\Commerce\Commerce::page_item();
		if ( $shop ) {
			// Product page or checkout; counted with the pageview, so only real visitors count.
			$page['shop'] = array(
				't' => $shop['t'],
				'i' => mb_substr( (string) $shop['id'], 0, 64 ),
				'n' => mb_substr( (string) $shop['n'], 0, 190 ),
				'v' => (float) $shop['v'],
			);
		}

		$config = array(
			'endpoint'  => esc_url_raw( rest_url( 'smarto-analytics/v1/collect' ) ),
			'page'      => $page,
			'dnt'       => (int) Options::get( 'respect_dnt' ),
			'consent'   => (int) Options::get( 'consent_mode' ),
			'vitals'    => (int) Options::get( 'track_vitals' ),
			'clicks'    => array(
				'outbound'  => (int) Options::get( 'track_outbound' ),
				'download'  => (int) Options::get( 'track_downloads' ),
				'contact'   => (int) Options::get( 'track_contact' ),
				'affiliate' => (int) Options::get( 'track_affiliate' ),
				'forms'     => (int) Options::get( 'track_forms' ),
				'media'     => (int) Options::get( 'track_media' ),
			),
			'affiliate' => self::affiliate_paths(),
			'host'      => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'ga4'       => (int) \WPSmarto\Analytics\Google\Ga4::active(),
		);

		wp_add_inline_script( self::HANDLE, 'window.smartoAnalytics = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Paths of affiliate (cloaked) links on this site, such as /go/.
	 *
	 * @return string[]
	 */
	public static function affiliate_paths() {
		$paths = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) Options::get( 'affiliate_paths', '' ) ) as $path ) {
			$path = trim( $path );
			if ( '' !== $path && '/' === $path[0] ) {
				$paths[] = strtolower( $path );
			}
		}
		return array_values( array_unique( $paths ) );
	}

	/**
	 * Adds opt-out attributes understood by common optimizers.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Handle.
	 * @return string
	 */
	public static function tag( $tag, $handle ) {
		if ( self::HANDLE !== $handle || false !== strpos( $tag, 'data-no-optimize' ) ) {
			return $tag;
		}
		return str_replace( '<script ', '<script data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" data-pagespeed-no-defer nowprocket ', $tag );
	}

	/**
	 * Adds the tracker to an array exclusion list.
	 *
	 * @param mixed $items List.
	 * @return mixed
	 */
	public static function exclude_list( $items ) {
		if ( is_array( $items ) ) {
			$items[] = 'smarto-analytics';
			$items[] = 'smartoAnalytics';
		}
		return $items;
	}

	/**
	 * Adds the handle to a handle exclusion list.
	 *
	 * @param mixed $items List.
	 * @return mixed
	 */
	public static function exclude_handle( $items ) {
		if ( is_array( $items ) ) {
			$items[] = self::HANDLE;
		}
		return $items;
	}

	/**
	 * Adds the tracker to a comma separated exclusion string.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function exclude_string( $value ) {
		return is_string( $value ) ? $value . ', smarto-analytics, smartoAnalytics' : $value;
	}

	/**
	 * Tells W3 Total Cache not to minify the tracker tag.
	 *
	 * @param bool   $do_minify Whether to minify.
	 * @param string $tag       Script tag.
	 * @param string $file      File.
	 * @return bool
	 */
	public static function w3tc_skip( $do_minify, $tag, $file = '' ) {
		return ( false !== strpos( (string) $tag, 'smarto-analytics' ) || false !== strpos( (string) $file, 'smarto-analytics' ) ) ? false : $do_minify;
	}
}
