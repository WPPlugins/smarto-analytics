<?php
/**
 * Google Search Console: searches that showed the site, and clicks from them.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Google;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the Search Analytics report of the owner's property.
 */
final class Search_Console {

	const BASE = 'https://www.googleapis.com/webmasters/v3/';

	const DIMENSIONS = array( 'query', 'page', 'device' );

	/**
	 * Properties the service account can read.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array|\WP_Error List of [ url, permission ].
	 */
	public static function sites( $fresh = false ) {
		$data = Api::call( 'GET', self::BASE . 'sites', null, $fresh );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$out = array();
		foreach ( (array) ( $data['siteEntry'] ?? array() ) as $site ) {
			if ( ! empty( $site['siteUrl'] ) && 'siteUnverifiedUser' !== ( $site['permissionLevel'] ?? '' ) ) {
				$out[] = array(
					'url'        => (string) $site['siteUrl'],
					'permission' => (string) ( $site['permissionLevel'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * The property to read: the one in Settings, else the one of this site's domain.
	 *
	 * @return string|\WP_Error
	 */
	public static function property() {
		$set = trim( (string) Options::get( 'gsc_property', '' ) );
		if ( '' !== $set ) {
			return $set;
		}
		$sites = self::sites();
		if ( is_wp_error( $sites ) ) {
			return $sites;
		}
		$match = self::match( wp_list_pluck( $sites, 'url' ), home_url( '/' ) );
		if ( '' === $match ) {
			return new \WP_Error( 'smarto_analytics_google', __( 'The service account sees no Search Console property for this site. Add its email as a user of the property in Search Console, or enter the property in Settings.', 'smarto-analytics' ) );
		}
		return $match;
	}

	/**
	 * Picks this site's property: the domain property first, then the exact address.
	 *
	 * @param string[] $urls Property addresses.
	 * @param string   $home Home URL.
	 * @return string
	 */
	public static function match( array $urls, $home ) {
		$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		$bare = preg_replace( '/^www\./', '', $host );
		foreach ( array( 'sc-domain:' . $bare, 'sc-domain:' . $host ) as $wanted ) {
			if ( in_array( $wanted, $urls, true ) ) {
				return $wanted;
			}
		}
		$home = trailingslashit( strtolower( $home ) );
		foreach ( $urls as $url ) {
			if ( trailingslashit( strtolower( $url ) ) === $home ) {
				return $url;
			}
		}
		foreach ( $urls as $url ) {
			$url_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( '' !== $url_host && preg_replace( '/^www\./', '', $url_host ) === $bare ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * Clicks, impressions, CTR and position by one dimension, or totals.
	 *
	 * @param string $dimension query, page, device or '' for totals.
	 * @param string $from      Local date.
	 * @param string $to        Local date.
	 * @param int    $limit     Rows (max 1000).
	 * @return array|\WP_Error Rows of [ label, clicks, impressions, ctr, position ].
	 */
	public static function report( $dimension, $from, $to, $limit = 250 ) {
		$property = self::property();
		if ( is_wp_error( $property ) ) {
			return $property;
		}
		$body = array(
			'startDate' => $from,
			'endDate'   => $to,
			'rowLimit'  => min( 1000, max( 1, (int) $limit ) ),
			'dataState' => 'all',
		);
		if ( '' !== $dimension ) {
			$body['dimensions'] = array( $dimension );
		}
		$data = Api::call( 'POST', self::BASE . 'sites/' . rawurlencode( $property ) . '/searchAnalytics/query', $body );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$rows = array();
		foreach ( (array) ( $data['rows'] ?? array() ) as $r ) {
			$rows[] = array(
				'label'       => isset( $r['keys'][0] ) ? (string) $r['keys'][0] : '',
				'clicks'      => (int) ( $r['clicks'] ?? 0 ),
				'impressions' => (int) ( $r['impressions'] ?? 0 ),
				'ctr'         => (float) ( $r['ctr'] ?? 0 ),
				'position'    => round( (float) ( $r['position'] ?? 0 ), 1 ),
			);
		}
		return $rows;
	}
}
