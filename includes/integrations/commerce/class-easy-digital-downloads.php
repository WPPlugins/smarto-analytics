<?php
/**
 * Easy Digital Downloads orders and shop events.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Commerce;

use WPSmarto\Analytics\Tracking\Recorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Easy Digital Downloads 3: orders, refunds, carts, product pages and checkout.
 */
final class Easy_Digital_Downloads {

	const NAME = 'Easy Digital Downloads';

	const SOURCE = 'edd';

	/**
	 * Whether EDD 3 is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return function_exists( 'edd_get_order' ) && function_exists( 'edd_get_currency' );
	}

	/**
	 * Store currency.
	 *
	 * @return array{code:string,decimals:int}
	 */
	public static function currency() {
		return array(
			'code'     => (string) edd_get_currency(),
			'decimals' => function_exists( 'edd_currency_decimal_filter' ) ? (int) edd_currency_decimal_filter( 2 ) : 2,
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'edd_built_order', array( __CLASS__, 'checkout' ), 20, 1 );
		add_action( 'edd_transition_order_status', array( __CLASS__, 'status_changed' ), 20, 3 );
		add_action( 'edd_complete_purchase', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'edd_refund_order', array( __CLASS__, 'refunded' ), 20, 2 );
		add_action( 'edd_post_add_to_cart', array( __CLASS__, 'added' ), 20, 2 );
		add_action( 'edd_post_remove_from_cart', array( __CLASS__, 'removed' ), 20, 2 );
		add_filter( 'smarto_analytics_page_shop_item', array( __CLASS__, 'page_item' ) );
		add_action( 'edd_view_order_details_sidebar_after', array( __CLASS__, 'journey' ), 20, 1 );
	}

	/**
	 * Order data with meta callbacks, in the shared shape.
	 *
	 * @param int $order_id Order id.
	 * @return array|null
	 */
	public static function data( $order_id ) {
		$order = edd_get_order( $order_id );
		if ( ! $order || 'sale' !== ( $order->type ?? 'sale' ) ) {
			return null;
		}
		$items = array();
		foreach ( (array) $order->get_items() as $item ) {
			$quantity = max( 1, (int) $item->quantity );
			$items[]  = array(
				'item_id'   => (string) $item->product_id,
				'item_name' => (string) $item->product_name,
				'price'     => round( (float) $item->total / $quantity, 2 ),
				'quantity'  => $quantity,
			);
		}
		$codes = array();
		if ( method_exists( $order, 'get_discounts' ) ) {
			foreach ( (array) $order->get_discounts() as $discount ) {
				$codes[] = (string) $discount->description;
			}
		}
		return array(
			'order'    => $order,
			'id'       => (string) $order->id,
			'value'    => (float) $order->total,
			'tax'      => (float) $order->tax,
			'shipping' => 0.0,
			'currency' => (string) $order->currency,
			'coupon'   => implode( ',', $codes ),
			'items'    => $items,
			'get_meta' => static function ( $key ) use ( $order_id ) {
				return edd_get_order_meta( $order_id, $key, true );
			},
			'set_meta' => static function ( $key, $value ) use ( $order_id ) {
				edd_update_order_meta( $order_id, $key, $value );
			},
		);
	}

	/**
	 * The buyer's visit, saved while the buyer is on the site.
	 *
	 * @param int $order_id Order id.
	 */
	public static function checkout( $order_id ) {
		$visit = Recorder::current_visit();
		if ( $visit ) {
			edd_update_order_meta( $order_id, WooCommerce::META, $visit->visit_id );
		}
		$data = self::data( $order_id );
		if ( $data ) {
			/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
			do_action( 'smarto_analytics_order_checkout', self::SOURCE, $data );
		}
		self::sync( $order_id );
	}

	/**
	 * Status change.
	 *
	 * @param string $old_status Old status.
	 * @param string $new_status New status.
	 * @param int    $order_id   Order id.
	 */
	public static function status_changed( $old_status, $new_status, $order_id ) {
		unset( $old_status, $new_status );
		self::sync( $order_id );
	}

	/**
	 * Writes the order row.
	 *
	 * @param int $order_id Order id.
	 */
	public static function sync( $order_id ) {
		$order = edd_get_order( $order_id );
		if ( ! $order || 'sale' !== ( $order->type ?? 'sale' ) ) {
			return;
		}
		$complete = function_exists( 'edd_get_complete_order_statuses' ) ? edd_get_complete_order_statuses() : array( 'complete', 'partially_refunded' );
		$paid     = in_array( $order->status, $complete, true );
		$refunded = 0.0;
		if ( function_exists( 'edd_get_orders' ) ) {
			foreach ( (array) edd_get_orders(
				array(
					'parent' => $order->id,
					'type'   => 'refund',
					'number' => 100,
				)
			) as $refund ) {
				$refunded += abs( (float) $refund->total );
			}
		}
		$items = array();
		foreach ( (array) $order->get_items() as $item ) {
			$items[] = array(
				'id'    => (string) $item->product_id,
				'name'  => (string) $item->product_name,
				'qty'   => max( 1, (int) $item->quantity ),
				'total' => (float) $item->total,
			);
		}
		$customer = function_exists( 'edd_get_customer' ) && $order->customer_id ? edd_get_customer( $order->customer_id ) : null;
		$address  = method_exists( $order, 'get_address' ) ? $order->get_address() : null;
		$data     = self::data( $order_id );
		$currency = self::currency();

		Commerce::save_order(
			array(
				'source'       => self::SOURCE,
				'ref'          => (string) $order->id,
				'visit_id'     => (string) edd_get_order_meta( $order->id, WooCommerce::META, true ),
				'total'        => (float) $order->total,
				'refunded'     => min( (float) $order->total, $refunded ),
				'currency'     => (string) $order->currency,
				'decimals'     => $currency['decimals'],
				// EDD lists "refunded" among its complete statuses; a full refund leaves revenue.
				'status'       => 'refunded' === $order->status || ( $refunded > 0 && $refunded >= (float) $order->total ) ? 'refunded' : ( $paid ? 'paid' : 'void' ),
				'created'      => strtotime( $order->date_created . ' UTC' ),
				'coupon'       => $data ? $data['coupon'] : '',
				'country'      => $address && isset( $address->country ) ? (string) $address->country : '',
				'new_customer' => $customer ? (int) $customer->purchase_count <= 1 : true,
				'items'        => $items,
			)
		);

		if ( $paid && $data ) {
			/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
			do_action( 'smarto_analytics_order_paid', self::SOURCE, $data );
		}
	}

	/**
	 * Refund made.
	 *
	 * @param int $order_id  Order id.
	 * @param int $refund_id Refund order id.
	 */
	public static function refunded( $order_id, $refund_id ) {
		self::sync( $order_id );
		$refund = edd_get_order( $refund_id );
		$data   = self::data( $order_id );
		if ( $refund && $data ) {
			/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
			do_action(
				'smarto_analytics_order_refunded',
				self::SOURCE,
				$data,
				array(
					'id'    => (int) $refund_id,
					'value' => abs( (float) $refund->total ),
				)
			);
		}
	}

	/**
	 * Price of a download (or one of its price options).
	 *
	 * @param int   $download_id Download id.
	 * @param array $options     Cart options.
	 * @return float
	 */
	private static function price( $download_id, $options ) {
		if ( isset( $options['price_id'] ) && function_exists( 'edd_get_price_option_amount' ) ) {
			return (float) edd_get_price_option_amount( $download_id, $options['price_id'] );
		}
		return function_exists( 'edd_get_download_price' ) ? (float) edd_get_download_price( $download_id ) : 0.0;
	}

	/**
	 * Add to cart.
	 *
	 * @param int   $download_id Download id.
	 * @param array $options     Options.
	 */
	public static function added( $download_id, $options ) {
		$quantity = max( 1, (int) ( $options['quantity'] ?? 1 ) );
		Commerce::shop_event( 'add_to_cart', (string) $download_id, get_the_title( $download_id ), self::price( $download_id, (array) $options ) * $quantity, $quantity );
	}

	/**
	 * Remove from cart.
	 *
	 * @param string $cart_key    Cart key.
	 * @param int    $download_id Download id.
	 */
	public static function removed( $cart_key, $download_id ) {
		unset( $cart_key );
		Commerce::shop_event( 'remove_cart', (string) $download_id, get_the_title( $download_id ), self::price( $download_id, array() ) );
	}

	/**
	 * Download page or checkout page item.
	 *
	 * @param array|null $item Item from another store.
	 * @return array|null
	 */
	public static function page_item( $item ) {
		if ( $item ) {
			return $item;
		}
		if ( is_singular( 'download' ) ) {
			$id    = (int) get_queried_object_id();
			$price = self::price( $id, array() );
			return array(
				't'     => 'view_item',
				'id'    => (string) $id,
				'n'     => get_the_title( $id ),
				'v'     => $price,
				'items' => array(
					array(
						'item_id'   => (string) $id,
						'item_name' => get_the_title( $id ),
						'price'     => $price,
					),
				),
			);
		}
		if ( function_exists( 'edd_is_checkout' ) && edd_is_checkout() && function_exists( 'edd_get_cart_total' ) ) {
			return array(
				't'     => 'checkout',
				'id'    => 'checkout',
				'n'     => __( 'Checkout', 'smarto-analytics' ),
				'v'     => (float) edd_get_cart_total(),
				'items' => array(),
			);
		}
		return null;
	}

	/**
	 * Customer journey on the order screen.
	 *
	 * @param int $order_id Order id.
	 */
	public static function journey( $order_id ) {
		if ( ! \WPSmarto\Analytics\Core\Access::sees_all() ) {
			return;
		}
		echo '<div class="postbox"><h3 class="hndle"><span>' . esc_html__( 'Customer journey', 'smarto-analytics' ) . '</span></h3><div class="inside">';
		\WPSmarto\Analytics\Admin\Order_Journey::render( (string) edd_get_order_meta( $order_id, WooCommerce::META, true ) );
		echo '</div></div>';
	}
}
