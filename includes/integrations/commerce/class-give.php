<?php
/**
 * GiveWP donations.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Commerce;

use WPSmarto\Analytics\Tracking\Recorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GiveWP: each completed donation counts as an order, the donation form as its product.
 */
final class Give {

	const NAME = 'GiveWP';

	const SOURCE = 'give';

	/**
	 * Whether GiveWP is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return function_exists( 'give_get_payment_currency_code' ) && function_exists( 'give_get_meta' );
	}

	/**
	 * Currency.
	 *
	 * @return array{code:string,decimals:int}
	 */
	public static function currency() {
		return array(
			'code'     => function_exists( 'give_get_currency' ) ? (string) give_get_currency() : 'USD',
			'decimals' => function_exists( 'give_get_price_decimals' ) ? (int) give_get_price_decimals() : 2,
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'give_insert_payment', array( __CLASS__, 'checkout' ), 20, 1 );
		add_action( 'give_update_payment_status', array( __CLASS__, 'sync' ), 20, 1 );
		add_action( 'give_complete_donation', array( __CLASS__, 'sync' ), 20, 1 );
		add_filter( 'smarto_analytics_page_shop_item', array( __CLASS__, 'page_item' ) );
		add_action( 'give_view_donation_details_sidebar_after', array( __CLASS__, 'journey' ), 20, 1 );
	}

	/**
	 * Donation amount.
	 *
	 * @param int $id Donation id.
	 * @return float
	 */
	private static function amount( $id ) {
		$amount = give_get_meta( $id, '_give_payment_total', true );
		return (float) ( '' !== $amount ? $amount : give_get_meta( $id, '_give_payment_donation_amount', true ) );
	}

	/**
	 * Donation data in the shared shape.
	 *
	 * @param int $id Donation id.
	 * @return array
	 */
	public static function data( $id ) {
		$form_id = (int) give_get_meta( $id, '_give_payment_form_id', true );
		$amount  = self::amount( $id );
		return array(
			'id'       => (string) $id,
			'value'    => $amount,
			'tax'      => 0.0,
			'shipping' => 0.0,
			'currency' => (string) give_get_payment_currency_code( $id ),
			'coupon'   => '',
			'items'    => array(
				array(
					'item_id'   => (string) $form_id,
					'item_name' => (string) get_the_title( $form_id ),
					'price'     => $amount,
					'quantity'  => 1,
				),
			),
			'get_meta' => static function ( $key ) use ( $id ) {
				return give_get_meta( $id, $key, true );
			},
			'set_meta' => static function ( $key, $value ) use ( $id ) {
				give_update_meta( $id, $key, $value );
			},
		);
	}

	/**
	 * The donor's visit, saved while the donor is on the site.
	 *
	 * @param int $id Donation id.
	 */
	public static function checkout( $id ) {
		$visit = Recorder::current_visit();
		if ( $visit ) {
			give_update_meta( $id, WooCommerce::META, $visit->visit_id );
		}
		/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
		do_action( 'smarto_analytics_order_checkout', self::SOURCE, self::data( $id ) );
		self::sync( $id );
	}

	/**
	 * Writes the donation row.
	 *
	 * @param int $id Donation id.
	 */
	public static function sync( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'give_payment' !== $post->post_type ) {
			return;
		}
		$status   = $post->post_status;
		$amount   = self::amount( $id );
		$data     = self::data( $id );
		$donor    = (int) give_get_meta( $id, '_give_payment_donor_id', true );
		$count    = $donor && class_exists( 'Give_Donor' ) ? (int) ( new \Give_Donor( $donor ) )->purchase_count : 0;
		$currency = self::currency();
		$paid     = in_array( $status, array( 'publish', 'give_subscription' ), true );

		Commerce::save_order(
			array(
				'source'       => self::SOURCE,
				'ref'          => (string) $id,
				'visit_id'     => (string) give_get_meta( $id, WooCommerce::META, true ),
				'total'        => $amount,
				'refunded'     => 'refunded' === $status ? $amount : 0.0,
				'currency'     => $data['currency'],
				'decimals'     => $currency['decimals'],
				'status'       => $paid ? 'paid' : ( 'refunded' === $status ? 'refunded' : 'void' ),
				// A pending donation has no GMT date yet.
				'created'      => strtotime( ( '0000-00-00 00:00:00' !== $post->post_date_gmt ? $post->post_date_gmt : get_gmt_from_date( $post->post_date ) ) . ' UTC' ),
				'country'      => (string) give_get_meta( $id, '_give_donor_billing_country', true ),
				'new_customer' => $count <= 1,
				'items'        => array(
					array(
						'id'       => $data['items'][0]['item_id'],
						'name'     => $data['items'][0]['item_name'],
						'qty'      => 1,
						'total'    => $amount,
						'refunded' => 'refunded' === $status ? $amount : 0.0,
					),
				),
			)
		);

		if ( 'publish' === $status ) {
			/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
			do_action( 'smarto_analytics_order_paid', self::SOURCE, $data );
		} elseif ( 'refunded' === $status ) {
			/** This action is documented in includes/integrations/commerce/class-woocommerce.php */
			do_action(
				'smarto_analytics_order_refunded',
				self::SOURCE,
				$data,
				array(
					'id'    => (int) $id,
					'value' => $amount,
				)
			);
		}
	}

	/**
	 * Donation form page.
	 *
	 * @param array|null $item Item from another store.
	 * @return array|null
	 */
	public static function page_item( $item ) {
		if ( $item || ! is_singular( 'give_forms' ) ) {
			return $item;
		}
		$id = (int) get_queried_object_id();
		return array(
			't'     => 'view_item',
			'id'    => (string) $id,
			'n'     => get_the_title( $id ),
			'v'     => 0.0,
			'items' => array(
				array(
					'item_id'   => (string) $id,
					'item_name' => get_the_title( $id ),
				),
			),
		);
	}

	/**
	 * Customer journey on the donation screen.
	 *
	 * @param int $id Donation id.
	 */
	public static function journey( $id ) {
		if ( ! \WPSmarto\Analytics\Core\Access::sees_all() ) {
			return;
		}
		echo '<div class="postbox"><h3 class="hndle"><span>' . esc_html__( 'Donor journey', 'smarto-analytics' ) . '</span></h3><div class="inside">';
		\WPSmarto\Analytics\Admin\Order_Journey::render( (string) give_get_meta( $id, WooCommerce::META, true ) );
		echo '</div></div>';
	}
}
