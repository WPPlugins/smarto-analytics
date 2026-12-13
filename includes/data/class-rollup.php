<?php
/**
 * Daily summaries.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

use WPSmarto\Analytics\Core\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Summarizes each finished local day into the daily tables. Safe to run
 * again: a day's rows are replaced, never added twice.
 */
final class Rollup {

	const MARKER   = 'smarto_analytics_rollup_through';
	const LOCK     = 'smarto_analytics_rollup_lock';
	const MAX_DAYS = 180;
	const BUDGET   = 20;

	/**
	 * Daily row cap per breakdown; the rest is folded into "(other)".
	 */
	const CAPS = array(
		'page'    => 2000,
		'post'    => 5000,
		'entry'   => 1000,
		'exit'    => 1000,
		'ai_page' => 500,
	);

	const DEFAULT_CAP = 500;

	/**
	 * Last summarized local date, or ''.
	 *
	 * @return string
	 */
	public static function through() {
		return (string) get_option( self::MARKER, '' );
	}

	/**
	 * Summarizes pending days (oldest first, a few per run).
	 *
	 * @return int Days summarized.
	 */
	public static function run() {
		if ( get_transient( self::LOCK ) ) {
			return 0;
		}
		set_transient( self::LOCK, 1, 10 * MINUTE_IN_SECONDS );

		$done  = 0;
		$start = microtime( true );
		try {
			$redo = (array) get_option( 'smarto_analytics_resummarize', array() );
			if ( $redo ) {
				delete_option( 'smarto_analytics_resummarize' );
				foreach ( array_slice( $redo, 0, 31 ) as $date ) {
					if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) && $date <= self::through() ) {
						self::summarize( $date );
					}
				}
			}

			$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
			$next      = self::first_pending();
			while ( '' !== $next && $next <= $yesterday && $done < self::MAX_DAYS && ( microtime( true ) - $start ) < self::BUDGET ) {
				self::summarize( $next );
				update_option( self::MARKER, $next, false );
				$next = gmdate( 'Y-m-d', strtotime( $next . ' +1 day' ) );
				++$done;
			}
		} finally {
			delete_transient( self::LOCK );
		}
		return $done;
	}

	/**
	 * First day that still needs a summary.
	 *
	 * @return string
	 */
	private static function first_pending() {
		global $wpdb;
		$through = self::through();
		if ( '' !== $through ) {
			return gmdate( 'Y-m-d', strtotime( $through . ' +1 day' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- first run only.
		$first = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(started_at) FROM %i', Store::table( 'visits' ) ) );
		if ( ! $first ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- first run only.
			$first = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(created_at) FROM %i', Store::table( 'orders' ) ) );
		}
		return $first ? Store::local_date( $first ) : '';
	}

	/**
	 * Replaces one day's summary rows.
	 *
	 * @param string $date Local Y-m-d.
	 */
	public static function summarize( $date ) {
		global $wpdb;

		list( $from, $to ) = Store::utc_bounds( $date, $date );
		$result            = Aggregator::compute( $from, $to );
		$day               = $result[ $date ] ?? array();

		$daily = Store::table( 'daily' );
		$dim_t = Store::table( 'daily_dim' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- summary rebuild.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE date = %s', $daily, $date ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- summary rebuild.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE date = %s', $dim_t, $date ) );

		$t = $day['totals'] ?? array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- summary write.
		$wpdb->insert(
			$daily,
			array(
				'date'      => $date,
				'visitors'  => (int) ( $t['visitors'] ?? 0 ),
				'visits'    => (int) ( $t['visits'] ?? 0 ),
				'pageviews' => (int) ( $t['pageviews'] ?? 0 ),
				'bounces'   => (int) ( $t['bounces'] ?? 0 ),
				'duration'  => (int) ( $t['duration'] ?? 0 ),
			)
		);

		$titles  = $day['titles'] ?? array();
		$details = $day['details'] ?? array();
		$rows    = array();
		foreach ( (array) ( $day['dims'] ?? array() ) as $dim => $labels ) {
			foreach ( self::cap( $dim, $labels ) as $label => $r ) {
				$label = (string) $label;
				// Page titles and event details ride along in the label as "label\textra" so reports keep them after raw rows expire.
				$extra  = 'page' === $dim ? ( $titles[ $label ] ?? '' ) : ( $details[ $dim ][ $label ] ?? '' );
				$stored = '' !== $extra ? $label . "\t" . $extra : $label;
				$rows[] = array( $date, $dim, mb_substr( $stored, 0, 255 ), md5( $label ), $r[0], $r[1], $r[2], $r[3], $r[4], $r[5] );
			}
		}

		foreach ( array_chunk( $rows, 200 ) as $chunk ) {
			$values = array();
			$args   = array( $dim_t );
			foreach ( $chunk as $row ) {
				$values[] = '(%s, %s, %s, %s, %d, %d, %d, %d, %d, %d)';
				$args     = array_merge( $args, $row );
			}
			$sql = 'INSERT IGNORE INTO %i (date, dim, label, label_hash, visitors, visits, pageviews, bounces, duration, value) VALUES ' . implode( ', ', $values );
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk insert built from fixed placeholders.
			$wpdb->query( $wpdb->prepare( $sql, $args ) );
		}
	}

	/**
	 * Keeps the top rows of a breakdown and folds the rest into "(other)".
	 *
	 * @param string $dim    Dimension.
	 * @param array  $labels Label => row.
	 * @return array
	 */
	private static function cap( $dim, array $labels ) {
		$cap = self::CAPS[ $dim ] ?? self::DEFAULT_CAP;
		if ( count( $labels ) <= $cap ) {
			return $labels;
		}
		uasort(
			$labels,
			static function ( $a, $b ) {
				return ( $b[2] + $b[1] ) <=> ( $a[2] + $a[1] );
			}
		);
		$keep  = array_slice( $labels, 0, $cap, true );
		$other = array( 0, 0, 0, 0, 0, 0 );
		foreach ( array_slice( $labels, $cap, null, true ) as $r ) {
			foreach ( $r as $i => $v ) {
				$other[ $i ] += $v;
			}
		}
		$keep['(other)'] = $other;
		return $keep;
	}

	/**
	 * Forgets all summaries so they are rebuilt from raw rows still kept.
	 * Days older than the raw retention keep their summaries.
	 */
	public static function rebuild_recent() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- maintenance.
		$first = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(started_at) FROM %i', Store::table( 'visits' ) ) );
		if ( ! $first ) {
			return;
		}
		$date = Store::local_date( $first );
		update_option( self::MARKER, gmdate( 'Y-m-d', strtotime( $date . ' -1 day' ) ), false );
	}
}
