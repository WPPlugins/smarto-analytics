<?php
/**
 * Reads stats for the dashboard, widget, emails and blocks.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Core\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Merges daily summaries (finished days) with live raw numbers (days not yet
 * summarized). With filters, everything comes from raw rows inside the raw
 * retention window.
 */
final class Query {

	/**
	 * Live results cached for the request.
	 *
	 * @var array
	 */
	private static $live = array();

	/**
	 * First local date that still has raw rows by retention.
	 *
	 * @return string
	 */
	public static function raw_start() {
		$days = max( 1, (int) Options::get( 'retention_raw', 180 ) );
		return wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	}

	/**
	 * Splits a range into summary and live parts.
	 *
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @param array  $filters Filters.
	 * @return array{summary:array|null,live:array|null}
	 */
	public static function plan( $from, $to, array $filters ) {
		$today = Store::today();
		$to    = min( $to, $today );
		if ( $from > $to ) {
			return array(
				'summary' => null,
				'live'    => null,
			);
		}
		if ( $filters ) {
			$from = max( $from, self::raw_start() );
			return array(
				'summary' => null,
				'live'    => $from <= $to ? array( $from, $to ) : null,
			);
		}
		$through = Rollup::through();
		if ( '' === $through || $through < $from ) {
			return array(
				'summary' => null,
				'live'    => array( $from, $to ),
			);
		}
		$summary_to = min( $to, $through );
		$live_from  = gmdate( 'Y-m-d', strtotime( $through . ' +1 day' ) );
		return array(
			'summary' => array( $from, $summary_to ),
			'live'    => $live_from <= $to ? array( $live_from, $to ) : null,
		);
	}

	/**
	 * Raw aggregation for a local date range (cached per request).
	 *
	 * @param array $range   [from, to].
	 * @param array $filters Filters.
	 * @return array
	 */
	private static function live( array $range, array $filters ) {
		$key = md5( wp_json_encode( array( $range, $filters ) ) );
		if ( ! isset( self::$live[ $key ] ) ) {
			list( $from, $to )  = Store::utc_bounds( $range[0], $range[1] );
			self::$live[ $key ] = Aggregator::compute( $from, $to, $filters );
		}
		return self::$live[ $key ];
	}

	/**
	 * Totals and a per-day series.
	 *
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @param array  $filters Filters.
	 * @return array{totals:array,days:array}
	 */
	public static function totals( $from, $to, array $filters = array() ) {
		global $wpdb;
		$plan  = self::plan( $from, $to, $filters );
		$empty = array(
			'visitors'  => 0,
			'visits'    => 0,
			'pageviews' => 0,
			'bounces'   => 0,
			'duration'  => 0,
		);

		$days = array();
		for ( $d = $from; $d <= $to; $d = gmdate( 'Y-m-d', strtotime( $d . ' +1 day' ) ) ) {
			$days[ $d ] = $empty;
		}

		if ( $plan['summary'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- report read.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT date, visitors, visits, pageviews, bounces, duration FROM %i WHERE date BETWEEN %s AND %s', Store::table( 'daily' ), $plan['summary'][0], $plan['summary'][1] ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$days[ $r['date'] ] = array_map( 'intval', array_diff_key( $r, array( 'date' => 1 ) ) );
			}
		}
		if ( $plan['live'] ) {
			foreach ( self::live( $plan['live'], $filters ) as $date => $day ) {
				if ( isset( $days[ $date ] ) && isset( $day['totals'] ) ) {
					$days[ $date ] = $day['totals'];
				}
			}
		}

		$totals = $empty;
		foreach ( $days as $day ) {
			foreach ( $totals as $k => $v ) {
				$totals[ $k ] += (int) ( $day[ $k ] ?? 0 );
			}
		}
		return array(
			'totals' => $totals,
			'days'   => $days,
		);
	}

	/**
	 * Ranked rows of one breakdown.
	 *
	 * @param string $dim     Dimension.
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @param array  $filters Filters.
	 * @param array  $args    limit, offset, search, sort, order (asc|desc).
	 * @return array{rows:array,total:int}
	 */
	public static function breakdown( $dim, $from, $to, array $filters = array(), array $args = array() ) {
		global $wpdb;
		$args = array_merge(
			array(
				'limit'  => 10,
				'offset' => 0,
				'search' => '',
				'sort'   => 'auto',
				'order'  => 'desc',
			),
			$args
		);

		$plan   = self::plan( $from, $to, $filters );
		$merged = array();
		// Pages keep their title in the second part of a summary label, events their detail.
		$extra = 0 === strpos( $dim, 'ev_' ) ? 'detail' : 'title';

		if ( $plan['summary'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- report read.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT label_hash, MAX(label) AS label, SUM(visitors) AS visitors, SUM(visits) AS visits, SUM(pageviews) AS pageviews, SUM(bounces) AS bounces, SUM(duration) AS duration, SUM(value) AS value FROM %i WHERE dim = %s AND date BETWEEN %s AND %s GROUP BY label_hash', Store::table( 'daily_dim' ), $dim, $plan['summary'][0], $plan['summary'][1] ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$parts                      = explode( "\t", (string) $r['label'], 2 );
				$merged[ $r['label_hash'] ] = array(
					'label'     => $parts[0],
					'title'     => 'title' === $extra ? ( $parts[1] ?? '' ) : '',
					'detail'    => 'detail' === $extra ? ( $parts[1] ?? '' ) : '',
					'visitors'  => (int) $r['visitors'],
					'visits'    => (int) $r['visits'],
					'pageviews' => (int) $r['pageviews'],
					'bounces'   => (int) $r['bounces'],
					'duration'  => (int) $r['duration'],
					'value'     => (int) $r['value'],
				);
			}
		}

		if ( $plan['live'] ) {
			foreach ( self::live( $plan['live'], $filters ) as $day ) {
				$titles  = $day['titles'] ?? array();
				$details = $day['details'][ $dim ] ?? array();
				foreach ( (array) ( $day['dims'][ $dim ] ?? array() ) as $label => $r ) {
					$label = (string) $label;
					$hash  = md5( $label );
					if ( ! isset( $merged[ $hash ] ) ) {
						$merged[ $hash ] = array(
							'label'     => $label,
							'title'     => '',
							'detail'    => '',
							'visitors'  => 0,
							'visits'    => 0,
							'pageviews' => 0,
							'bounces'   => 0,
							'duration'  => 0,
							'value'     => 0,
						);
					}
					$keys = array( 'visitors', 'visits', 'pageviews', 'bounces', 'duration', 'value' );
					foreach ( $keys as $i => $k ) {
						$merged[ $hash ][ $k ] += (int) $r[ $i ];
					}
					if ( 'title' === $extra && isset( $titles[ $label ] ) ) {
						$merged[ $hash ]['title'] = $titles[ $label ];
					}
					if ( isset( $details[ $label ] ) ) {
						$merged[ $hash ]['detail'] = $details[ $label ];
					}
				}
			}
		}

		$rows = array_values( $merged );
		if ( '' !== $args['search'] ) {
			$needle = mb_strtolower( $args['search'] );
			$rows   = array_values(
				array_filter(
					$rows,
					static function ( $r ) use ( $needle ) {
						return false !== mb_strpos( mb_strtolower( $r['label'] . ' ' . $r['title'] ), $needle );
					}
				)
			);
		}

		self::sort_rows( $rows, 'auto' === $args['sort'] ? self::main_metric( $dim ) : $args['sort'], $args['order'] );

		$total = count( $rows );
		if ( $args['limit'] > 0 ) {
			$rows = array_slice( $rows, (int) $args['offset'], (int) $args['limit'] );
		}

		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Columns a table can be sorted by.
	 */
	const SORTS = array( 'label', 'visitors', 'visits', 'pageviews', 'value', 'bounce', 'avg_visit', 'avg_time', 'scroll', 'growth', 'entrances', 'exits', 'exit_rate', 'posts', 'per_post' );

	/**
	 * The count a breakdown ranks by when no sort is asked for.
	 *
	 * @param string $dim Dimension.
	 * @return string
	 */
	public static function main_metric( $dim ) {
		if ( in_array( $dim, array( 'page', 'post', 'scroll', 'time', 'hour' ), true ) || 0 === strpos( $dim, 'ev_' ) ) {
			return 'pageviews';
		}
		return 0 === strpos( $dim, 'rev_' ) ? 'value' : 'visits';
	}

	/**
	 * Value of a row for a sort key, including rates worked out from the counts.
	 *
	 * @param array  $r    Row.
	 * @param string $sort Sort key.
	 * @return float
	 */
	private static function sort_value( array $r, $sort ) {
		$div = static function ( $a, $b ) {
			return $b > 0 ? $a / $b : 0;
		};
		switch ( $sort ) {
			case 'bounce':
				return $div( $r['bounces'], $r['visits'] );
			case 'avg_visit':
				return $div( $r['duration'], $r['visits'] );
			case 'avg_time':
				return $div( $r['duration'], $r['bounces'] );
			case 'scroll':
				return $div( $r['value'], $r['bounces'] );
			case 'exit_rate':
				return $div( $r['exits'] ?? 0, $r['pageviews'] );
			case 'per_post':
				return $div( $r['pageviews'], $r['posts'] ?? 0 );
			case 'growth':
				$now    = (float) ( $r['growth_now'] ?? 0 );
				$before = (float) ( $r['prev'] ?? 0 );
				if ( $before <= 0 ) {
					return $now > 0 ? PHP_INT_MAX : 0;
				}
				return ( $now - $before ) / $before;
			default:
				return (float) ( $r[ $sort ] ?? 0 );
		}
	}

	/**
	 * Sorts rows in place; ties go by label so pages do not jump around.
	 *
	 * @param array  $rows  Rows.
	 * @param string $sort  Sort key from SORTS.
	 * @param string $order asc or desc.
	 */
	public static function sort_rows( array &$rows, $sort, $order = 'desc' ) {
		$sort = in_array( $sort, self::SORTS, true ) ? $sort : 'visits';
		$dir  = 'asc' === $order ? 1 : -1;
		usort(
			$rows,
			static function ( $a, $b ) use ( $sort, $dir ) {
				if ( 'label' === $sort ) {
					return $dir * strnatcasecmp( (string) $a['label'], (string) $b['label'] );
				}
				$diff = self::sort_value( $a, $sort ) <=> self::sort_value( $b, $sort );
				return 0 !== $diff ? $dir * $diff : strnatcasecmp( (string) $a['label'], (string) $b['label'] );
			}
		);
	}

	/**
	 * Per-day values for the top labels of a breakdown (share over time).
	 *
	 * @param string $dim     Dimension.
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @param array  $labels  Labels to follow.
	 * @param string $metric  visitors|visits|pageviews|value.
	 * @param array  $filters Filters.
	 * @return array label => [ date => value ]
	 */
	public static function dim_series( $dim, $from, $to, array $labels, $metric = 'visits', array $filters = array() ) {
		global $wpdb;
		$index  = array_search( $metric, array( 'visitors', 'visits', 'pageviews', 'bounces', 'duration', 'value' ), true );
		$index  = false === $index ? 1 : $index;
		$plan   = self::plan( $from, $to, $filters );
		$series = array();
		foreach ( $labels as $label ) {
			$series[ (string) $label ] = array();
			for ( $d = $from; $d <= $to; $d = gmdate( 'Y-m-d', strtotime( $d . ' +1 day' ) ) ) {
				$series[ (string) $label ][ $d ] = 0;
			}
		}
		if ( ! $labels ) {
			return $series;
		}

		if ( $plan['summary'] ) {
			$hashes = array_map( 'md5', array_map( 'strval', $labels ) );
			$in     = implode( ', ', array_fill( 0, count( $hashes ), '%s' ) );
			$col    = array( 'visitors', 'visits', 'pageviews', 'bounces', 'duration', 'value' )[ $index ];
			$sql    = 'SELECT date, label, ' . $col . ' AS v FROM %i WHERE dim = %s AND date BETWEEN %s AND %s AND label_hash IN (' . $in . ')';
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- placeholders built above.
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( Store::table( 'daily_dim' ), $dim, $plan['summary'][0], $plan['summary'][1] ), $hashes ) ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$label = explode( "\t", (string) $r['label'], 2 )[0];
				if ( isset( $series[ $label ][ $r['date'] ] ) ) {
					$series[ $label ][ $r['date'] ] = (int) $r['v'];
				}
			}
		}
		if ( $plan['live'] ) {
			foreach ( self::live( $plan['live'], $filters ) as $date => $day ) {
				foreach ( $labels as $label ) {
					$label = (string) $label;
					if ( isset( $day['dims'][ $dim ][ $label ], $series[ $label ][ $date ] ) ) {
						$series[ $label ][ $date ] = (int) $day['dims'][ $dim ][ $label ][ $index ];
					}
				}
			}
		}
		return $series;
	}

	/**
	 * Realtime: the last 30 minutes from raw rows.
	 *
	 * @return array
	 */
	public static function realtime() {
		global $wpdb;
		$visits = Store::table( 'visits' );
		$hits   = Store::table( 'hits' );
		$since  = gmdate( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS );
		$active = gmdate( 'Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live data.
		$online     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT visitor) FROM %i WHERE last_at >= %s', $visits, $active ) );
		$per_minute = $wpdb->get_results( $wpdb->prepare( 'SELECT FLOOR(TIMESTAMPDIFF(SECOND, %s, created_at) / 60) AS m, COUNT(*) AS views FROM %i WHERE created_at >= %s GROUP BY m', $since, $hits, $since ), ARRAY_A );
		$pages      = $wpdb->get_results( $wpdb->prepare( 'SELECT path AS label, MAX(title) AS title, COUNT(*) AS pageviews FROM %i WHERE created_at >= %s GROUP BY path ORDER BY pageviews DESC LIMIT 10', $hits, $since ), ARRAY_A );
		$sources    = $wpdb->get_results( $wpdb->prepare( "SELECT IF(referrer_host = '', channel, referrer_host) AS label, COUNT(*) AS visits FROM %i WHERE last_at >= %s GROUP BY label ORDER BY visits DESC LIMIT 10", $visits, $since ), ARRAY_A );
		$recent     = $wpdb->get_results( $wpdb->prepare( 'SELECT started_at, last_at, pageviews, entry_path, exit_path, referrer_host, channel, ai, country, device, browser, os FROM %i WHERE last_at >= %s ORDER BY last_at DESC LIMIT 50', $visits, $since ), ARRAY_A );
		$views      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', $hits, $since ) );
		$visitors   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT visitor) FROM %i WHERE last_at >= %s', $visits, $since ) );
		// phpcs:enable

		$minutes = array_fill( 0, 30, 0 );
		foreach ( (array) $per_minute as $r ) {
			$m = (int) $r['m'];
			if ( $m >= 0 && $m < 30 ) {
				$minutes[ $m ] = (int) $r['views'];
			}
		}

		return array(
			'online'   => $online,
			'visitors' => $visitors,
			'views'    => $views,
			'minutes'  => $minutes,
			'pages'    => (array) $pages,
			'sources'  => (array) $sources,
			'recent'   => (array) $recent,
		);
	}

	/**
	 * People active in the last five minutes.
	 *
	 * @return int
	 */
	public static function online() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live data.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT visitor) FROM %i WHERE last_at >= %s', Store::table( 'visits' ), gmdate( 'Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS ) ) );
	}

	/**
	 * Bot counters for a range.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return array
	 */
	public static function bots( $from, $to ) {
		global $wpdb;
		$daily = Store::table( 'bot_daily' );
		$pages = Store::table( 'bot_pages' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- report read.
		$by_kind  = $wpdb->get_results( $wpdb->prepare( 'SELECT kind AS label, SUM(hits) AS hits FROM %i WHERE date BETWEEN %s AND %s GROUP BY kind ORDER BY hits DESC', $daily, $from, $to ), ARRAY_A );
		$by_name  = $wpdb->get_results( $wpdb->prepare( 'SELECT label, kind, SUM(hits) AS hits FROM %i WHERE date BETWEEN %s AND %s GROUP BY label, kind ORDER BY hits DESC LIMIT 100', $daily, $from, $to ), ARRAY_A );
		$per_day  = $wpdb->get_results( $wpdb->prepare( 'SELECT date, kind, SUM(hits) AS hits FROM %i WHERE date BETWEEN %s AND %s GROUP BY date, kind', $daily, $from, $to ), ARRAY_A );
		$ai_pages = $wpdb->get_results( $wpdb->prepare( "SELECT path AS label, SUM(hits) AS hits, COUNT(DISTINCT label) AS bots, SUBSTRING_INDEX(GROUP_CONCAT(label ORDER BY hits DESC SEPARATOR '|'), '|', 1) AS top FROM %i WHERE date BETWEEN %s AND %s AND kind IN ('ai_crawler', 'ai_fetcher') GROUP BY path_hash, path ORDER BY hits DESC LIMIT 50", $pages, $from, $to ), ARRAY_A );
		$llms     = $wpdb->get_results( $wpdb->prepare( "SELECT label, path, SUM(hits) AS hits FROM %i WHERE date BETWEEN %s AND %s AND kind = 'llms' GROUP BY label, path ORDER BY hits DESC LIMIT 50", $pages, $from, $to ), ARRAY_A );
		// phpcs:enable

		return array(
			'by_kind'  => (array) $by_kind,
			'by_name'  => (array) $by_name,
			'per_day'  => (array) $per_day,
			'ai_pages' => (array) $ai_pages,
			'llms'     => (array) $llms,
		);
	}

	/**
	 * Core Web Vitals (75th percentile) from raw rows.
	 *
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @param array  $filters Filters.
	 * @return array
	 */
	public static function vitals( $from, $to, array $filters = array() ) {
		global $wpdb;
		$from = max( $from, self::raw_start() );
		if ( $from > $to ) {
			return array();
		}
		list( $start, $end )  = Store::utc_bounds( $from, $to );
		list( $where, $args ) = Aggregator::visit_where( $start, $end, $filters );
		$base                 = ' FROM ' . Store::table( 'hits' ) . ' h JOIN ' . Store::table( 'visits' ) . ' v ON v.visit_id = h.visit_id WHERE ' . $where;

		$out = array();
		foreach ( array( 'lcp', 'inp', 'cls' ) as $metric ) {
			foreach ( array(
				''        => '',
				'mobile'  => " AND v.device = 'mobile'",
				'desktop' => " AND v.device = 'desktop'",
			) as $device => $device_sql ) {
				$cond = ' AND h.' . $metric . ' > 0' . $device_sql;
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed fragments, values prepared.
				$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . $base . $cond, $args ) );
				$value = null;
				if ( $count > 0 ) {
					$offset = (int) floor( 0.75 * ( $count - 1 ) );
					// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed fragments, values prepared.
					$value = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT h.' . $metric . $base . $cond . ' ORDER BY h.' . $metric . ' LIMIT 1 OFFSET ' . $offset, $args ) );
					if ( 'cls' === $metric ) {
						$value = max( 0, $value - 1 );
					}
				}
				$out[ $metric ][ '' === $device ? 'all' : $device ] = array(
					'p75'   => $value,
					'count' => $count,
				);
			}
		}

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed fragments, values prepared.
		$out['slow_pages'] = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT h.path AS label, COUNT(*) AS loads, ROUND(AVG(h.lcp)) AS lcp' . $base . ' AND h.lcp > 0 GROUP BY h.path HAVING loads >= 3 ORDER BY lcp DESC LIMIT 10', $args ), ARRAY_A );

		return $out;
	}

	/**
	 * Latest orders with the source of their visit.
	 *
	 * @param int $limit Rows.
	 * @return array
	 */
	public static function recent_orders( $limit = 15 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- report read.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT o.source, o.order_ref, o.total, o.refunded, o.currency, o.status, o.coupon, o.country, o.new_customer, o.created_at, v.channel, v.referrer_host, v.entry_path, v.ai FROM %i o LEFT JOIN %i v ON v.visit_id = o.visit_id AND o.visit_id <> \'\' ORDER BY o.created_at DESC LIMIT %d', Store::table( 'orders' ), Store::table( 'visits' ), $limit ), ARRAY_A );
	}

	/**
	 * Whether any order was ever recorded.
	 *
	 * @return bool
	 */
	public static function has_orders() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tiny check.
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', Store::table( 'orders' ) ) );
	}

	/**
	 * Views per post id for a range (for post stats and popular posts).
	 *
	 * @param string $from  Local date.
	 * @param string $to    Local date.
	 * @param int    $limit Max posts (0 = all).
	 * @return array post_id => views
	 */
	public static function post_views( $from, $to, $limit = 0 ) {
		$result = self::breakdown(
			'post',
			$from,
			$to,
			array(),
			array(
				'limit' => $limit,
				'sort'  => 'pageviews',
			)
		);
		$out    = array();
		foreach ( $result['rows'] as $r ) {
			$out[ (int) $r['label'] ] = (int) $r['pageviews'];
		}
		return $out;
	}
}
