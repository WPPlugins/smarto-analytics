<?php
/**
 * Writes pageviews, visits, events and bot counters.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Core\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All tracking writes go through here.
 */
final class Recorder {

	const VISIT_GAP      = 1800;
	const MAX_PAGEVIEWS  = 500;
	const MAX_EVENTS     = 300;
	const MAX_VIEW_SECS  = 3600;
	const MAX_VISIT_SECS = 21600;

	/** New bot page rows per day; known pages keep counting after this. */
	const MAX_BOT_PAGES = 2000;

	/**
	 * Records a counted pageview.
	 *
	 * @param array $d Clean pageview data: view_id, path, title, post_id, referrer, utm, click_ids,
	 *                 screen_w, language, timezone, consent_id, not_found, search, search_found, logged_in.
	 * @return bool Whether a new row was written.
	 */
	public static function pageview( array $d ) {
		global $wpdb;

		$visits  = Store::table( 'visits' );
		$hits    = Store::table( 'hits' );
		$now     = Store::now();
		$visitor = Identity::visitor( $d['consent_id'] );
		$since   = gmdate( 'Y-m-d H:i:s', time() - self::VISIT_GAP );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live tracking lookup.
		$visit = $wpdb->get_row( $wpdb->prepare( 'SELECT visit_id, started_at, pageviews FROM %i WHERE visitor = %s AND last_at >= %s ORDER BY last_at DESC LIMIT 1', $visits, $visitor, $since ) );

		if ( $visit && Store::local_date( $visit->started_at ) !== Store::today() ) {
			$visit = null;
		}
		if ( $visit && (int) $visit->pageviews >= self::MAX_PAGEVIEWS ) {
			return false;
		}

		$visit_id = $visit ? $visit->visit_id : Identity::random_id();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tracking write.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (view_id, visit_id, path, title, post_id, created_at) VALUES (%s, %s, %s, %s, %d, %s)',
				$hits,
				$d['view_id'],
				$visit_id,
				$d['path'],
				$d['title'],
				$d['post_id'],
				$now
			)
		);
		if ( ! $inserted ) {
			return false;
		}

		if ( $visit ) {
			// A visitor who signs in during the visit makes the whole visit a signed-in one.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tracking write.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET pageviews = pageviews + 1, last_at = %s, exit_path = %s, logged_in = GREATEST(logged_in, %d) WHERE visit_id = %s', $visits, $now, $d['path'], empty( $d['logged_in'] ) ? 0 : 1, $visit_id ) );
		} else {
			$site_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			$source    = Referrer::analyze( $d['referrer'], $d['utm'], $site_host, $d['click_ids'] );
			$ua        = User_Agent::parse( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' );
			$utm       = $source['utm'];

			// Any earlier visit makes this one returning: across days in consent mode, within the day otherwise (the daily id changes).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tracking lookup.
			$returning = (int) (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE visitor = %s LIMIT 1', $visits, $visitor ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- tracking write.
			$wpdb->insert(
				$visits,
				array(
					'visit_id'      => $visit_id,
					'visitor'       => $visitor,
					'fingerprint'   => '' === $d['consent_id'] ? $visitor : Identity::visitor( '' ),
					'started_at'    => $now,
					'last_at'       => $now,
					'pageviews'     => 1,
					'entry_path'    => $d['path'],
					'exit_path'     => $d['path'],
					'referrer_host' => $source['host'],
					'referrer_path' => $source['path'],
					'channel'       => $source['channel'],
					'ai'            => $source['ai'],
					'utm_source'    => $utm['source'] ?? '',
					'utm_medium'    => $utm['medium'] ?? '',
					'utm_campaign'  => $utm['campaign'] ?? '',
					'utm_term'      => $utm['term'] ?? '',
					'utm_content'   => $utm['content'] ?? '',
					'country'       => Geo::country( $d['timezone'] ),
					'device'        => $ua['device'],
					'browser'       => substr( $ua['browser'], 0, 32 ),
					'os'            => substr( $ua['os'], 0, 32 ),
					'language'      => $d['language'],
					'screen_w'      => $d['screen_w'],
					'is_returning'  => $returning,
					'logged_in'     => empty( $d['logged_in'] ) ? 0 : 1,
				)
			);
		}

		if ( $d['not_found'] && Options::get( 'track_404' ) ) {
			self::event( $visit_id, $d['view_id'], '404', $d['path'], self::short_referrer( $d['referrer'] ), $d['path'] );
		}
		if ( '' !== $d['search'] && Options::get( 'track_search' ) ) {
			self::event( $visit_id, $d['view_id'], 'search', $d['search'], $d['search_found'] ? 'found' : 'none', $d['path'] );
		}
		if ( ! empty( $d['shop'] ) ) {
			$currency = \WPSmarto\Analytics\Integrations\Commerce\Commerce::currency();
			self::event( $visit_id, $d['view_id'], $d['shop']['t'], $d['shop']['n'], $d['shop']['i'], $d['path'], \WPSmarto\Analytics\Integrations\Commerce\Commerce::minor( $d['shop']['v'], $currency['decimals'] ) );
		}

		return true;
	}

	/**
	 * Adds time, scroll depth and Web Vitals to a pageview.
	 *
	 * @param string $view_id View id.
	 * @param array  $m       seconds, scroll, lcp, inp, cls (cls in thousandths).
	 */
	public static function leave( $view_id, array $m ) {
		global $wpdb;
		$hits = Store::table( 'hits' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tracking lookup.
		$hit = $wpdb->get_row( $wpdb->prepare( 'SELECT visit_id, created_at FROM %i WHERE view_id = %s', $hits, $view_id ) );
		if ( ! $hit ) {
			return;
		}

		$secs   = min( self::MAX_VIEW_SECS, max( 0, (int) $m['seconds'] ) );
		$scroll = min( 100, max( 0, (int) $m['scroll'] ) );
		$lcp    = min( 600000, max( 0, (int) $m['lcp'] ) );
		$inp    = min( 600000, max( 0, (int) $m['inp'] ) );
		// Stored plus one so a perfect 0 layout shift differs from "not measured".
		$cls = $m['cls'] >= 0 ? min( 100000, (int) $m['cls'] ) + 1 : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tracking write.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET duration = GREATEST(duration, %d), scroll = GREATEST(scroll, %d), lcp = IF(lcp = 0, %d, lcp), inp = GREATEST(inp, %d), cls = IF(cls = 0, %d, GREATEST(cls, %d)) WHERE view_id = %s',
				$hits,
				$secs,
				$scroll,
				$lcp,
				$inp,
				$cls,
				$cls,
				$view_id
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tracking write.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET duration = LEAST(%d, GREATEST(duration, TIMESTAMPDIFF(SECOND, started_at, %s) + %d)) WHERE visit_id = %s',
				Store::table( 'visits' ),
				self::MAX_VISIT_SECS,
				$hit->created_at,
				$secs,
				$hit->visit_id
			)
		);
	}

	/**
	 * Records a click event that belongs to a counted pageview.
	 *
	 * @param string $view_id View id.
	 * @param string $type    Event type.
	 * @param string $label   Label.
	 * @param string $detail  Detail.
	 */
	public static function click( $view_id, $type, $label, $detail ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tracking lookup.
		$hit = $wpdb->get_row( $wpdb->prepare( 'SELECT visit_id, path FROM %i WHERE view_id = %s', Store::table( 'hits' ), $view_id ) );
		if ( ! $hit ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- flood guard.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE visit_id = %s', Store::table( 'events' ), $hit->visit_id ) );
		if ( $count >= self::MAX_EVENTS ) {
			return;
		}
		self::event( $hit->visit_id, $view_id, $type, $label, $detail, $hit->path );
	}

	/**
	 * Inserts one event row.
	 *
	 * @param string $visit_id Visit id ('' when unknown).
	 * @param string $view_id  View id ('' when unknown).
	 * @param string $type     Event type.
	 * @param string $label    Label.
	 * @param string $detail   Detail.
	 * @param string $path     Page path.
	 * @param int    $value    Amount in minor units (shop events), 0 otherwise.
	 */
	public static function event( $visit_id, $view_id, $type, $label, $detail, $path, $value = 0 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- tracking write.
		$wpdb->insert(
			Store::table( 'events' ),
			array(
				'visit_id'   => $visit_id,
				'view_id'    => $view_id,
				'type'       => substr( $type, 0, 16 ),
				'label'      => mb_substr( $label, 0, 255 ),
				'detail'     => mb_substr( $detail, 0, 190 ),
				'path'       => mb_substr( $path, 0, 255 ),
				'value'      => (int) $value,
				'created_at' => Store::now(),
			)
		);
	}

	/**
	 * Latest visit of the current visitor within two hours.
	 * Used for server-side events (forms, orders) that have no view id. The
	 * lookup uses the cookieless fingerprint every visit stores, so it also
	 * finds visits counted with a consent id, which the server cannot read.
	 *
	 * @return object|null Row with visit_id and exit_path.
	 */
	public static function current_visit() {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - 7200 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tracking lookup.
		$visit = $wpdb->get_row( $wpdb->prepare( 'SELECT visit_id, exit_path, started_at FROM %i WHERE fingerprint = %s AND last_at >= %s ORDER BY last_at DESC LIMIT 1', Store::table( 'visits' ), Identity::visitor( '' ), $since ) );
		return $visit ? $visit : null;
	}

	/**
	 * Counts a bot request (counters only, nothing about the requester).
	 *
	 * @param string $kind  Bot kind.
	 * @param string $label Bot name.
	 * @param string $path  Requested path.
	 */
	public static function bot( $kind, $label, $path ) {
		global $wpdb;
		if ( ! Options::get( 'track_bots' ) ) {
			return;
		}
		$date  = Store::today();
		$label = mb_substr( $label, 0, 60 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- counter upsert.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (date, kind, label, hits) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', Store::table( 'bot_daily' ), $date, $kind, $label ) );

		if ( '' === $path || ! in_array( $kind, array( 'ai_fetcher', 'ai_crawler', 'search', 'llms' ), true ) ) {
			return;
		}
		$path  = mb_substr( $path, 0, 255 );
		$table = Store::table( 'bot_pages' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- counter update.
		if ( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1 WHERE date = %s AND label = %s AND path_hash = %s', $table, $date, $label, md5( $path ) ) ) ) {
			return;
		}
		// A crawler walking millions of URLs must not grow the table without end.
		$cap_key = 'smarto_analytics_bot_pages_' . str_replace( '-', '', $date );
		$added   = (int) get_transient( $cap_key );
		if ( $added >= self::MAX_BOT_PAGES ) {
			return;
		}
		set_transient( $cap_key, $added + 1, DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- counter upsert.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (date, kind, label, path, path_hash, hits) VALUES (%s, %s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', $table, $date, $kind, $label, $path, md5( $path ) ) );
	}

	/**
	 * Referrer host and path, for 404 detail.
	 *
	 * @param string $referrer URL.
	 * @return string
	 */
	private static function short_referrer( $referrer ) {
		$parts = wp_parse_url( $referrer );
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		return mb_substr( $parts['host'] . ( $parts['path'] ?? '' ), 0, 190 );
	}
}
