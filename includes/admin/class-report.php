<?php
/**
 * Builds the data each dashboard screen needs.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Store;
use WPSmarto\Analytics\Data\Content;
use WPSmarto\Analytics\Data\Filters;
use WPSmarto\Analytics\Data\Goals;
use WPSmarto\Analytics\Data\Intervals;
use WPSmarto\Analytics\Data\Query;
use WPSmarto\Analytics\Data\Shop;
use WPSmarto\Analytics\Integrations\Commerce\Commerce;
use WPSmarto\Analytics\Tracking\Referrer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One payload per screen, so each screen is one request.
 */
final class Report {

	const SCREENS = array( 'overview', 'pages', 'content', 'sources', 'ai', 'audience', 'engagement', 'events', 'forms', 'goals', 'revenue', 'google', 'year', 'bots' );

	const RANGES = array( 'today', 'yesterday', 'thisweek', 'lastweek', '7d', '30d', '60d', '90d', 'month', 'lastmonth', '3m', '6m', '12m', 'thisyear', 'lastyear', 'all', 'custom' );

	/**
	 * Local date range for a preset.
	 *
	 * @param string $range Preset.
	 * @param string $from  Custom start.
	 * @param string $to    Custom end.
	 * @return array{0:string,1:string}
	 */
	public static function dates( $range, $from = '', $to = '' ) {
		$now   = time();
		$today = wp_date( 'Y-m-d', $now );
		$ago   = static function ( $days ) use ( $now ) {
			return wp_date( 'Y-m-d', $now - $days * DAY_IN_SECONDS );
		};
		$local = new \DateTimeImmutable( $today, wp_timezone() );
		switch ( $range ) {
			case 'today':
				return array( $today, $today );
			case 'yesterday':
				return array( $ago( 1 ), $ago( 1 ) );
			case 'thisweek':
			case 'lastweek':
				$back  = ( (int) $local->format( 'w' ) - (int) get_option( 'start_of_week', 1 ) + 7 ) % 7;
				$start = $local->modify( '-' . $back . ' days' );
				if ( 'thisweek' === $range ) {
					return array( $start->format( 'Y-m-d' ), $today );
				}
				return array( $start->modify( '-7 days' )->format( 'Y-m-d' ), $start->modify( '-1 day' )->format( 'Y-m-d' ) );
			case '30d':
				return array( $ago( 29 ), $today );
			case '60d':
				return array( $ago( 59 ), $today );
			case '90d':
				return array( $ago( 89 ), $today );
			case 'month':
				return array( wp_date( 'Y-m-01', $now ), $today );
			case 'lastmonth':
				$first = new \DateTimeImmutable( wp_date( 'Y-m-01', $now ), wp_timezone() );
				return array( $first->modify( '-1 month' )->format( 'Y-m-d' ), $first->modify( '-1 day' )->format( 'Y-m-d' ) );
			case '3m':
				return array( $local->modify( '-3 months +1 day' )->format( 'Y-m-d' ), $today );
			case '6m':
				return array( $local->modify( '-6 months +1 day' )->format( 'Y-m-d' ), $today );
			case '12m':
				return array( $ago( 364 ), $today );
			case 'thisyear':
				return array( wp_date( 'Y-01-01', $now ), $today );
			case 'lastyear':
				$year = (int) wp_date( 'Y', $now ) - 1;
				return array( $year . '-01-01', $year . '-12-31' );
			case 'all':
				return array( self::first_day(), $today );
			case 'custom':
				if ( self::valid_date( $from ) && self::valid_date( $to ) ) {
					return $from <= $to ? array( $from, min( $to, $today ) ) : array( $to, min( $from, $today ) );
				}
				return array( $ago( 6 ), $today );
			default:
				return array( $ago( 6 ), $today );
		}
	}

	/**
	 * First day with stats: the oldest summary, else the day the plugin was installed.
	 *
	 * @return string
	 */
	private static function first_day() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one small read.
		$first = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(date) FROM %i', Store::table( 'daily' ) ) );
		if ( ! self::valid_date( $first ) ) {
			$installed = (string) get_option( 'smarto_analytics_installed', '' );
			$first     = '' !== $installed ? Store::local_date( $installed ) : wp_date( 'Y-m-d' );
		}
		return min( $first, wp_date( 'Y-m-d' ) );
	}

	/**
	 * The same length of time just before a range.
	 *
	 * @param string $from Start.
	 * @param string $to   End.
	 * @return array{0:string,1:string}
	 */
	public static function previous( $from, $to ) {
		$days = (int) ( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
		$end  = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
		return array( gmdate( 'Y-m-d', strtotime( $end . ' -' . ( $days - 1 ) . ' days' ) ), $end );
	}

	/**
	 * Y-m-d check.
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	public static function valid_date( $date ) {
		return is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && strtotime( $date );
	}

	/**
	 * Clean filters from request input.
	 *
	 * @param mixed $raw JSON string or array.
	 * @return array
	 */
	public static function filters( $raw ) {
		return Filters::clean( $raw );
	}

	/**
	 * Payload for a screen.
	 *
	 * @param string $screen Screen id.
	 * @param array  $args   from, to, filters, compare, tab, limit, offset, search, sort, order, interval.
	 * @return array
	 */
	public static function build( $screen, array $args ) {
		$args   = array_merge(
			array(
				'sort'     => 'auto',
				'order'    => 'desc',
				'interval' => 'auto',
			),
			$args
		);
		$base   = array(
			'from'     => $args['from'],
			'to'       => $args['to'],
			'rawStart' => Query::raw_start(),
			'filtered' => ! empty( $args['filters'] ),
			'interval' => Intervals::pick( $args['interval'], $args['from'], $args['to'] ),
		);
		$method = 'screen_' . $screen;
		return array_merge( $base, self::$method( $args ) );
	}

	/**
	 * Fills missing titles of landing and exit pages from the page report.
	 *
	 * @param string $dim  Dimension.
	 * @param array  $rows Rows.
	 * @param array  $args Request args.
	 * @return array
	 */
	private static function with_titles( $dim, array $rows, array $args ) {
		if ( ! in_array( $dim, array( 'entry', 'exit', 'ai_page', 'rev_page' ), true ) ) {
			return $rows;
		}
		$titles = self::titles( $args );
		foreach ( $rows as &$row ) {
			if ( '' === $row['title'] && isset( $titles[ $row['label'] ] ) ) {
				$row['title'] = $titles[ $row['label'] ];
			}
		}
		unset( $row );
		return $rows;
	}

	/**
	 * Top rows of a breakdown (cards, not paged).
	 *
	 * @param string $dim  Dimension.
	 * @param array  $args Request args.
	 * @param array  $more Breakdown args.
	 * @return array
	 */
	private static function rows( $dim, array $args, array $more = array() ) {
		$result = Query::breakdown( $dim, $args['from'], $args['to'], $args['filters'], $more );
		return array(
			'rows'  => self::with_titles( $dim, $result['rows'], $args ),
			'total' => $result['total'],
		);
	}

	/**
	 * A paged, sortable table. With compare on, each row gets "prev" (the main
	 * count in the period before) for the change column.
	 *
	 * @param string        $dim   Dimension.
	 * @param array         $args  Request args.
	 * @param callable|null $keep  Keeps only rows this returns true for.
	 * @param bool          $pages Add entrances, exits and exit rate (page report).
	 * @return array
	 */
	private static function table( $dim, array $args, $keep = null, $pages = false ) {
		$metric = Query::main_metric( $dim );
		$all    = Query::breakdown(
			$dim,
			$args['from'],
			$args['to'],
			$args['filters'],
			array(
				'limit'  => 0,
				'search' => $args['search'],
			)
		);
		$rows   = $all['rows'];
		if ( $keep ) {
			$rows = array_values( array_filter( $rows, $keep ) );
		}

		if ( $pages ) {
			$entries = array();
			$exits   = array();
			foreach ( array( 'entry', 'exit' ) as $side ) {
				$list = Query::breakdown( $side, $args['from'], $args['to'], $args['filters'], array( 'limit' => 0 ) );
				foreach ( $list['rows'] as $r ) {
					if ( 'entry' === $side ) {
						$entries[ $r['label'] ] = (int) $r['visits'];
					} else {
						$exits[ $r['label'] ] = (int) $r['visits'];
					}
				}
			}
			foreach ( $rows as &$row ) {
				$row['entrances'] = $entries[ $row['label'] ] ?? 0;
				$row['exits']     = $exits[ $row['label'] ] ?? 0;
			}
			unset( $row );
		}

		if ( $args['compare'] ) {
			list( $pf, $pt ) = self::previous( $args['from'], $args['to'] );
			$before          = array();
			foreach ( Query::breakdown( $dim, $pf, $pt, $args['filters'], array( 'limit' => 0 ) )['rows'] as $r ) {
				$before[ $r['label'] ] = (int) $r[ $metric ];
			}
			foreach ( $rows as &$row ) {
				$row['prev']       = $before[ $row['label'] ] ?? 0;
				$row['growth_now'] = (int) $row[ $metric ];
			}
			unset( $row );
		}

		$sort = in_array( $args['sort'], Query::SORTS, true ) ? $args['sort'] : $metric;
		if ( 'growth' === $sort && ! $args['compare'] ) {
			$sort = $metric;
		}
		Query::sort_rows( $rows, $sort, $args['order'] );

		return array(
			'rows'   => self::with_titles( $dim, array_slice( $rows, (int) $args['offset'], (int) $args['limit'] ), $args ),
			'total'  => count( $rows ),
			'sort'   => $sort,
			'order'  => 'asc' === $args['order'] ? 'asc' : 'desc',
			'metric' => $metric,
		);
	}

	/**
	 * Page titles by path for the range (cached per request).
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function titles( array $args ) {
		static $cache = array();
		$key          = $args['from'] . $args['to'];
		if ( ! isset( $cache[ $key ] ) ) {
			$pages         = Query::breakdown( 'page', $args['from'], $args['to'], array(), array( 'limit' => 0 ) );
			$cache[ $key ] = array();
			foreach ( $pages['rows'] as $page ) {
				if ( '' !== $page['title'] ) {
					$cache[ $key ][ $page['label'] ] = $page['title'];
				}
			}
		}
		return $cache[ $key ];
	}

	/**
	 * Chart series by hour (a single day), day, week or month.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function series( array $args ) {
		$data = Query::totals( $args['from'], $args['to'], $args['filters'] );
		$unit = Intervals::pick( $args['interval'], $args['from'], $args['to'] );
		$out  = array(
			'totals' => $data['totals'],
			'unit'   => $unit,
		);

		if ( 'hour' === $unit ) {
			$hours = self::rows( 'hour', $args, array( 'limit' => 0 ) );
			$by    = array_column( $hours['rows'], null, 'label' );
			foreach ( array( 'labels', 'visitors', 'visits', 'pageviews' ) as $key ) {
				$out[ $key ] = array();
			}
			for ( $h = 0; $h < 24; $h++ ) {
				$key                = str_pad( (string) $h, 2, '0', STR_PAD_LEFT );
				$out['labels'][]    = $key . ':00';
				$out['visitors'][]  = (int) ( $by[ $key ]['visitors'] ?? 0 );
				$out['visits'][]    = (int) ( $by[ $key ]['visits'] ?? 0 );
				$out['pageviews'][] = (int) ( $by[ $key ]['pageviews'] ?? 0 );
			}
			return $out;
		}

		$out['labels'] = Intervals::labels( $args['from'], $args['to'], $unit );
		foreach ( array( 'visitors', 'visits', 'pageviews' ) as $metric ) {
			$out[ $metric ] = Intervals::sum( wp_list_pluck( $data['days'], $metric ), $args['from'], $args['to'], $unit );
		}
		return $out;
	}

	/**
	 * Trend chart data from label => [ date => value ] series.
	 *
	 * @param array $series Series per label.
	 * @param array $args   Request args.
	 * @return array
	 */
	private static function trend( array $series, array $args ) {
		$unit = Intervals::pick( $args['interval'], $args['from'], $args['to'] );
		$unit = 'hour' === $unit ? 'day' : $unit;
		$out  = array();
		foreach ( $series as $name => $values ) {
			$out[] = array(
				'name'   => (string) $name,
				'values' => Intervals::sum( $values, $args['from'], $args['to'], $unit ),
			);
		}
		return array(
			'labels' => Intervals::labels( $args['from'], $args['to'], $unit ),
			'unit'   => $unit,
			'series' => $out,
		);
	}

	/**
	 * Overview screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_overview( array $args ) {
		$current = self::series( $args );
		$out     = array(
			'current'   => $current,
			'pages'     => self::rows( 'page', $args, array( 'limit' => 8 ) ),
			'channels'  => self::rows( 'channel', $args, array( 'limit' => 8 ) ),
			'referrers' => self::rows( 'referrer', $args, array( 'limit' => 8 ) ),
			'ai'        => self::rows( 'ai', $args, array( 'limit' => 8 ) ),
			'countries' => self::rows( 'country', $args, array( 'limit' => 8 ) ),
			'devices'   => self::rows( 'device', $args, array( 'limit' => 5 ) ),
			'browsers'  => self::rows( 'browser', $args, array( 'limit' => 8 ) ),
			'landing'   => self::rows( 'entry', $args, array( 'limit' => 8 ) ),
			'campaigns' => self::rows( 'utm_campaign', $args, array( 'limit' => 8 ) ),
			'returning' => self::rows( 'returning', $args, array( 'limit' => 2 ) ),
			'online'    => Query::online(),
			'bots'      => array_sum( array_map( 'intval', wp_list_pluck( Query::bots( $args['from'], $args['to'] )['by_kind'], 'hits' ) ) ),
		);
		// Notes and alerts are about the whole site, so only people who see all stats get them.
		if ( \WPSmarto\Analytics\Core\Access::sees_all() ) {
			$out['notes']  = \WPSmarto\Analytics\Notes\Notes::between( $args['from'], $args['to'] );
			$out['alerts'] = \WPSmarto\Analytics\Notes\Notes::unread_alerts( get_current_user_id() );
		}
		if ( $args['compare'] ) {
			list( $pf, $pt ) = self::previous( $args['from'], $args['to'] );
			$out['previous'] = self::series(
				array_merge(
					$args,
					array(
						'from'     => $pf,
						'to'       => $pt,
						'interval' => $current['unit'],
					)
				)
			);
		}
		return $out;
	}

	/**
	 * Year in Review: the tab is the year.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_year( array $args ) {
		return \WPSmarto\Analytics\Data\Year_Review::build( (int) $args['tab'], self::first_day(), $args['filters'] );
	}

	/**
	 * Pages screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_pages( array $args ) {
		$tab = in_array( $args['tab'], array( 'page', 'entry', 'exit' ), true ) ? $args['tab'] : 'page';
		return array(
			'tab'   => $tab,
			'table' => self::table( $tab, $args, null, 'page' === $tab ),
		);
	}

	/**
	 * Content screen: views by author, post type, category, tag and post age.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_content( array $args ) {
		$tab    = in_array( $args['tab'], Content::TABS, true ) ? $args['tab'] : 'author';
		$groups = Content::groups( $args['from'], $args['to'], $args['filters'] );
		$rows   = array_values( $groups[ $tab ] );

		if ( '' !== $args['search'] ) {
			$needle = mb_strtolower( $args['search'] );
			$rows   = array_values(
				array_filter(
					$rows,
					static function ( $r ) use ( $needle ) {
						return false !== mb_strpos( mb_strtolower( $r['title'] . ' ' . $r['label'] ), $needle );
					}
				)
			);
		}
		if ( $args['compare'] ) {
			list( $pf, $pt ) = self::previous( $args['from'], $args['to'] );
			$before          = Content::groups( $pf, $pt, $args['filters'] )[ $tab ];
			foreach ( $rows as &$row ) {
				$row['prev']       = (int) ( $before[ $row['label'] ]['pageviews'] ?? 0 );
				$row['growth_now'] = (int) $row['pageviews'];
			}
			unset( $row );
		}

		$sort = in_array( $args['sort'], Query::SORTS, true ) ? $args['sort'] : 'pageviews';
		if ( 'growth' === $sort && ! $args['compare'] ) {
			$sort = 'pageviews';
		}
		// Age groups read best from newest to oldest unless a column was picked.
		if ( 'age' === $tab && 'auto' === $args['sort'] ) {
			$order = array_flip( array_keys( Content::AGES ) );
			usort(
				$rows,
				static function ( $a, $b ) use ( $order ) {
					return $order[ $a['label'] ] <=> $order[ $b['label'] ];
				}
			);
		} else {
			Query::sort_rows( $rows, $sort, $args['order'] );
		}

		$counts = array();
		foreach ( $groups as $key => $list ) {
			$counts[ $key ] = count( $list );
		}
		return array(
			'tab'    => $tab,
			'counts' => $counts,
			'views'  => array_sum( wp_list_pluck( $groups['type'], 'pageviews' ) ),
			'table'  => array(
				'rows'   => array_slice( $rows, (int) $args['offset'], (int) $args['limit'] ),
				'total'  => count( $rows ),
				'sort'   => 'age' === $tab && 'auto' === $args['sort'] ? '' : $sort,
				'order'  => 'asc' === $args['order'] ? 'asc' : 'desc',
				'metric' => 'pageviews',
			),
		);
	}

	/**
	 * Sources screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_sources( array $args ) {
		$tabs = array( 'channel', 'referrer', 'search', 'social', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' );
		$tab  = in_array( $args['tab'], $tabs, true ) ? $args['tab'] : 'channel';

		if ( in_array( $tab, array( 'search', 'social' ), true ) ) {
			$table = self::table(
				'referrer',
				$args,
				static function ( $r ) use ( $tab ) {
					return 'search' === $tab ? Referrer::is_search_host( $r['label'] ) : Referrer::is_social_host( $r['label'] );
				}
			);
		} else {
			$table = self::table( $tab, $args );
		}

		$top    = self::rows( 'channel', $args, array( 'limit' => 6 ) );
		$labels = wp_list_pluck( $top['rows'], 'label' );
		return array(
			'tab'      => $tab,
			'table'    => $table,
			'channels' => $top,
			'trend'    => self::trend( Query::dim_series( 'channel', $args['from'], $args['to'], $labels, 'visits', $args['filters'] ), $args ),
		);
	}

	/**
	 * AI traffic screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_ai( array $args ) {
		$assistants = self::rows( 'ai', $args, array( 'limit' => 0 ) );
		$totals     = Query::totals( $args['from'], $args['to'], $args['filters'] );
		$ai_visits  = array_sum( wp_list_pluck( $assistants['rows'], 'visits' ) );
		$labels     = array_slice( wp_list_pluck( $assistants['rows'], 'label' ), 0, 6 );
		$bots       = Query::bots( $args['from'], $args['to'] );

		$crawlers = array_values(
			array_filter(
				$bots['by_name'],
				static function ( $r ) {
					return in_array( $r['kind'], array( 'ai_crawler', 'ai_fetcher' ), true );
				}
			)
		);

		return array(
			'assistants' => $assistants,
			'share'      => array(
				'ai'    => $ai_visits,
				'total' => (int) $totals['totals']['visits'],
			),
			'trend'      => self::trend( Query::dim_series( 'ai', $args['from'], $args['to'], $labels, 'visits', $args['filters'] ), $args ),
			'pages'      => self::rows( 'ai_page', $args, array( 'limit' => 20 ) ),
			'crawlers'   => $crawlers,
			'readPages'  => $bots['ai_pages'],
			'llms'       => $bots['llms'],
		);
	}

	/**
	 * Audience screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_audience( array $args ) {
		$out = array();
		foreach ( array( 'country', 'device', 'browser', 'os', 'language', 'screen', 'returning', 'logged_in' ) as $dim ) {
			$out[ $dim ] = self::rows( $dim, $args, array( 'limit' => 'country' === $dim ? 50 : 15 ) );
		}
		return $out;
	}

	/**
	 * Engagement screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_engagement( array $args ) {
		$labels = array();
		for ( $h = 0; $h < 24; $h++ ) {
			$labels[] = str_pad( (string) $h, 2, '0', STR_PAD_LEFT );
		}
		$series = Query::dim_series( 'hour', $args['from'], $args['to'], $labels, 'pageviews', $args['filters'] );
		$grid   = array_fill( 0, 7, array_fill( 0, 24, 0 ) );
		foreach ( $series as $hour => $days ) {
			foreach ( $days as $date => $value ) {
				$weekday                          = (int) gmdate( 'N', strtotime( $date ) ) - 1;
				$grid[ $weekday ][ (int) $hour ] += $value;
			}
		}
		return array(
			'scroll'  => self::rows(
				'scroll',
				$args,
				array(
					'limit' => 0,
					'sort'  => 'label',
					'order' => 'asc',
				)
			),
			'time'    => self::rows( 'time', $args, array( 'limit' => 0 ) ),
			'heatmap' => $grid,
			'vitals'  => Query::vitals( $args['from'], $args['to'], $args['filters'] ),
			'pages'   => self::rows( 'page', $args, array( 'limit' => 15 ) ),
		);
	}

	/**
	 * Events screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_events( array $args ) {
		$tabs   = array( 'outbound', 'affiliate', 'download', 'email', 'phone', 'whatsapp', 'messaging', 'form', 'media', '404', 'search', 'search_none' );
		$tab    = in_array( $args['tab'], $tabs, true ) ? $args['tab'] : 'outbound';
		$counts = array();
		foreach ( $tabs as $t ) {
			$r            = Query::breakdown( 'ev_' . $t, $args['from'], $args['to'], $args['filters'], array( 'limit' => 0 ) );
			$counts[ $t ] = array_sum( wp_list_pluck( $r['rows'], 'pageviews' ) );
		}
		return array(
			'tab'    => $tab,
			'counts' => $counts,
			'table'  => self::table( 'ev_' . $tab, $args ),
		);
	}

	/**
	 * Forms screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_forms( array $args ) {
		$data          = \WPSmarto\Analytics\Data\Forms::report( $args['from'], $args['to'], $args['filters'] );
		$data['trend'] = self::trend( array( 'submissions' => $data['by_day'] ), $args );
		unset( $data['by_day'] );
		return $data;
	}

	/**
	 * Goals screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_goals( array $args ) {
		$goals  = Goals::all();
		$result = Query::breakdown( 'goal', $args['from'], $args['to'], $args['filters'], array( 'limit' => 0 ) );
		$by     = array_column( $result['rows'], null, 'label' );
		$totals = Query::totals( $args['from'], $args['to'], $args['filters'] );
		$visits = max( 1, (int) $totals['totals']['visits'] );
		$rows   = array();
		foreach ( $goals as $goal ) {
			$conv   = (int) ( $by[ $goal['id'] ]['visits'] ?? 0 );
			$rows[] = array_merge(
				$goal,
				array(
					'conversions' => $conv,
					'rate'        => round( 100 * $conv / $visits, 2 ),
				)
			);
		}
		$ids = wp_list_pluck( $goals, 'id' );
		return array(
			'goals'   => $rows,
			'visits'  => (int) $totals['totals']['visits'],
			'canEdit' => current_user_can( 'manage_options' ),
			'trend'   => self::trend( Query::dim_series( 'goal', $args['from'], $args['to'], array_slice( $ids, 0, 6 ), 'visits', $args['filters'] ), $args ),
		);
	}

	/**
	 * Revenue screen.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_revenue( array $args ) {
		$total  = Query::breakdown( 'rev_total', $args['from'], $args['to'], $args['filters'], array( 'limit' => 0 ) );
		$by     = array_column( $total['rows'], null, 'label' );
		$totals = Query::totals( $args['from'], $args['to'], $args['filters'] );
		$out    = array(
			'currency'     => Commerce::currency(),
			'revenue'      => (int) ( $by['all']['value'] ?? 0 ),
			'orders'       => (int) ( $by['all']['visits'] ?? 0 ),
			'unattributed' => (int) ( $by['unattributed']['visits'] ?? 0 ),
			'visits'       => (int) $totals['totals']['visits'],
			'trend'        => self::trend( Query::dim_series( 'rev_total', $args['from'], $args['to'], array( 'all' ), 'value', $args['filters'] ), $args ),
			'recent'       => Query::recent_orders( 15 ),
			'shop'         => Shop::report( $args['from'], $args['to'] ),
			'rawStart'     => Query::raw_start(),
		);
		foreach ( array( 'rev_channel', 'rev_referrer', 'rev_ai', 'rev_campaign', 'rev_source', 'rev_page', 'rev_country', 'rev_device' ) as $dim ) {
			$out[ $dim ] = self::rows( $dim, $args, array( 'limit' => 10 ) );
		}
		return $out;
	}

	/**
	 * Google screen: Search Console and GA4 audience data, read from Google
	 * with the owner's key. Filters do not apply; Google has its own numbers.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_google( array $args ) {
		$tabs = array( 'queries', 'pages', 'devices', 'age', 'gender', 'interests' );
		$tab  = in_array( $args['tab'], $tabs, true ) ? $args['tab'] : 'queries';
		$out  = array(
			'tab'       => $tab,
			'connected' => \WPSmarto\Analytics\Google\Api::connected(),
			'ga4'       => '' !== \WPSmarto\Analytics\Google\Ga4_Data::property(),
		);
		if ( ! $out['connected'] ) {
			return $out;
		}
		if ( in_array( $tab, array( 'queries', 'pages', 'devices' ), true ) ) {
			$dimension = array(
				'queries' => 'query',
				'pages'   => 'page',
				'devices' => 'device',
			)[ $tab ];
			$sc        = '\WPSmarto\Analytics\Google\Search_Console';
			$rows      = $sc::report( $dimension, $args['from'], $args['to'] );
			$totals    = $sc::report( '', $args['from'], $args['to'], 1 );
			if ( is_wp_error( $rows ) || is_wp_error( $totals ) ) {
				$out['error'] = is_wp_error( $rows ) ? $rows->get_error_message() : $totals->get_error_message();
				return $out;
			}
			if ( $args['compare'] ) {
				list( $pf, $pt ) = self::previous( $args['from'], $args['to'] );
				$before          = $sc::report( $dimension, $pf, $pt );
				$before_totals   = $sc::report( '', $pf, $pt, 1 );
				if ( ! is_wp_error( $before ) ) {
					$by = array_column( $before, 'clicks', 'label' );
					foreach ( $rows as &$row ) {
						$row['prev'] = (int) ( $by[ $row['label'] ] ?? 0 );
					}
					unset( $row );
				}
				$out['previous'] = is_wp_error( $before_totals ) ? null : ( $before_totals[0] ?? null );
			}
			if ( 'pages' === $tab ) {
				$home = untrailingslashit( home_url() );
				foreach ( $rows as &$row ) {
					$row['url']   = $row['label'];
					$row['label'] = 0 === strpos( $row['label'], $home ) ? ( '' !== substr( $row['label'], strlen( $home ) ) ? substr( $row['label'], strlen( $home ) ) : '/' ) : $row['label'];
				}
				unset( $row );
			}
			$out['rows']    = $rows;
			$out['totals']  = $totals[0] ?? array(
				'clicks'      => 0,
				'impressions' => 0,
				'ctr'         => 0,
				'position'    => 0,
			);
			$out['lateDay'] = wp_date( 'Y-m-d', time() - 3 * DAY_IN_SECONDS );
			return $out;
		}
		$rows = \WPSmarto\Analytics\Google\Ga4_Data::report( $tab, $args['from'], $args['to'] );
		if ( is_wp_error( $rows ) ) {
			$out['error'] = $rows->get_error_message();
			return $out;
		}
		$out['rows'] = $rows;
		return $out;
	}

	/**
	 * Bots screen. Bot counters have no visit data, so filters do not apply here.
	 *
	 * @param array $args Request args.
	 * @return array
	 */
	private static function screen_bots( array $args ) {
		$bots   = Query::bots( $args['from'], $args['to'] );
		$kinds  = wp_list_pluck( $bots['by_kind'], 'label' );
		$series = array();
		foreach ( $kinds as $kind ) {
			$series[ $kind ] = array();
		}
		foreach ( $bots['per_day'] as $r ) {
			if ( isset( $series[ $r['kind'] ] ) ) {
				$series[ $r['kind'] ][ $r['date'] ] = (int) $r['hits'];
			}
		}
		$totals = Query::totals( $args['from'], $args['to'] );
		return array_merge(
			$bots,
			array(
				'pageviews' => (int) $totals['totals']['pageviews'],
				'trend'     => self::trend( $series, $args ),
			)
		);
	}

	/**
	 * Today's date (for the client).
	 *
	 * @return string
	 */
	public static function today() {
		return Store::today();
	}
}
