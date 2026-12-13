<?php
/**
 * Per-user dashboard choices: saved reports, hidden columns, the checklist.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Data\Intervals;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stored in one user meta array, so each person keeps their own reports and
 * columns on every device. Every key is cleaned on save.
 */
final class Prefs {

	const META      = 'smarto_analytics_prefs';
	const KEYS      = array( 'saved', 'columns', 'checklist', 'dashboard', 'links' );
	const MAX_SAVED = 50;

	/** Overview cards, in their default order. */
	const CARDS = array( 'pages', 'sources', 'countries', 'devices', 'browsers', 'returning', 'landing', 'campaigns', 'notes', 'bots' );

	/**
	 * Choices of a user, with empty defaults.
	 *
	 * @param int $user_id User id, 0 for the current user.
	 * @return array
	 */
	public static function get( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$saved   = $user_id ? get_user_meta( $user_id, self::META, true ) : array();
		$saved   = is_array( $saved ) ? $saved : array();
		return array(
			'saved'     => isset( $saved['saved'] ) && is_array( $saved['saved'] ) ? array_values( $saved['saved'] ) : array(),
			'columns'   => isset( $saved['columns'] ) && is_array( $saved['columns'] ) ? $saved['columns'] : array(),
			'dashboard' => isset( $saved['dashboard'] ) && is_array( $saved['dashboard'] ) ? $saved['dashboard'] : array(),
			'links'     => isset( $saved['links'] ) && is_array( $saved['links'] ) ? array_values( $saved['links'] ) : array(),
			'checklist' => array_merge(
				array(
					'hidden' => 0,
					'done'   => array(),
				),
				isset( $saved['checklist'] ) && is_array( $saved['checklist'] ) ? $saved['checklist'] : array()
			),
		);
	}

	/**
	 * Cleans and stores one key.
	 *
	 * @param string $key     saved, columns or checklist.
	 * @param mixed  $value   Raw value.
	 * @param int    $user_id User id, 0 for the current user.
	 * @return mixed|\WP_Error The stored value.
	 */
	public static function set( $key, $value, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id || ! in_array( $key, self::KEYS, true ) ) {
			return new \WP_Error( 'smarto_analytics_prefs', __( 'This choice cannot be saved.', 'smarto-analytics' ), array( 'status' => 400 ) );
		}
		$method = 'clean_' . $key;
		$clean  = self::$method( is_array( $value ) ? $value : array() );
		$all    = get_user_meta( $user_id, self::META, true );
		$all    = is_array( $all ) ? $all : array();

		$all[ $key ] = $clean;
		update_user_meta( $user_id, self::META, $all );
		return $clean;
	}

	/**
	 * Saved reports: screen, tab, dates, interval, compare and filters.
	 *
	 * @param array $list Raw list.
	 * @return array[]
	 */
	private static function clean_saved( array $list ) {
		$out = array();
		$ids = array();
		foreach ( array_slice( $list, 0, self::MAX_SAVED ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$id     = substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $item['id'] ?? '' ) ) ), 0, 20 );
			$name   = mb_substr( trim( sanitize_text_field( (string) ( $item['name'] ?? '' ) ) ), 0, 80 );
			$screen = sanitize_key( (string) ( $item['screen'] ?? '' ) );
			if ( '' === $id || '' === $name || isset( $ids[ $id ] ) || ! in_array( $screen, Report::SCREENS, true ) ) {
				continue;
			}
			$ids[ $id ] = true;
			$range      = in_array( $item['range'] ?? '', Report::RANGES, true ) ? $item['range'] : '7d';
			$from       = (string) ( $item['from'] ?? '' );
			$to         = (string) ( $item['to'] ?? '' );
			$out[]      = array(
				'id'       => $id,
				'name'     => $name,
				'screen'   => $screen,
				'tab'      => sanitize_key( (string) ( $item['tab'] ?? '' ) ),
				'range'    => $range,
				'from'     => 'custom' === $range && Report::valid_date( $from ) ? $from : '',
				'to'       => 'custom' === $range && Report::valid_date( $to ) ? $to : '',
				'interval' => in_array( $item['interval'] ?? '', Intervals::CHOICES, true ) ? $item['interval'] : 'auto',
				'compare'  => empty( $item['compare'] ) ? 0 : 1,
				'filters'  => self::clean_filters( isset( $item['filters'] ) && is_array( $item['filters'] ) ? $item['filters'] : array() ),
				'favorite' => empty( $item['favorite'] ) ? 0 : 1,
			);
		}
		return $out;
	}

	/**
	 * Filters in the dashboard's own form: key => { op, values }.
	 *
	 * @param array $filters Raw filters.
	 * @return array
	 */
	private static function clean_filters( array $filters ) {
		$out = array();
		foreach ( array_slice( $filters, 0, 20, true ) as $key => $filter ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || ! is_array( $filter ) ) {
				continue;
			}
			$values = array();
			foreach ( array_slice( (array) ( $filter['values'] ?? array() ), 0, 20 ) as $value ) {
				$value = mb_substr( sanitize_text_field( (string) $value ), 0, 200 );
				if ( '' !== $value ) {
					$values[] = $value;
				}
			}
			if ( $values ) {
				$out[ $key ] = array(
					'op'     => in_array( $filter['op'] ?? '', array( 'is', 'not', 'has' ), true ) ? $filter['op'] : 'is',
					'values' => $values,
				);
			}
		}
		return $out;
	}

	/**
	 * Hidden columns: table key => column keys.
	 *
	 * @param array $columns Raw map.
	 * @return array
	 */
	private static function clean_columns( array $columns ) {
		$out = array();
		foreach ( array_slice( $columns, 0, 100, true ) as $table => $hidden ) {
			$table = substr( preg_replace( '/[^a-z0-9_.\-]/', '', strtolower( (string) $table ) ), 0, 60 );
			$keys  = array_values( array_filter( array_map( 'sanitize_key', array_slice( (array) $hidden, 0, 20 ) ) ) );
			if ( '' !== $table && $keys ) {
				$out[ $table ] = $keys;
			}
		}
		return $out;
	}

	/**
	 * Overview cards: their order and the hidden ones.
	 *
	 * @param array $value Raw value.
	 * @return array
	 */
	private static function clean_dashboard( array $value ) {
		$order  = array_values( array_unique( array_intersect( array_map( 'sanitize_key', (array) ( $value['order'] ?? array() ) ), self::CARDS ) ) );
		$hidden = array_values( array_unique( array_intersect( array_map( 'sanitize_key', (array) ( $value['hidden'] ?? array() ) ), self::CARDS ) ) );
		return array(
			'order'  => $order,
			'hidden' => $hidden,
		);
	}

	/**
	 * Campaign links built on the Campaign links screen.
	 *
	 * @param array $list Raw list.
	 * @return array[]
	 */
	private static function clean_links( array $list ) {
		$out = array();
		foreach ( array_slice( $list, 0, self::MAX_SAVED ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$url = esc_url_raw( (string) ( $item['url'] ?? '' ), array( 'http', 'https' ) );
			if ( '' === $url || strlen( $url ) > 2000 ) {
				continue;
			}
			$out[] = array(
				'id'       => substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $item['id'] ?? '' ) ) ), 0, 20 ),
				'url'      => $url,
				'campaign' => mb_substr( sanitize_text_field( (string) ( $item['campaign'] ?? '' ) ), 0, 200 ),
				'source'   => mb_substr( sanitize_text_field( (string) ( $item['source'] ?? '' ) ), 0, 200 ),
				'medium'   => mb_substr( sanitize_text_field( (string) ( $item['medium'] ?? '' ) ), 0, 200 ),
				'created'  => Report::valid_date( (string) ( $item['created'] ?? '' ) ) ? $item['created'] : wp_date( 'Y-m-d' ),
			);
		}
		return $out;
	}

	/**
	 * Setup checklist: hidden, and the steps marked done by hand.
	 *
	 * @param array $value Raw value.
	 * @return array
	 */
	private static function clean_checklist( array $value ) {
		return array(
			'hidden' => empty( $value['hidden'] ) ? 0 : 1,
			'done'   => array_values( array_intersect( Checklist::MANUAL, array_map( 'sanitize_key', (array) ( $value['done'] ?? array() ) ) ) ),
		);
	}
}
