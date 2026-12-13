<?php
/**
 * The visit behind an order, for order screens of every store.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows where the buyer came from and the pages they saw before buying.
 */
final class Order_Journey {

	/**
	 * The visit and its pages.
	 *
	 * @param string $visit_id Visit id.
	 * @return array|null visit row and pages.
	 */
	public static function data( $visit_id ) {
		global $wpdb;
		if ( '' === $visit_id ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one visit.
		$visit = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE visit_id = %s', Store::table( 'visits' ), $visit_id ), ARRAY_A );
		if ( ! $visit ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- pages of one visit.
		$pages = $wpdb->get_results( $wpdb->prepare( 'SELECT path, title, created_at, duration FROM %i WHERE visit_id = %s ORDER BY created_at ASC, id ASC LIMIT 100', Store::table( 'hits' ), $visit_id ), ARRAY_A );
		return array(
			'visit' => $visit,
			'pages' => (array) $pages,
		);
	}

	/**
	 * Prints the journey box content.
	 *
	 * @param string $visit_id Visit id saved on the order.
	 */
	public static function render( $visit_id ) {
		$data = self::data( (string) $visit_id );
		if ( ! $data ) {
			echo '<p>' . esc_html__( 'No visit is linked to this order. Orders added by hand, by excluded users, or older than the detailed data kept in Analytics settings have none.', 'smarto-analytics' ) . '</p>';
			return;
		}
		$v        = $data['visit'];
		$channels = Admin::channel_labels();
		$source   = '' !== $v['ai'] ? $v['ai'] : ( '' !== $v['referrer_host'] ? $v['referrer_host'] : ( $channels[ $v['channel'] ] ?? $v['channel'] ) );
		if ( '' !== $v['utm_campaign'] ) {
			/* translators: %s: campaign name. */
			$source .= ' · ' . sprintf( __( 'campaign %s', 'smarto-analytics' ), $v['utm_campaign'] );
		}
		$rows = array(
			__( 'Came from', 'smarto-analytics' )   => $source,
			__( 'Landing page', 'smarto-analytics' ) => $v['entry_path'],
			__( 'Device', 'smarto-analytics' )       => trim( $v['device'] . ', ' . $v['browser'] . ', ' . $v['os'], ', ' ),
			__( 'Country', 'smarto-analytics' )      => '' !== $v['country'] ? $v['country'] : '-',
			__( 'Visit started', 'smarto-analytics' ) => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $v['started_at'] . ' UTC' ) ),
		);
		echo '<dl class="sa-journey">';
		foreach ( $rows as $label => $value ) {
			echo '<dt style="font-weight:600;margin-top:6px">' . esc_html( $label ) . '</dt><dd style="margin:0">' . esc_html( (string) $value ) . '</dd>';
		}
		echo '</dl>';

		/* translators: %d: number of pages. */
		echo '<p style="font-weight:600;margin:12px 0 4px">' . esc_html( sprintf( _n( '%d page before buying', '%d pages before buying', count( $data['pages'] ), 'smarto-analytics' ), count( $data['pages'] ) ) ) . '</p><ol style="margin:0 0 0 18px">';
		foreach ( $data['pages'] as $page ) {
			$secs = (int) $page['duration'];
			$time = $secs > 0 ? ( $secs >= 60 ? floor( $secs / 60 ) . 'm ' . ( $secs % 60 ) . 's' : $secs . 's' ) : '';
			echo '<li style="margin:2px 0"><span>' . esc_html( '' !== $page['title'] ? $page['title'] : $page['path'] ) . '</span>' . ( '' !== $time ? ' <span style="color:#646970">(' . esc_html( $time ) . ')</span>' : '' ) . '</li>';
		}
		echo '</ol>';
	}
}
