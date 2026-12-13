<?php
/**
 * REST endpoint that receives the tracker's beacons.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * POST /smarto-analytics/v1/collect. Always answers 204 so the browser
 * learns nothing about why a hit was or was not counted.
 */
final class Collector {

	const MAX_BODY = 4096;

	const CLICK_TYPES = array( 'outbound', 'download', 'email', 'phone', 'whatsapp', 'messaging', 'affiliate', 'form_view', 'form_start', 'media' );

	const CLICK_IDS = array( 'gclid', 'gbraid', 'wbraid', 'dclid', 'msclkid', 'ttclid', 'twclid', 'li_fat_id', 'fbclid', 'igshid' );

	const DEFAULT_QUERY_KEEP = array( 'p', 'page_id', 'cat', 'tag', 'author', 'm', 'post_type', 'product', 'product_cat', 'attachment_id' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function routes() {
		register_rest_route(
			'smarto-analytics/v1',
			'/collect',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handles one beacon.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function handle( $request ) {
		$response = new \WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by page cache plugins.
		}

		if ( ! Options::get( 'enabled' ) ) {
			return $response;
		}

		$body = (string) $request->get_body();
		if ( '' === $body || strlen( $body ) > self::MAX_BODY ) {
			return $response;
		}
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || empty( $data['t'] ) || empty( $data['v'] ) || ! preg_match( '/^[a-f0-9]{16}$/', (string) $data['v'] ) ) {
			return $response;
		}

		if ( ! self::same_site() ) {
			return $response;
		}

		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$bot = Bot_Detector::classify( $ua );
		if ( null === $bot ) {
			$reason = Bot_Detector::header_reason( $_SERVER );
			if ( null !== $reason ) {
				$bot = array(
					'kind'  => 'prefetch' === $reason ? 'prefetch' : 'headless',
					'label' => 'prefetch' === $reason ? 'Prefetch' : 'Suspicious browser',
				);
			}
		}

		$type = (string) $data['t'];

		if ( null !== $bot ) {
			if ( 'pv' === $type ) {
				Recorder::bot( $bot['kind'], $bot['label'], self::path_from_url( (string) ( $data['u'] ?? '' ) ) );
			}
			return $response;
		}

		$user = Exclusions::cookie_user();
		if ( Exclusions::user( $user ) || Exclusions::ip( Identity::ip() ) ) {
			return $response;
		}

		if ( 'pv' === $type ) {
			self::pageview( $data, $user > 0 );
		} elseif ( 'lv' === $type ) {
			Recorder::leave(
				$data['v'],
				array(
					'seconds' => (int) ( $data['d'] ?? 0 ),
					'scroll'  => (int) ( $data['s'] ?? 0 ),
					'lcp'     => Options::get( 'track_vitals' ) ? (int) ( $data['lcp'] ?? 0 ) : 0,
					'inp'     => Options::get( 'track_vitals' ) ? (int) ( $data['inp'] ?? 0 ) : 0,
					'cls'     => Options::get( 'track_vitals' ) && isset( $data['cls'] ) ? (int) $data['cls'] : -1,
				)
			);
		} elseif ( 'ev' === $type ) {
			self::click( $data );
		}

		return $response;
	}

	/**
	 * Validates and records a pageview.
	 *
	 * @param array $data      Beacon data.
	 * @param bool  $logged_in Whether the visitor is signed in.
	 */
	private static function pageview( array $data, $logged_in = false ) {
		$url  = (string) ( $data['u'] ?? '' );
		$path = self::path_from_url( $url );
		if ( '' === $path || Exclusions::path( $path ) ) {
			return;
		}

		// A real person interacted or the page stayed visible; anything else is a script.
		if ( ! in_array( $data['h'] ?? '', array( 'i', 'd' ), true ) ) {
			Recorder::bot( 'headless', 'No sign of a person', '' );
			return;
		}

		$query = array();
		$parts = wp_parse_url( $url );
		if ( ! empty( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $query );
		}

		$utm = array();
		foreach ( array( 'source', 'medium', 'campaign', 'term', 'content' ) as $key ) {
			$utm[ $key ] = isset( $query[ 'utm_' . $key ] ) && is_string( $query[ 'utm_' . $key ] ) ? sanitize_text_field( $query[ 'utm_' . $key ] ) : '';
		}
		if ( '' === $utm['source'] && isset( $query['ref'] ) && is_string( $query['ref'] ) ) {
			$utm['source'] = sanitize_text_field( $query['ref'] );
		}
		$click_ids = array_values( array_intersect( self::CLICK_IDS, array_keys( $query ) ) );

		$flags = isset( $data['f'] ) && is_array( $data['f'] ) ? $data['f'] : array();
		$cid   = isset( $data['c'] ) && is_string( $data['c'] ) && preg_match( '/^[a-f0-9]{32}$/', $data['c'] ) ? $data['c'] : '';

		$language = isset( $data['l'] ) && is_string( $data['l'] ) ? strtolower( substr( preg_replace( '/[^A-Za-z\-]/', '', $data['l'] ), 0, 10 ) ) : '';

		Recorder::pageview(
			array(
				'view_id'      => $data['v'],
				'path'         => $path,
				'title'        => isset( $data['ti'] ) && is_string( $data['ti'] ) ? mb_substr( sanitize_text_field( $data['ti'] ), 0, 190 ) : '',
				'post_id'      => isset( $data['p'] ) ? absint( $data['p'] ) : 0,
				'referrer'     => isset( $data['r'] ) && is_string( $data['r'] ) ? esc_url_raw( substr( $data['r'], 0, 1000 ) ) : '',
				'utm'          => $utm,
				'click_ids'    => $click_ids,
				'screen_w'     => isset( $data['w'] ) ? min( 20000, absint( $data['w'] ) ) : 0,
				'language'     => $language,
				'timezone'     => isset( $data['z'] ) && is_string( $data['z'] ) ? substr( $data['z'], 0, 64 ) : '',
				'consent_id'   => $cid,
				'not_found'    => ! empty( $flags['nf'] ),
				'search'       => isset( $flags['s'] ) && is_string( $flags['s'] ) ? mb_strtolower( mb_substr( sanitize_text_field( $flags['s'] ), 0, 120 ) ) : '',
				'search_found' => ! empty( $flags['sf'] ),
				'shop'         => self::shop_item( $data['sh'] ?? null ),
				'logged_in'    => (bool) $logged_in,
			)
		);
	}

	/**
	 * Product view or checkout sent with a pageview.
	 *
	 * @param mixed $raw Beacon value.
	 * @return array|null t, i, n, v.
	 */
	private static function shop_item( $raw ) {
		if ( ! is_array( $raw ) || ! in_array( $raw['t'] ?? '', array( 'view_item', 'checkout' ), true ) || ! Options::get( 'track_woocommerce' ) ) {
			return null;
		}
		return array(
			't' => $raw['t'],
			'i' => isset( $raw['i'] ) && is_scalar( $raw['i'] ) ? mb_substr( sanitize_text_field( (string) $raw['i'] ), 0, 64 ) : '',
			'n' => isset( $raw['n'] ) && is_scalar( $raw['n'] ) ? mb_substr( sanitize_text_field( (string) $raw['n'] ), 0, 190 ) : '',
			'v' => isset( $raw['v'] ) && is_numeric( $raw['v'] ) ? max( 0, (float) $raw['v'] ) : 0.0,
		);
	}

	/**
	 * Validates and records a click.
	 *
	 * @param array $data Beacon data.
	 */
	private static function click( array $data ) {
		$kind = (string) ( $data['k'] ?? '' );
		if ( ! in_array( $kind, self::CLICK_TYPES, true ) ) {
			return;
		}
		$map = array(
			'outbound'   => 'track_outbound',
			'download'   => 'track_downloads',
			'email'      => 'track_contact',
			'phone'      => 'track_contact',
			'whatsapp'   => 'track_contact',
			'messaging'  => 'track_contact',
			'affiliate'  => 'track_affiliate',
			'form_view'  => 'track_forms',
			'form_start' => 'track_forms',
			'media'      => 'track_media',
		);
		if ( ! Options::get( $map[ $kind ] ) ) {
			return;
		}
		$label  = isset( $data['l'] ) && is_string( $data['l'] ) ? sanitize_text_field( $data['l'] ) : '';
		$detail = isset( $data['x'] ) && is_string( $data['x'] ) ? sanitize_text_field( $data['x'] ) : '';
		if ( '' === $label ) {
			return;
		}
		Recorder::click( $data['v'], $kind, $label, $detail );
	}

	/**
	 * Clean path for a URL on this site, or '' for other sites.
	 * Query strings are dropped except an allow list, so plain permalink
	 * sites (?p=123) keep their pages apart.
	 *
	 * @param string $url Full URL.
	 * @return string
	 */
	public static function path_from_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || ! self::is_own_host( $parts['host'] ) ) {
			return '';
		}

		$home_path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		$path      = isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '/';
		$path      = '/' . ltrim( wp_check_invalid_utf8( $path ), '/' );
		if ( '' !== $home_path && '/' !== $home_path && 0 === strpos( $path, untrailingslashit( $home_path ) ) ) {
			$path = '/' . ltrim( substr( $path, strlen( untrailingslashit( $home_path ) ) ), '/' );
		}
		if ( strlen( $path ) > 1 ) {
			$path = untrailingslashit( $path );
		}

		if ( ! empty( $parts['query'] ) ) {
			$query = array();
			wp_parse_str( $parts['query'], $query );
			$keep = self::query_keep();
			$kept = array();
			foreach ( $keep as $key ) {
				if ( isset( $query[ $key ] ) && is_scalar( $query[ $key ] ) && '' !== (string) $query[ $key ] ) {
					$kept[ $key ] = (string) $query[ $key ];
				}
			}
			if ( $kept ) {
				ksort( $kept );
				$path .= '?' . http_build_query( $kept );
			}
		}

		return mb_substr( sanitize_text_field( $path ), 0, 255 );
	}

	/**
	 * Query keys kept in stored paths.
	 *
	 * @return string[]
	 */
	public static function query_keep() {
		$extra = Exclusions::lines( (string) Options::get( 'query_allowlist', '' ) );
		return (array) apply_filters( 'smarto_analytics_query_allowlist', array_unique( array_merge( self::DEFAULT_QUERY_KEEP, $extra ) ) );
	}

	/**
	 * Whether a host belongs to this site.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function is_own_host( $host ) {
		$host  = strtolower( preg_replace( '/^www\./i', '', $host ) );
		$hosts = array(
			strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ),
			strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( site_url(), PHP_URL_HOST ) ) ),
		);
		$hosts = (array) apply_filters( 'smarto_analytics_allowed_hosts', $hosts );
		return in_array( $host, $hosts, true );
	}

	/**
	 * Browser beacons come from pages on this site. Requests that say they
	 * come from elsewhere are dropped; requests without the headers pass.
	 *
	 * @return bool
	 */
	private static function same_site() {
		if ( isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) {
			$site = sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) );
			if ( 'cross-site' === $site ) {
				return false;
			}
		}
		foreach ( array( 'HTTP_ORIGIN', 'HTTP_REFERER' ) as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$host = wp_parse_url( esc_url_raw( wp_unslash( $_SERVER[ $header ] ) ), PHP_URL_HOST );
				return is_string( $host ) && self::is_own_host( $host );
			}
		}
		return true;
	}
}
