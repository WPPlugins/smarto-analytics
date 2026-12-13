<?php
/**
 * Report filters: which keys exist, how they are cleaned and how they become SQL.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

use WPSmarto\Analytics\Core\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A filter is key => [ 'op' => is|not|has, 'values' => [...] ].
 * "has" means the value contains any of the given texts.
 */
final class Filters {

	/**
	 * Filter keys mapped to visit columns.
	 */
	const VISIT = array(
		'channel'   => 'channel',
		'referrer'  => 'referrer_host',
		'ai'        => 'ai',
		'country'   => 'country',
		'device'    => 'device',
		'browser'   => 'browser',
		'os'        => 'os',
		'language'  => 'language',
		'campaign'  => 'utm_campaign',
		'source'    => 'utm_source',
		'medium'    => 'utm_medium',
		'term'      => 'utm_term',
		'content'   => 'utm_content',
		'entry'     => 'entry_path',
		'exit'      => 'exit_path',
		'returning' => 'is_returning',
		'logged_in' => 'logged_in',
	);

	/**
	 * Keys that match rows of other tables.
	 */
	const OTHER = array( 'page', 'event', 'post_author', 'post_type', 'post_cat', 'post_tag' );

	/**
	 * Content keys: visits that viewed a post by this author, of this type, in this category or with this tag.
	 */
	const CONTENT = array( 'post_author', 'post_type', 'post_cat', 'post_tag' );

	const OPS = array( 'is', 'not', 'has' );

	const MAX_VALUES = 20;

	/**
	 * Keys people may set from the dashboard.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array_merge( array_keys( self::VISIT ), self::OTHER );
	}

	/**
	 * Cleans filters from request input. Accepts the short form key => [values]
	 * (meaning "is") and the full form key => { op, values }.
	 *
	 * @param mixed $raw JSON string or array.
	 * @return array
	 */
	public static function clean( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		$out = array();
		foreach ( (array) $raw as $key => $filter ) {
			if ( ! in_array( $key, self::keys(), true ) ) {
				continue;
			}
			list( $op, $values ) = self::parts( $filter );
			$values              = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $values ) ), 'strlen' ) ), 0, self::MAX_VALUES );
			if ( 'returning' === $key || 'logged_in' === $key ) {
				$op     = 'not' === $op ? 'not' : 'is';
				$values = array_values( array_intersect( $values, array( '0', '1' ) ) );
			} elseif ( in_array( $key, self::CONTENT, true ) ) {
				$op     = 'not' === $op ? 'not' : 'is';
				$values = 'post_type' === $key ? array_values( array_filter( array_map( 'sanitize_key', $values ) ) ) : array_values( array_filter( array_map( 'absint', $values ) ) );
			} elseif ( 'event' === $key && 'has' === $op ) {
				$op = 'is';
			}
			if ( $values ) {
				$out[ $key ] = array(
					'op'     => $op,
					'values' => $values,
				);
			}
		}
		return $out;
	}

	/**
	 * Operator and values of one filter, in either form.
	 *
	 * @param mixed $filter Filter.
	 * @return array{0:string,1:array}
	 */
	public static function parts( $filter ) {
		if ( is_array( $filter ) && isset( $filter['values'] ) ) {
			$op = isset( $filter['op'] ) && in_array( $filter['op'], self::OPS, true ) ? $filter['op'] : 'is';
			return array( $op, array_values( (array) $filter['values'] ) );
		}
		return array( 'is', array_values( (array) $filter ) );
	}

	/**
	 * Match on one column for an operator.
	 *
	 * @param string $col    Column with alias.
	 * @param string $op     Operator.
	 * @param array  $values Values.
	 * @return array{0:string,1:array}
	 */
	private static function match( $col, $op, array $values ) {
		global $wpdb;
		if ( 'has' === $op ) {
			$likes = array_fill( 0, count( $values ), $col . ' LIKE %s' );
			$args  = array_map(
				static function ( $v ) use ( $wpdb ) {
					return '%' . $wpdb->esc_like( $v ) . '%';
				},
				$values
			);
			return array( '(' . implode( ' OR ', $likes ) . ')', $args );
		}
		$in = implode( ', ', array_fill( 0, count( $values ), '%s' ) );
		return array( $col . ( 'not' === $op ? ' NOT IN (' : ' IN (' ) . $in . ')', $values );
	}

	/**
	 * WHERE fragment and args for the visits table, alias v.
	 *
	 * @param array $filters Clean filters (internal keys such as author allowed).
	 * @return array{0:string,1:array}
	 */
	public static function visit_sql( array $filters ) {
		global $wpdb;
		$sql  = '';
		$args = array();
		foreach ( $filters as $key => $filter ) {
			list( $op, $values ) = self::parts( $filter );
			$values              = array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) );
			if ( ! $values ) {
				continue;
			}
			if ( isset( self::VISIT[ $key ] ) ) {
				list( $part, $part_args ) = self::match( 'v.' . self::VISIT[ $key ], $op, $values );
				$sql                     .= ' AND ' . $part;
				$args                     = array_merge( $args, $part_args );
			} elseif ( 'page' === $key ) {
				list( $part, $part_args ) = self::match( 'hx.path', 'not' === $op ? 'is' : $op, $values );
				$sql                     .= ' AND ' . ( 'not' === $op ? 'NOT ' : '' ) . 'EXISTS (SELECT 1 FROM ' . Store::table( 'hits' ) . ' hx WHERE hx.visit_id = v.visit_id AND ' . $part . ')';
				$args                     = array_merge( $args, $part_args );
			} elseif ( 'event' === $key ) {
				list( $part, $part_args ) = self::match( 'ex.type', 'is', $values );
				$sql                     .= ' AND ' . ( 'not' === $op ? 'NOT ' : '' ) . 'EXISTS (SELECT 1 FROM ' . Store::table( 'events' ) . ' ex WHERE ex.visit_id = v.visit_id AND ' . $part . ')';
				$args                     = array_merge( $args, $part_args );
			} elseif ( in_array( $key, self::CONTENT, true ) ) {
				list( $posts, $post_args ) = self::posts_sql( $key, $values );
				$sql                      .= ' AND ' . ( 'not' === $op ? 'NOT ' : '' ) . 'EXISTS (SELECT 1 FROM ' . Store::table( 'hits' ) . ' hc WHERE hc.visit_id = v.visit_id AND hc.post_id IN (' . $posts . '))';
				$args                      = array_merge( $args, $post_args );
			} elseif ( 'author' === $key ) {
				$sql   .= ' AND EXISTS (SELECT 1 FROM ' . Store::table( 'hits' ) . ' ha WHERE ha.visit_id = v.visit_id AND ha.post_id IN (SELECT ID FROM ' . $wpdb->posts . ' WHERE post_author = %d))';
				$args[] = (int) $values[0];
			}
		}
		return array( $sql, $args );
	}

	/**
	 * Extra WHERE fragment for page rows (hits alias h), so a page filter or an
	 * author limit also narrows the rows of the page reports.
	 *
	 * @param array $filters Clean filters.
	 * @return array{0:string,1:array}
	 */
	public static function hit_sql( array $filters ) {
		global $wpdb;
		$sql  = '';
		$args = array();
		if ( ! empty( $filters['page'] ) ) {
			list( $op, $values )      = self::parts( $filters['page'] );
			list( $part, $part_args ) = self::match( 'h.path', $op, array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) ) );
			$sql                     .= ' AND ' . $part;
			$args                     = $part_args;
		}
		if ( ! empty( $filters['author'] ) ) {
			list( , $values ) = self::parts( $filters['author'] );
			$sql             .= ' AND h.post_id IN (SELECT ID FROM ' . $wpdb->posts . ' WHERE post_author = %d)';
			$args[]           = (int) $values[0];
		}
		// "Is" content filters also narrow the page rows to the matching posts.
		foreach ( self::CONTENT as $key ) {
			if ( empty( $filters[ $key ] ) ) {
				continue;
			}
			list( $op, $values ) = self::parts( $filters[ $key ] );
			$values              = array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) );
			if ( 'not' === $op || ! $values ) {
				continue;
			}
			list( $posts, $post_args ) = self::posts_sql( $key, $values );
			$sql                      .= ' AND h.post_id IN (' . $posts . ')';
			$args                      = array_merge( $args, $post_args );
		}
		return array( $sql, $args );
	}

	/**
	 * Subquery of post ids for a content filter.
	 *
	 * @param string $key    post_author, post_type, post_cat or post_tag.
	 * @param array  $values Author ids, post type slugs or term ids.
	 * @return array{0:string,1:array}
	 */
	private static function posts_sql( $key, array $values ) {
		global $wpdb;
		if ( 'post_type' === $key ) {
			$values = array_map( 'sanitize_key', $values );
			return array( 'SELECT ID FROM ' . $wpdb->posts . ' WHERE post_type IN (' . implode( ', ', array_fill( 0, count( $values ), '%s' ) ) . ')', $values );
		}
		$values = array_map( 'absint', $values );
		$in     = implode( ', ', array_fill( 0, count( $values ), '%d' ) );
		if ( 'post_author' === $key ) {
			return array( 'SELECT ID FROM ' . $wpdb->posts . ' WHERE post_author IN (' . $in . ')', $values );
		}
		return array( 'SELECT tr.object_id FROM ' . $wpdb->term_relationships . ' tr JOIN ' . $wpdb->term_taxonomy . ' tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id IN (' . $in . ')', $values );
	}
}
