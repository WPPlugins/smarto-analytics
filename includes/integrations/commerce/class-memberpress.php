<?php
/**
 * MemberPress transactions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Commerce;

use WPSmarto\Analytics\Tracking\Recorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MemberPress: each completed transaction counts as an order, the membership as its product.
 */
final class Memberpress {

	const NAME = 'MemberPress';

	const SOURCE = 'memberpress';

	/**
	 * Whether MemberPress is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'MeprTransaction' ) && class_exists( 'MeprOptions' );
	}

	/**
	 * Currency.
	 *
	 * @return array{code:string,decimals:int}
	 */
	public static function currency() {
		$options = \MeprOptions::fetch();
		return array(
			'code'     => is_object( $options ) && ! empty( $options->currency_code ) ? (string) $options->currency_code : 'USD',
			'decimals' => 2,
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'mepr-signup', array( __CLASS__, 'checkout' ), 20, 1 );
		add_action( 'mepr-event-transaction-completed', array( __CLASS__, 'event' ), 20, 1 );
		add_action( 'mepr-event-transaction-refunded', array( __CLASS__, 'event' ), 20, 1 );
	}

	/**
	 * Transaction data in the shared shape.
	 *
	 * @param object $txn Transaction.
	 * @return array
	 */
	public static function data( $txn ) {
		$coupon = method_exists( $txn, 'coupon' ) ? $txn->coupon() : null;
		return array(
			'id'       => (string) $txn->id,
			'value'    => (float) $txn->total,
			'tax'      => (float) ( $txn->tax_amount ?? 0 ),
			'shipping' => 0.0,
			'currency' => self::currency()['code'],
			'coupon'   => is_object( $coupon ) && isset( $coupon->post_title ) ? (string) $coupon->post_title : '',
			'items'    => array(
				array(
					'item_id'   => (string) $txn->product_id,
					'item_name' => (string) get_the_title( (int) $txn->product_id ),
					'price'     => (float) $txn->total,
					'quantity'  => 1,
				),
			),
			'get_meta' => static function ( $key ) use ( $txn ) {
				return method_exists( $txn, 'get_meta' ) ? $txn->get_meta( $key, true ) : '';
			},
			'set_meta' => static function ( $key, $value ) use ( $txn ) {
				if ( method_exists( $txn, 'update_meta' ) ) {
					$txn->update_meta( $key, $value );
				}
			},
		);
	}

	/**
	 * The member's visit, saved during signup.
	 *
	 * @param object $txn Transaction.
	 */
	public static function checkout( $txn ) {
		if ( ! is_object( $txn ) || empty( $txn->id ) ) {
			return;
		}
		$visit = Recorder::current_visit();
		if ( $visit && method_exists( $txn, 'update_meta' ) ) {
			$txn->update_meta( WooCommerce::META, $visit->visit_id );
		}
		/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
		do_action( 'smarto_analytics_order_checkout', self::SOURCE, self::data( $txn ) );
		self::sync( $txn );
	}

	/**
	 * Completed or refunded transaction event.
	 *
	 * @param object $event MemberPress event.
	 */
	public static function event( $event ) {
		if ( is_object( $event ) && method_exists( $event, 'get_data' ) ) {
			self::sync( $event->get_data() );
		}
	}

	/**
	 * Writes the order row.
	 *
	 * @param object $txn Transaction.
	 */
	public static function sync( $txn ) {
		if ( ! is_object( $txn ) || empty( $txn->id ) ) {
			return;
		}
		$status = (string) $txn->status;
		$paid   = 'complete' === $status;
		$data   = self::data( $txn );
		$total  = (float) $txn->total;
		$user   = (int) $txn->user_id;

		Commerce::save_order(
			array(
				'source'       => self::SOURCE,
				'ref'          => (string) $txn->id,
				'visit_id'     => (string) call_user_func( $data['get_meta'], WooCommerce::META ),
				'total'        => $total,
				'refunded'     => 'refunded' === $status ? $total : 0.0,
				'currency'     => $data['currency'],
				'decimals'     => 2,
				'status'       => $paid ? 'paid' : ( 'refunded' === $status ? 'refunded' : 'void' ),
				'created'      => strtotime( (string) $txn->created_at . ' UTC' ),
				'coupon'       => $data['coupon'],
				'country'      => $user ? (string) get_user_meta( $user, 'mepr-address-country', true ) : '',
				'new_customer' => true,
				'items'        => array(
					array(
						'id'    => (string) $txn->product_id,
						'name'  => $data['items'][0]['item_name'],
						'qty'   => 1,
						'total' => $total,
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
					'id'    => (int) $txn->id,
					'value' => $total,
				)
			);
		}
	}
}
