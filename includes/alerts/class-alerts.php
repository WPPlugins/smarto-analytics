<?php
/**
 * Alerts: unusual changes found by the hourly task.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Alerts;

use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Core\Store;
use WPSmarto\Analytics\Data\Goals;
use WPSmarto\Analytics\Data\Query;
use WPSmarto\Analytics\Notes\Notes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Daily checks look at yesterday against the same weekday of the weeks
 * before (or the week before, on young sites). Hourly checks look for
 * tracking that stopped and for a wave of missing pages. Each alert is a
 * note of kind "alert", shown in the dashboard and on the chart, and is
 * also emailed when the owner asked for that.
 */
final class Alerts {

	const STATE = 'smarto_analytics_alerts_state';

	/**
	 * Smallest usual daily amount before a check runs, so small numbers do not raise alerts.
	 *
	 * @return array
	 */
	public static function minimums() {
		return (array) apply_filters(
			'smarto_analytics_alert_minimums',
			array(
				'visits'      => 30,
				'forms'       => 3,
				'goals'       => 3,
				'orders'      => 2,
				'tracking'    => 24,
				'404_hour'    => 20,
				'404_times'   => 5,
				'gap_minimum' => 3,
			)
		);
	}

	/**
	 * Runs from the hourly task.
	 *
	 * @param int|null $now Unix time (tests).
	 * @return string[] Texts of the alerts raised.
	 */
	public static function run( $now = null ) {
		if ( ! Options::get( 'alerts_enabled' ) ) {
			return array();
		}
		$now    = null === $now ? time() : (int) $now;
		$raised = array();
		$state  = (array) get_option( self::STATE, array() );

		// Daily checks once per day, after the day is over and an hour has passed.
		$yesterday = wp_date( 'Y-m-d', $now - DAY_IN_SECONDS );
		if ( ( $state['daily'] ?? '' ) !== $yesterday && (int) wp_date( 'G', $now ) >= 1 ) {
			$state['daily'] = $yesterday;
			update_option( self::STATE, $state, false );
			$raised = array_merge( $raised, self::daily( $yesterday ) );
		}

		if ( Options::get( 'enabled' ) && Options::get( 'alert_tracking' ) ) {
			$raised = array_merge( $raised, self::tracking( $now, $state ) );
		}
		if ( Options::get( 'track_404' ) && Options::get( 'alert_404' ) ) {
			$raised = array_merge( $raised, self::missing_pages( $now, $state ) );
		}
		update_option( self::STATE, $state, false );

		if ( $raised && Options::get( 'alerts_email' ) ) {
			Alert_Email::send( $raised );
		}
		return $raised;
	}

	/**
	 * Compares a day with its usual value.
	 *
	 * @param float      $value   The day's value.
	 * @param float[]    $history Values of the days to compare with.
	 * @param float      $minimum Smallest usual value worth checking.
	 * @param int        $drop    Drop in percent that raises an alert.
	 * @param int|null   $spike   Rise in percent that raises an alert, null for none.
	 * @return array|null [ dir => down|up, usual => float, change => int percent ].
	 */
	public static function evaluate( $value, array $history, $minimum, $drop, $spike = null ) {
		if ( ! $history ) {
			return null;
		}
		$usual = array_sum( $history ) / count( $history );
		if ( $usual < $minimum || $usual <= 0 ) {
			return null;
		}
		$change = (int) round( 100 * ( $value - $usual ) / $usual );
		if ( $drop > 0 && $change <= -$drop ) {
			return array(
				'dir'    => 'down',
				'usual'  => $usual,
				'change' => $change,
			);
		}
		if ( null !== $spike && $spike > 0 && $change >= $spike ) {
			return array(
				'dir'    => 'up',
				'usual'  => $usual,
				'change' => $change,
			);
		}
		return null;
	}

	/**
	 * Days to compare a date with: the same weekday of the last 4 weeks when at
	 * least two of them have data, else the 7 days before.
	 *
	 * @param string $date  Local date.
	 * @param array  $days  date => value, covering the 28 days before.
	 * @param string $first First day with data.
	 * @return array{0:float[],1:bool} Values and whether they are the same weekday.
	 */
	public static function history( $date, array $days, $first ) {
		$weekdays = array();
		for ( $w = 1; $w <= 4; $w++ ) {
			$d = gmdate( 'Y-m-d', strtotime( $date . ' -' . ( 7 * $w ) . ' days' ) );
			if ( $d >= $first && isset( $days[ $d ] ) ) {
				$weekdays[] = (float) $days[ $d ];
			}
		}
		if ( count( $weekdays ) >= 2 ) {
			return array( $weekdays, true );
		}
		$week = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$d = gmdate( 'Y-m-d', strtotime( $date . ' -' . $i . ' days' ) );
			if ( $d >= $first && isset( $days[ $d ] ) ) {
				$week[] = (float) $days[ $d ];
			}
		}
		return array( count( $week ) >= 5 ? $week : array(), false );
	}

	/**
	 * First local day with stats.
	 *
	 * @return string
	 */
	private static function first_day() {
		$installed = (string) get_option( 'smarto_analytics_installed', '' );
		return '' !== $installed ? Store::local_date( $installed ) : '1970-01-01';
	}

	/**
	 * Daily values of a measure.
	 *
	 * @param string $measure visits, forms, goals, revenue or orders.
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @return array date => value
	 */
	public static function series( $measure, $from, $to ) {
		/**
		 * Filters the daily values an alert check reads, for add-ons that count elsewhere.
		 *
		 * @param array|null $values  date => value, or null to read the stats.
		 * @param string     $measure visits, forms, goals, revenue or orders.
		 * @param string     $from    Local date.
		 * @param string     $to      Local date.
		 */
		$values = apply_filters( 'smarto_analytics_alert_series', null, $measure, $from, $to );
		if ( is_array( $values ) ) {
			return $values;
		}
		return self::read_series( $measure, $from, $to );
	}

	/**
	 * Daily values of a measure from the stats.
	 *
	 * @param string $measure visits, forms, goals, revenue or orders.
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @return array date => value
	 */
	private static function read_series( $measure, $from, $to ) {
		global $wpdb;
		$out = array();
		for ( $d = $from; $d <= $to; $d = gmdate( 'Y-m-d', strtotime( $d . ' +1 day' ) ) ) {
			$out[ $d ] = 0;
		}
		if ( 'visits' === $measure ) {
			foreach ( Query::totals( $from, $to )['days'] as $date => $t ) {
				$out[ $date ] = (int) $t['visits'];
			}
			return $out;
		}
		if ( 'goals' === $measure ) {
			$ids = wp_list_pluck( Goals::all(), 'id' );
			foreach ( Query::dim_series( 'goal', $from, $to, $ids, 'visits' ) as $days ) {
				foreach ( $days as $date => $v ) {
					$out[ $date ] += (int) $v;
				}
			}
			return $out;
		}
		list( $a, $b ) = Store::utc_bounds( $from, $to );
		$day           = 'DATE(DATE_ADD(created_at, INTERVAL ' . (int) Store::offset() . ' SECOND))';
		if ( 'forms' === $measure ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed fragment; values prepared.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $day AS d, COUNT(*) AS n FROM %i WHERE type = 'form' AND created_at >= %s AND created_at < %s GROUP BY d", Store::table( 'events' ), $a, $b ), ARRAY_A );
		} elseif ( 'revenue' === $measure ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed fragment; values prepared.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $day AS d, SUM(total) AS n FROM %i WHERE status = 'paid' AND created_at >= %s AND created_at < %s GROUP BY d", Store::table( 'orders' ), $a, $b ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed fragment; values prepared.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $day AS d, COUNT(*) AS n FROM %i WHERE status = 'paid' AND created_at >= %s AND created_at < %s GROUP BY d", Store::table( 'orders' ), $a, $b ), ARRAY_A );
		}
		foreach ( (array) $rows as $r ) {
			if ( isset( $out[ $r['d'] ] ) ) {
				$out[ $r['d'] ] = (int) $r['n'];
			}
		}
		return $out;
	}

	/**
	 * Checks one finished day.
	 *
	 * @param string $date Local date.
	 * @return string[] Alerts raised.
	 */
	public static function daily( $date ) {
		$from   = gmdate( 'Y-m-d', strtotime( $date . ' -28 days' ) );
		$first  = self::first_day();
		$min    = self::minimums();
		$drop   = (int) Options::get( 'alert_drop', 40 );
		$spike  = (int) Options::get( 'alert_spike', 100 );
		$raised = array();

		$checks = array();
		if ( Options::get( 'alert_traffic' ) ) {
			$checks[] = array( 'visits', $min['visits'], $spike, 'visits' );
		}
		if ( Options::get( 'alert_conversions' ) ) {
			if ( Options::get( 'track_forms' ) ) {
				$checks[] = array( 'forms', $min['forms'], null, 'forms' );
			}
			if ( Goals::all() ) {
				$checks[] = array( 'goals', $min['goals'], null, 'goals' );
			}
		}
		foreach ( $checks as $check ) {
			$days                     = self::series( $check[0], $from, $date );
			list( $history, $weekday ) = self::history( $date, $days, $first );
			$result                   = self::evaluate( $days[ $date ], $history, $check[1], $drop, $check[2] );
			if ( $result ) {
				$text = self::day_text( $check[3], $result, $days[ $date ], $date, $weekday );
				if ( Notes::add(
					array(
						'kind' => 'alert',
						'date' => $date,
						'text' => $text,
						'ref'  => 'alert:' . $check[0] . ':' . $date,
					)
				) ) {
					$raised[] = $text;
				}
			}
		}

		if ( Options::get( 'alert_revenue' ) && Options::get( 'track_woocommerce' ) ) {
			$orders                   = self::series( 'orders', $from, $date );
			list( $order_history, )   = self::history( $date, $orders, $first );
			$usual_orders             = $order_history ? array_sum( $order_history ) / count( $order_history ) : 0;
			$revenue                  = self::series( 'revenue', $from, $date );
			list( $history, $weekday ) = self::history( $date, $revenue, $first );
			$result                   = $usual_orders >= $min['orders'] ? self::evaluate( $revenue[ $date ], $history, 1, $drop ) : null;
			if ( $result ) {
				$text = self::day_text( 'revenue', $result, $revenue[ $date ], $date, $weekday );
				if ( Notes::add(
					array(
						'kind' => 'alert',
						'date' => $date,
						'text' => $text,
						'ref'  => 'alert:revenue:' . $date,
					)
				) ) {
					$raised[] = $text;
				}
			}
		}
		return $raised;
	}

	/**
	 * Alert text for a day.
	 *
	 * @param string $what    visits, forms, goals or revenue.
	 * @param array  $result  evaluate() result.
	 * @param float  $value   The day's value.
	 * @param string $date    Local date.
	 * @param bool   $weekday Compared with the same weekday.
	 * @return string
	 */
	private static function day_text( $what, array $result, $value, $date, $weekday ) {
		$names = array(
			'visits'  => __( 'Visits', 'smarto-analytics' ),
			'forms'   => __( 'Form submissions', 'smarto-analytics' ),
			'goals'   => __( 'Goal conversions', 'smarto-analytics' ),
			'revenue' => __( 'Revenue', 'smarto-analytics' ),
		);
		if ( 'revenue' === $what ) {
			$now   = self::money( $value );
			$usual = self::money( $result['usual'] );
		} else {
			$now   = number_format_i18n( $value );
			$usual = number_format_i18n( round( $result['usual'] ) );
		}
		$day  = date_i18n( get_option( 'date_format' ), strtotime( $date ) );
		$then = $weekday
			/* translators: %s: weekday name. */
			? sprintf( __( 'a usual %s', 'smarto-analytics' ), date_i18n( 'l', strtotime( $date ) ) )
			: __( 'the week before', 'smarto-analytics' );
		if ( 'down' === $result['dir'] ) {
			/* translators: 1: what, 2: percent, 3: date, 4: value that day, 5: usual value, 6: compared with what. */
			return sprintf( __( '%1$s dropped %2$d%% on %3$s: %4$s against %5$s on %6$s.', 'smarto-analytics' ), $names[ $what ], abs( $result['change'] ), $day, $now, $usual, $then );
		}
		/* translators: 1: what, 2: percent, 3: date, 4: value that day, 5: usual value, 6: compared with what. */
		return sprintf( __( '%1$s rose %2$d%% on %3$s: %4$s against %5$s on %6$s.', 'smarto-analytics' ), $names[ $what ], $result['change'], $day, $now, $usual, $then );
	}

	/**
	 * Amount in minor units as money text.
	 *
	 * @param float $minor Minor units.
	 * @return string
	 */
	private static function money( $minor ) {
		$currency = \WPSmarto\Analytics\Integrations\Commerce\Commerce::currency();
		$decimals = (int) $currency['decimals'];
		return number_format_i18n( $minor / pow( 10, $decimals ), $decimals ) . ' ' . $currency['code'];
	}

	/**
	 * Hours without a counted pageview before the site counts as silent.
	 *
	 * @param float $daily_pageviews Usual pageviews per day.
	 * @return int|null Hours, or null when the site is too quiet to tell.
	 */
	public static function silence_hours( $daily_pageviews ) {
		$min = self::minimums();
		if ( $daily_pageviews < $min['tracking'] ) {
			return null;
		}
		// Long enough to expect about ten pageviews.
		return (int) min( 24, max( $min['gap_minimum'], ceil( 10 / ( $daily_pageviews / 24 ) ) ) );
	}

	/**
	 * Tracking stopped, and back again.
	 *
	 * @param int   $now   Unix time.
	 * @param array $state Alert state (changed in place).
	 * @return string[]
	 */
	private static function tracking( $now, array &$state ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one value.
		$last = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(created_at) FROM %i', Store::table( 'hits' ) ) );
		if ( '' === $last ) {
			return array();
		}
		$last_ts = strtotime( $last . ' UTC' );

		if ( ! empty( $state['silent_since'] ) ) {
			if ( $last_ts > (int) $state['silent_since'] ) {
				$hours = max( 1, (int) round( ( $last_ts - (int) $state['silent_since'] ) / HOUR_IN_SECONDS ) );
				unset( $state['silent_since'] );
				/* translators: %d: hours. */
				$text = sprintf( _n( 'Visits are counted again after %d hour without any.', 'Visits are counted again after %d hours without any.', $hours, 'smarto-analytics' ), $hours );
				return Notes::add(
					array(
						'kind' => 'alert',
						'text' => $text,
					)
				) ? array( $text ) : array();
			}
			return array();
		}

		$week  = Query::totals( wp_date( 'Y-m-d', $now - 7 * DAY_IN_SECONDS ), wp_date( 'Y-m-d', $now - DAY_IN_SECONDS ) )['totals'];
		$hours = self::silence_hours( (int) $week['pageviews'] / 7 );
		if ( null === $hours || $now - $last_ts < $hours * HOUR_IN_SECONDS ) {
			return array();
		}
		$state['silent_since'] = $last_ts;
		$text                  = sprintf(
			/* translators: 1: hours, 2: time of the last visit. */
			_n( 'No visits counted for %1$d hour. The last one was at %2$s. Check the health checks in Analytics, Settings, or a cache or security plugin that may block the tracker.', 'No visits counted for %1$d hours. The last one was at %2$s. Check the health checks in Analytics, Settings, or a cache or security plugin that may block the tracker.', (int) floor( ( $now - $last_ts ) / HOUR_IN_SECONDS ), 'smarto-analytics' ),
			(int) floor( ( $now - $last_ts ) / HOUR_IN_SECONDS ),
			wp_date( get_option( 'time_format' ), $last_ts )
		);
		return Notes::add(
			array(
				'kind' => 'alert',
				'text' => $text,
				'ref'  => 'alert:silent:' . $last_ts,
			)
		) ? array( $text ) : array();
	}

	/**
	 * A wave of missing pages in the last hour, at most once every six hours.
	 *
	 * @param int   $now   Unix time.
	 * @param array $state Alert state (changed in place).
	 * @return string[]
	 */
	private static function missing_pages( $now, array &$state ) {
		global $wpdb;
		if ( $now - (int) ( $state['last_404'] ?? 0 ) < 6 * HOUR_IN_SECONDS ) {
			return array();
		}
		$table = Store::table( 'events' );
		$hour  = gmdate( 'Y-m-d H:i:s', $now - HOUR_IN_SECONDS );
		$week  = gmdate( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- small count.
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = '404' AND created_at >= %s", $table, $hour ) );
		$min   = self::minimums();
		if ( $count < $min['404_hour'] ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- small count.
		$before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = '404' AND created_at >= %s AND created_at < %s", $table, $week, $hour ) );
		$usual  = $before / ( 7 * 24 - 1 );
		if ( $count < $min['404_times'] * $usual ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- small read.
		$top                = (string) $wpdb->get_var( $wpdb->prepare( "SELECT label FROM %i WHERE type = '404' AND created_at >= %s GROUP BY label ORDER BY COUNT(*) DESC LIMIT 1", $table, $hour ) );
		$state['last_404'] = $now;
		$text = $usual < 0.5
			/* translators: 1: count in the last hour, 2: most visited missing page. */
			? sprintf( __( 'Missing pages: %1$s visits to pages that do not exist in the last hour, where there are usually almost none. Most of them: %2$s', 'smarto-analytics' ), number_format_i18n( $count ), $top )
			/* translators: 1: count in the last hour, 2: usual count per hour, 3: most visited missing page. */
			: sprintf( __( 'Missing pages: %1$s visits to pages that do not exist in the last hour, against about %2$s an hour usually. Most of them: %3$s', 'smarto-analytics' ), number_format_i18n( $count ), number_format_i18n( $usual, $usual < 10 ? 1 : 0 ), $top );
		return Notes::add(
			array(
				'kind' => 'alert',
				'text' => $text,
			)
		) ? array( $text ) : array();
	}
}
