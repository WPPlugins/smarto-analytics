<?php
/**
 * Public template functions.
 *
 * @package WPSmarto\Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Version string for a plugin file: the plugin version plus the file's last
 * change, so browsers and caches load a changed file right away.
 *
 * @param string $file Path inside the plugin folder.
 * @return string
 */
function smarto_analytics_asset_version( $file ) {
	$time = @filemtime( SMARTO_ANALYTICS_PATH . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just keeps the plugin version.
	return $time ? SMARTO_ANALYTICS_VERSION . '.' . $time : SMARTO_ANALYTICS_VERSION;
}

/**
 * Views of a post in the last 30 days, refreshed hourly.
 *
 * @param int $post_id Post id (defaults to the current post).
 * @return int
 */
function smarto_analytics_get_views( $post_id = 0 ) {
	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();
	return $post_id ? (int) get_post_meta( $post_id, '_smarto_analytics_views_30d', true ) : 0;
}

/**
 * All-time views of a post, refreshed hourly.
 *
 * @param int $post_id Post id (defaults to the current post).
 * @return int
 */
function smarto_analytics_get_total_views( $post_id = 0 ) {
	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();
	return $post_id ? (int) get_post_meta( $post_id, '_smarto_analytics_views_total', true ) : 0;
}
