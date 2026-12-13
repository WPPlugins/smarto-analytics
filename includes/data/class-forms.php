<?php
/**
 * Forms report: views, starts, submissions, conversion and abandonment per form.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

use WPSmarto\Analytics\Core\Store;
use WPSmarto\Analytics\Integrations\Forms\Forms as Form_Plugins;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Views and starts come from the page (label = "plugin:id"), submissions from
 * the form plugin on the server (detail = "plugin:id"). All are visit details,
 * so they follow the raw data retention.
 */
final class Forms {

	/**
	 * Runs a prepared query.
	 *
	 * @param string $sql  SQL with placeholders; table names come from Store.
	 * @param array  $args Values.
	 * @return array
	 */
	private static function rows( $sql, array $args ) {
		global $wpdb;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed fragments and plugin table names; values prepared.
		$result = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		return is_array( $result ) ? $result : array();
	}

	/**
	 * Events joined with their visit, limited to a range and the filters.
	 *
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @param array  $filters Filters.
	 * @return array{0:string,1:array} FROM ... WHERE fragment and its args.
	 */
	private static function base( $from, $to, array $filters ) {
		list( $a, $b )        = Store::utc_bounds( max( $from, Query::raw_start() ), $to );
		list( $extra, $more ) = Filters::visit_sql( $filters );
		return array(
			' FROM ' . Store::table( 'events' ) . ' e JOIN ' . Store::table( 'visits' ) . ' v ON v.visit_id = e.visit_id WHERE e.created_at >= %s AND e.created_at < %s' . $extra,
			array_merge( array( $a, $b ), $more ),
		);
	}

	/**
	 * The whole report.
	 *
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @param array  $filters Filters.
	 * @return array
	 */
	public static function report( $from, $to, array $filters = array() ) {
		list( $from_sql, $args ) = self::base( $from, $to, $filters );

		$seen = self::rows( "SELECT e.label AS form, MAX(e.detail) AS name, COUNT(DISTINCT IF(e.type = 'form_view', e.visit_id, NULL)) AS views, COUNT(DISTINCT IF(e.type = 'form_start', e.visit_id, NULL)) AS starts" . $from_sql . " AND e.type IN ('form_view', 'form_start') GROUP BY e.label", $args );
		$sent = self::rows( "SELECT e.detail AS form, SUBSTRING_INDEX(GROUP_CONCAT(e.label ORDER BY e.id DESC SEPARATOR '\n'), '\n', 1) AS name, COUNT(*) AS submissions, COUNT(DISTINCT e.visit_id) AS visits" . $from_sql . " AND e.type = 'form' GROUP BY e.detail", $args );
		// Starters who also sent the form, for the abandonment rate.
		$kept = self::rows( "SELECT s.label AS form, COUNT(DISTINCT s.visit_id) AS n FROM " . Store::table( 'events' ) . ' s JOIN ' . Store::table( 'events' ) . " f ON f.visit_id = s.visit_id AND f.type = 'form' AND f.detail = s.label WHERE s.type = 'form_start' AND s.created_at >= %s AND s.created_at < %s GROUP BY s.label", array_slice( $args, 0, 2 ) );
		$kept = array_column( $kept, 'n', 'form' );

		$names = Form_Plugins::names();
		$forms = array();
		foreach ( $seen as $r ) {
			$forms[ $r['form'] ] = array(
				'label'       => (string) $r['form'],
				'title'       => (string) $r['name'],
				'views'       => (int) $r['views'],
				'starts'      => (int) $r['starts'],
				'submissions' => 0,
				'visits'      => 0,
			);
		}
		foreach ( $sent as $r ) {
			$key = (string) $r['form'];
			if ( ! isset( $forms[ $key ] ) ) {
				$forms[ $key ] = array(
					'label'  => $key,
					'title'  => '',
					'views'  => 0,
					'starts' => 0,
				);
			}
			$forms[ $key ]['submissions'] = (int) $r['submissions'];
			$forms[ $key ]['visits']      = (int) $r['visits'];
			// The name the form plugin gives is better than one read from the page.
			if ( '' !== (string) $r['name'] ) {
				$forms[ $key ]['title'] = (string) $r['name'];
			}
		}
		foreach ( $forms as $key => &$form ) {
			$plugin           = strtok( $key, ':' );
			$form['plugin']   = $names[ $plugin ] ?? $plugin;
			$form['finished'] = (int) ( $kept[ $key ] ?? 0 );
			if ( '' === $form['title'] ) {
				$id            = substr( $key, strlen( $plugin ) + 1 );
				$form['title'] = is_numeric( $id ) && get_post( (int) $id ) ? get_the_title( (int) $id ) : '#' . $id;
			}
		}
		unset( $form );
		$forms = array_values( $forms );
		usort(
			$forms,
			static function ( $x, $y ) {
				return array( $y['submissions'], $y['views'] ) <=> array( $x['submissions'], $x['views'] );
			}
		);

		$channels = self::rows( 'SELECT v.channel AS label, COUNT(*) AS submissions' . $from_sql . " AND e.type = 'form' GROUP BY v.channel ORDER BY submissions DESC LIMIT 15", $args );
		$landing  = self::rows( 'SELECT v.entry_path AS label, COUNT(*) AS submissions' . $from_sql . " AND e.type = 'form' GROUP BY v.entry_path ORDER BY submissions DESC LIMIT 15", $args );
		$by_day   = self::rows( 'SELECT DATE(DATE_ADD(e.created_at, INTERVAL ' . (int) Store::offset() . ' SECOND)) AS d, COUNT(*) AS n' . $from_sql . " AND e.type = 'form' GROUP BY d", $args );

		return array(
			'forms'    => $forms,
			'channels' => $channels,
			'landing'  => $landing,
			'by_day'   => array_column( $by_day, 'n', 'd' ),
		);
	}
}
