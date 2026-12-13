<?php
/**
 * Database schema, activation and upgrades.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades the plugin tables. Schema changes only ever add.
 */
final class Installer {

	const DB_VERSION = '1.0.4';
	const CRON_HOOK  = 'smarto_analytics_hourly';

	/**
	 * Activation: tables, defaults, schedule.
	 */
	public static function activate() {
		self::install();
		if ( ! get_option( 'smarto_analytics_installed' ) ) {
			add_option( 'smarto_analytics_installed', gmdate( 'Y-m-d H:i:s' ), '', false );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Deactivation: stop the schedule, keep all data.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Runs on every load; installs when the stored schema version is older.
	 */
	public static function maybe_upgrade() {
		// A failed install leaves the version unsaved; try again at most once an hour.
		if ( get_option( 'smarto_analytics_db_version' ) !== self::DB_VERSION && ! get_transient( 'smarto_analytics_install_retry' ) ) {
			self::install();
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Creates or updates every table with dbDelta.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = Store::tables();

		$sql = array();

		$sql[] = "CREATE TABLE {$t['visits']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			visit_id char(16) NOT NULL,
			visitor char(32) NOT NULL,
			fingerprint char(32) NOT NULL DEFAULT '',
			started_at datetime NOT NULL,
			last_at datetime NOT NULL,
			pageviews smallint(5) unsigned NOT NULL DEFAULT 1,
			duration int(10) unsigned NOT NULL DEFAULT 0,
			entry_path varchar(255) NOT NULL DEFAULT '',
			exit_path varchar(255) NOT NULL DEFAULT '',
			referrer_host varchar(150) NOT NULL DEFAULT '',
			referrer_path varchar(190) NOT NULL DEFAULT '',
			channel varchar(20) NOT NULL DEFAULT 'direct',
			ai varchar(30) NOT NULL DEFAULT '',
			utm_source varchar(100) NOT NULL DEFAULT '',
			utm_medium varchar(100) NOT NULL DEFAULT '',
			utm_campaign varchar(100) NOT NULL DEFAULT '',
			utm_term varchar(100) NOT NULL DEFAULT '',
			utm_content varchar(100) NOT NULL DEFAULT '',
			country char(2) NOT NULL DEFAULT '',
			device varchar(10) NOT NULL DEFAULT '',
			browser varchar(32) NOT NULL DEFAULT '',
			os varchar(32) NOT NULL DEFAULT '',
			language varchar(10) NOT NULL DEFAULT '',
			screen_w smallint(5) unsigned NOT NULL DEFAULT 0,
			is_returning tinyint(1) unsigned NOT NULL DEFAULT 0,
			logged_in tinyint(1) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY visit_id (visit_id),
			KEY started_at (started_at),
			KEY visitor_last (visitor,last_at),
			KEY fingerprint_last (fingerprint,last_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['hits']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			view_id char(16) NOT NULL,
			visit_id char(16) NOT NULL,
			path varchar(255) NOT NULL DEFAULT '',
			title varchar(190) NOT NULL DEFAULT '',
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			duration int(10) unsigned NOT NULL DEFAULT 0,
			scroll tinyint(3) unsigned NOT NULL DEFAULT 0,
			lcp int(10) unsigned NOT NULL DEFAULT 0,
			inp int(10) unsigned NOT NULL DEFAULT 0,
			cls int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY view_id (view_id),
			KEY created_at (created_at),
			KEY visit_id (visit_id),
			KEY post_id (post_id),
			KEY path (path(160))
		) $charset;";

		$sql[] = "CREATE TABLE {$t['events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			visit_id char(16) NOT NULL DEFAULT '',
			view_id char(16) NOT NULL DEFAULT '',
			type varchar(16) NOT NULL,
			label varchar(255) NOT NULL DEFAULT '',
			detail varchar(190) NOT NULL DEFAULT '',
			path varchar(255) NOT NULL DEFAULT '',
			value bigint(20) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY type_created (type,created_at),
			KEY created_at (created_at),
			KEY visit_id (visit_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['orders']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(20) NOT NULL,
			order_ref varchar(64) NOT NULL,
			visit_id char(16) NOT NULL DEFAULT '',
			total bigint(20) NOT NULL DEFAULT 0,
			currency char(3) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT 'paid',
			refunded bigint(20) NOT NULL DEFAULT 0,
			coupon varchar(100) NOT NULL DEFAULT '',
			country char(2) NOT NULL DEFAULT '',
			new_customer tinyint(1) NOT NULL DEFAULT 0,
			item_count int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_ref (source,order_ref),
			KEY created_at (created_at),
			KEY visit_id (visit_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['order_items']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(20) NOT NULL,
			order_ref varchar(64) NOT NULL,
			product_id varchar(64) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			quantity int(10) unsigned NOT NULL DEFAULT 1,
			total bigint(20) NOT NULL DEFAULT 0,
			refunded bigint(20) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_product (source,order_ref,product_id),
			KEY created_at (created_at),
			KEY product_id (product_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['daily']} (
			date date NOT NULL,
			visitors int(10) unsigned NOT NULL DEFAULT 0,
			visits int(10) unsigned NOT NULL DEFAULT 0,
			pageviews int(10) unsigned NOT NULL DEFAULT 0,
			bounces int(10) unsigned NOT NULL DEFAULT 0,
			duration bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (date)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['daily_dim']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			date date NOT NULL,
			dim varchar(20) NOT NULL,
			label varchar(255) NOT NULL DEFAULT '',
			label_hash char(32) NOT NULL,
			visitors int(10) unsigned NOT NULL DEFAULT 0,
			visits int(10) unsigned NOT NULL DEFAULT 0,
			pageviews int(10) unsigned NOT NULL DEFAULT 0,
			bounces int(10) unsigned NOT NULL DEFAULT 0,
			duration bigint(20) unsigned NOT NULL DEFAULT 0,
			value bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY date_dim_label (date,dim,label_hash),
			KEY dim_date (dim,date)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['bot_daily']} (
			date date NOT NULL,
			kind varchar(20) NOT NULL,
			label varchar(60) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (date,kind,label)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['bot_pages']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			date date NOT NULL,
			kind varchar(20) NOT NULL,
			label varchar(60) NOT NULL,
			path varchar(255) NOT NULL DEFAULT '',
			path_hash char(32) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY date_label_path (date,label,path_hash),
			KEY date_kind (date,kind)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['notes']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			note_date date NOT NULL,
			kind varchar(20) NOT NULL DEFAULT 'manual',
			text varchar(255) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ref varchar(100) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY note_date (note_date),
			KEY kind_id (kind,id),
			KEY ref (ref)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		// Only a complete schema counts as installed, so a table the database refused is created on a later load.
		if ( self::missing_tables() ) {
			set_transient( 'smarto_analytics_install_retry', 1, HOUR_IN_SECONDS );
			return;
		}
		delete_transient( 'smarto_analytics_install_retry' );
		update_option( 'smarto_analytics_db_version', self::DB_VERSION, false );
	}

	/**
	 * Plugin tables that do not exist.
	 *
	 * @return array
	 */
	public static function missing_tables() {
		global $wpdb;
		$missing = array();
		foreach ( Store::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check.
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				$missing[] = $table;
			}
		}
		return $missing;
	}
}
