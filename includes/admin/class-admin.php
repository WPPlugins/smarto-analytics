<?php
/**
 * Admin menu and the Stats screen.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Access;
use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Data\Aggregator;
use WPSmarto\Analytics\Data\Goals;
use WPSmarto\Analytics\Data\Query;
use WPSmarto\Analytics\Integrations\Commerce\Commerce;
use WPSmarto\Analytics\Tracking\Bot_Detector;
use WPSmarto\Analytics\Tracking\Referrer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the menu and loads the dashboard app.
 */
final class Admin {

	const SLUG = 'smarto-analytics';

	/**
	 * Dashboard scripts in load order (assets/js/admin/app/). A new report
	 * screen is one more file in screens/, listed before main.js.
	 */
	const APP_FILES = array(
		'smarto-analytics-app'            => 'core.js',
		'smarto-analytics-app-filters'    => 'filters.js',
		'smarto-analytics-app-ui'         => 'ui.js',
		'smarto-analytics-app-xlsx'       => 'xlsx.js',
		'smarto-analytics-app-tools'      => 'tools.js',
		'smarto-analytics-app-overview'   => 'screens/overview.js',
		'smarto-analytics-app-realtime'   => 'screens/realtime.js',
		'smarto-analytics-app-pages'      => 'screens/pages.js',
		'smarto-analytics-app-content'    => 'screens/content.js',
		'smarto-analytics-app-sources'    => 'screens/sources.js',
		'smarto-analytics-app-ai'         => 'screens/ai.js',
		'smarto-analytics-app-audience'   => 'screens/audience.js',
		'smarto-analytics-app-engagement' => 'screens/engagement.js',
		'smarto-analytics-app-events'     => 'screens/events.js',
		'smarto-analytics-app-forms'      => 'screens/forms.js',
		'smarto-analytics-app-goals'      => 'screens/goals.js',
		'smarto-analytics-app-revenue'    => 'screens/revenue.js',
		'smarto-analytics-app-google'     => 'screens/google.js',
		'smarto-analytics-app-year'       => 'screens/year.js',
		'smarto-analytics-app-links'      => 'screens/links.js',
		'smarto-analytics-app-bots'       => 'screens/bots.js',
		'smarto-analytics-app-main'       => 'main.js',
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SMARTO_ANALYTICS_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'in_admin_header', array( __CLASS__, 'hide_notices' ), 1000 );
	}

	/**
	 * Keeps other plugins' banners off our two screens. Notices elsewhere in
	 * the admin are untouched; our own messages are part of the page.
	 */
	public static function hide_notices() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! self::is_ours( $screen->id ) ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	/**
	 * Capability for the Stats menu. Access is decided per role in Settings,
	 * so anyone with access gets "read" and everyone else a capability nobody has.
	 *
	 * @return string
	 */
	public static function view_cap() {
		return Access::can_view() ? 'read' : 'do_not_allow';
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		$cap    = self::view_cap();
		$title  = __( 'Analytics', 'smarto-analytics' );
		$unread = Access::sees_all() ? \WPSmarto\Analytics\Notes\Notes::unread_count( get_current_user_id() ) : 0;
		if ( $unread ) {
			/* translators: %d: number of new alerts. */
			$title .= ' <span class="awaiting-mod count-' . (int) $unread . '"><span class="pending-count" aria-hidden="true">' . (int) $unread . '</span><span class="screen-reader-text">' . esc_html( sprintf( _n( '%d new alert', '%d new alerts', $unread, 'smarto-analytics' ), $unread ) ) . '</span></span>';
		}
		add_menu_page(
			__( 'Smarto Analytics', 'smarto-analytics' ),
			$title,
			$cap,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-chart-area',
			58
		);
		add_submenu_page( self::SLUG, __( 'Stats', 'smarto-analytics' ), __( 'Stats', 'smarto-analytics' ), $cap, self::SLUG, array( __CLASS__, 'render' ) );
		add_submenu_page( self::SLUG, __( 'Analytics settings', 'smarto-analytics' ), __( 'Settings', 'smarto-analytics' ), 'manage_options', Settings::SLUG, array( Settings::class, 'render' ) );
	}

	/**
	 * Plugin row links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Stats', 'smarto-analytics' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . Settings::SLUG ) ) . '">' . esc_html__( 'Settings', 'smarto-analytics' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Whether the current screen is one of ours.
	 *
	 * @param string $hook Hook suffix.
	 * @return bool
	 */
	private static function is_ours( $hook ) {
		return false !== strpos( (string) $hook, self::SLUG );
	}

	/**
	 * Shared stylesheet for our screens.
	 */
	public static function enqueue_styles() {
		wp_enqueue_style( 'smarto-analytics-admin', SMARTO_ANALYTICS_URL . 'assets/css/admin.css', array(), smarto_analytics_asset_version( 'assets/css/admin.css' ) );
	}

	/**
	 * Loads the app on the Stats screen.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function enqueue( $hook ) {
		if ( ! self::is_ours( $hook ) ) {
			return;
		}
		self::enqueue_styles();
		if ( false !== strpos( $hook, Settings::SLUG ) ) {
			wp_enqueue_script( 'smarto-analytics-settings', SMARTO_ANALYTICS_URL . 'assets/js/admin/settings.js', array( 'wp-i18n' ), smarto_analytics_asset_version( 'assets/js/admin/settings.js' ), true );
			wp_set_script_translations( 'smarto-analytics-settings', 'smarto-analytics' );
			return;
		}

		wp_enqueue_style( 'smarto-analytics-charts', SMARTO_ANALYTICS_URL . 'assets/css/admin-charts.css', array( 'smarto-analytics-admin' ), smarto_analytics_asset_version( 'assets/css/admin-charts.css' ) );
		wp_enqueue_script( 'smarto-analytics-charts', SMARTO_ANALYTICS_URL . 'assets/js/admin/charts.js', array(), smarto_analytics_asset_version( 'assets/js/admin/charts.js' ), true );

		// The dashboard is split into small files; each one depends on the one before.
		// QR codes on the Campaign links screen (qrcode-generator, MIT license).
		wp_enqueue_script( 'smarto-analytics-qrcode', SMARTO_ANALYTICS_URL . 'assets/js/vendor/qrcode-generator.js', array(), '1.4.4', true );
		$previous = array( 'smarto-analytics-charts', 'smarto-analytics-qrcode', 'wp-api-fetch', 'wp-i18n' );
		foreach ( self::APP_FILES as $handle => $file ) {
			wp_enqueue_script( $handle, SMARTO_ANALYTICS_URL . 'assets/js/admin/app/' . $file, $previous, smarto_analytics_asset_version( 'assets/js/admin/app/' . $file ), true );
			wp_set_script_translations( $handle, 'smarto-analytics' );
			$previous = array( $handle );
		}

		$kinds = array();
		foreach ( Bot_Detector::kinds() as $key => $label ) {
			$kinds[ $key ] = self::kind_label( $key, $label );
		}

		wp_add_inline_script(
			'smarto-analytics-app',
			'window.smartoAnalyticsBoot = ' . wp_json_encode(
				array(
					'today'       => wp_date( 'Y-m-d' ),
					'weekStart'   => (int) get_option( 'start_of_week', 1 ),
					'hasShop'     => Commerce::active() || Query::has_orders(),
					'canManage'   => current_user_can( 'manage_options' ),
					'settingsUrl' => admin_url( 'admin.php?page=' . Settings::SLUG ),
					'siteUrl'     => home_url( '/' ),
					'rawDays'     => (int) Options::get( 'retention_raw', 180 ),
					'consent'     => (int) Options::get( 'consent_mode' ),
					'channels'    => self::channel_labels(),
					'botKinds'    => $kinds,
					'goalEvents'  => Goals::EVENT_TYPES,
					'trackingOn'  => (int) Options::get( 'enabled' ),
					'access'      => Access::level(),
					'screens'     => Rest::screens(),
					'eventTypes'  => Aggregator::EVENT_TYPES,
					'content'     => \WPSmarto\Analytics\Data\Content::filter_choices(),
					'google'      => Access::sees_all() && \WPSmarto\Analytics\Google\Api::connected(),
					'prefs'       => Prefs::get(),
					'checklist'   => Checklist::get(),
					'siteName'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Translated channel names.
	 *
	 * @return array
	 */
	public static function channel_labels() {
		$labels = array(
			'direct'         => __( 'Direct', 'smarto-analytics' ),
			'organic_search' => __( 'Organic search', 'smarto-analytics' ),
			'paid_search'    => __( 'Paid search', 'smarto-analytics' ),
			'social'         => __( 'Social', 'smarto-analytics' ),
			'paid_social'    => __( 'Paid social', 'smarto-analytics' ),
			'ai'             => __( 'AI assistants', 'smarto-analytics' ),
			'email'          => __( 'Email', 'smarto-analytics' ),
			'referral'       => __( 'Referral', 'smarto-analytics' ),
			'display'        => __( 'Display ads', 'smarto-analytics' ),
			'video'          => __( 'Video', 'smarto-analytics' ),
			'affiliate'      => __( 'Affiliate', 'smarto-analytics' ),
			'sms'            => __( 'SMS', 'smarto-analytics' ),
			'push'           => __( 'Push', 'smarto-analytics' ),
			'campaign'       => __( 'Other campaigns', 'smarto-analytics' ),
		);
		foreach ( Referrer::channels() as $key => $label ) {
			if ( ! isset( $labels[ $key ] ) ) {
				$labels[ $key ] = $label;
			}
		}
		return $labels;
	}

	/**
	 * Translated bot kind name.
	 *
	 * @param string $key      Kind.
	 * @param string $fallback English label.
	 * @return string
	 */
	public static function kind_label( $key, $fallback ) {
		$labels = array(
			'ai_fetcher' => __( 'AI assistant fetches', 'smarto-analytics' ),
			'ai_crawler' => __( 'AI crawlers', 'smarto-analytics' ),
			'search'     => __( 'Search engines', 'smarto-analytics' ),
			'seo'        => __( 'SEO tools', 'smarto-analytics' ),
			'preview'    => __( 'Link previews', 'smarto-analytics' ),
			'monitor'    => __( 'Monitors and scanners', 'smarto-analytics' ),
			'library'    => __( 'Scripts and libraries', 'smarto-analytics' ),
			'headless'   => __( 'Headless browsers', 'smarto-analytics' ),
			'prefetch'   => __( 'Prefetch', 'smarto-analytics' ),
			'llms'       => __( 'llms.txt readers', 'smarto-analytics' ),
			'other'      => __( 'Other bots', 'smarto-analytics' ),
		);
		return $labels[ $key ] ?? $fallback;
	}

	/**
	 * Stats screen container; the app renders inside it.
	 */
	public static function render() {
		echo '<div class="wrap sa-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Smarto Analytics', 'smarto-analytics' ) . '</h1>';
		echo '<div id="smarto-analytics-app" class="sa-app"><p class="sa-loading">' . esc_html__( 'Loading stats...', 'smarto-analytics' ) . '</p>';
		echo '<noscript><p>' . esc_html__( 'The stats screen needs JavaScript.', 'smarto-analytics' ) . '</p></noscript></div></div>';
	}
}
