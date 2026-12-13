<?php
/**
 * Google Analytics 4 tag on the front end.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Google;

use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Tracking\Tracker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads gtag.js when the owner turned Google Analytics 4 on, with the same
 * exclusions as our own counting. GA4's own enhanced measurement records page
 * views, scrolls, outbound clicks, downloads and site search; our tracker adds
 * only what GA4 does not record by itself (contact and affiliate clicks, missing
 * pages, forms and orders).
 */
final class Ga4 {

	const HANDLE = 'smarto-analytics-gtag';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 5 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'tag' ), 10, 2 );
	}

	/**
	 * Whether sending to GA4 is on with a valid Measurement ID.
	 *
	 * @return bool
	 */
	public static function active() {
		return (bool) Options::get( 'ga4_enabled' ) && self::valid_id( (string) Options::get( 'ga4_id' ) );
	}

	/**
	 * GA4 Measurement ID check (G- followed by letters and digits).
	 *
	 * @param string $id Measurement ID.
	 * @return bool
	 */
	public static function valid_id( $id ) {
		return (bool) preg_match( '/^G-[A-Z0-9]{4,20}$/', $id );
	}

	/**
	 * Domains for cross-domain measurement.
	 *
	 * @return string[]
	 */
	public static function cross_domains() {
		$list = preg_split( '/[\s,]+/', (string) Options::get( 'ga4_cross_domains', '' ) );
		return array_values( array_filter( array_map( 'sanitize_text_field', (array) $list ) ) );
	}

	/**
	 * Prints gtag.js with consent defaults and the config.
	 */
	public static function enqueue() {
		if ( ! Tracker::should_track() ) {
			return;
		}
		$id = (string) Options::get( 'ga4_id' );

		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google serves gtag.js; a version would only split its cache.
		wp_enqueue_script( self::HANDLE, 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $id ), array(), null, array( 'strategy' => 'async' ) );

		$config = array_merge( array( 'send_page_view' => true ), self::content_params() );
		$linker = self::cross_domains();
		if ( $linker ) {
			$config['linker'] = array( 'domains' => $linker );
		}
		/**
		 * Filters the GA4 config sent with gtag( 'config' ).
		 *
		 * @param array $config Config values.
		 */
		$config = (array) apply_filters( 'smarto_analytics_ga4_config', $config );

		$js  = 'window.dataLayer = window.dataLayer || [];';
		$js .= 'function gtag(){dataLayer.push(arguments);}';
		if ( Options::get( 'respect_dnt' ) ) {
			// Same Do Not Track choice as our own counting.
			$js .= 'if (navigator.doNotTrack === "1" || window.doNotTrack === "1" || navigator.globalPrivacyControl === true) { window[' . wp_json_encode( 'ga-disable-' . $id ) . '] = true; }';
		}
		if ( Options::get( 'ga4_wait_consent' ) ) {
			// Google Consent Mode: nothing is stored until the cookie banner reports statistics consent.
			$js .= 'gtag("consent", "default", {"analytics_storage": "denied", "ad_storage": "denied", "ad_user_data": "denied", "ad_personalization": "denied", "wait_for_update": 500});';
			$js .= '(function(){function grant(){gtag("consent", "update", {"analytics_storage": "granted"});}';
			$js .= 'if (typeof window.wp_has_consent === "function" && window.wp_has_consent("statistics")) { grant(); }';
			$js .= 'document.addEventListener("wp_listen_for_consent_change", function (e) { var c = e.detail || {}; if (c.statistics === "allow") { grant(); } else if (c.statistics === "deny") { gtag("consent", "update", {"analytics_storage": "denied"}); } });})();';
		}
		$js .= 'gtag("js", new Date());';
		$js .= 'gtag("config", ' . wp_json_encode( $id ) . ', ' . wp_json_encode( (object) $config ) . ');';
		if ( is_404() ) {
			$js .= 'gtag("event", "page_not_found", {"page_path": location.pathname, "page_referrer": document.referrer});';
		}
		$shop = \WPSmarto\Analytics\Integrations\Commerce\Commerce::page_item();
		if ( $shop ) {
			$currency = \WPSmarto\Analytics\Integrations\Commerce\Commerce::currency();
			$params   = array(
				'currency' => $currency['code'],
				'value'    => (float) $shop['v'],
				'items'    => array_values( (array) ( $shop['items'] ?? array() ) ),
			);
			$js      .= 'gtag("event", ' . wp_json_encode( 'checkout' === $shop['t'] ? 'begin_checkout' : 'view_item' ) . ', ' . wp_json_encode( $params ) . ');';
		}

		wp_add_inline_script( self::HANDLE, $js, 'before' );
	}

	/**
	 * Details of the page and visitor sent with every GA4 event. content_group
	 * is a built-in GA4 dimension; author, post_type, published and logged_in
	 * show in reports once they are added as custom dimensions in GA4.
	 *
	 * @return array
	 */
	public static function content_params() {
		$params = array( 'logged_in' => is_user_logged_in() ? 'yes' : 'no' );
		if ( ! is_singular() ) {
			return $params;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return $params;
		}
		$type  = get_post_type_object( $post->post_type );
		$group = $type ? $type->labels->singular_name : $post->post_type;
		if ( 'post' === $post->post_type ) {
			$categories = get_the_category( $post->ID );
			if ( $categories ) {
				$group = $categories[0]->name;
			}
		}
		$author = get_userdata( (int) $post->post_author );
		return array_merge(
			$params,
			array(
				'content_group' => $group,
				'post_type'     => $post->post_type,
				'author'        => $author ? $author->display_name : '',
				'published'     => get_the_date( 'Y-m', $post ),
			)
		);
	}

	/**
	 * Keeps optimizers from delaying or combining gtag.js.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Handle.
	 * @return string
	 */
	public static function tag( $tag, $handle ) {
		if ( self::HANDLE !== $handle || false !== strpos( $tag, 'data-no-optimize' ) ) {
			return $tag;
		}
		return str_replace( ' src=', ' data-no-optimize="1" data-cfasync="false" data-no-defer="1" src=', $tag );
	}
}
