<?php
/**
 * Plugin bootstrap.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires every module.
 */
final class Plugin {

	/**
	 * Runs on plugins_loaded.
	 */
	public static function boot() {
		Core\Installer::maybe_upgrade();

		Tracking\Collector::init();
		Tracking\Tracker::init();
		Tracking\Crawler_Observer::init();

		Core\Cron::init();
		Integrations\Forms\Forms::init();
		Integrations\Commerce\Commerce::init();
		Google\Ga4::init();
		Google\Measurement_Protocol::init();
		Notes\Auto_Notes::init();

		Admin\Rest::init();
		Admin\Health::init();
		Admin\Post_Stats::init();
		Frontend\Popular_Posts::init();
		Frontend\Rss::init();
		if ( is_admin() ) {
			Admin\Exclude_Box::init();
			Admin\Admin::init();
			Admin\Settings::init();
			Admin\Export::init();
			Admin\Settings_Transfer::init();
			Admin\Headline::init();
			Admin\Dashboard_Widget::init();
			Admin\Privacy::init();
		}
	}
}
