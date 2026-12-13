<?php
/**
 * WooCommerce orders and shop events.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Commerce;

use WPSmarto\Analytics\Tracking\Recorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the buyer's visit on the order at checkout (payment callbacks come
 * from the gateway, not the buyer), keeps one row per order in sync and records
 * product views, carts, checkouts and coupons.
 */
final class WooCommerce {

	const NAME = 'WooCommerce';

	const META = '_smarto_analytics_visit';

	const NEW_META = '_smarto_analytics_new';

	/**
	 * Hooks (only when WooCommerce is active and orders are tracked).
	 */
	public static function init() {
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'remember_visit' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'remember_visit' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'refunded' ), 30, 2 );
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'woocommerce_untrash_order', array( __CLASS__, 'sync' ), 20, 1 );

		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'added' ), 20, 4 );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'removed' ), 20, 2 );
		add_action( 'woocommerce_applied_coupon', array( __CLASS__, 'coupon' ), 20, 1 );
		add_filter( 'smarto_analytics_page_shop_item', array( __CLASS__, 'page_item' ) );

		add_action( 'add_meta_boxes', array( __CLASS__, 'journey_box' ) );
	}

	/**
	 * Declares compatibility with WooCommerce order tables and the block checkout.
	 */
	public static function declare_compat() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SMARTO_ANALYTICS_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SMARTO_ANALYTICS_FILE, true );
		}
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_order' );
	}

	/**
	 * Store currency and its decimals.
	 *
	 * @return array{code:string,decimals:int}
	 */
	public static function currency() {
		return array(
			'code'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'decimals' => function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2,
		);
	}

	/**
	 * Removes the visit id this plugin saved on orders, in the posts table and
	 * in WooCommerce's own order tables.
	 */
	public static function delete_order_meta() {
		global $wpdb;
		delete_post_meta_by_key( self::META );
		$table = $wpdb->prefix . 'wc_orders_meta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one check before cleanup.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removes only our own key.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key = %s', $table, self::META ) );
		}
	}

	/**
	 * Saves the buyer's visit id on the order.
	 *
	 * @param mixed $order Order id or object.
	 */
	public static function remember_visit( $order ) {
		$order = self::order( $order );
		if ( ! $order || $order->get_meta( self::META ) ) {
			return;
		}
		$visit = Recorder::current_visit();
		if ( $visit ) {
			$order->update_meta_data( self::META, $visit->visit_id );
			$order->save_meta_data();
		}
		/**
		 * The buyer is on the site and the order exists (runs in the buyer's own request).
		 *
		 * @param string $store Store key.
		 * @param array  $data  Order data (see order_data()).
		 */
		do_action( 'smarto_analytics_order_checkout', 'woocommerce', self::order_data( $order ) );
		self::sync( $order->get_id() );
	}

	/**
	 * Order details in the shape every store integration passes on.
	 *
	 * @param \WC_Order $order Order.
	 * @return array order, id, value, tax, shipping, currency, coupon, items, get_meta, set_meta.
	 */
	public static function order_data( $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_product' ) ) {
				continue;
			}
			$product  = $item->get_product();
			$quantity = max( 1, (int) $item->get_quantity() );
			$items[]  = array(
				'item_id'   => $product && $product->get_sku() ? (string) $product->get_sku() : (string) $item->get_product_id(),
				'item_name' => (string) $item->get_name(),
				'price'     => round( (float) $item->get_total() / $quantity, 2 ),
				'quantity'  => $quantity,
			);
		}
		return array(
			'order'    => $order,
			'id'       => (string) $order->get_order_number(),
			'value'    => (float) $order->get_total(),
			'tax'      => (float) $order->get_total_tax(),
			'shipping' => (float) $order->get_shipping_total(),
			'currency' => (string) $order->get_currency(),
			'coupon'   => implode( ',', (array) $order->get_coupon_codes() ),
			'items'    => $items,
			'get_meta' => static function ( $key ) use ( $order ) {
				return $order->get_meta( $key );
			},
			'set_meta' => static function ( $key, $value ) use ( $order ) {
				$order->update_meta_data( $key, $value );
				$order->save_meta_data();
			},
		);
	}

	/**
	 * Passes a refund on to listeners (Google Analytics).
	 *
	 * @param int $order_id  Order id.
	 * @param int $refund_id Refund id.
	 */
	public static function refunded( $order_id, $refund_id ) {
		$order  = self::order( $order_id );
		$refund = function_exists( 'wc_get_order' ) ? wc_get_order( $refund_id ) : null;
		if ( ! $order || ! $refund ) {
			return;
		}
		/**
		 * A refund was made.
		 *
		 * @param string $store  Store key.
		 * @param array  $data   Order data.
		 * @param array  $refund id and value.
		 */
		do_action(
			'smarto_analytics_order_refunded',
			'woocommerce',
			self::order_data( $order ),
			array(
				'id'    => (int) $refund_id,
				'value' => abs( (float) $refund->get_amount() ),
			)
		);
	}

	/**
	 * Whether this is the customer's first paid order (worked out once per order).
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	private static function is_new_customer( $order ) {
		$saved = $order->get_meta( self::NEW_META );
		if ( '' !== $saved ) {
			return '1' === (string) $saved;
		}
		$email   = (string) $order->get_billing_email();
		$created = $order->get_date_created();
		$earlier = array();
		if ( '' !== $email && $created && function_exists( 'wc_get_orders' ) ) {
			$earlier = wc_get_orders(
				array(
					'billing_email' => $email,
					'status'        => function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' ),
					'date_created'  => '<' . $created->getTimestamp(),
					'limit'         => 2,
					'return'        => 'ids',
				)
			);
			// Only orders made before this one match; this order is left out to be sure.
			$earlier = array_diff( array_map( 'intval', (array) $earlier ), array( (int) $order->get_id() ) );
		}
		$new = empty( $earlier );
		$order->update_meta_data( self::NEW_META, $new ? '1' : '0' );
		$order->save_meta_data();
		return $new;
	}

	/**
	 * Writes the order row: paid orders count, refunds are subtracted,
	 * anything else is void. Renewals of subscriptions are skipped.
	 *
	 * @param mixed $order Order id or object.
	 */
	public static function sync( $order ) {
		$order = self::order( $order );
		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return;
		}
		if ( function_exists( 'wcs_order_contains_renewal' ) && wcs_order_contains_renewal( $order ) ) {
			return;
		}

		$paid_statuses = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
		$paid          = in_array( $order->get_status(), $paid_statuses, true );
		$currency      = self::currency();
		$created       = $order->get_date_created();
		$items         = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) ) {
				continue;
			}
			$items[] = array(
				'id'       => (string) ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() ),
				'name'     => (string) $item->get_name(),
				'qty'      => max( 1, (int) $item->get_quantity() ),
				'total'    => (float) $item->get_total(),
				'refunded' => method_exists( $order, 'get_total_refunded_for_item' ) ? (float) $order->get_total_refunded_for_item( $item_id ) : 0.0,
			);
		}

		Commerce::save_order(
			array(
				'source'       => 'woocommerce',
				'ref'          => (string) $order->get_id(),
				'visit_id'     => (string) $order->get_meta( self::META ),
				'total'        => (float) $order->get_total(),
				'refunded'     => (float) $order->get_total_refunded(),
				'currency'     => (string) $order->get_currency(),
				'decimals'     => $currency['decimals'],
				'status'       => $paid ? 'paid' : ( 'refunded' === $order->get_status() ? 'refunded' : 'void' ),
				'created'      => $created ? $created->getTimestamp() : time(),
				'coupon'       => implode( ',', (array) $order->get_coupon_codes() ),
				'country'      => (string) $order->get_billing_country(),
				'new_customer' => $paid ? self::is_new_customer( $order ) : false,
				'items'        => $items,
			)
		);

		if ( $paid ) {
			/**
			 * An order is paid. Runs on every later change too; listeners keep track of what they sent.
			 *
			 * @param string $store Store key.
			 * @param array  $data  Order data.
			 */
			do_action( 'smarto_analytics_order_paid', 'woocommerce', self::order_data( $order ) );
		}
	}

	/**
	 * Add to cart (classic, AJAX and block cart all fire this).
	 *
	 * @param string $key          Cart item key.
	 * @param int    $product_id   Product id.
	 * @param int    $quantity     Quantity.
	 * @param int    $variation_id Variation id.
	 */
	public static function added( $key, $product_id, $quantity, $variation_id = 0 ) {
		unset( $key );
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $variation_id ? $variation_id : $product_id ) : null;
		if ( ! $product ) {
			return;
		}
		Commerce::shop_event( 'add_to_cart', (string) $product->get_id(), $product->get_name(), (float) wc_get_price_to_display( $product ) * max( 1, (int) $quantity ), (int) $quantity );
	}

	/**
	 * Remove from cart.
	 *
	 * @param string $key  Cart item key.
	 * @param object $cart Cart.
	 */
	public static function removed( $key, $cart ) {
		$item = is_object( $cart ) && isset( $cart->removed_cart_contents[ $key ] ) ? $cart->removed_cart_contents[ $key ] : null;
		if ( ! $item ) {
			return;
		}
		$id      = ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) $item['product_id'];
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
		Commerce::shop_event( 'remove_cart', (string) $id, $product ? $product->get_name() : '#' . $id, (float) ( $item['line_total'] ?? 0 ), (int) ( $item['quantity'] ?? 1 ) );
	}

	/**
	 * Coupon applied to the cart.
	 *
	 * @param string $code Coupon code.
	 */
	public static function coupon( $code ) {
		Commerce::shop_event( 'coupon', (string) $code, (string) $code );
	}

	/**
	 * Product page or checkout page item.
	 *
	 * @param array|null $item Item from another store.
	 * @return array|null
	 */
	public static function page_item( $item ) {
		if ( $item || ! function_exists( 'is_product' ) ) {
			return $item;
		}
		if ( is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				$price = (float) wc_get_price_to_display( $product );
				return array(
					't'     => 'view_item',
					'id'    => (string) $product->get_id(),
					'n'     => $product->get_name(),
					'v'     => $price,
					'items' => array(
						array(
							'item_id'   => $product->get_sku() ? $product->get_sku() : (string) $product->get_id(),
							'item_name' => $product->get_name(),
							'price'     => $price,
						),
					),
				);
			}
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() && function_exists( 'WC' ) && WC()->cart ) {
			$items = array();
			foreach ( WC()->cart->get_cart() as $line ) {
				$product = $line['data'] ?? null;
				if ( ! $product ) {
					continue;
				}
				$items[] = array(
					'item_id'   => $product->get_sku() ? $product->get_sku() : (string) $product->get_id(),
					'item_name' => $product->get_name(),
					'price'     => round( (float) ( $line['line_total'] ?? 0 ) / max( 1, (int) $line['quantity'] ), 2 ),
					'quantity'  => (int) $line['quantity'],
				);
			}
			return array(
				't'     => 'checkout',
				'id'    => 'checkout',
				'n'     => __( 'Checkout', 'smarto-analytics' ),
				'v'     => (float) WC()->cart->get_total( 'edit' ),
				'items' => $items,
			);
		}
		return null;
	}

	/**
	 * "Customer journey" box on the order screen (classic and order tables).
	 */
	public static function journey_box() {
		if ( ! \WPSmarto\Analytics\Core\Access::sees_all() ) {
			return;
		}
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		add_meta_box(
			'smarto-analytics-journey',
			__( 'Customer journey', 'smarto-analytics' ),
			static function ( $object ) {
				$order = self::order( $object instanceof \WP_Post ? $object->ID : $object );
				\WPSmarto\Analytics\Admin\Order_Journey::render( $order ? (string) $order->get_meta( self::META ) : '' );
			},
			array_unique( $screens ),
			'side',
			'default'
		);
	}

	/**
	 * Order object from an id or object.
	 *
	 * @param mixed $order Order.
	 * @return \WC_Order|null
	 */
	private static function order( $order ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order = is_object( $order ) ? $order : wc_get_order( $order );
		return $order instanceof \WC_Order ? $order : null;
	}
}
