<?php
/**
 * WordPress dashboard widget.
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
 * Last 7 days at a glance, server rendered and cached for ten minutes.
 */
final class Dashboard_Widget {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the widget.
	 */
	public static function register() {
		if ( ! Options::get( 'dashboard_widget' ) || ! \WPSmarto\Analytics\Core\Access::sees_all() ) {
			return;
		}
		wp_add_dashboard_widget( 'smarto_analytics_widget', __( 'Analytics, last 7 days', 'smarto-analytics' ), array( __CLASS__, 'render' ) );
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) {
				if ( 'index.php' === $hook ) {
					Admin::enqueue_styles();
				}
			}
		);
	}

	/**
	 * Widget body.
	 */
	public static function render() {
		$data = get_transient( 'smarto_analytics_widget' );
		if ( ! is_array( $data ) ) {
			$from = wp_date( 'Y-m-d', time() - 6 * DAY_IN_SECONDS );
			$to   = wp_date( 'Y-m-d' );
			$data = array(
				'totals'  => Query::totals( $from, $to )['totals'],
				'pages'   => Query::breakdown( 'page', $from, $to, array(), array( 'limit' => 5 ) )['rows'],
				'sources' => Query::breakdown( 'referrer', $from, $to, array(), array( 'limit' => 5 ) )['rows'],
			);
			set_transient( 'smarto_analytics_widget', $data, 10 * MINUTE_IN_SECONDS );
		}
		$t = $data['totals'];

		echo '<div class="sa-widget-kpis">';
		echo '<div><span>' . esc_html__( 'Visitors', 'smarto-analytics' ) . '</span><strong>' . esc_html( number_format_i18n( $t['visitors'] ) ) . '</strong></div>';
		echo '<div><span>' . esc_html__( 'Pageviews', 'smarto-analytics' ) . '</span><strong>' . esc_html( number_format_i18n( $t['pageviews'] ) ) . '</strong></div>';
		echo '<div><span>' . esc_html__( 'Bounce rate', 'smarto-analytics' ) . '</span><strong>' . esc_html( $t['visits'] ? round( 100 * $t['bounces'] / $t['visits'] ) . '%' : '0%' ) . '</strong></div>';
		echo '</div>';

		self::list_block( __( 'Top pages', 'smarto-analytics' ), $data['pages'], 'pageviews' );
		self::list_block( __( 'Top referrers', 'smarto-analytics' ), $data['sources'], 'visits' );

		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . Admin::SLUG ) ) . '">' . esc_html__( 'Open stats', 'smarto-analytics' ) . '</a></p>';
	}

	/**
	 * Ranked list.
	 *
	 * @param string $title  Title.
	 * @param array  $rows   Rows.
	 * @param string $metric Metric.
	 */
	private static function list_block( $title, array $rows, $metric ) {
		echo '<h3>' . esc_html( $title ) . '</h3>';
		if ( ! $rows ) {
			echo '<p class="description">' . esc_html__( 'Nothing yet.', 'smarto-analytics' ) . '</p>';
			return;
		}
		echo '<ul class="sa-widget-list">';
		foreach ( $rows as $r ) {
			$label = '' !== ( $r['title'] ?? '' ) ? $r['title'] : $r['label'];
			echo '<li><span title="' . esc_attr( $r['label'] ) . '">' . esc_html( $label ) . '</span><span>' . esc_html( number_format_i18n( (int) $r[ $metric ] ) ) . '</span></li>';
		}
		echo '</ul>';
	}
}
