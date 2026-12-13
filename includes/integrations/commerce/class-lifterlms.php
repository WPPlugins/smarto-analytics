<?php
/**
 * LifterLMS orders.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Commerce;

use WPSmarto\Analytics\Tracking\Recorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LifterLMS: course and membership orders, with refunds from transactions.
 */
final class Lifterlms {

	const NAME = 'LifterLMS';

	const SOURCE = 'lifterlms';

	/**
	 * Whether LifterLMS is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'LLMS_Order' ) && function_exists( 'llms_get_post' );
	}

	/**
	 * Currency.
	 *
	 * @return array{code:string,decimals:int}
	 */
	public static function currency() {
		return array(
			'code'     => function_exists( 'get_lifterlms_currency' ) ? (string) get_lifterlms_currency() : 'USD',
			'decimals' => function_exists( 'get_lifterlms_decimals' ) ? (int) get_lifterlms_decimals() : 2,
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'lifterlms_new_pending_order', array( __CLASS__, 'checkout' ), 20, 1 );
		add_action( 'lifterlms_transaction_status_succeeded', array( __CLASS__, 'transaction' ), 20, 1 );
		add_action( 'lifterlms_transaction_status_refunded', array( __CLASS__, 'transaction' ), 20, 1 );
		add_action( 'lifterlms_order_status_completed', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'lifterlms_order_status_active', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'lifterlms_order_status_refunded', array( __CLASS__, 'sync' ), 20, 1 );
	}

	/**
	 * Order object from an id or object.
	 *
	 * @param mixed $order Order.
	 * @return \LLMS_Order|null
	 */
	private static function order( $order ) {
		if ( is_object( $order ) && $order instanceof \LLMS_Order ) {
			return $order;
		}
		$order = llms_get_post( is_object( $order ) && isset( $order->ID ) ? $order->ID : (int) $order );
		return $order instanceof \LLMS_Order ? $order : null;
	}

	/**
	 * Order data in the shared shape.
	 *
	 * @param \LLMS_Order $order Order.
	 * @return array
	 */
	public static function data( $order ) {
		$id = (int) $order->get( 'id' );
		return array(
			'id'       => (string) $id,
			'value'    => (float) $order->get( 'total' ),
			'tax'      => 0.0,
			'shipping' => 0.0,
			'currency' => (string) $order->get( 'currency' ),
			'coupon'   => (string) $order->get( 'coupon_code' ),
			'items'    => array(
				array(
					'item_id'   => (string) $order->get( 'product_id' ),
					'item_name' => (string) $order->get( 'product_title' ),
					'price'     => (float) $order->get( 'total' ),
					'quantity'  => 1,
				),
			),
			'get_meta' => static function ( $key ) use ( $id ) {
				return get_post_meta( $id, $key, true );
			},
			'set_meta' => static function ( $key, $value ) use ( $id ) {
				update_post_meta( $id, $key, $value );
			},
		);
	}

	/**
	 * The buyer's visit, saved during checkout.
	 *
	 * @param \LLMS_Order $order Order.
	 */
	public static function checkout( $order ) {
		$order = self::order( $order );
		if ( ! $order ) {
			return;
		}
		$visit = Recorder::current_visit();
		if ( $visit ) {
			update_post_meta( (int) $order->get( 'id' ), WooCommerce::META, $visit->visit_id );
		}
		/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
		do_action( 'smarto_analytics_order_checkout', self::SOURCE, self::data( $order ) );
		self::sync( $order );
	}

	/**
	 * A payment or refund on a transaction updates its order.
	 *
	 * @param object $txn Transaction.
	 */
	public static function transaction( $txn ) {
		if ( is_object( $txn ) && method_exists( $txn, 'get_order' ) ) {
			self::sync( $txn->get_order() );
		}
	}

	/**
	 * Writes the order row.
	 *
	 * @param mixed $order Order.
	 */
	public static function sync( $order ) {
		$order = self::order( $order );
		if ( ! $order ) {
			return;
		}
		$id       = (int) $order->get( 'id' );
		$status   = (string) $order->get( 'status' );
		$paid     = in_array( $status, array( 'llms-completed', 'llms-active' ), true );
		$total    = method_exists( $order, 'get_transaction_total' ) ? (float) $order->get_transaction_total( 'amount' ) : (float) $order->get( 'total' );
		$refunded = method_exists( $order, 'get_transaction_total' ) ? (float) $order->get_transaction_total( 'refunded' ) : 0.0;
		$total    = $total > 0 ? $total : (float) $order->get( 'total' );
		if ( 'llms-refunded' === $status && $refunded <= 0 ) {
			// Marked refunded by hand, without a refund transaction.
			$refunded = $total;
		}
		$data     = self::data( $order );
		$currency = self::currency();
		$post     = get_post( $id );

		Commerce::save_order(
			array(
				'source'       => self::SOURCE,
				'ref'          => (string) $id,
				'visit_id'     => (string) get_post_meta( $id, WooCommerce::META, true ),
				'total'        => $total,
				'refunded'     => $refunded,
				'currency'     => $data['currency'],
				'decimals'     => $currency['decimals'],
				'status'       => $paid ? 'paid' : ( 'llms-refunded' === $status ? 'refunded' : 'void' ),
				'created'      => $post ? strtotime( $post->post_date_gmt . ' UTC' ) : time(),
				'coupon'       => $data['coupon'],
				'country'      => (string) $order->get( 'billing_country' ),
				'new_customer' => true,
				'items'        => array(
					array(
						'id'       => (string) $order->get( 'product_id' ),
						'name'     => (string) $order->get( 'product_title' ),
						'qty'      => 1,
						'total'    => $total,
						'refunded' => $refunded,
					),
				),
			)
		);

		if ( $paid ) {
			/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
			do_action( 'smarto_analytics_order_paid', self::SOURCE, $data );
		}
	}
}
