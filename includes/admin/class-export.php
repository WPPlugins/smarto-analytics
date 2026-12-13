<?php
/**
 * CSV export.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Store;
use WPSmarto\Analytics\Data\Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Streams visits, pageviews, events or daily totals as CSV in batches.
 */
final class Export {

	const ACTION = 'smarto_analytics_export';
	const BATCH  = 2000;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'download' ) );
	}

	/**
	 * Sends the file.
	 */
	public static function download() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export analytics data.', 'smarto-analytics' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$kind              = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'daily';
		$from              = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to                = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		list( $from, $to ) = Report::dates( 'custom', $from, $to );

		if ( ! in_array( $kind, array( 'daily', 'visits', 'pageviews', 'events' ), true ) ) {
			$kind = 'daily';
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="smarto-analytics-' . $kind . '-' . $from . '-' . $to . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to the browser.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for spreadsheet apps.

		$method = 'export_' . $kind;
		self::$method( $out, $from, $to );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming to the browser.
		exit;
	}

	/**
	 * One CSV line with spreadsheet formula injection guarded.
	 *
	 * @param resource $out  Stream.
	 * @param array    $row  Values.
	 */
	private static function line( $out, array $row ) {
		$row = array_map(
			static function ( $value ) {
				$value = (string) $value;
				return ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) ? "'" . $value : $value;
			},
			$row
		);
		fputcsv( $out, $row, ',', '"', '\\' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- streaming to the browser.
	}

	/**
	 * Daily totals.
	 *
	 * @param resource $out  Stream.
	 * @param string   $from From.
	 * @param string   $to   To.
	 */
	private static function export_daily( $out, $from, $to ) {
		self::line( $out, array( 'date', 'visitors', 'visits', 'pageviews', 'bounce_rate', 'avg_visit_seconds' ) );
		$data = Query::totals( $from, $to );
		foreach ( $data['days'] as $date => $d ) {
			$visits = max( 1, (int) $d['visits'] );
			self::line( $out, array( $date, $d['visitors'], $d['visits'], $d['pageviews'], $d['visits'] ? round( 100 * $d['bounces'] / $visits, 1 ) : 0, $d['visits'] ? round( $d['duration'] / $visits ) : 0 ) );
		}
	}

	/**
	 * Batched keyset export of a raw table.
	 *
	 * @param resource $out     Stream.
	 * @param string   $table   Short table name.
	 * @param string   $time    Time column.
	 * @param array    $columns Columns.
	 * @param string   $from    From.
	 * @param string   $to      To.
	 */
	private static function raw( $out, $table, $time, array $columns, $from, $to ) {
		global $wpdb;
		list( $start, $end ) = Store::utc_bounds( $from, $to );
		self::line( $out, $columns );
		$last = 0;
		$cols = implode( ', ', array_map( 'sanitize_key', $columns ) );
		do {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed column list, values prepared.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, {$cols} FROM %i WHERE id > %d AND %i >= %s AND %i < %s ORDER BY id LIMIT %d", Store::table( $table ), $last, $time, $start, $time, $end, self::BATCH ), ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$last = (int) $row['id'];
				unset( $row['id'] );
				self::line( $out, array_values( $row ) );
			}
			$fetched = is_array( $rows ) ? count( $rows ) : 0;
			if ( function_exists( 'flush' ) ) {
				flush();
			}
		} while ( self::BATCH === $fetched );
	}

	/**
	 * Visits.
	 *
	 * @param resource $out  Stream.
	 * @param string   $from From.
	 * @param string   $to   To.
	 */
	private static function export_visits( $out, $from, $to ) {
		self::raw( $out, 'visits', 'started_at', array( 'started_at', 'pageviews', 'duration', 'entry_path', 'exit_path', 'referrer_host', 'channel', 'ai', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'country', 'device', 'browser', 'os', 'language', 'screen_w', 'is_returning' ), $from, $to );
	}

	/**
	 * Pageviews.
	 *
	 * @param resource $out  Stream.
	 * @param string   $from From.
	 * @param string   $to   To.
	 */
	private static function export_pageviews( $out, $from, $to ) {
		self::raw( $out, 'hits', 'created_at', array( 'created_at', 'path', 'title', 'post_id', 'duration', 'scroll', 'lcp', 'inp', 'cls' ), $from, $to );
	}

	/**
	 * Events.
	 *
	 * @param resource $out  Stream.
	 * @param string   $from From.
	 * @param string   $to   To.
	 */
	private static function export_events( $out, $from, $to ) {
		self::raw( $out, 'events', 'created_at', array( 'created_at', 'type', 'label', 'detail', 'path' ), $from, $to );
	}
}
