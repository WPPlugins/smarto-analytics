<?php
/**
 * Views column, admin bar counter and block editor panel.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Access;
use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Data\Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-post numbers inside WordPress. Post counts come from post meta that
 * the hourly task refreshes, so list screens add no heavy queries.
 */
final class Post_Stats {

	const META_30 = '_smarto_analytics_views_30d';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 100 );
		add_action( 'admin_init', array( __CLASS__, 'columns' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_panel' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Post types that get the column.
	 *
	 * @return string[]
	 */
	private static function types() {
		$types = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			)
		);
		unset( $types['attachment'] );
		return (array) apply_filters( 'smarto_analytics_post_types', array_values( $types ) );
	}

	/**
	 * Registers the Views column on list screens.
	 */
	public static function columns() {
		if ( ! Options::get( 'post_column' ) || ! Access::can_view() ) {
			return;
		}
		foreach ( self::types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
			add_filter( "manage_edit-{$type}_sortable_columns", array( __CLASS__, 'sortable' ) );
		}
		add_action( 'pre_get_posts', array( __CLASS__, 'sort' ) );
	}

	/**
	 * Adds the column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$columns['smarto_analytics_views'] = '<span title="' . esc_attr__( 'Views in the last 30 days', 'smarto-analytics' ) . '">' . esc_html__( 'Views', 'smarto-analytics' ) . '</span>';
		return $columns;
	}

	/**
	 * Column cell.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post id.
	 */
	public static function render_column( $column, $post_id ) {
		if ( 'smarto_analytics_views' !== $column ) {
			return;
		}
		if ( ! self::may_see( (int) $post_id ) ) {
			echo '<span aria-hidden="true">-</span>';
			return;
		}
		$views = (int) get_post_meta( $post_id, self::META_30, true );
		$url   = admin_url( 'admin.php?page=' . Admin::SLUG . '#/pages?page=' . rawurlencode( self::path( (int) $post_id ) ) );
		echo '<a href="' . esc_url( $url ) . '" title="' . esc_attr__( 'Open stats for this page', 'smarto-analytics' ) . '">' . esc_html( number_format_i18n( $views ) ) . '</a>';
	}

	/**
	 * Makes the column sortable.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function sortable( $columns ) {
		$columns['smarto_analytics_views'] = 'smarto_analytics_views';
		return $columns;
	}

	/**
	 * Sorts by the stored count.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function sort( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'smarto_analytics_views' !== $query->get( 'orderby' ) ) {
			return;
		}
		$query->set(
			'meta_query',
			array(
				'relation' => 'OR',
				array(
					'key'     => self::META_30,
					'compare' => 'NOT EXISTS',
				),
				'sa_views' => array(
					'key'  => self::META_30,
					'type' => 'NUMERIC',
				),
			)
		);
		$query->set( 'orderby', 'sa_views' );
	}

	/**
	 * Whether the current user may see the numbers of a post.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public static function may_see( $post_id ) {
		if ( Access::sees_all() ) {
			return true;
		}
		$post = get_post( $post_id );
		return Access::own_only() && $post && (int) $post->post_author === get_current_user_id();
	}

	/**
	 * The post shown on the front end or open in the editor, or 0.
	 *
	 * @return int
	 */
	private static function current_post_id() {
		if ( ! is_admin() ) {
			return is_singular() ? (int) get_queried_object_id() : 0;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		return $screen && 'post' === $screen->base && $post ? (int) $post->ID : 0;
	}

	/**
	 * Views of every post today and yesterday, cached for five minutes.
	 *
	 * @return array{today:array,yesterday:array}
	 */
	private static function day_views() {
		$today  = wp_date( 'Y-m-d' );
		$cached = get_transient( 'smarto_analytics_bar_posts' );
		if ( is_array( $cached ) && ( $cached['date'] ?? '' ) === $today ) {
			return $cached;
		}
		$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
		$cached    = array(
			'date'      => $today,
			'today'     => Query::post_views( $today, $today ),
			'yesterday' => Query::post_views( $yesterday, $yesterday ),
		);
		set_transient( 'smarto_analytics_bar_posts', $cached, 5 * MINUTE_IN_SECONDS );
		return $cached;
	}

	/**
	 * Admin bar: the site's visitors today (for people who see all stats) and
	 * the views of the page being viewed or edited.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ) {
		if ( ! Options::get( 'admin_bar' ) || ! is_admin_bar_showing() || ! Access::can_view() ) {
			return;
		}
		$icon    = '<span class="ab-icon dashicons dashicons-chart-area" aria-hidden="true" style="margin-top:2px"></span>';
		$post_id = self::current_post_id();
		$page    = $post_id && self::may_see( $post_id );

		if ( Access::sees_all() ) {
			$site = get_transient( 'smarto_analytics_bar' );
			if ( ! is_array( $site ) ) {
				$totals = Query::totals( wp_date( 'Y-m-d' ), wp_date( 'Y-m-d' ) )['totals'];
				$site   = array(
					'visitors'  => (int) $totals['visitors'],
					'pageviews' => (int) $totals['pageviews'],
				);
				set_transient( 'smarto_analytics_bar', $site, 5 * MINUTE_IN_SECONDS );
			}
			$bar->add_node(
				array(
					'id'    => 'smarto-analytics',
					/* translators: %s: number of visitors. */
					'title' => $icon . '<span class="ab-label">' . esc_html( sprintf( __( '%s today', 'smarto-analytics' ), number_format_i18n( $site['visitors'] ) ) ) . '</span>',
					'href'  => admin_url( 'admin.php?page=' . Admin::SLUG ),
					'meta'  => array(
						/* translators: 1: visitors, 2: pageviews. */
						'title' => sprintf( __( 'Today: %1$s visitors, %2$s pageviews', 'smarto-analytics' ), number_format_i18n( $site['visitors'] ), number_format_i18n( $site['pageviews'] ) ),
					),
				)
			);
		}
		if ( ! $page ) {
			return;
		}

		$days    = self::day_views();
		$numbers = array(
			'today'     => array( __( 'Today', 'smarto-analytics' ), (int) ( $days['today'][ $post_id ] ?? 0 ) ),
			'yesterday' => array( __( 'Yesterday', 'smarto-analytics' ), (int) ( $days['yesterday'][ $post_id ] ?? 0 ) ),
			'month'     => array( __( 'Last 30 days', 'smarto-analytics' ), (int) get_post_meta( $post_id, self::META_30, true ) ),
			'total'     => array( __( 'All time', 'smarto-analytics' ), (int) get_post_meta( $post_id, '_smarto_analytics_views_total', true ) ),
		);
		$parent  = 'smarto-analytics';
		if ( ! Access::sees_all() ) {
			$bar->add_node(
				array(
					'id'    => $parent,
					/* translators: %s: number of views. */
					'title' => $icon . '<span class="ab-label">' . esc_html( sprintf( __( '%s views today', 'smarto-analytics' ), number_format_i18n( $numbers['today'][1] ) ) ) . '</span>',
					'href'  => admin_url( 'admin.php?page=' . Admin::SLUG . '#/pages?page=' . rawurlencode( self::path( $post_id ) ) ),
				)
			);
		}
		$bar->add_node(
			array(
				'parent' => $parent,
				'id'     => 'smarto-analytics-page',
				'title'  => esc_html__( 'Views of this page', 'smarto-analytics' ),
				'href'   => admin_url( 'admin.php?page=' . Admin::SLUG . '#/pages?page=' . rawurlencode( self::path( $post_id ) ) ),
			)
		);
		foreach ( $numbers as $key => $item ) {
			$bar->add_node(
				array(
					'parent' => 'smarto-analytics-page',
					'id'     => 'smarto-analytics-page-' . $key,
					'title'  => esc_html( $item[0] . ': ' . number_format_i18n( $item[1] ) ),
				)
			);
		}
	}

	/**
	 * Path of a post as the reports store it.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	private static function path( $post_id ) {
		$path = (string) wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH );
		return strlen( $path ) > 1 ? untrailingslashit( $path ) : $path;
	}

	/**
	 * REST route for one post's numbers (block editor panel).
	 */
	public static function routes() {
		register_rest_route(
			Rest::NS,
			'/post/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'post_data' ),
				'permission_callback' => static function ( $request ) {
					return self::may_see( (int) $request['id'] ) && current_user_can( 'edit_post', (int) $request['id'] );
				},
			)
		);
	}

	/**
	 * Views of one post for today, 7 and 30 days, plus its top sources.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function post_data( $request ) {
		$id   = (int) $request['id'];
		$path = (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH );
		$path = strlen( $path ) > 1 ? untrailingslashit( $path ) : $path;
		$out  = array( 'path' => $path );

		$today = wp_date( 'Y-m-d' );
		foreach ( array(
			'today' => 0,
			'week'  => 6,
			'month' => 29,
		) as $key => $days ) {
			$rows        = Query::breakdown( 'post', wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS ), $today, array(), array( 'limit' => 0 ) )['rows'];
			$row         = array_values(
				array_filter(
					$rows,
					static function ( $r ) use ( $id ) {
						return (int) $r['label'] === $id;
					}
				)
			);
			$out[ $key ] = $row ? (int) $row[0]['pageviews'] : 0;
		}

		$sources        = Query::breakdown( 'referrer', wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), $today, array( 'page' => array( $path ) ), array( 'limit' => 5 ) );
		$out['sources'] = array_map(
			static function ( $r ) {
				return array(
					'label'  => $r['label'],
					'visits' => (int) $r['visits'],
				);
			},
			$sources['rows']
		);
		$out['url']     = admin_url( 'admin.php?page=' . Admin::SLUG . '#/pages?page=' . rawurlencode( $path ) );

		return rest_ensure_response( $out );
	}

	/**
	 * Loads the editor sidebar panel.
	 */
	public static function editor_panel() {
		if ( ! Access::can_view() ) {
			return;
		}
		wp_enqueue_script( 'smarto-analytics-editor', SMARTO_ANALYTICS_URL . 'assets/js/admin/editor.js', array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n' ), smarto_analytics_asset_version( 'assets/js/admin/editor.js' ), true );
		wp_set_script_translations( 'smarto-analytics-editor', 'smarto-analytics' );
	}
}
