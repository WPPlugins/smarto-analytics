<?php
/**
 * Server-side events to Google Analytics 4 (Measurement Protocol).
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Google;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Purchases, refunds and form submissions happen on the server, where a browser
 * script cannot see them reliably. They are sent with the visitor's own GA4
 * client id (the _ga cookie). Without that cookie nothing is sent: the visitor
 * never loaded GA4 or did not give consent.
 */
final class Measurement_Protocol {

	const ENDPOINT = 'https://www.google-analytics.com/mp/collect';

	const ORDER_META = '_smarto_analytics_ga';

	const SENT_META = '_smarto_analytics_ga_sent';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_action( 'smarto_analytics_order_checkout', array( __CLASS__, 'remember_client' ), 10, 2 );
		add_action( 'smarto_analytics_order_paid', array( __CLASS__, 'purchase' ), 10, 2 );
		add_action( 'smarto_analytics_order_refunded', array( __CLASS__, 'refund' ), 10, 3 );
		add_action( 'smarto_analytics_form_submitted', array( __CLASS__, 'form' ), 10, 3 );
		add_action( 'smarto_analytics_shop_event', array( __CLASS__, 'shop' ), 10, 2 );
	}

	/**
	 * Add to cart and remove from cart, sent while the visitor's own request is running.
	 *
	 * @param string $type add_to_cart, remove_cart or coupon.
	 * @param array  $data id, name, value, quantity, currency.
	 */
	public static function shop( $type, array $data ) {
		$names = array(
			'add_to_cart' => 'add_to_cart',
			'remove_cart' => 'remove_from_cart',
		);
		if ( ! isset( $names[ $type ] ) ) {
			return;
		}
		$quantity = max( 1, (int) $data['quantity'] );
		self::send(
			self::client(),
			array(
				array(
					$names[ $type ],
					array(
						'currency' => (string) $data['currency'],
						'value'    => (float) $data['value'],
						'items'    => array(
							array(
								'item_id'   => (string) $data['id'],
								'item_name' => (string) $data['name'],
								'price'     => round( (float) $data['value'] / $quantity, 2 ),
								'quantity'  => $quantity,
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Whether server-side events are on and possible.
	 *
	 * @return bool
	 */
	public static function active() {
		return Ga4::active() && Options::get( 'ga4_server_events' ) && '' !== (string) Options::get( 'ga4_api_secret' );
	}

	/**
	 * The visitor's GA4 client id and session id from the cookies of this request.
	 *
	 * @return array{cid:string,sid:string}
	 */
	public static function client() {
		$cid = '';
		$sid = '';
		if ( isset( $_COOKIE['_ga'] ) && preg_match( '/^GA\d\.\d\.(\d+\.\d+)$/', sanitize_text_field( wp_unslash( $_COOKIE['_ga'] ) ), $m ) ) {
			$cid = $m[1];
		}
		$cookie = '_ga_' . substr( (string) Options::get( 'ga4_id' ), 2 );
		if ( isset( $_COOKIE[ $cookie ] ) && preg_match( '/^GS\d\.\d\.s?(\d+)/', sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) ), $m ) ) {
			$sid = $m[1];
		}
		return array(
			'cid' => $cid,
			'sid' => $sid,
		);
	}

	/**
	 * Sends events for one client. Does not wait for Google's answer.
	 *
	 * @param array $client cid and sid.
	 * @param array $events List of [ name, params ].
	 * @return bool Whether a request was made.
	 */
	public static function send( array $client, array $events ) {
		if ( empty( $client['cid'] ) || ! $events ) {
			return false;
		}
		$list = array();
		foreach ( $events as $event ) {
			$params = (array) $event[1];
			if ( ! empty( $client['sid'] ) ) {
				$params['session_id'] = $client['sid'];
			}
			// GA4 shows server events in its reports only with some engagement time.
			$params['engagement_time_msec'] = 1;
			$list[]                         = array(
				'name'   => (string) $event[0],
				'params' => $params,
			);
		}
		$url = add_query_arg(
			array(
				'measurement_id' => rawurlencode( (string) Options::get( 'ga4_id' ) ),
				'api_secret'     => rawurlencode( (string) Options::get( 'ga4_api_secret' ) ),
			),
			self::ENDPOINT
		);
		wp_remote_post(
			$url,
			array(
				'timeout'  => 3,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'client_id' => (string) $client['cid'],
						'events'    => $list,
					)
				),
			)
		);
		return true;
	}

	/**
	 * Keeps the buyer's GA4 ids on the order at checkout; payment callbacks
	 * come from the payment provider, without the buyer's cookies.
	 *
	 * @param string $store Store key.
	 * @param array  $data  Order data with get_meta and set_meta callbacks.
	 */
	public static function remember_client( $store, $data ) {
		unset( $store );
		$client = self::client();
		if ( '' !== $client['cid'] && is_array( $data ) && isset( $data['set_meta'] ) && is_callable( $data['set_meta'] ) ) {
			call_user_func( $data['set_meta'], self::ORDER_META, wp_json_encode( $client ) );
		}
	}

	/**
	 * A note saved on the order, through the store's own callback.
	 *
	 * @param array  $data Order data.
	 * @param string $key  Key.
	 * @return string
	 */
	private static function meta( array $data, $key ) {
		return isset( $data['get_meta'] ) && is_callable( $data['get_meta'] ) ? (string) call_user_func( $data['get_meta'], $key ) : '';
	}

	/**
	 * Saves a note on the order, through the store's own callback.
	 *
	 * @param array  $data  Order data.
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	private static function set_meta( array $data, $key, $value ) {
		if ( isset( $data['set_meta'] ) && is_callable( $data['set_meta'] ) ) {
			call_user_func( $data['set_meta'], $key, $value );
		}
	}

	/**
	 * GA4 ids saved on an order.
	 *
	 * @param array $data Order data.
	 * @return array
	 */
	private static function order_client( array $data ) {
		$saved = json_decode( self::meta( $data, self::ORDER_META ), true );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Purchase event, once per order.
	 *
	 * @param string $store Store key.
	 * @param array  $data  Order data: order, id, value, tax, shipping, currency, coupon, items.
	 */
	public static function purchase( $store, array $data ) {
		unset( $store );
		if ( '' !== self::meta( $data, self::SENT_META ) ) {
			return;
		}
		$params = array(
			'transaction_id' => (string) $data['id'],
			'value'          => (float) $data['value'],
			'currency'       => (string) $data['currency'],
			'tax'            => (float) ( $data['tax'] ?? 0 ),
			'shipping'       => (float) ( $data['shipping'] ?? 0 ),
			'items'          => array_values( (array) ( $data['items'] ?? array() ) ),
		);
		if ( ! empty( $data['coupon'] ) ) {
			$params['coupon'] = (string) $data['coupon'];
		}
		if ( self::send( self::order_client( $data ), array( array( 'purchase', $params ) ) ) ) {
			self::set_meta( $data, self::SENT_META, '1' );
		}
	}

	/**
	 * Refund event, once per refund.
	 *
	 * @param string $store     Store key.
	 * @param array  $data      Order data (see purchase()).
	 * @param array  $refund    Refund: id, value.
	 */
	public static function refund( $store, array $data, array $refund ) {
		unset( $store );
		$key = self::SENT_META . '_refund_' . (int) $refund['id'];
		if ( '' === self::meta( $data, self::SENT_META ) || '' !== self::meta( $data, $key ) ) {
			return;
		}
		$event = array(
			'refund',
			array(
				'transaction_id' => (string) $data['id'],
				'value'          => (float) $refund['value'],
				'currency'       => (string) $data['currency'],
			),
		);
		if ( self::send( self::order_client( $data ), array( $event ) ) ) {
			self::set_meta( $data, $key, '1' );
		}
	}

	/**
	 * Form submission, sent while the visitor's own request is running.
	 *
	 * @param string $plugin  Form plugin key.
	 * @param mixed  $form_id Form id.
	 * @param string $name    Form name.
	 */
	public static function form( $plugin, $form_id, $name ) {
		self::send(
			self::client(),
			array(
				array(
					'generate_lead',
					array(
						'form_id'     => $plugin . ':' . $form_id,
						'form_name'   => mb_substr( (string) $name, 0, 100 ),
						'form_plugin' => (string) $plugin,
					),
				),
			)
		);
	}
}
