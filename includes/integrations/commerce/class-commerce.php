<?php
/**
 * Shared shop layer for every store integration.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Commerce;

use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Core\Store;
use WPSmarto\Analytics\Data\Rollup;
use WPSmarto\Analytics\Tracking\Bot_Detector;
use WPSmarto\Analytics\Tracking\Collector;
use WPSmarto\Analytics\Tracking\Exclusions;
use WPSmarto\Analytics\Tracking\Identity;
use WPSmarto\Analytics\Tracking\Recorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores write orders and shop events only through here, so every store gets
 * the same reports. A store adapter is one class in this folder with static
 * init(), active() and currency(), listed in STORES.
 */
final class Commerce {

	/**
	 * Supported stores, one class each in this folder.
	 */
	const STORES = array(
		WooCommerce::class,
		Easy_Digital_Downloads::class,
		Give::class,
		Lifterlms::class,
		Memberpress::class,
		Restrict_Content::class,
	);

	/**
	 * Shop events kept in the events table (not shown on the Events screen).
	 */
	const SHOP_TYPES = array( 'view_item', 'add_to_cart', 'remove_cart', 'checkout', 'coupon' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'before_woocommerce_init', array( WooCommerce::class, 'declare_compat' ) );
		if ( ! Options::get( 'track_woocommerce' ) ) {
			return;
		}
		foreach ( self::STORES as $store ) {
			if ( $store::active() ) {
				$store::init();
			}
		}
	}

	/**
	 * Whether any supported store is active.
	 *
	 * @return bool
	 */
	public static function active() {
		foreach ( self::STORES as $store ) {
			if ( $store::active() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Names of the active stores (for the settings screen).
	 *
	 * @return string[]
	 */
	public static function detected() {
		$names = array();
		foreach ( self::STORES as $store ) {
			if ( $store::active() ) {
				$names[] = $store::NAME;
			}
		}
		return $names;
	}

	/**
	 * Currency of the first active store, or of the latest order.
	 *
	 * @return array{code:string,decimals:int}
	 */
	public static function currency() {
		foreach ( self::STORES as $store ) {
			if ( $store::active() ) {
				return $store::currency();
			}
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one small read.
		$code = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT currency FROM %i ORDER BY id DESC LIMIT 1', Store::table( 'orders' ) ) );
		return array(
			'code'     => '' !== $code ? $code : 'USD',
			'decimals' => 2,
		);
	}

	/**
	 * Amount in minor units (cents).
	 *
	 * @param float $amount   Amount.
	 * @param int   $decimals Decimals of the currency.
	 * @return int
	 */
	public static function minor( $amount, $decimals = 2 ) {
		return (int) round( (float) $amount * pow( 10, (int) $decimals ) );
	}

	/**
	 * Whether a server-side shop event of this request may be counted: no bot,
	 * no excluded user or IP.
	 *
	 * @return bool
	 */
	public static function allowed() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return null === Bot_Detector::classify( $ua ) && ! Exclusions::user( get_current_user_id() ) && ! Exclusions::ip( Identity::ip() );
	}

	/**
	 * Records a shop event against the visitor's current visit and passes it on
	 * (Google Analytics). Runs in the visitor's own request.
	 *
	 * @param string $type     add_to_cart, remove_cart or coupon.
	 * @param string $id       Product id, or the coupon code.
	 * @param string $name     Product name, or the coupon code.
	 * @param float  $amount   Value of the event.
	 * @param int    $quantity Quantity.
	 */
	public static function shop_event( $type, $id, $name, $amount = 0.0, $quantity = 1 ) {
		if ( ! in_array( $type, self::SHOP_TYPES, true ) || ! self::allowed() ) {
			return;
		}
		$currency = self::currency();
		/**
		 * A shop event happened (add to cart, remove from cart, coupon).
		 *
		 * @param string $type Event type.
		 * @param array  $data id, name, value, quantity, currency.
		 */
		do_action(
			'smarto_analytics_shop_event',
			$type,
			array(
				'id'       => (string) $id,
				'name'     => (string) $name,
				'value'    => (float) $amount,
				'quantity' => max( 1, (int) $quantity ),
				'currency' => $currency['code'],
			)
		);

		$visit = Recorder::current_visit();
		if ( ! $visit ) {
			return;
		}
		$path = $visit->exit_path;
		if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$from = Collector::path_from_url( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) );
			if ( '' !== $from ) {
				$path = $from;
			}
		}
		Recorder::event( $visit->visit_id, '', $type, (string) $name, (string) $id, $path, self::minor( $amount, $currency['decimals'] ) );
	}

	/**
	 * The shop item of the page being shown (product page or checkout), for
	 * the tracker and Google Analytics.
	 *
	 * @return array|null t (view_item|checkout), id, n (name), v (value), items (for GA4).
	 */
	public static function page_item() {
		if ( ! Options::get( 'track_woocommerce' ) || is_admin() ) {
			return null;
		}
		/**
		 * Filters the shop item of the current page. Stores return
		 * [ 't' => 'view_item'|'checkout', 'id', 'n', 'v' (amount), 'items' ].
		 *
		 * @param array|null $item Item.
		 */
		$item = apply_filters( 'smarto_analytics_page_shop_item', null );
		return is_array( $item ) && in_array( $item['t'] ?? '', array( 'view_item', 'checkout' ), true ) ? $item : null;
	}

	/**
	 * Writes one order with its items. Status "paid" counts in revenue (net of
	 * partial refunds), "refunded" (fully refunded) only in the refund report,
	 * "void" nowhere. "total" is stored net of refunds.
	 *
	 * @param array $o source, ref, visit_id, total, refunded, currency, decimals, paid or status,
	 *                 created (timestamp), coupon, country, new_customer,
	 *                 items [ [ id, name, qty, total, refunded ] ].
	 */
	public static function save_order( array $o ) {
		global $wpdb;
		$decimals = (int) ( $o['decimals'] ?? 2 );
		$created  = ! empty( $o['created'] ) && (int) $o['created'] > 0 ? gmdate( 'Y-m-d H:i:s', (int) $o['created'] ) : Store::now();
		$refunded = max( 0, (float) ( $o['refunded'] ?? 0 ) );
		$items    = (array) ( $o['items'] ?? array() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- upsert of one order row.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (source, order_ref, visit_id, total, currency, status, refunded, coupon, country, new_customer, item_count, created_at) VALUES (%s, %s, %s, %d, %s, %s, %d, %s, %s, %d, %d, %s) ON DUPLICATE KEY UPDATE visit_id = IF(VALUES(visit_id) = \'\', visit_id, VALUES(visit_id)), total = VALUES(total), currency = VALUES(currency), status = VALUES(status), refunded = VALUES(refunded), coupon = VALUES(coupon), country = VALUES(country), new_customer = VALUES(new_customer), item_count = VALUES(item_count), created_at = IF(created_at < \'1971-01-01\', VALUES(created_at), created_at)',
				Store::table( 'orders' ),
				substr( (string) $o['source'], 0, 20 ),
				substr( (string) $o['ref'], 0, 64 ),
				substr( (string) ( $o['visit_id'] ?? '' ), 0, 16 ),
				max( 0, self::minor( (float) $o['total'] - $refunded, $decimals ) ),
				strtoupper( substr( (string) $o['currency'], 0, 3 ) ),
				isset( $o['status'] ) && in_array( $o['status'], array( 'paid', 'refunded', 'void' ), true ) ? $o['status'] : ( ! empty( $o['paid'] ) ? 'paid' : 'void' ),
				self::minor( $refunded, $decimals ),
				mb_substr( (string) ( $o['coupon'] ?? '' ), 0, 100 ),
				strtoupper( substr( (string) ( $o['country'] ?? '' ), 0, 2 ) ),
				! empty( $o['new_customer'] ) ? 1 : 0,
				array_sum( array_map( 'intval', wp_list_pluck( $items, 'qty' ) ) ),
				$created
			)
		);

		$items_table = Store::table( 'order_items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- items are rewritten with their order.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source = %s AND order_ref = %s', $items_table, $o['source'], $o['ref'] ) );
		$merged = array();
		foreach ( $items as $item ) {
			$id = substr( (string) $item['id'], 0, 64 );
			if ( ! isset( $merged[ $id ] ) ) {
				$merged[ $id ] = array(
					'name'     => (string) $item['name'],
					'qty'      => 0,
					'total'    => 0.0,
					'refunded' => 0.0,
				);
			}
			$merged[ $id ]['qty']      += max( 1, (int) $item['qty'] );
			$merged[ $id ]['total']    += (float) $item['total'];
			$merged[ $id ]['refunded'] += (float) ( $item['refunded'] ?? 0 );
		}
		foreach ( $merged as $id => $item ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- one item row.
			$wpdb->insert(
				$items_table,
				array(
					'source'     => substr( (string) $o['source'], 0, 20 ),
					'order_ref'  => substr( (string) $o['ref'], 0, 64 ),
					'product_id' => (string) $id,
					'name'       => mb_substr( $item['name'], 0, 190 ),
					'quantity'   => $item['qty'],
					'total'      => self::minor( $item['total'], $decimals ),
					'refunded'   => self::minor( $item['refunded'], $decimals ),
					'created_at' => $created,
				)
			);
		}

		self::resummarize( wp_date( 'Y-m-d', strtotime( $created . ' UTC' ) ) );
	}

	/**
	 * A change to an order of an already summarized day marks that day for a fresh summary.
	 *
	 * @param string $date Local date of the order.
	 */
	private static function resummarize( $date ) {
		$through = Rollup::through();
		if ( '' === $date || '' === $through || $date > $through ) {
			return;
		}
		$pending   = (array) get_option( 'smarto_analytics_resummarize', array() );
		$pending[] = $date;
		update_option( 'smarto_analytics_resummarize', array_values( array_unique( $pending ) ), false );
	}
}
