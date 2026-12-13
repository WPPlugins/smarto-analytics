<?php
/**
 * Chart intervals: hours, days, weeks or months.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Groups per-day numbers into weeks or months. Weeks start on the day set in
 * Settings, General ("Week Starts On").
 */
final class Intervals {

	const CHOICES = array( 'auto', 'day', 'week', 'month' );

	/**
	 * The interval a chart uses for a range.
	 *
	 * @param string $interval Asked interval.
	 * @param string $from     Local date.
	 * @param string $to       Local date.
	 * @return string hour, day, week or month.
	 */
	public static function pick( $interval, $from, $to ) {
		if ( $from === $to ) {
			return 'hour';
		}
		if ( in_array( $interval, array( 'day', 'week', 'month' ), true ) ) {
			return $interval;
		}
		$days = (int) ( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
		if ( $days <= 92 ) {
			return 'day';
		}
		return $days <= 731 ? 'week' : 'month';
	}

	/**
	 * Every date of a range.
	 *
	 * @param string $from Local date.
	 * @param string $to   Local date.
	 * @return string[]
	 */
	public static function dates( $from, $to ) {
		$out = array();
		for ( $d = $from; $d <= $to; $d = gmdate( 'Y-m-d', strtotime( $d . ' +1 day' ) ) ) {
			$out[] = $d;
		}
		return $out;
	}

	/**
	 * The bucket a date belongs to: the first day of its week or month,
	 * never before the range start.
	 *
	 * @param string $date     Date.
	 * @param string $interval day, week or month.
	 * @param string $from     Range start.
	 * @return string
	 */
	private static function bucket( $date, $interval, $from ) {
		if ( 'month' === $interval ) {
			$key = substr( $date, 0, 8 ) . '01';
		} elseif ( 'week' === $interval ) {
			$start = (int) get_option( 'start_of_week', 1 );
			$back  = ( (int) gmdate( 'w', strtotime( $date ) ) - $start + 7 ) % 7;
			$key   = gmdate( 'Y-m-d', strtotime( $date . ' -' . $back . ' days' ) );
		} else {
			$key = $date;
		}
		return max( $key, $from );
	}

	/**
	 * Bucket keys of a range, in order.
	 *
	 * @param string $from     Range start.
	 * @param string $to       Range end.
	 * @param string $interval day, week or month.
	 * @return string[]
	 */
	public static function labels( $from, $to, $interval ) {
		$out = array();
		foreach ( self::dates( $from, $to ) as $date ) {
			$out[ self::bucket( $date, $interval, $from ) ] = true;
		}
		return array_keys( $out );
	}

	/**
	 * Sums date => value into one value per bucket, in label order.
	 *
	 * @param array  $by_date  Date => number.
	 * @param string $from     Range start.
	 * @param string $to       Range end.
	 * @param string $interval day, week or month.
	 * @return int[]
	 */
	public static function sum( array $by_date, $from, $to, $interval ) {
		$out = array_fill_keys( self::labels( $from, $to, $interval ), 0 );
		foreach ( $by_date as $date => $value ) {
			if ( $date < $from || $date > $to ) {
				continue;
			}
			$out[ self::bucket( $date, $interval, $from ) ] += (int) $value;
		}
		return array_values( $out );
	}
}
