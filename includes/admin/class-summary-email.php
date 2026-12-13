<?php
/**
 * Weekly or monthly summary email.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Data\Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sent from the hourly task after 7:00 site time. A per-period marker makes
 * sure each period is sent once.
 */
final class Summary_Email {

	const SENT = 'smarto_analytics_email_sent';

	/**
	 * Sends when a new period is due.
	 */
	public static function maybe_send() {
		if ( ! Options::get( 'email_enabled' ) || (int) wp_date( 'G' ) < 7 ) {
			return;
		}
		$period = self::period();
		if ( get_option( self::SENT ) === $period['key'] ) {
			return;
		}
		// Marked as sent only after the mail went out, so a failed send is tried again on the next hourly run.
		if ( self::send( false, $period ) ) {
			update_option( self::SENT, $period['key'], false );
		}
	}

	/**
	 * The last finished period. A summary missed on its day (no cron run, a
	 * failed send) still goes out later in the same week or month.
	 *
	 * @return array key, from, to.
	 */
	private static function period() {
		$now   = time();
		$today = new \DateTimeImmutable( wp_date( 'Y-m-d', $now ), wp_timezone() );
		if ( 'monthly' === Options::get( 'email_frequency' ) ) {
			$first = new \DateTimeImmutable( wp_date( 'Y-m-01', $now ), wp_timezone() );
			$prev  = $first->modify( '-1 month' );
			return array(
				'key'  => 'm' . $prev->format( 'Y-m' ),
				'from' => $prev->format( 'Y-m-d' ),
				'to'   => $first->modify( '-1 day' )->format( 'Y-m-d' ),
			);
		}
		$monday = $today->modify( '-' . ( (int) $today->format( 'N' ) - 1 ) . ' days' );
		return array(
			'key'  => 'w' . $monday->format( 'o-W' ),
			'from' => $monday->modify( '-7 days' )->format( 'Y-m-d' ),
			'to'   => $monday->modify( '-1 day' )->format( 'Y-m-d' ),
		);
	}

	/**
	 * Recipients.
	 *
	 * @param bool $test Test send goes to the current user.
	 * @return string[]
	 */
	private static function recipients( $test ) {
		if ( $test ) {
			$user = wp_get_current_user();
			return $user && $user->user_email ? array( $user->user_email ) : array( get_option( 'admin_email' ) );
		}
		$list = array_filter( array_map( 'trim', explode( "\n", (string) Options::get( 'email_recipients', '' ) ) ), 'is_email' );
		return $list ? array_values( $list ) : array( get_option( 'admin_email' ) );
	}

	/**
	 * Builds and sends the email.
	 *
	 * @param bool       $test   Test send (last 7 days, to the current user).
	 * @param array|null $period Period.
	 * @return bool
	 */
	public static function send( $test = false, $period = null ) {
		if ( ! $period ) {
			$period = array(
				'from' => wp_date( 'Y-m-d', time() - 7 * DAY_IN_SECONDS ),
				'to'   => wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ),
			);
		}
		list( $pf, $pt ) = Report::previous( $period['from'], $period['to'] );

		$now   = Query::totals( $period['from'], $period['to'] )['totals'];
		$prev  = Query::totals( $pf, $pt )['totals'];
		$pages = Query::breakdown( 'page', $period['from'], $period['to'], array(), array( 'limit' => 5 ) )['rows'];
		$srcs  = Query::breakdown( 'channel', $period['from'], $period['to'], array(), array( 'limit' => 5 ) )['rows'];
		$refs  = Query::breakdown( 'referrer', $period['from'], $period['to'], array(), array( 'limit' => 5 ) )['rows'];
		$ai    = Query::breakdown( 'ai', $period['from'], $period['to'], array(), array( 'limit' => 5 ) )['rows'];

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$span = date_i18n( get_option( 'date_format' ), strtotime( $period['from'] ) ) . ' - ' . date_i18n( get_option( 'date_format' ), strtotime( $period['to'] ) );
		/* translators: 1: site name, 2: date range. */
		$subject = sprintf( __( '%1$s analytics: %2$s', 'smarto-analytics' ), $site, $span );

		$html = self::html( $site, $span, $now, $prev, $pages, $srcs, $refs, $ai );

		return wp_mail( self::recipients( $test ), $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Change text versus the previous period.
	 *
	 * @param int $now  Now.
	 * @param int $prev Previous.
	 * @return string
	 */
	private static function change( $now, $prev ) {
		if ( ! $prev ) {
			return '';
		}
		$pct = round( 100 * ( $now - $prev ) / $prev );
		return ( $pct > 0 ? '+' : '' ) . $pct . '%';
	}

	/**
	 * Email body. Inline styles only, no images, no tracking pixel.
	 *
	 * @param string $site  Site name.
	 * @param string $span  Date range text.
	 * @param array  $now   Totals.
	 * @param array  $prev  Previous totals.
	 * @param array  $pages Top pages.
	 * @param array  $srcs  Channels.
	 * @param array  $refs  Referrers.
	 * @param array  $ai    AI assistants.
	 * @return string
	 */
	private static function html( $site, $span, $now, $prev, $pages, $srcs, $refs, $ai ) {
		$channels = Admin::channel_labels();
		$avg      = $now['visits'] ? (int) round( $now['duration'] / $now['visits'] ) : 0;
		$bounce   = $now['visits'] ? round( 100 * $now['bounces'] / $now['visits'] ) . '%' : '0%';
		$cells    = array(
			array( __( 'Visitors', 'smarto-analytics' ), number_format_i18n( $now['visitors'] ), self::change( $now['visitors'], $prev['visitors'] ) ),
			array( __( 'Pageviews', 'smarto-analytics' ), number_format_i18n( $now['pageviews'] ), self::change( $now['pageviews'], $prev['pageviews'] ) ),
			array( __( 'Bounce rate', 'smarto-analytics' ), $bounce, '' ),
			array( __( 'Avg. visit', 'smarto-analytics' ), gmdate( $avg >= 3600 ? 'G:i:s' : 'i:s', $avg ), '' ),
		);

		$h  = '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;background:#f4f8fb;padding:24px;color:#0b0c10">';
		$h .= '<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;padding:28px">';
		$h .= '<p style="margin:0;color:#0c4ee8;font-weight:600;font-size:13px">' . esc_html( $site ) . '</p>';
		$h .= '<h1 style="margin:4px 0 20px;font-size:20px">' . esc_html( $span ) . '</h1>';
		$h .= '<table role="presentation" width="100%" style="border-collapse:collapse"><tr>';
		foreach ( $cells as $cell ) {
			$h .= '<td style="padding:10px;border:1px solid #dfe5e8;text-align:center;width:25%"><div style="font-size:12px;color:#5f676e">' . esc_html( $cell[0] ) . '</div><div style="font-size:20px;font-weight:700;margin-top:4px">' . esc_html( $cell[1] ) . '</div><div style="font-size:12px;color:#5f676e">' . esc_html( $cell[2] ) . '</div></td>';
		}
		$h .= '</tr></table>';

		$h .= self::list_block( __( 'Top pages', 'smarto-analytics' ), $pages, 'pageviews', null );
		$h .= self::list_block( __( 'How people arrived', 'smarto-analytics' ), $srcs, 'visits', $channels );
		$h .= self::list_block( __( 'Top referrers', 'smarto-analytics' ), $refs, 'visits', null );
		if ( $ai ) {
			$h .= self::list_block( __( 'AI assistants', 'smarto-analytics' ), $ai, 'visits', null );
		}

		$h .= '<p style="margin:24px 0 0"><a href="' . esc_url( admin_url( 'admin.php?page=' . Admin::SLUG ) ) . '" style="background:#0c4ee8;color:#ffffff;padding:10px 16px;border-radius:8px;text-decoration:none;font-weight:600">' . esc_html__( 'Open your stats', 'smarto-analytics' ) . '</a></p>';
		$h .= '<p style="margin:20px 0 0;font-size:12px;color:#5f676e">' . esc_html__( 'Sent by Smarto Analytics. This email has no tracking pixel. Change or stop it under Analytics, Settings, Emails.', 'smarto-analytics' ) . '</p>';
		$h .= '</div></div>';
		return $h;
	}

	/**
	 * A ranked list.
	 *
	 * @param string     $title  Title.
	 * @param array      $rows   Rows.
	 * @param string     $metric Metric key.
	 * @param array|null $labels Label map.
	 * @return string
	 */
	private static function list_block( $title, array $rows, $metric, $labels ) {
		if ( ! $rows ) {
			return '';
		}
		$h = '<h2 style="font-size:15px;margin:24px 0 8px">' . esc_html( $title ) . '</h2><table role="presentation" width="100%" style="border-collapse:collapse;font-size:14px">';
		foreach ( $rows as $r ) {
			$label = $labels && isset( $labels[ $r['label'] ] ) ? $labels[ $r['label'] ] : ( '' !== ( $r['title'] ?? '' ) ? $r['title'] : $r['label'] );
			$h    .= '<tr><td style="padding:6px 0;border-bottom:1px solid #edf1f4">' . esc_html( $label ) . '</td><td style="padding:6px 0;border-bottom:1px solid #edf1f4;text-align:right;font-weight:600">' . esc_html( number_format_i18n( (int) $r[ $metric ] ) ) . '</td></tr>';
		}
		return $h . '</table>';
	}
}
