<?php
/**
 * Country detection without data files or outside lookups.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uses a CDN or server country header when present, otherwise the browser's
 * time zone mapped to its country by PHP's own time zone database.
 */
final class Geo {

	/**
	 * Old time zone names browsers still report, mapped to the country.
	 */
	const ALIASES = array(
		'Asia/Calcutta'        => 'IN',
		'Asia/Katmandu'        => 'NP',
		'Asia/Saigon'          => 'VN',
		'Asia/Rangoon'         => 'MM',
		'Asia/Dacca'           => 'BD',
		'Asia/Istanbul'        => 'TR',
		'Europe/Kiev'          => 'UA',
		'America/Buenos_Aires' => 'AR',
		'America/Indianapolis' => 'US',
		'Australia/ACT'        => 'AU',
		'Australia/Canberra'   => 'AU',
		'Pacific/Auckland'     => 'NZ',
		'Africa/Asmera'        => 'ER',
		'Atlantic/Faeroe'      => 'FO',
		'Europe/Ljubljana'     => 'SI',
		'Europe/Zagreb'        => 'HR',
		'Europe/Sarajevo'      => 'BA',
		'Europe/Skopje'        => 'MK',
		'Europe/Bratislava'    => 'SK',
		'Europe/Vaduz'         => 'LI',
		'Europe/San_Marino'    => 'SM',
		'Europe/Vatican'       => 'VA',
		'Europe/Mariehamn'     => 'AX',
		'Europe/Podgorica'     => 'ME',
		'Europe/Busingen'      => 'DE',
		'Europe/Jersey'        => 'JE',
		'Europe/Guernsey'      => 'GG',
		'Europe/Isle_of_Man'   => 'IM',
		'Arctic/Longyearbyen'  => 'SJ',
	);

	/**
	 * Country code for the current request.
	 *
	 * @param string $timezone Browser IANA time zone, or ''.
	 * @return string Two-letter code or ''.
	 */
	public static function country( $timezone = '' ) {
		$headers = array( 'HTTP_CF_IPCOUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_X_VERCEL_IP_COUNTRY', 'HTTP_FASTLY_COUNTRY_CODE', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_GEO_COUNTRY', 'GEOIP_COUNTRY_CODE', 'HTTP_GEOIP_COUNTRY_CODE' );
		foreach ( $headers as $header ) {
			if ( empty( $_SERVER[ $header ] ) ) {
				continue;
			}
			$code = strtoupper( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
			if ( preg_match( '/^[A-Z]{2}$/', $code ) && ! in_array( $code, array( 'XX', 'T1', 'ZZ', 'A1', 'A2', 'EU', 'AP' ), true ) ) {
				return $code;
			}
		}

		return (string) apply_filters( 'smarto_analytics_country', self::from_timezone( $timezone ), $timezone );
	}

	/**
	 * Country from an IANA time zone name.
	 *
	 * @param string $timezone Time zone.
	 * @return string
	 */
	public static function from_timezone( $timezone ) {
		if ( '' === $timezone || ! preg_match( '#^[A-Za-z_]+(/[A-Za-z0-9_\-+]+){1,2}$#', $timezone ) ) {
			return '';
		}
		if ( isset( self::ALIASES[ $timezone ] ) ) {
			return self::ALIASES[ $timezone ];
		}
		try {
			$location = ( new \DateTimeZone( $timezone ) )->getLocation();
		} catch ( \Exception $e ) {
			return '';
		}
		if ( is_array( $location ) && ! empty( $location['country_code'] ) && preg_match( '/^[A-Z]{2}$/', $location['country_code'] ) ) {
			return $location['country_code'];
		}
		return '';
	}
}
