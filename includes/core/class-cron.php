<?php
/**
 * Hourly maintenance.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Core;

use WPSmarto\Analytics\Data\Query;
use WPSmarto\Analytics\Data\Rollup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Summaries, retention, post view counts, the summary email and alerts.
 * Each step is isolated so one failure never blocks the rest.
 */
final class Cron {

	const BATCH = 5000;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( Installer::CRON_HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Runs every step.
	 */
	public static function run() {
		$steps  = array(
			array( Rollup::class, 'run' ),
			array( __CLASS__, 'prune' ),
			array( __CLASS__, 'refresh_post_views' ),
			array( 'WPSmarto\\Analytics\\Admin\\Summary_Email', 'maybe_send' ),
			array( 'WPSmarto\\Analytics\\Alerts\\Alerts', 'run' ),
		);
		$errors = array();
		foreach ( $steps as $step ) {
			if ( ! is_callable( $step ) ) {
				continue;
			}
			try {
				call_user_func( $step );
			} catch ( \Throwable $e ) {
				$errors[] = $step[1] . ': ' . $e->getMessage();
			}
		}
		update_option(
			'smarto_analytics_cron',
			array(
				'time'   => time(),
				'errors' => $errors,
			),
			false
		);
	}

	/**
	 * Deletes raw rows past retention, in batches, never before they are summarized.
	 */
	public static function prune() {
		global $wpdb;

		$through = Rollup::through();
		if ( '' === $through ) {
			return;
		}
		$keep_from = min( Query::raw_start(), gmdate( 'Y-m-d', strtotime( $through . ' +1 day' ) ) );
		$cutoff    = Store::utc_bounds( $keep_from, $keep_from )[0];

		$targets = array(
			array( 'hits', 'created_at' ),
			array( 'events', 'created_at' ),
			array( 'visits', 'last_at' ),
		);
		foreach ( $targets as $target ) {
			for ( $i = 0; $i < 20; $i++ ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- batched retention delete.
				$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i < %s LIMIT %d', Store::table( $target[0] ), $target[1], $cutoff, self::BATCH ) );
				if ( $deleted < self::BATCH ) {
					break;
				}
			}
		}

		$bot_days = max( 7, (int) Options::get( 'retention_bots', 180 ) );
		$bot_cut  = wp_date( 'Y-m-d', time() - $bot_days * DAY_IN_SECONDS );
		foreach ( array( 'bot_daily', 'bot_pages' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- batched retention delete.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE date < %s LIMIT %d', Store::table( $table ), $bot_cut, self::BATCH * 4 ) );
		}
	}

	/**
	 * Stores 30-day and all-time views on each post for the posts list,
	 * shortcodes and popular posts.
	 */
	public static function refresh_post_views() {
		global $wpdb;

		$today  = Store::today();
		$recent = Query::post_views( wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), $today );
		$total  = Query::post_views( '2000-01-01', $today );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads our own meta in one query.
		$stored = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, meta_key, meta_value FROM %i WHERE meta_key IN (%s, %s)', $wpdb->postmeta, '_smarto_analytics_views_30d', '_smarto_analytics_views_total' ), ARRAY_A );
		$have   = array();
		foreach ( (array) $stored as $row ) {
			$have[ $row['meta_key'] ][ (int) $row['post_id'] ] = (int) $row['meta_value'];
		}

		$writes = 0;
		$sets   = array(
			'_smarto_analytics_views_30d'   => $recent,
			'_smarto_analytics_views_total' => $total,
		);
		foreach ( $sets as $key => $values ) {
			$old = $have[ $key ] ?? array();
			foreach ( $values as $post_id => $views ) {
				if ( $writes >= 3000 ) {
					return;
				}
				if ( ! isset( $old[ $post_id ] ) || $old[ $post_id ] !== $views ) {
					update_post_meta( $post_id, $key, $views );
					++$writes;
				}
			}
			foreach ( $old as $post_id => $views ) {
				if ( $views > 0 && ! isset( $values[ $post_id ] ) && $writes < 3000 ) {
					update_post_meta( $post_id, $key, 0 );
					++$writes;
				}
			}
		}
	}
}
