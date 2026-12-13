<?php
/**
 * Turns raw rows into per-day totals and breakdowns.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

use WPSmarto\Analytics\Core\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One aggregation path for both the nightly summaries and live numbers, so
 * a day reads the same before and after it is summarized.
 *
 * Every result is keyed by local date: [ date => [ 'totals' => [...], 'dims' => [ dim => [ label => row ] ] ] ].
 * A row is [ visitors, visits, pageviews, bounces, duration, value ].
 */
final class Aggregator {

	/**
	 * Visit columns that can be filtered and grouped.
	 */
	const VISIT_DIMS = array(
		'channel'      => 'channel',
		'referrer'     => 'referrer_host',
		'ai'           => 'ai',
		'utm_source'   => 'utm_source',
		'utm_medium'   => 'utm_medium',
		'utm_campaign' => 'utm_campaign',
		'utm_term'     => 'utm_term',
		'utm_content'  => 'utm_content',
		'country'      => 'country',
		'device'       => 'device',
		'browser'      => 'browser',
		'os'           => 'os',
		'language'     => 'language',
		'entry'        => 'entry_path',
		'exit'         => 'exit_path',
		'returning'    => 'is_returning',
		'logged_in'    => 'logged_in',
	);

	const EVENT_TYPES = array( 'outbound', 'affiliate', 'download', 'email', 'phone', 'whatsapp', 'messaging', 'form', 'media', '404', 'search' );

	/**
	 * Aggregates a UTC window.
	 *
	 * @param string $from_utc Start (inclusive).
	 * @param string $to_utc   End (exclusive).
	 * @param array  $filters  Filter key => list of values.
	 * @param bool   $full     Also compute every breakdown (false: totals only).
	 * @return array
	 */
	public static function compute( $from_utc, $to_utc, array $filters = array(), $full = true ) {
		$out = array();

		self::totals( $out, $from_utc, $to_utc, $filters );
		if ( ! $full ) {
			return $out;
		}

		foreach ( self::VISIT_DIMS as $dim => $col ) {
			self::visit_dim( $out, $dim, $col, $from_utc, $to_utc, $filters );
		}
		self::screen_dim( $out, $from_utc, $to_utc, $filters );
		self::hour_dim( $out, $from_utc, $to_utc, $filters );
		self::page_dims( $out, $from_utc, $to_utc, $filters );
		self::ai_page_dim( $out, $from_utc, $to_utc, $filters );
		self::event_dims( $out, $from_utc, $to_utc, $filters );
		self::goal_dims( $out, $from_utc, $to_utc, $filters );
		self::revenue_dims( $out, $from_utc, $to_utc, $filters );

		return $out;
	}

	/**
	 * Local date SQL expression for a UTC datetime column.
	 *
	 * @param string $col Column.
	 * @return string
	 */
	private static function day( $col ) {
		return 'DATE(DATE_ADD(' . $col . ', INTERVAL ' . (int) Store::offset() . ' SECOND))';
	}

	/**
	 * WHERE fragment and args for visits alias v.
	 *
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 * @return array{0:string,1:array}
	 */
	public static function visit_where( $from_utc, $to_utc, array $filters ) {
		list( $extra, $extra_args ) = Filters::visit_sql( $filters );
		return array( 'v.started_at >= %s AND v.started_at < %s' . $extra, array_merge( array( $from_utc, $to_utc ), $extra_args ) );
	}

	/**
	 * Runs a prepared query built from trusted fragments.
	 *
	 * @param string $sql  SQL with placeholders; table names come from Store.
	 * @param array  $args Values.
	 * @return array
	 */
	private static function rows( $sql, array $args ) {
		global $wpdb;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL is built from fixed fragments and plugin table names; every value goes through prepare().
		$result = $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
		return is_array( $result ) ? $result : array();
	}

	/**
	 * Adds a breakdown row.
	 *
	 * @param array  $out   Result.
	 * @param string $date  Date.
	 * @param string $dim   Dimension.
	 * @param string $label Label.
	 * @param array  $r     Values.
	 */
	private static function put( array &$out, $date, $dim, $label, array $r ) {
		$out[ $date ]['dims'][ $dim ][ (string) $label ] = array(
			(int) ( $r['visitors'] ?? 0 ),
			(int) ( $r['visits'] ?? 0 ),
			(int) ( $r['pageviews'] ?? 0 ),
			(int) ( $r['bounces'] ?? 0 ),
			(int) ( $r['duration'] ?? 0 ),
			(int) ( $r['value'] ?? 0 ),
		);
	}

	/**
	 * Site totals per day.
	 *
	 * @param array  $out      Result.
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 */
	private static function totals( array &$out, $from_utc, $to_utc, array $filters ) {
		list( $where, $args ) = self::visit_where( $from_utc, $to_utc, $filters );
		$sql                  = 'SELECT ' . self::day( 'v.started_at' ) . ' AS d, COUNT(DISTINCT v.visitor) AS visitors, COUNT(*) AS visits, SUM(v.pageviews) AS pageviews, SUM(v.pageviews = 1) AS bounces, SUM(v.duration) AS duration FROM ' . Store::table( 'visits' ) . ' v WHERE ' . $where . ' GROUP BY d';
		foreach ( self::rows( $sql, $args ) as $r ) {
			$out[ $r['d'] ]['totals'] = array(
				'visitors'  => (int) $r['visitors'],
				'visits'    => (int) $r['visits'],
				'pageviews' => (int) $r['pageviews'],
				'bounces'   => (int) $r['bounces'],
				'duration'  => (int) $r['duration'],
			);
		}
	}

	/**
	 * Breakdown by a visit column.
	 *
	 * @param array  $out      Result.
	 * @param string $dim      Dimension.
	 * @param string $col      Column.
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 */
	private static function visit_dim( array &$out, $dim, $col, $from_utc, $to_utc, array $filters ) {
		list( $where, $args ) = self::visit_where( $from_utc, $to_utc, $filters );
		$skip_empty           = in_array( $dim, array( 'referrer', 'ai', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ), true );
		$sql                  = 'SELECT ' . self::day( 'v.started_at' ) . ' AS d, v.' . $col . ' AS label, COUNT(DISTINCT v.visitor) AS visitors, COUNT(*) AS visits, SUM(v.pageviews) AS pageviews, SUM(v.pageviews = 1) AS bounces, SUM(v.duration) AS duration FROM ' . Store::table( 'visits' ) . ' v WHERE ' . $where . ( $skip_empty ? ' AND v.' . $col . " <> ''" : '' ) . ' GROUP BY d, label';
		foreach ( self::rows( $sql, $args ) as $r ) {
			self::put( $out, $r['d'], $dim, $r['label'], $r );
		}
	}

	/**
	 * Breakdown by screen width bucket.
	 *
	 * @param array  $out      Result.
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 */
	private static function screen_dim( array &$out, $from_utc, $to_utc, array $filters ) {
		list( $where, $args ) = self::visit_where( $from_utc, $to_utc, $filters );
		$bucket               = "CASE WHEN v.screen_w = 0 THEN '' WHEN v.screen_w < 576 THEN 'xs' WHEN v.screen_w < 768 THEN 'sm' WHEN v.screen_w < 1024 THEN 'md' WHEN v.screen_w < 1440 THEN 'lg' WHEN v.screen_w < 1920 THEN 'xl' ELSE 'xxl' END";
		$sql                  = 'SELECT ' . self::day( 'v.started_at' ) . ' AS d, ' . $bucket . ' AS label, COUNT(DISTINCT v.visitor) AS visitors, COUNT(*) AS visits, SUM(v.pageviews) AS pageviews, SUM(v.pageviews = 1) AS bounces, SUM(v.duration) AS duration FROM ' . Store::table( 'visits' ) . ' v WHERE ' . $where . ' GROUP BY d, label';
		foreach ( self::rows( $sql, $args ) as $r ) {
			if ( '' !== $r['label'] ) {
				self::put( $out, $r['d'], 'screen', $r['label'], $r );
			}
		}
	}

	/**
	 * Pageviews by local hour.
	 *
	 * @param array  $out      Result.
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 */
	private static function hour_dim( array &$out, $from_utc, $to_utc, array $filters ) {
		list( $where, $args ) = self::visit_where( $from_utc, $to_utc, $filters );
		$offset               = (int) Store::offset();
		$sql                  = 'SELECT ' . self::day( 'v.started_at' ) . ' AS d, HOUR(DATE_ADD(h.created_at, INTERVAL ' . $offset . ' SECOND)) AS label, COUNT(DISTINCT v.visitor) AS visitors, COUNT(DISTINCT v.visit_id) AS visits, COUNT(*) AS pageviews FROM ' . Store::table( 'hits' ) . ' h JOIN ' . Store::table( 'visits' ) . ' v ON v.visit_id = h.visit_id WHERE ' . $where . ' GROUP BY d, label';
		foreach ( self::rows( $sql, $args ) as $r ) {
			self::put( $out, $r['d'], 'hour', str_pad( (string) $r['label'], 2, '0', STR_PAD_LEFT ), $r );
		}
	}

	/**
	 * Pages, posts, read depth and time on page buckets.
	 * For 'page' rows: duration = summed seconds, value = summed scroll %, bounces = views with leave data.
	 *
	 * @param array  $out      Result.
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 */
	private static function page_dims( array &$out, $from_utc, $to_utc, array $filters ) {
		list( $where, $args ) = self::visit_where( $from_utc, $to_utc, $filters );
		$from                 = ' FROM ' . Store::table( 'hits' ) . ' h JOIN ' . Store::table( 'visits' ) . ' v ON v.visit_id = h.visit_id WHERE ' . $where;
		list( $page_where, $page_args ) = Filters::hit_sql( $filters );
		$day                            = self::day( 'v.started_at' );

		$sql = 'SELECT ' . $day . ' AS d, h.path AS label, MAX(h.title) AS title, COUNT(DISTINCT v.visitor) AS visitors, COUNT(DISTINCT v.visit_id) AS visits, COUNT(*) AS pageviews, SUM(h.duration > 0 OR h.scroll > 0) AS bounces, SUM(h.duration) AS duration, SUM(h.scroll) AS value' . $from . $page_where . ' GROUP BY d, label';
		foreach ( self::rows( $sql, array_merge( $args, $page_args ) ) as $r ) {
			self::put( $out, $r['d'], 'page', $r['label'], $r );
			if ( '' !== (string) $r['title'] ) {
				$out[ $r['d'] ]['titles'][ $r['label'] ] = $r['title'];
			}
		}

		// Same columns as 'page', so the Content report can show time and scroll per author, category or type.
		$sql = 'SELECT ' . $day . ' AS d, h.post_id AS label, COUNT(DISTINCT v.visitor) AS visitors, COUNT(DISTINCT v.visit_id) AS visits, COUNT(*) AS pageviews, SUM(h.duration > 0 OR h.scroll > 0) AS bounces, SUM(h.duration) AS duration, SUM(h.scroll) AS value' . $from . $page_where . ' AND h.post_id > 0 GROUP BY d, label';
		foreach ( self::rows( $sql, array_merge( $args, $page_args ) ) as $r ) {
			self::put( $out, $r['d'], 'post', $r['label'], $r );
		}

		$scroll = "CASE WHEN h.scroll = 0 THEN '' WHEN h.scroll < 25 THEN '0-25' WHEN h.scroll < 50 THEN '25-50' WHEN h.scroll < 75 THEN '50-75' WHEN h.scroll < 100 THEN '75-99' ELSE '100' END";
		$sql    = 'SELECT ' . $day . ' AS d, ' . $scroll . ' AS label, COUNT(DISTINCT v.visitor) AS visitors, COUNT(DISTINCT v.visit_id) AS visits, COUNT(*) AS pageviews' . $from . $page_where . ' GROUP BY d, label';
		foreach ( self::rows( $sql, array_merge( $args, $page_args ) ) as $r ) {
			if ( '' !== $r['label'] ) {
				self::put( $out, $r['d'], 'scroll', $r['label'], $r );
			}
		}

		$time = "CASE WHEN h.duration = 0 THEN '' WHEN h.duration < 10 THEN '0-10s' WHEN h.duration < 30 THEN '10-30s' WHEN h.duration < 60 THEN '30-60s' WHEN h.duration < 180 THEN '1-3m' WHEN h.duration < 600 THEN '3-10m' ELSE '10m+' END";
		$sql  = 'SELECT ' . $day . ' AS d, ' . $time . ' AS label, COUNT(DISTINCT v.visitor) AS visitors, COUNT(DISTINCT v.visit_id) AS visits, COUNT(*) AS pageviews' . $from . $page_where . ' GROUP BY d, label';
		foreach ( self::rows( $sql, array_merge( $args, $page_args ) ) as $r ) {
			if ( '' !== $r['label'] ) {
				self::put( $out, $r['d'], 'time', $r['label'], $r );
			}
		}
	}

	/**
	 * Landing pages of visits sent by AI assistants.
	 *
	 * @param array  $out      Result.
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 */
	private static function ai_page_dim( array &$out, $from_utc, $to_utc, array $filters ) {
		list( $where, $args ) = self::visit_where( $from_utc, $to_utc, $filters );
		$sql                  = 'SELECT ' . self::day( 'v.started_at' ) . ' AS d, v.entry_path AS label, COUNT(DISTINCT v.visitor) AS visitors, COUNT(*) AS visits, SUM(v.pageviews) AS pageviews, SUM(v.pageviews = 1) AS bounces, SUM(v.duration) AS duration FROM ' . Store::table( 'visits' ) . ' v WHERE ' . $where . " AND v.ai <> '' GROUP BY d, label";
		foreach ( self::rows( $sql, $args ) as $r ) {
			self::put( $out, $r['d'], 'ai_page', $r['label'], $r );
		}
	}

	/**
	 * Events by type and label. visits = visits with the event, pageviews = event count.
	 *
	 * @param array  $out      Result.
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 */
	private static function event_dims( array &$out, $from_utc, $to_utc, array $filters ) {
		$day = self::day( 'e.created_at' );
		if ( $filters ) {
			list( $where, $args ) = self::visit_where( '1000-01-01 00:00:00', '9999-12-31 00:00:00', $filters );
			$sql                  = 'SELECT ' . $day . ' AS d, e.type, e.label, MAX(e.detail) AS detail, COUNT(DISTINCT v.visitor) AS visitors, COUNT(DISTINCT e.visit_id) AS visits, COUNT(*) AS pageviews FROM ' . Store::table( 'events' ) . ' e JOIN ' . Store::table( 'visits' ) . ' v ON v.visit_id = e.visit_id WHERE e.created_at >= %s AND e.created_at < %s AND ' . $where . ' GROUP BY d, e.type, e.label';
			$args                 = array_merge( array( $from_utc, $to_utc ), $args );
		} else {
			$sql  = 'SELECT ' . $day . ' AS d, e.type, e.label, MAX(e.detail) AS detail, COUNT(DISTINCT e.visit_id) AS visitors, COUNT(DISTINCT e.visit_id) AS visits, COUNT(*) AS pageviews FROM ' . Store::table( 'events' ) . ' e WHERE e.created_at >= %s AND e.created_at < %s GROUP BY d, e.type, e.label';
			$args = array( $from_utc, $to_utc );
		}
		foreach ( self::rows( $sql, $args ) as $r ) {
			if ( ! in_array( $r['type'], self::EVENT_TYPES, true ) ) {
				continue;
			}
			$dim = 'ev_' . $r['type'];
			if ( 'search' === $r['type'] && 'none' === $r['detail'] ) {
				self::put( $out, $r['d'], 'ev_search_none', $r['label'], $r );
			}
			self::put( $out, $r['d'], $dim, $r['label'], $r );
			// Link text, the page a missing page was linked from, the form plugin: shown under the label.
			if ( 'search' !== $r['type'] && '' !== (string) $r['detail'] ) {
				$out[ $r['d'] ]['details'][ $dim ][ (string) $r['label'] ] = (string) $r['detail'];
			}
		}
	}

	/**
	 * Goal conversions (visits) per goal id.
	 *
	 * @param array  $out      Result.
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 */
	private static function goal_dims( array &$out, $from_utc, $to_utc, array $filters ) {
		list( $where, $args ) = self::visit_where( $from_utc, $to_utc, $filters );
		foreach ( Goals::all() as $goal ) {
			list( $match, $match_args ) = Goals::match_sql( $goal );
			if ( '' === $match ) {
				continue;
			}
			$sql = 'SELECT ' . self::day( 'v.started_at' ) . ' AS d, COUNT(DISTINCT v.visitor) AS visitors, COUNT(*) AS visits, SUM(v.pageviews) AS pageviews FROM ' . Store::table( 'visits' ) . ' v WHERE ' . $where . ' AND ' . $match . ' GROUP BY d';
			foreach ( self::rows( $sql, array_merge( $args, $match_args ) ) as $r ) {
				self::put( $out, $r['d'], 'goal', $goal['id'], $r );
			}
		}
	}

	/**
	 * Revenue (value, minor units) and orders (visits) by source of the visit.
	 *
	 * @param array  $out      Result.
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  Filters.
	 */
	private static function revenue_dims( array &$out, $from_utc, $to_utc, array $filters ) {
		$orders = Store::table( 'orders' );
		$day    = self::day( 'o.created_at' );
		$groups = array(
			'rev_channel'  => 'v.channel',
			'rev_referrer' => 'v.referrer_host',
			'rev_ai'       => 'v.ai',
			'rev_campaign' => 'v.utm_campaign',
			'rev_source'   => 'v.utm_source',
			'rev_page'     => 'v.entry_path',
			'rev_country'  => 'v.country',
			'rev_device'   => 'v.device',
		);

		$filter_sql  = '';
		$filter_args = array();
		if ( $filters ) {
			list( $where, $filter_args ) = self::visit_where( '1000-01-01 00:00:00', '9999-12-31 00:00:00', $filters );
			$filter_sql                  = ' AND ' . $where;
		}

		$base = ' FROM ' . $orders . ' o LEFT JOIN ' . Store::table( 'visits' ) . " v ON v.visit_id = o.visit_id AND o.visit_id <> '' WHERE o.status = 'paid' AND o.created_at >= %s AND o.created_at < %s" . $filter_sql;
		$args = array_merge( array( $from_utc, $to_utc ), $filter_args );

		foreach ( self::rows( 'SELECT ' . $day . ' AS d, COUNT(*) AS visits, SUM(o.total) AS value' . $base . ' GROUP BY d', $args ) as $r ) {
			self::put( $out, $r['d'], 'rev_total', 'all', $r );
		}

		if ( ! $filters ) {
			foreach ( self::rows( 'SELECT ' . $day . ' AS d, COUNT(*) AS visits, SUM(o.total) AS value' . $base . " AND (v.visit_id IS NULL OR o.visit_id = '') GROUP BY d", $args ) as $r ) {
				self::put( $out, $r['d'], 'rev_total', 'unattributed', $r );
			}
		}

		foreach ( $groups as $dim => $col ) {
			$sql = 'SELECT ' . $day . ' AS d, ' . $col . ' AS label, COUNT(*) AS visits, SUM(o.total) AS value' . $base . ' AND v.visit_id IS NOT NULL GROUP BY d, label';
			foreach ( self::rows( $sql, $args ) as $r ) {
				if ( null === $r['label'] || ( '' === $r['label'] && 'rev_channel' !== $dim ) ) {
					continue;
				}
				self::put( $out, $r['d'], $dim, $r['label'], $r );
			}
		}
	}
}
