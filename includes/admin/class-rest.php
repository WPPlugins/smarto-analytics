<?php
/**
 * Dashboard REST routes.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Access;
use WPSmarto\Analytics\Data\Goals;
use WPSmarto\Analytics\Data\Intervals;
use WPSmarto\Analytics\Data\Query;
use WPSmarto\Analytics\Notes\Notes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read routes need the "view stats" capability; writes need manage_options.
 */
final class Rest {

	const NS = 'smarto-analytics/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Whether the current user may see stats.
	 *
	 * @return bool
	 */
	public static function can_view() {
		return Access::can_view();
	}

	/**
	 * Whether the current user may see site-wide live data.
	 *
	 * @return bool
	 */
	public static function can_view_all() {
		return Access::sees_all();
	}

	/**
	 * Arguments shared by the report routes.
	 *
	 * @return array
	 */
	private static function report_args() {
		return array(
			'range'    => array(
				'type'    => 'string',
				'default' => '7d',
			),
			'from'     => array(
				'type'    => 'string',
				'default' => '',
			),
			'to'       => array(
				'type'    => 'string',
				'default' => '',
			),
			'filters'  => array(
				'type'    => 'string',
				'default' => '',
			),
			'compare'  => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'interval' => array(
				'type'    => 'string',
				'default' => 'auto',
				'enum'    => Intervals::CHOICES,
			),
		);
	}

	/**
	 * Report args from a request. People who see only their own posts get an
	 * author limit the request cannot remove.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private static function base_args( $request ) {
		$range             = in_array( $request['range'], Report::RANGES, true ) ? $request['range'] : '7d';
		list( $from, $to ) = Report::dates( $range, (string) $request['from'], (string) $request['to'] );
		$filters           = Report::filters( (string) $request['filters'] );
		if ( Access::own_only() ) {
			$filters['author'] = array( get_current_user_id() );
		}
		return array(
			'from'     => $from,
			'to'       => $to,
			'filters'  => $filters,
			'compare'  => (bool) $request['compare'],
			'interval' => in_array( $request['interval'], Intervals::CHOICES, true ) ? $request['interval'] : 'auto',
			'tab'      => '',
			'limit'    => 25,
			'offset'   => 0,
			'search'   => '',
			'sort'     => 'auto',
			'order'    => 'desc',
		);
	}

	/**
	 * Screens the current user may open.
	 *
	 * @return string[]
	 */
	public static function screens() {
		return Access::own_only() ? array_values( array_intersect( Report::SCREENS, Access::OWN_SCREENS ) ) : Report::SCREENS;
	}

	/**
	 * Whether the current user may change settings and goals.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Registers routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/stats/(?P<screen>[a-z]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'stats' ),
				'permission_callback' => array( __CLASS__, 'can_view' ),
				'args'                => array_merge(
					self::report_args(),
					array(
						'screen' => array(
							'type' => 'string',
							'enum' => Report::SCREENS,
						),
						'tab'    => array(
							'type'    => 'string',
							'default' => '',
						),
						'limit'  => array(
							'type'    => 'integer',
							'default' => 25,
							'minimum' => 1,
							'maximum' => 500,
						),
						'offset' => array(
							'type'    => 'integer',
							'default' => 0,
							'minimum' => 0,
						),
						'search' => array(
							'type'    => 'string',
							'default' => '',
						),
						'sort'   => array(
							'type'    => 'string',
							'default' => 'auto',
						),
						'order'  => array(
							'type'    => 'string',
							'default' => 'desc',
							'enum'    => array( 'asc', 'desc' ),
						),
					)
				),
			)
		);

		register_rest_route(
			self::NS,
			'/batch',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'batch' ),
				'permission_callback' => array( __CLASS__, 'can_view' ),
				'args'                => array_merge(
					self::report_args(),
					array(
						'screens' => array(
							'type'    => 'string',
							'default' => '',
						),
					)
				),
			)
		);

		register_rest_route(
			self::NS,
			'/realtime',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'realtime' ),
				'permission_callback' => array( __CLASS__, 'can_view_all' ),
			)
		);

		register_rest_route(
			self::NS,
			'/notes',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'add_note' ),
				'permission_callback' => array( __CLASS__, 'can_view_all' ),
				'args'                => array(
					'date' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^\\d{4}-\\d{2}-\\d{2}$',
					),
					'text' => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 1,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/notes/(?P<id>\\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'delete_note' ),
				'permission_callback' => array( __CLASS__, 'can_view_all' ),
			)
		);

		register_rest_route(
			self::NS,
			'/alerts/seen',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'alerts_seen' ),
				'permission_callback' => array( __CLASS__, 'can_view_all' ),
			)
		);

		register_rest_route(
			self::NS,
			'/prefs',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'save_pref' ),
				'permission_callback' => array( __CLASS__, 'can_view' ),
				'args'                => array(
					'key'   => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => Prefs::KEYS,
					),
					'value' => array(
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/goals',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'save_goals' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'goals' => array(
						'type'     => 'array',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * GET /stats/{screen}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function stats( $request ) {
		$screen = (string) $request['screen'];
		if ( ! in_array( $screen, Report::SCREENS, true ) ) {
			return new \WP_Error( 'smarto_analytics_screen', __( 'Unknown report.', 'smarto-analytics' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $screen, self::screens(), true ) ) {
			return new \WP_Error( 'smarto_analytics_screen', __( 'You can see the stats of your own posts only.', 'smarto-analytics' ), array( 'status' => 403 ) );
		}

		$data = Report::build(
			$screen,
			array_merge(
				self::base_args( $request ),
				array(
					'tab'    => sanitize_key( (string) $request['tab'] ),
					'limit'  => (int) $request['limit'],
					'offset' => (int) $request['offset'],
					'search' => sanitize_text_field( (string) $request['search'] ),
					'sort'   => sanitize_key( (string) $request['sort'] ),
					'order'  => 'asc' === $request['order'] ? 'asc' : 'desc',
				)
			)
		);

		$response = rest_ensure_response( $data );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * GET /batch: several screens in one request, so the dashboard can load
	 * every screen in the background and switch tabs without waiting.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function batch( $request ) {
		$args    = self::base_args( $request );
		// Google data is read from Google only when its screen is opened; a full year is read only when asked.
		$screens = array_diff( array_intersect( self::screens(), array_map( 'sanitize_key', explode( ',', (string) $request['screens'] ) ) ), array( 'google', 'year' ) );
		$out     = array();
		foreach ( $screens as $screen ) {
			$out[ $screen ] = Report::build( $screen, $args );
		}

		$response = rest_ensure_response( $out );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * GET /realtime.
	 *
	 * @return \WP_REST_Response
	 */
	public static function realtime() {
		$response = rest_ensure_response( Query::realtime() );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /notes: a note written by the current user.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function add_note( $request ) {
		$date = (string) $request['date'];
		if ( ! Report::valid_date( $date ) ) {
			return new \WP_Error( 'smarto_analytics_note', __( 'Pick a valid date.', 'smarto-analytics' ), array( 'status' => 400 ) );
		}
		$id = Notes::add(
			array(
				'kind'    => 'manual',
				'date'    => $date,
				'text'    => (string) $request['text'],
				'user_id' => get_current_user_id(),
			)
		);
		if ( ! $id ) {
			return new \WP_Error( 'smarto_analytics_note', __( 'Write a note first.', 'smarto-analytics' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'id' => $id ) );
	}

	/**
	 * DELETE /notes/{id}: own notes, or any with manage_options.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function delete_note( $request ) {
		if ( ! Notes::delete( (int) $request['id'] ) ) {
			return new \WP_Error( 'smarto_analytics_note', __( 'This note cannot be deleted.', 'smarto-analytics' ), array( 'status' => 403 ) );
		}
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * POST /alerts/seen: hides the current alerts for this user.
	 *
	 * @return \WP_REST_Response
	 */
	public static function alerts_seen() {
		Notes::mark_seen( get_current_user_id() );
		return rest_ensure_response( array( 'seen' => true ) );
	}

	/**
	 * POST /prefs: one of the current user's dashboard choices.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save_pref( $request ) {
		$value = Prefs::set( (string) $request['key'], $request['value'] );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		return rest_ensure_response( array( 'value' => $value ) );
	}

	/**
	 * POST /goals.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function save_goals( $request ) {
		$goals = Goals::save( (array) $request['goals'] );
		// Older summaries do not know a new goal; rebuild the days raw rows still cover.
		\WPSmarto\Analytics\Data\Rollup::rebuild_recent();
		return rest_ensure_response( array( 'goals' => $goals ) );
	}
}
