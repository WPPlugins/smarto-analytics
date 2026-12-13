<?php
/**
 * Google Analytics 4 Data API: the audience details only Google has.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Google;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Age, gender and interests from the owner's GA4 property. Google shows these
 * only with Google signals on, and hides groups too small to keep people
 * anonymous.
 */
final class Ga4_Data {

	const BASE = 'https://analyticsdata.googleapis.com/v1beta/';

	const DIMENSIONS = array(
		'age'       => 'userAgeBracket',
		'gender'    => 'userGender',
		'interests' => 'brandingInterest',
	);

	/**
	 * The numeric GA4 property id from Settings.
	 *
	 * @return string
	 */
	public static function property() {
		return preg_replace( '/\D/', '', (string) Options::get( 'ga4_property', '' ) );
	}

	/**
	 * GA4 properties the service account can read.
	 *
	 * @return array|\WP_Error List of [ id, name ].
	 */
	public static function properties() {
		$data = Api::call( 'GET', 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200', null, true );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$out = array();
		foreach ( (array) ( $data['accountSummaries'] ?? array() ) as $account ) {
			foreach ( (array) ( $account['propertySummaries'] ?? array() ) as $property ) {
				$out[] = array(
					'id'   => preg_replace( '/\D/', '', (string) ( $property['property'] ?? '' ) ),
					'name' => (string) ( $property['displayName'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Users and sessions by age, gender or interest.
	 *
	 * @param string $what age, gender or interests.
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array|\WP_Error Rows of [ label, users, sessions ].
	 */
	public static function report( $what, $from, $to ) {
		$property = self::property();
		if ( '' === $property ) {
			return new \WP_Error( 'smarto_analytics_google', __( 'Enter your GA4 property ID in Analytics, Settings, Google data to see age, gender and interests.', 'smarto-analytics' ) );
		}
		if ( ! isset( self::DIMENSIONS[ $what ] ) ) {
			return array();
		}
		$data = Api::call(
			'POST',
			self::BASE . 'properties/' . $property . ':runReport',
			array(
				'dateRanges' => array(
					array(
						'startDate' => $from,
						'endDate'   => $to,
					),
				),
				'dimensions' => array( array( 'name' => self::DIMENSIONS[ $what ] ) ),
				'metrics'    => array( array( 'name' => 'activeUsers' ), array( 'name' => 'sessions' ) ),
				'orderBys'   => array(
					array(
						'metric' => array( 'metricName' => 'activeUsers' ),
						'desc'   => true,
					),
				),
				'limit'      => 100,
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$rows = array();
		foreach ( (array) ( $data['rows'] ?? array() ) as $r ) {
			$rows[] = array(
				'label'    => (string) ( $r['dimensionValues'][0]['value'] ?? '' ),
				'users'    => (int) ( $r['metricValues'][0]['value'] ?? 0 ),
				'sessions' => (int) ( $r['metricValues'][1]['value'] ?? 0 ),
			);
		}
		return $rows;
	}
}
