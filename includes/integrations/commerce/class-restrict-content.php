<?php
/**
 * Restrict Content (and Restrict Content Pro) payments.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Commerce;

use WPSmarto\Analytics\Tracking\Recorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Restrict Content: each completed payment counts as an order, the membership level as its product.
 */
final class Restrict_Content {

	const NAME = 'Restrict Content';

	const SOURCE = 'rcp';

	/**
	 * Whether Restrict Content is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'RCP_Payments' );
	}

	/**
	 * Currency.
	 *
	 * @return array{code:string,decimals:int}
	 */
	public static function currency() {
		return array(
			'code'     => function_exists( 'rcp_get_currency' ) ? (string) rcp_get_currency() : 'USD',
			'decimals' => 2,
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rcp_create_payment', array( __CLASS__, 'checkout' ), 20, 1 );
		add_action( 'rcp_update_payment_status_complete', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'rcp_update_payment_status_refunded', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'rcp_update_payment_status_failed', array( __CLASS__, 'sync' ), 20, 1 );
	}

	/**
	 * Payment row.
	 *
	 * @param int $id Payment id.
	 * @return object|null
	 */
	private static function payment( $id ) {
		$payments = new \RCP_Payments();
		$payment  = $payments->get_payment( (int) $id );
		return is_object( $payment ) ? $payment : null;
	}

	/**
	 * Payment data in the shared shape.
	 *
	 * @param object $payment Payment.
	 * @return array
	 */
	public static function data( $payment ) {
		$id = (int) $payment->id;
		return array(
			'id'       => (string) $id,
			'value'    => (float) $payment->amount,
			'tax'      => 0.0,
			'shipping' => 0.0,
			'currency' => self::currency()['code'],
			'coupon'   => (string) ( $payment->discount_code ?? '' ),
			'items'    => array(
				array(
					'item_id'   => (string) ( $payment->object_id ?? '' ),
					'item_name' => (string) ( $payment->subscription ?? '' ),
					'price'     => (float) $payment->amount,
					'quantity'  => 1,
				),
			),
			'get_meta' => static function ( $key ) use ( $id ) {
				return ( new \RCP_Payments() )->get_meta( $id, $key, true );
			},
			'set_meta' => static function ( $key, $value ) use ( $id ) {
				( new \RCP_Payments() )->update_meta( $id, $key, $value );
			},
		);
	}

	/**
	 * The member's visit, saved when the payment is created during registration.
	 *
	 * @param int $id Payment id.
	 */
	public static function checkout( $id ) {
		$payment = self::payment( $id );
		if ( ! $payment ) {
			return;
		}
		$visit = Recorder::current_visit();
		if ( $visit ) {
			( new \RCP_Payments() )->update_meta( (int) $id, WooCommerce::META, $visit->visit_id );
		}
		/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
		do_action( 'smarto_analytics_order_checkout', self::SOURCE, self::data( $payment ) );
		self::sync( $id );
	}

	/**
	 * Writes the order row.
	 *
	 * @param int $id Payment id.
	 */
	public static function sync( $id ) {
		$payment = self::payment( $id );
		if ( ! $payment ) {
			return;
		}
		$status = (string) $payment->status;
		$paid   = 'complete' === $status;
		$amount = (float) $payment->amount;
		$data   = self::data( $payment );

		Commerce::save_order(
			array(
				'source'       => self::SOURCE,
				'ref'          => (string) $payment->id,
				'visit_id'     => (string) call_user_func( $data['get_meta'], WooCommerce::META ),
				'total'        => $amount,
				'refunded'     => 'refunded' === $status ? $amount : 0.0,
				'currency'     => $data['currency'],
				'decimals'     => 2,
				'status'       => $paid ? 'paid' : ( 'refunded' === $status ? 'refunded' : 'void' ),
				// Payment dates are saved in site time.
				'created'      => strtotime( get_gmt_from_date( (string) $payment->date ) . ' UTC' ),
				'coupon'       => $data['coupon'],
				'new_customer' => true,
				'items'        => array(
					array(
						'id'    => $data['items'][0]['item_id'],
						'name'  => $data['items'][0]['item_name'],
						'qty'   => 1,
						'total' => $amount,
					),
				),
			)
		);

		if ( $paid ) {
			/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
			do_action( 'smarto_analytics_order_paid', self::SOURCE, $data );
		} elseif ( 'refunded' === $status ) {
			/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
			do_action(
				'smarto_analytics_order_refunded',
				self::SOURCE,
				$data,
				array(
					'id'    => (int) $payment->id,
					'value' => $amount,
				)
			);
		}
	}
}
