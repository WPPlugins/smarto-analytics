<?php
/**
 * Email for new alerts.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Alerts;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One email per hourly run that raised alerts. Plain inline styles, no images,
 * no tracking pixel.
 */
final class Alert_Email {

	/**
	 * Recipients: the alert list, else the summary email list, else the site admin.
	 *
	 * @return string[]
	 */
	public static function recipients() {
		foreach ( array( 'alerts_recipients', 'email_recipients' ) as $key ) {
			$list = array_values( array_filter( array_map( 'trim', explode( "\n", (string) Options::get( $key, '' ) ) ), 'is_email' ) );
			if ( $list ) {
				return $list;
			}
		}
		return array( get_option( 'admin_email' ) );
	}

	/**
	 * Sends the alerts.
	 *
	 * @param string[] $alerts Alert texts.
	 * @return bool
	 */
	public static function send( array $alerts ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: 1: site name, 2: number of alerts. */
		$subject = sprintf( _n( '%1$s: %2$d analytics alert', '%1$s: %2$d analytics alerts', count( $alerts ), 'smarto-analytics' ), $site, count( $alerts ) );

		$h  = '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;background:#f4f8fb;padding:24px;color:#0b0c10">';
		$h .= '<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;padding:28px">';
		$h .= '<p style="margin:0;color:#0c4ee8;font-weight:600;font-size:13px">' . esc_html( $site ) . '</p>';
		$h .= '<h1 style="margin:4px 0 16px;font-size:20px">' . esc_html__( 'Something changed on your site', 'smarto-analytics' ) . '</h1>';
		foreach ( $alerts as $alert ) {
			$h .= '<p style="margin:0 0 12px;padding:12px 14px;border:1px solid #dfe5e8;border-radius:8px;font-size:14px;line-height:1.5">' . esc_html( $alert ) . '</p>';
		}
		$h .= '<p style="margin:20px 0 0"><a href="' . esc_url( admin_url( 'admin.php?page=' . \WPSmarto\Analytics\Admin\Admin::SLUG ) ) . '" style="background:#0c4ee8;color:#ffffff;padding:10px 16px;border-radius:8px;text-decoration:none;font-weight:600">' . esc_html__( 'Open your stats', 'smarto-analytics' ) . '</a></p>';
		$h .= '<p style="margin:20px 0 0;font-size:12px;color:#5f676e">' . esc_html__( 'Sent by Smarto Analytics. Change or stop these emails under Analytics, Settings, Alerts and notes.', 'smarto-analytics' ) . '</p>';
		$h .= '</div></div>';

		return wp_mail( self::recipients(), $subject, $h, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
