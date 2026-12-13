<?php
/**
 * Headline check in the block editor.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the editor panel that scores the title. The scoring runs in the
 * browser; the title is never sent anywhere.
 */
final class Headline {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Editor script for people who write posts.
	 */
	public static function enqueue() {
		if ( ! Options::get( 'headline_check', 1 ) || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ( empty( $screen->post_type ) || ! is_post_type_viewable( $screen->post_type ) || 'attachment' === $screen->post_type ) ) {
			return;
		}
		wp_enqueue_script( 'smarto-analytics-headline', SMARTO_ANALYTICS_URL . 'assets/js/admin/headline.js', array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n' ), smarto_analytics_asset_version( 'assets/js/admin/headline.js' ), true );
		wp_set_script_translations( 'smarto-analytics-headline', 'smarto-analytics' );
		// Word lists are English; other languages get the length and number checks only.
		wp_add_inline_script( 'smarto-analytics-headline', 'window.smartoAnalyticsHeadline = ' . wp_json_encode( array( 'english' => 0 === strpos( get_user_locale(), 'en' ) ) ) . ';', 'before' );
	}
}
