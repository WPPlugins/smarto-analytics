<?php
/**
 * Content report: views grouped by author, post type, category, tag and age.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built from the per-post breakdown, which the daily summaries keep, so the
 * groups work for any date range. The groups follow the post as it is now:
 * moving a post to another category moves its old views too.
 */
final class Content {

	const TABS = array( 'author', 'type', 'category', 'tag', 'age' );

	/** Taxonomies counted as categories and as tags. */
	const CATEGORY_TAXONOMIES = array( 'category', 'product_cat' );
	const TAG_TAXONOMIES      = array( 'post_tag', 'product_tag' );

	/** Age of a post when the report is read, newest first. */
	const AGES = array(
		'7d'    => 7,
		'30d'   => 30,
		'90d'   => 90,
		'1y'    => 365,
		'older' => PHP_INT_MAX,
	);

	/**
	 * Every group of every tab for a range.
	 *
	 * @param string $from    Local date.
	 * @param string $to      Local date.
	 * @param array  $filters Filters.
	 * @return array tab => [ label => row ]
	 */
	public static function groups( $from, $to, array $filters = array() ) {
		$views = Query::breakdown( 'post', $from, $to, $filters, array( 'limit' => 0 ) )['rows'];
		$out   = array_fill_keys( self::TABS, array() );
		if ( ! $views ) {
			return $out;
		}
		$ids   = array_values( array_filter( array_map( 'intval', wp_list_pluck( $views, 'label' ) ) ) );
		$posts = self::posts( $ids );
		$terms = self::terms( $ids );
		$now   = time();

		foreach ( $views as $row ) {
			$id = (int) $row['label'];
			if ( ! isset( $posts[ $id ] ) ) {
				continue; // Deleted since.
			}
			$post = $posts[ $id ];
			$age  = 'older';
			$days = ( $now - strtotime( $post['date'] . ' UTC' ) ) / DAY_IN_SECONDS;
			foreach ( self::AGES as $key => $limit ) {
				if ( $days < $limit ) {
					$age = $key;
					break;
				}
			}
			self::add( $out['author'], (string) $post['author'], $row );
			self::add( $out['type'], $post['type'], $row );
			self::add( $out['age'], $age, $row );
			foreach ( $terms[ $id ]['category'] ?? array() as $term_id ) {
				self::add( $out['category'], (string) $term_id, $row );
			}
			foreach ( $terms[ $id ]['tag'] ?? array() as $term_id ) {
				self::add( $out['tag'], (string) $term_id, $row );
			}
		}

		$names = self::names( $out );
		foreach ( $out as $tab => &$groups ) {
			foreach ( $groups as $label => &$group ) {
				$group['title'] = $names[ $tab ][ $label ] ?? '';
			}
			unset( $group );
		}
		unset( $groups );
		return $out;
	}

	/**
	 * Adds one post's numbers to a group.
	 *
	 * @param array  $groups Groups of a tab.
	 * @param string $label  Group key.
	 * @param array  $row    Post row.
	 */
	private static function add( array &$groups, $label, array $row ) {
		if ( ! isset( $groups[ $label ] ) ) {
			$groups[ $label ] = array(
				'label'     => $label,
				'title'     => '',
				'posts'     => 0,
				'visitors'  => 0,
				'visits'    => 0,
				'pageviews' => 0,
				'bounces'   => 0,
				'duration'  => 0,
				'value'     => 0,
			);
		}
		++$groups[ $label ]['posts'];
		foreach ( array( 'visitors', 'visits', 'pageviews', 'bounces', 'duration', 'value' ) as $key ) {
			$groups[ $label ][ $key ] += (int) $row[ $key ];
		}
	}

	/**
	 * Author, type and publish date of posts.
	 *
	 * @param int[] $ids Post ids.
	 * @return array id => [ author, type, date ]
	 */
	private static function posts( array $ids ) {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$in = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- placeholders only; report read.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_author, post_type, post_date_gmt, post_date FROM {$wpdb->posts} WHERE ID IN ($in)", $chunk ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$out[ (int) $r['ID'] ] = array(
					'author' => (int) $r['post_author'],
					'type'   => (string) $r['post_type'],
					'date'   => '0000-00-00 00:00:00' !== $r['post_date_gmt'] ? $r['post_date_gmt'] : get_gmt_from_date( $r['post_date'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Category and tag ids of posts.
	 *
	 * @param int[] $ids Post ids.
	 * @return array id => [ category => [...], tag => [...] ]
	 */
	private static function terms( array $ids ) {
		global $wpdb;
		$taxonomies = array_merge( self::CATEGORY_TAXONOMIES, self::TAG_TAXONOMIES );
		$out        = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$in  = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			$tax = implode( ', ', array_fill( 0, count( $taxonomies ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- placeholders only; report read.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, tt.taxonomy, tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id IN ($in) AND tt.taxonomy IN ($tax)", array_merge( $chunk, $taxonomies ) ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$kind                                     = in_array( $r['taxonomy'], self::CATEGORY_TAXONOMIES, true ) ? 'category' : 'tag';
				$out[ (int) $r['object_id'] ][ $kind ][] = (int) $r['term_id'];
			}
		}
		return $out;
	}

	/**
	 * Names of the groups.
	 *
	 * @param array $groups tab => [ label => row ].
	 * @return array tab => [ label => name ]
	 */
	private static function names( array $groups ) {
		$names = array_fill_keys( self::TABS, array() );
		$users = array_map( 'intval', array_keys( $groups['author'] ) );
		if ( $users ) {
			foreach ( get_users(
				array(
					'include' => $users,
					'fields'  => array( 'ID', 'display_name' ),
				)
			) as $user ) {
				$names['author'][ (string) $user->ID ] = $user->display_name;
			}
		}
		foreach ( array_keys( $groups['type'] ) as $type ) {
			$object                 = get_post_type_object( $type );
			$names['type'][ $type ] = $object ? $object->labels->name : $type;
		}
		foreach ( array( 'category', 'tag' ) as $tab ) {
			$ids = array_map( 'intval', array_keys( $groups[ $tab ] ) );
			if ( $ids ) {
				$terms = get_terms(
					array(
						'include'    => $ids,
						'hide_empty' => false,
						'taxonomy'   => array_values( array_filter( 'category' === $tab ? self::CATEGORY_TAXONOMIES : self::TAG_TAXONOMIES, 'taxonomy_exists' ) ),
					)
				);
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					if ( $term instanceof \WP_Term ) {
						$names[ $tab ][ (string) $term->term_id ] = self::term_name( $term );
					}
				}
			}
		}
		$names['age'] = self::age_names();
		return $names;
	}

	/**
	 * A term's name; shop terms say so, since shops often have an "Uncategorized" of their own.
	 *
	 * @param \WP_Term $term Term.
	 * @return string
	 */
	private static function term_name( $term ) {
		if ( in_array( $term->taxonomy, array( 'product_cat', 'product_tag' ), true ) ) {
			/* translators: %s: product category or tag name. */
			return sprintf( __( '%s (products)', 'smarto-analytics' ), $term->name );
		}
		return $term->name;
	}

	/**
	 * Names of the age groups.
	 *
	 * @return array
	 */
	public static function age_names() {
		return array(
			'7d'    => __( 'Published in the last 7 days', 'smarto-analytics' ),
			'30d'   => __( 'Published 1 to 4 weeks ago', 'smarto-analytics' ),
			'90d'   => __( 'Published 1 to 3 months ago', 'smarto-analytics' ),
			'1y'    => __( 'Published 3 to 12 months ago', 'smarto-analytics' ),
			'older' => __( 'Published over a year ago', 'smarto-analytics' ),
		);
	}

	/**
	 * Choices for the content filters (dashboard boot data): authors with
	 * published posts, public post types, the most used categories and tags.
	 *
	 * @return array post_author, post_type, post_cat, post_tag => [ value => name ]
	 */
	public static function filter_choices() {
		$out = array(
			'post_author' => array(),
			'post_type'   => array(),
			'post_cat'    => array(),
			'post_tag'    => array(),
		);
		foreach ( get_users(
			array(
				'has_published_posts' => true,
				'number'              => 200,
				'orderby'             => 'display_name',
				'fields'              => array( 'ID', 'display_name' ),
			)
		) as $user ) {
			$out['post_author'][ (string) $user->ID ] = $user->display_name;
		}
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$out['post_type'][ $type->name ] = $type->labels->name;
			}
		}
		foreach ( array(
			'post_cat' => self::CATEGORY_TAXONOMIES,
			'post_tag' => self::TAG_TAXONOMIES,
		) as $key => $taxonomies ) {
			$terms = get_terms(
				array(
					'taxonomy'   => array_values( array_filter( $taxonomies, 'taxonomy_exists' ) ),
					'orderby'    => 'count',
					'order'      => 'DESC',
					'number'     => 200,
					'hide_empty' => true,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$out[ $key ][ (string) $term->term_id ] = self::term_name( $term );
			}
		}
		return $out;
	}
}
