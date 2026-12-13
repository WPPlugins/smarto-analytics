<?php
/**
 * Shop reports: funnel, products, abandonment, coupons, refunds, places and times.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

use WPSmarto\Analytics\Core\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the orders, order items and shop events tables directly. Orders are
 * kept for good; product views, carts and checkouts are visit details and
 * follow the raw data retention.
 */
final class Shop {

	/**
	 * Runs a prepared query (table names come from Store).
	 *
	 * @param string $sql  SQL with placeholders.
	 * @param array  $args Values.
	 * @return array
	 */
	private static function rows( $sql, array $args ) {
		global $wpdb;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed fragments and plugin table names; values prepared.
		$result = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		return is_array( $result ) ? $result : array();
	}

	/**
	 * UTC bounds of a local date range.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array{0:string,1:string}
	 */
	private static function bounds( $from, $to ) {
		return Store::utc_bounds( $from, $to );
	}

	/**
	 * Every shop report for a range.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array
	 */
	public static function report( $from, $to ) {
		return array(
			'summary'     => self::summary( $from, $to ),
			'funnel'      => self::funnel( $from, $to ),
			'products'    => self::products( $from, $to ),
			'abandonment' => self::abandonment( $from, $to ),
			'coupons'     => self::coupons( $from, $to ),
			'refunds'     => self::refunds( $from, $to ),
			'countries'   => self::countries( $from, $to ),
			'heatmap'     => self::heatmap( $from, $to ),
			'timing'      => self::timing( $from, $to ),
		);
	}

	/**
	 * Totals: refunds, customers, items.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array
	 */
	public static function summary( $from, $to ) {
		list( $a, $b ) = self::bounds( $from, $to );
		$row           = self::rows( "SELECT SUM(status = 'paid') AS orders, SUM(IF(status = 'paid', total, 0)) AS revenue, SUM(refunded) AS refunded, SUM(refunded > 0) AS refund_orders, SUM(status = 'paid' AND new_customer = 1) AS new_customers, SUM(status = 'paid' AND new_customer = 0) AS returning_customers, SUM(IF(status = 'paid', item_count, 0)) AS items FROM " . Store::table( 'orders' ) . " WHERE status IN ('paid', 'refunded') AND created_at >= %s AND created_at < %s", array( $a, $b ) );
		return array_map( 'intval', $row ? $row[0] : array() );
	}

	/**
	 * Visits, product views, carts, checkouts and purchases (visits at each step).
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array
	 */
	public static function funnel( $from, $to ) {
		list( $a, $b ) = self::bounds( $from, $to );
		$out           = array(
			'visits'      => 0,
			'view_item'   => 0,
			'add_to_cart' => 0,
			'checkout'    => 0,
			'purchase'    => 0,
		);
		$visits        = self::rows( 'SELECT COUNT(*) AS n FROM ' . Store::table( 'visits' ) . ' WHERE started_at >= %s AND started_at < %s', array( $a, $b ) );
		$out['visits'] = (int) ( $visits[0]['n'] ?? 0 );
		foreach ( self::rows( "SELECT type, COUNT(DISTINCT visit_id) AS n FROM " . Store::table( 'events' ) . " WHERE type IN ('view_item', 'add_to_cart', 'checkout') AND visit_id <> '' AND created_at >= %s AND created_at < %s GROUP BY type", array( $a, $b ) ) as $r ) {
			$out[ $r['type'] ] = (int) $r['n'];
		}
		$bought          = self::rows( "SELECT COUNT(DISTINCT visit_id) AS n FROM " . Store::table( 'orders' ) . " WHERE status = 'paid' AND visit_id <> '' AND created_at >= %s AND created_at < %s", array( $a, $b ) );
		$out['purchase'] = (int) ( $bought[0]['n'] ?? 0 );
		return $out;
	}

	/**
	 * Products: views, carts, units sold, revenue and refunds.
	 *
	 * @param string $from  Local date.
	 * @param string $to    Local date.
	 * @param int    $limit Rows.
	 * @return array
	 */
	public static function products( $from, $to, $limit = 50 ) {
		list( $a, $b ) = self::bounds( $from, $to );
		$sold          = self::rows( "SELECT i.product_id, MAX(i.name) AS name, SUM(IF(o.status = 'paid', i.quantity, 0)) AS units, SUM(IF(o.status = 'paid', i.total - i.refunded, 0)) AS revenue, SUM(i.refunded) AS refunded, COUNT(DISTINCT IF(o.status = 'paid', o.order_ref, NULL)) AS orders FROM " . Store::table( 'order_items' ) . ' i JOIN ' . Store::table( 'orders' ) . " o ON o.source = i.source AND o.order_ref = i.order_ref WHERE o.status IN ('paid', 'refunded') AND o.created_at >= %s AND o.created_at < %s GROUP BY i.product_id", array( $a, $b ) );
		$seen          = self::rows( "SELECT detail AS product_id, MAX(label) AS name, SUM(type = 'view_item') AS views, SUM(type = 'add_to_cart') AS carts FROM " . Store::table( 'events' ) . " WHERE type IN ('view_item', 'add_to_cart') AND created_at >= %s AND created_at < %s GROUP BY detail", array( $a, $b ) );

		$by = array();
		foreach ( $sold as $r ) {
			$by[ $r['product_id'] ] = array(
				'label'    => (string) $r['product_id'],
				'title'    => (string) $r['name'],
				'views'    => 0,
				'carts'    => 0,
				'units'    => (int) $r['units'],
				'orders'   => (int) $r['orders'],
				'value'    => (int) $r['revenue'],
				'refunded' => (int) $r['refunded'],
			);
		}
		foreach ( $seen as $r ) {
			$key = (string) $r['product_id'];
			if ( '' === $key || 'checkout' === $key ) {
				continue;
			}
			if ( ! isset( $by[ $key ] ) ) {
				$by[ $key ] = array(
					'label'    => $key,
					'title'    => (string) $r['name'],
					'units'    => 0,
					'orders'   => 0,
					'value'    => 0,
					'refunded' => 0,
				);
			}
			$by[ $key ]['views'] = (int) $r['views'];
			$by[ $key ]['carts'] = (int) $r['carts'];
		}
		$rows = array_values( $by );
		usort(
			$rows,
			static function ( $x, $y ) {
				return array( $y['value'], $y['units'], $y['views'] ) <=> array( $x['value'], $x['units'], $x['views'] );
			}
		);
		return array_slice( $rows, 0, $limit );
	}

	/**
	 * Carts and checkouts that did not end in a purchase, and the value left behind.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array
	 */
	public static function abandonment( $from, $to ) {
		list( $a, $b ) = self::bounds( $from, $to );
		$events        = Store::table( 'events' );
		$orders        = Store::table( 'orders' );
		$bought        = "SELECT visit_id FROM {$orders} WHERE status = 'paid' AND visit_id <> ''";

		$carts = self::rows( "SELECT e.visit_id, SUM(IF(e.type = 'add_to_cart', e.value, 0)) - SUM(IF(e.type = 'remove_cart', e.value, 0)) AS value, SUM(e.type = 'add_to_cart') AS adds, MAX(e.type = 'checkout') AS checkout, e.visit_id IN ({$bought}) AS bought FROM {$events} e WHERE e.type IN ('add_to_cart', 'remove_cart', 'checkout') AND e.visit_id <> '' AND e.created_at >= %s AND e.created_at < %s GROUP BY e.visit_id", array( $a, $b ) );

		$out = array(
			'carts'               => 0,
			'abandoned'           => 0,
			'lost'                => 0,
			'checkouts'           => 0,
			'checkouts_abandoned' => 0,
		);
		foreach ( $carts as $r ) {
			$has_cart = (int) $r['adds'] > 0;
			if ( $has_cart ) {
				++$out['carts'];
			}
			if ( $r['checkout'] ) {
				++$out['checkouts'];
			}
			if ( (int) $r['bought'] ) {
				continue;
			}
			if ( $has_cart ) {
				++$out['abandoned'];
				$out['lost'] += max( 0, (int) $r['value'] );
			}
			if ( $r['checkout'] ) {
				++$out['checkouts_abandoned'];
			}
		}

		$out['products'] = self::rows( "SELECT e.detail AS label, MAX(e.label) AS title, COUNT(DISTINCT e.visit_id) AS carts, SUM(e.value) AS value FROM {$events} e WHERE e.type = 'add_to_cart' AND e.visit_id <> '' AND e.visit_id NOT IN ({$bought}) AND e.created_at >= %s AND e.created_at < %s GROUP BY e.detail ORDER BY carts DESC LIMIT 10", array( $a, $b ) );
		return $out;
	}

	/**
	 * Coupons used on paid orders.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array
	 */
	public static function coupons( $from, $to ) {
		list( $a, $b ) = self::bounds( $from, $to );
		$used          = self::rows( "SELECT coupon, COUNT(*) AS orders, SUM(total) AS value FROM " . Store::table( 'orders' ) . " WHERE status = 'paid' AND coupon <> '' AND created_at >= %s AND created_at < %s GROUP BY coupon ORDER BY orders DESC LIMIT 50", array( $a, $b ) );
		$applied       = self::rows( "SELECT LOWER(label) AS coupon, COUNT(DISTINCT visit_id) AS visits FROM " . Store::table( 'events' ) . " WHERE type = 'coupon' AND created_at >= %s AND created_at < %s GROUP BY coupon", array( $a, $b ) );
		$tries         = array_column( $applied, 'visits', 'coupon' );
		$out           = array();
		foreach ( $used as $r ) {
			$out[] = array(
				'label'   => (string) $r['coupon'],
				'orders'  => (int) $r['orders'],
				'value'   => (int) $r['value'],
				'applied' => (int) ( $tries[ strtolower( (string) $r['coupon'] ) ] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Refunds by product and by country.
	 *
	 * @param string $from Local date (order date).
	 * @param string $to   Local date.
	 * @return array
	 */
	public static function refunds( $from, $to ) {
		list( $a, $b ) = self::bounds( $from, $to );
		return array(
			'products'  => self::rows( "SELECT i.product_id AS label, MAX(i.name) AS title, SUM(i.refunded) AS value, COUNT(DISTINCT i.order_ref) AS orders FROM " . Store::table( 'order_items' ) . ' i JOIN ' . Store::table( 'orders' ) . " o ON o.source = i.source AND o.order_ref = i.order_ref WHERE i.refunded > 0 AND o.created_at >= %s AND o.created_at < %s GROUP BY i.product_id ORDER BY value DESC LIMIT 20", array( $a, $b ) ),
			'countries' => self::rows( "SELECT country AS label, SUM(refunded) AS value, COUNT(*) AS orders FROM " . Store::table( 'orders' ) . " WHERE refunded > 0 AND created_at >= %s AND created_at < %s GROUP BY country ORDER BY value DESC LIMIT 20", array( $a, $b ) ),
		);
	}

	/**
	 * Paid orders and revenue by the customer's country.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array
	 */
	public static function countries( $from, $to ) {
		list( $a, $b ) = self::bounds( $from, $to );
		return self::rows( "SELECT country AS label, COUNT(*) AS orders, SUM(total) AS value FROM " . Store::table( 'orders' ) . " WHERE status = 'paid' AND created_at >= %s AND created_at < %s GROUP BY country ORDER BY value DESC LIMIT 50", array( $a, $b ) );
	}

	/**
	 * Paid orders by local weekday (Monday first) and hour.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array 7 x 24 grid.
	 */
	public static function heatmap( $from, $to ) {
		list( $a, $b ) = self::bounds( $from, $to );
		$offset        = (int) Store::offset();
		$grid          = array_fill( 0, 7, array_fill( 0, 24, 0 ) );
		foreach ( self::rows( 'SELECT WEEKDAY(DATE_ADD(created_at, INTERVAL ' . $offset . ' SECOND)) AS d, HOUR(DATE_ADD(created_at, INTERVAL ' . $offset . " SECOND)) AS h, COUNT(*) AS n FROM " . Store::table( 'orders' ) . " WHERE status = 'paid' AND created_at >= %s AND created_at < %s GROUP BY d, h", array( $a, $b ) ) as $r ) {
			$grid[ (int) $r['d'] ][ (int) $r['h'] ] = (int) $r['n'];
		}
		return $grid;
	}

	/**
	 * Time from the start of the visit to the purchase, and pages seen first.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array buckets and average pages.
	 */
	public static function timing( $from, $to ) {
		list( $a, $b ) = self::bounds( $from, $to );
		$bucket        = "CASE WHEN m < 5 THEN 'lt5' WHEN m < 15 THEN '5-15' WHEN m < 30 THEN '15-30' WHEN m < 60 THEN '30-60' ELSE '60+' END";
		$rows          = self::rows( "SELECT {$bucket} AS label, COUNT(*) AS orders, SUM(pv) AS pages FROM (SELECT GREATEST(0, TIMESTAMPDIFF(MINUTE, v.started_at, o.created_at)) AS m, v.pageviews AS pv FROM " . Store::table( 'orders' ) . ' o JOIN ' . Store::table( 'visits' ) . " v ON v.visit_id = o.visit_id WHERE o.status = 'paid' AND o.visit_id <> '' AND o.created_at >= %s AND o.created_at < %s) t GROUP BY label", array( $a, $b ) );
		$orders        = array_sum( array_map( 'intval', wp_list_pluck( $rows, 'orders' ) ) );
		$pages         = array_sum( array_map( 'intval', wp_list_pluck( $rows, 'pages' ) ) );
		return array(
			'buckets'   => array_column( $rows, 'orders', 'label' ),
			'avg_pages' => $orders ? round( $pages / $orders, 1 ) : 0,
		);
	}
}
