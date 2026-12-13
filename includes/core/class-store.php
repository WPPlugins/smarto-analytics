<?php
/**
 * Table names and time helpers.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared database and date helpers.
 */
final class Store {

	/**
	 * Full table names keyed by short name.
	 *
	 * @return array<string,string>
	 */
	public static function tables() {
		global $wpdb;
		$p = $wpdb->prefix . 'smarto_analytics_';
		return array(
			'visits'      => $p . 'visits',
			'hits'        => $p . 'hits',
			'events'      => $p . 'events',
			'orders'      => $p . 'orders',
			'order_items' => $p . 'order_items',
			'daily'       => $p . 'daily',
			'daily_dim'   => $p . 'daily_dim',
			'bot_daily'   => $p . 'bot_daily',
			'bot_pages'   => $p . 'bot_pages',
			'notes'       => $p . 'notes',
		);
	}

	/**
	 * One table name.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	public static function table( $name ) {
		$t = self::tables();
		return $t[ $name ];
	}

	/**
	 * Current UTC time as MySQL datetime.
	 *
	 * @return string
	 */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Today's date in the site time zone.
	 *
	 * @return string Y-m-d.
	 */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * UTC start and end datetimes for a range of local dates (inclusive).
	 *
	 * @param string $from Local Y-m-d.
	 * @param string $to   Local Y-m-d.
	 * @return array{0:string,1:string}
	 */
	public static function utc_bounds( $from, $to ) {
		$tz    = wp_timezone();
		$start = new \DateTimeImmutable( $from . ' 00:00:00', $tz );
		$end   = new \DateTimeImmutable( $to . ' 00:00:00', $tz );
		$end   = $end->modify( '+1 day' );
		$utc   = new \DateTimeZone( 'UTC' );
		return array(
			$start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			$end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Site UTC offset in seconds, used to group raw rows by local date in SQL.
	 *
	 * @return int
	 */
	public static function offset() {
		return (int) wp_timezone()->getOffset( new \DateTimeImmutable( 'now' ) );
	}

	/**
	 * Local date for a UTC datetime.
	 *
	 * @param string $utc MySQL datetime in UTC.
	 * @return string Y-m-d.
	 */
	public static function local_date( $utc ) {
		$d = new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) );
		return $d->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	}
}
