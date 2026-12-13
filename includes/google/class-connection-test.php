<?php
/**
 * Checks what the saved Google key can read.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Google;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs from Settings: token, Search Console properties, the GA4 property,
 * and a small report from each, so the owner sees exactly what is missing.
 */
final class Connection_Test {

	/**
	 * Runs the test.
	 *
	 * @return array ok, lines.
	 */
	public static function run() {
		Api::forget_token();
		Api::forget_cache();
		$lines = array();
		$ok    = true;

		$token = Api::token();
		if ( is_wp_error( $token ) ) {
			return array(
				'ok'    => false,
				'lines' => array( $token->get_error_message() ),
			);
		}
		/* translators: %s: service account email. */
		$lines[] = sprintf( __( 'Google accepted the key of %s.', 'smarto-analytics' ), Credentials::email() );

		$sites = Search_Console::sites( true );
		if ( is_wp_error( $sites ) ) {
			$ok      = false;
			$lines[] = __( 'Search Console:', 'smarto-analytics' ) . ' ' . $sites->get_error_message();
		} else {
			$property = Search_Console::property();
			if ( is_wp_error( $property ) ) {
				$ok      = false;
				$lines[] = __( 'Search Console:', 'smarto-analytics' ) . ' ' . $property->get_error_message();
			} else {
				$rows    = Search_Console::report( '', wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ), wp_date( 'Y-m-d' ), 1 );
				$clicks  = is_wp_error( $rows ) ? null : (int) ( $rows[0]['clicks'] ?? 0 );
				$ok      = $ok && null !== $clicks;
				$lines[] = null === $clicks
					? __( 'Search Console:', 'smarto-analytics' ) . ' ' . $rows->get_error_message()
					/* translators: 1: property, 2: number of clicks. */
					: sprintf( __( 'Search Console: reading %1$s, %2$s clicks from Google search in the last 30 days.', 'smarto-analytics' ), $property, number_format_i18n( $clicks ) );
				if ( '' === trim( (string) Options::get( 'gsc_property', '' ) ) && count( $sites ) > 1 ) {
					/* translators: %s: list of properties. */
					$lines[] = sprintf( __( 'The key can also read: %s. Enter one in Settings to read it instead.', 'smarto-analytics' ), implode( ', ', array_diff( wp_list_pluck( $sites, 'url' ), array( $property ) ) ) );
				}
			}
		}

		if ( '' === Ga4_Data::property() ) {
			$found   = Ga4_Data::properties();
			$lines[] = is_wp_error( $found ) || ! $found
				? __( 'Google Analytics: enter your GA4 property ID to see age, gender and interests.', 'smarto-analytics' )
				/* translators: %s: list of GA4 properties with their ids. */
				: sprintf( __( 'Google Analytics: enter one of these property IDs to see age, gender and interests: %s.', 'smarto-analytics' ), implode( ', ', array_map( static function ( $p ) {
					return $p['name'] . ' (' . $p['id'] . ')';
				}, $found ) ) );
		} else {
			$rows = Ga4_Data::report( 'gender', wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ), wp_date( 'Y-m-d' ) );
			if ( is_wp_error( $rows ) ) {
				$ok      = false;
				$lines[] = __( 'Google Analytics:', 'smarto-analytics' ) . ' ' . $rows->get_error_message();
			} else {
				$lines[] = $rows
					/* translators: %s: GA4 property id. */
					? sprintf( __( 'Google Analytics: reading property %s.', 'smarto-analytics' ), Ga4_Data::property() )
					/* translators: %s: GA4 property id. */
					: sprintf( __( 'Google Analytics: reading property %s, but Google returns no age or gender yet. Turn on Google signals in GA4 (Admin, Data collection); Google also hides small groups.', 'smarto-analytics' ), Ga4_Data::property() );
			}
		}
		return array(
			'ok'    => $ok,
			'lines' => $lines,
		);
	}
}
