<?php
/**
 * Uninstall: removes data only when the owner chose "delete all data".
 *
 * @package WPSmarto\Analytics
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes this site's tables, options and post meta when asked to.
 */
function smarto_analytics_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'smarto_analytics_settings', array() );
	wp_clear_scheduled_hook( 'smarto_analytics_hourly' );
	if ( ! is_array( $settings ) || empty( $settings['delete_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'visits', 'hits', 'events', 'orders', 'order_items', 'daily', 'daily_dim', 'bot_daily', 'bot_pages', 'notes' ) as $name ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing our own tables on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'smarto_analytics_' . $name ) );
	}

	$options = array( 'smarto_analytics_settings', 'smarto_analytics_db_version', 'smarto_analytics_installed', 'smarto_analytics_salt', 'smarto_analytics_secret', 'smarto_analytics_rollup_through', 'smarto_analytics_goals', 'smarto_analytics_cron', 'smarto_analytics_email_sent', 'smarto_analytics_resummarize', 'smarto_analytics_alerts_state', 'smarto_analytics_google_key', 'smarto_analytics_google_cache' );
	foreach ( $options as $option ) {
		delete_option( $option );
	}
	foreach ( array( 'smarto_analytics_rollup_lock', 'smarto_analytics_health', 'smarto_analytics_bar', 'smarto_analytics_bar_posts', 'smarto_analytics_widget', 'smarto_analytics_install_retry', 'smarto_analytics_google_token' ) as $transient ) {
		delete_transient( $transient );
	}
	delete_post_meta_by_key( '_smarto_analytics_views_30d' );
	delete_post_meta_by_key( '_smarto_analytics_views_total' );
	delete_metadata( 'user', 0, 'smarto_analytics_alerts_seen', '', true );
	delete_metadata( 'user', 0, 'smarto_analytics_prefs', '', true );

	// Our keys on posts and orders (visit id, page exclusion, Google Analytics ids and sent marks),
	// in the posts table and in WooCommerce's order tables.
	delete_post_meta_by_key( '_smarto_analytics_exclude' );
	$like = $wpdb->esc_like( '_smarto_analytics_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removes only our own keys on uninstall.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $like ) );
	// Order meta tables of WooCommerce, Easy Digital Downloads, GiveWP, MemberPress and Restrict Content.
	foreach ( array( 'wc_orders_meta', 'edd_ordermeta', 'give_donationmeta', 'mepr_transaction_meta', 'rcp_payment_meta' ) as $smarto_analytics_meta_table ) {
		$orders_meta = $wpdb->prefix . $smarto_analytics_meta_table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one check on uninstall.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders_meta ) ) ) === $orders_meta ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removes only our own keys on uninstall.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $orders_meta, $like ) );
		}
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $smarto_analytics_site ) {
		switch_to_blog( $smarto_analytics_site );
		smarto_analytics_uninstall_site();
		restore_current_blog();
	}
} else {
	smarto_analytics_uninstall_site();
}
