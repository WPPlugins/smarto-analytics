<?php
/**
 * Plugin Name:       Smarto Analytics
 * Description:       Cookieless website analytics in your own database: visitors, pages, sources, AI assistant traffic, AI crawlers, bot filtering, events, forms and WooCommerce sales.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            WP Smarto
 * Author URI:        https://wpsmarto.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smarto-analytics
 *
 * @package WPSmarto\Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMARTO_ANALYTICS_VERSION', '1.0.0' );
define( 'SMARTO_ANALYTICS_FILE', __FILE__ );
define( 'SMARTO_ANALYTICS_PATH', plugin_dir_path( __FILE__ ) );
define( 'SMARTO_ANALYTICS_URL', plugin_dir_url( __FILE__ ) );

require_once SMARTO_ANALYTICS_PATH . 'includes/autoload.php';
require_once SMARTO_ANALYTICS_PATH . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'WPSmarto\\Analytics\\Core\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPSmarto\\Analytics\\Core\\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'WPSmarto\\Analytics\\Plugin', 'boot' ) );
