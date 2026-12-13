<?php
/**
 * Notes on the stats: written by people, added on site changes, or raised as alerts.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Notes;

use WPSmarto\Analytics\Core\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A note belongs to a local date, so it lands on that day in every chart.
 * Alerts are notes of kind "alert"; each user has a "seen up to" marker for them.
 */
final class Notes {

	const KINDS = array( 'manual', 'content', 'plugin', 'theme', 'core', 'alert' );

	const SEEN_META = 'smarto_analytics_alerts_seen';

	/** Alerts older than this are not shown as new. */
	const ALERT_DAYS = 14;

	const MAX_TEXT = 255;

	/**
	 * Adds a note. A note with a reference that already exists is skipped.
	 *
	 * @param array $args date (local Y-m-d, default today), kind, text, user_id, ref.
	 * @return int New id, or 0 when skipped.
	 */
	public static function add( array $args ) {
		global $wpdb;
		$kind = in_array( $args['kind'] ?? '', self::KINDS, true ) ? $args['kind'] : 'manual';
		$text = mb_substr( trim( sanitize_text_field( (string) ( $args['text'] ?? '' ) ) ), 0, self::MAX_TEXT );
		$date = isset( $args['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args['date'] ) ? $args['date'] : Store::today();
		$ref  = mb_substr( (string) ( $args['ref'] ?? '' ), 0, 100 );
		if ( '' === $text ) {
			return 0;
		}
		$table = Store::table( 'notes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- duplicate check.
		if ( '' !== $ref && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE ref = %s LIMIT 1', $table, $ref ) ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- note write.
		$wpdb->insert(
			$table,
			array(
				'note_date'  => $date,
				'kind'       => $kind,
				'text'       => $text,
				'user_id'    => (int) ( $args['user_id'] ?? 0 ),
				'ref'        => $ref,
				'created_at' => Store::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Notes of a date range, oldest first.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array
	 */
	public static function between( $from, $to ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- report read.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, note_date, kind, text, user_id, created_at FROM %i WHERE note_date BETWEEN %s AND %s ORDER BY note_date ASC, id ASC LIMIT 500', Store::table( 'notes' ), $from, $to ), ARRAY_A );
		return array_map( array( __CLASS__, 'shape' ), (array) $rows );
	}

	/**
	 * One note for the dashboard.
	 *
	 * @param array $r Row.
	 * @return array
	 */
	private static function shape( array $r ) {
		$user = (int) $r['user_id'] ? get_userdata( (int) $r['user_id'] ) : null;
		return array(
			'id'        => (int) $r['id'],
			'date'      => (string) $r['note_date'],
			'hour'      => (int) wp_date( 'G', strtotime( $r['created_at'] . ' UTC' ) ),
			'kind'      => (string) $r['kind'],
			'text'      => (string) $r['text'],
			'author'    => $user ? $user->display_name : '',
			'canDelete' => self::can_delete( $r ),
		);
	}

	/**
	 * Whether the current user may delete a note: their own, or any with manage_options.
	 *
	 * @param array $r Row with user_id.
	 * @return bool
	 */
	private static function can_delete( array $r ) {
		return current_user_can( 'manage_options' ) || ( (int) $r['user_id'] && (int) $r['user_id'] === get_current_user_id() );
	}

	/**
	 * Deletes a note the current user may delete.
	 *
	 * @param int $id Note id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$table = Store::table( 'notes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- single read.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, user_id FROM %i WHERE id = %d', $table, (int) $id ), ARRAY_A );
		if ( ! $row || ! self::can_delete( $row ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- note delete.
		return (bool) $wpdb->delete( $table, array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Alerts the user has not seen yet, newest first.
	 *
	 * @param int $user_id User id.
	 * @param int $limit   Max rows.
	 * @return array
	 */
	public static function unread_alerts( $user_id, $limit = 10 ) {
		global $wpdb;
		$seen  = (int) get_user_meta( $user_id, self::SEEN_META, true );
		$since = gmdate( 'Y-m-d H:i:s', time() - self::ALERT_DAYS * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- small read.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, note_date, kind, text, user_id, created_at FROM %i WHERE kind = 'alert' AND id > %d AND created_at >= %s ORDER BY id DESC LIMIT %d", Store::table( 'notes' ), $seen, $since, (int) $limit ), ARRAY_A );
		return array_map( array( __CLASS__, 'shape' ), (array) $rows );
	}

	/**
	 * Number of unseen alerts (menu badge), once per request.
	 *
	 * @param int $user_id User id.
	 * @return int
	 */
	public static function unread_count( $user_id ) {
		global $wpdb;
		static $cache = array();
		if ( ! isset( $cache[ $user_id ] ) ) {
			$seen  = (int) get_user_meta( $user_id, self::SEEN_META, true );
			$since = gmdate( 'Y-m-d H:i:s', time() - self::ALERT_DAYS * DAY_IN_SECONDS );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- small count.
			$cache[ $user_id ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind = 'alert' AND id > %d AND created_at >= %s", Store::table( 'notes' ), $seen, $since ) );
		}
		return $cache[ $user_id ];
	}

	/**
	 * Marks every alert so far as seen by the user.
	 *
	 * @param int $user_id User id.
	 */
	public static function mark_seen( $user_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- small read.
		$max = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM %i WHERE kind = 'alert'", Store::table( 'notes' ) ) );
		update_user_meta( $user_id, self::SEEN_META, $max );
	}
}
