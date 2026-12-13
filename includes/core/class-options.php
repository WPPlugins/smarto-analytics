<?php
/**
 * Settings storage with defaults.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One autoloaded settings array. Missing keys fall back to defaults, so new
 * settings never change behavior for sites that saved earlier versions.
 */
final class Options {

	const KEY = 'smarto_analytics_settings';

	/**
	 * Cached merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'              => 1,
			'exclude_roles'        => array( 'administrator', 'editor' ),
			'exclude_logged_in'    => 0,
			'exclude_ips'          => '',
			'exclude_paths'        => '',
			'respect_dnt'          => 0,
			'consent_mode'         => 0,
			'ip_source'            => 'auto',
			'query_allowlist'      => '',
			'track_outbound'       => 1,
			'track_downloads'      => 1,
			'track_contact'        => 1,
			'track_forms'          => 1,
			'track_404'            => 1,
			'track_search'         => 1,
			'track_vitals'         => 1,
			'track_bots'           => 1,
			'track_woocommerce'    => 1,
			'retention_raw'        => 180,
			'retention_bots'       => 180,
			'view_cap'             => 'manage_options',
			'admin_bar'            => 1,
			'post_column'          => 1,
			'dashboard_widget'     => 1,
			'email_enabled'        => 0,
			'email_frequency'      => 'weekly',
			'email_recipients'     => '',
			'delete_on_uninstall'  => 0,
			'track_affiliate'      => 1,
			'affiliate_paths'      => "/go/\n/recommend/",
			'rss_utm'              => 0,
			'ga4_enabled'          => 0,
			'ga4_id'               => '',
			'ga4_api_secret'       => '',
			'ga4_server_events'    => 1,
			'ga4_wait_consent'     => 0,
			'ga4_cross_domains'    => '',
			'track_media'          => 1,
			'notes_auto'           => 1,
			'alerts_enabled'       => 1,
			'alert_traffic'        => 1,
			'alert_conversions'    => 1,
			'alert_revenue'        => 1,
			'alert_tracking'       => 1,
			'alert_404'            => 1,
			'alert_drop'           => 40,
			'alert_spike'          => 100,
			'alerts_email'         => 0,
			'alerts_recipients'    => '',
			'gsc_property'         => '',
			'ga4_property'         => '',
			'headline_check'       => 1,
			'views_auto'           => 'off',
			'views_auto_period'    => 'all',
			'views_auto_types'     => array( 'post' ),
			'popular_auto'         => 0,
			'popular_auto_types'   => array( 'post' ),
			'popular_auto_count'   => 5,
			'popular_auto_title'   => '',
			'popular_auto_display' => 'list',
		);
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::KEY, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Value when unknown.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Saves a partial settings array (merged into what is stored).
	 *
	 * @param array $values Sanitized values.
	 */
	public static function update( array $values ) {
		$saved = get_option( self::KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();
		update_option( self::KEY, array_merge( $saved, $values ), true );
		self::$cache = null;
	}

	/**
	 * Drops the in-memory cache.
	 */
	public static function flush() {
		self::$cache = null;
	}
}
