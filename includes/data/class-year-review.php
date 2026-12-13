<?php
/**
 * Year in Review: one calendar year at a glance.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Totals against the same days of the year before, the busiest month, day
 * and weekday, monthly numbers, and the top pages, new posts and sources.
 */
final class Year_Review {

	/**
	 * Years with stats, newest first.
	 *
	 * @param string $first First day with stats.
	 * @return int[]
	 */
	public static function years( $first ) {
		$now  = (int) wp_date( 'Y' );
		$from = max( 2000, min( $now, (int) substr( $first, 0, 4 ) ) );
		return range( $now, $from );
	}

	/**
	 * The review.
	 *
	 * @param int    $year    Year.
	 * @param string $first   First day with stats.
	 * @param array  $filters Filters.
	 * @return array
	 */
	public static function build( $year, $first, array $filters = array() ) {
		$years = self::years( $first );
		$year  = in_array( (int) $year, $years, true ) ? (int) $year : self::default_year( $years );
		$today = wp_date( 'Y-m-d' );
		$from  = $year . '-01-01';
		$to    = min( $year . '-12-31', $today );

		$data = Query::totals( $from, $to, $filters );
		// The same days of the year before, so a year still running compares fairly.
		$before = Query::totals( ( $year - 1 ) . '-01-01', ( $year - 1 ) . substr( $to, 4 ), $filters );

		$months   = array_fill(
			1,
			12,
			array(
				'visitors'  => 0,
				'visits'    => 0,
				'pageviews' => 0,
			)
		);
		$weekdays = array_fill( 0, 7, 0 );
		$best_day = array(
			'date'     => '',
			'visitors' => 0,
		);
		foreach ( $data['days'] as $date => $day ) {
			$month = (int) substr( $date, 5, 2 );
			foreach ( array( 'visitors', 'visits', 'pageviews' ) as $key ) {
				$months[ $month ][ $key ] += (int) $day[ $key ];
			}
			$weekdays[ (int) gmdate( 'w', strtotime( $date . ' 12:00:00 UTC' ) ) ] += (int) $day['visitors'];
			if ( (int) $day['visitors'] > $best_day['visitors'] ) {
				$best_day = array(
					'date'     => $date,
					'visitors' => (int) $day['visitors'],
				);
			}
		}

		$best_month = array(
			'month'    => 0,
			'visitors' => 0,
		);
		foreach ( $months as $month => $m ) {
			if ( $m['visitors'] > $best_month['visitors'] ) {
				$best_month = array(
					'month'    => $month,
					'visitors' => $m['visitors'],
				);
			}
		}
		$best_weekday = array_search( max( $weekdays ), $weekdays, true );

		$countries = Query::breakdown( 'country', $from, $to, $filters, array( 'limit' => 8 ) );

		return array(
			'tab'       => (string) $year,
			'year'      => $year,
			'years'     => $years,
			'from'      => $from,
			'to'        => $to,
			'partial'   => $to < $year . '-12-31',
			'totals'    => $data['totals'],
			'previous'  => $before['totals'],
			'months'    => array(
				'labels'    => array_map(
					static function ( $m ) use ( $year ) {
						return sprintf( '%d-%02d-01', $year, $m );
					},
					range( 1, 12 )
				),
				'visitors'  => array_values( wp_list_pluck( $months, 'visitors' ) ),
				'visits'    => array_values( wp_list_pluck( $months, 'visits' ) ),
				'pageviews' => array_values( wp_list_pluck( $months, 'pageviews' ) ),
			),
			'busiest'   => array(
				'month'   => $best_month['month'] ? array(
					'label'    => sprintf( '%d-%02d-01', $year, $best_month['month'] ),
					'visitors' => $best_month['visitors'],
				) : null,
				'day'     => $best_day['date'] ? $best_day : null,
				'weekday' => max( $weekdays ) > 0 ? array(
					'day'      => (int) $best_weekday,
					'visitors' => (int) $weekdays[ $best_weekday ],
				) : null,
			),
			'pages'     => Query::breakdown( 'page', $from, $to, $filters, array( 'limit' => 10 ) ),
			'newPosts'  => self::new_posts( $year, $from, $to, $filters ),
			'channels'  => Query::breakdown( 'channel', $from, $to, $filters, array( 'limit' => 8 ) ),
			'referrers' => Query::breakdown( 'referrer', $from, $to, $filters, array( 'limit' => 8 ) ),
			'countries' => $countries,
			'devices'   => Query::breakdown( 'device', $from, $to, $filters, array( 'limit' => 5 ) ),
		);
	}

	/**
	 * Last year in January (the year just ended), else this year.
	 *
	 * @param int[] $years Years with stats.
	 * @return int
	 */
	private static function default_year( array $years ) {
		$now = (int) wp_date( 'Y' );
		return ( 1 === (int) wp_date( 'n' ) && in_array( $now - 1, $years, true ) ) ? $now - 1 : $now;
	}

	/**
	 * The most viewed posts first published in the year.
	 *
	 * @param int    $year    Year.
	 * @param string $from    From.
	 * @param string $to      To.
	 * @param array  $filters Filters.
	 * @return array[] id, title, url, type, pageviews.
	 */
	private static function new_posts( $year, $from, $to, array $filters ) {
		$rows = Query::breakdown(
			'post',
			$from,
			$to,
			$filters,
			array(
				'limit' => 200,
				'sort'  => 'pageviews',
			)
		);
		$out  = array();
		foreach ( $rows['rows'] as $r ) {
			$post = get_post( (int) $r['label'] );
			if ( ! $post || 'publish' !== $post->post_status || (int) get_post_time( 'Y', false, $post ) !== (int) $year ) {
				continue;
			}
			$out[] = array(
				'label'     => (string) $post->ID,
				'title'     => get_the_title( $post ),
				'url'       => get_permalink( $post ),
				'type'      => get_post_type_object( $post->post_type ) ? get_post_type_object( $post->post_type )->labels->singular_name : $post->post_type,
				'published' => get_post_time( 'Y-m-d', false, $post ),
				'pageviews' => (int) $r['pageviews'],
			);
			if ( count( $out ) >= 8 ) {
				break;
			}
		}
		return $out;
	}
}
