<?php
/**
 * Goals: visits that reached a page or did something.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Data;

use WPSmarto\Analytics\Core\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Goal definitions stored in one option.
 */
final class Goals {

	const OPTION = 'smarto_analytics_goals';
	const MAX    = 20;

	const EVENT_TYPES = array( 'form', 'outbound', 'affiliate', 'download', 'email', 'phone', 'whatsapp', 'messaging', 'media', 'search', '404', 'add_to_cart', 'checkout' );

	/**
	 * Saved goals.
	 *
	 * @return array[]
	 */
	public static function all() {
		$goals = get_option( self::OPTION, array() );
		return is_array( $goals ) ? array_values( $goals ) : array();
	}

	/**
	 * Cleans and saves a full list.
	 *
	 * @param array $goals Raw list.
	 * @return array[] Saved list.
	 */
	public static function save( array $goals ) {
		$clean = array();
		foreach ( array_slice( $goals, 0, self::MAX ) as $goal ) {
			$goal = self::sanitize( (array) $goal );
			if ( $goal ) {
				$clean[] = $goal;
			}
		}
		update_option( self::OPTION, $clean, false );
		return $clean;
	}

	/**
	 * One clean goal, or null when invalid.
	 *
	 * @param array $goal Raw goal.
	 * @return array|null
	 */
	public static function sanitize( array $goal ) {
		$name  = isset( $goal['name'] ) ? mb_substr( sanitize_text_field( (string) $goal['name'] ), 0, 80 ) : '';
		$type  = isset( $goal['type'] ) && 'event' === $goal['type'] ? 'event' : 'page';
		$match = isset( $goal['match'] ) && in_array( $goal['match'], array( 'equals', 'starts', 'contains' ), true ) ? $goal['match'] : 'equals';
		$value = isset( $goal['value'] ) ? trim( sanitize_text_field( (string) $goal['value'] ) ) : '';
		$label = isset( $goal['label'] ) ? trim( sanitize_text_field( (string) $goal['label'] ) ) : '';
		$id    = isset( $goal['id'] ) && preg_match( '/^[a-f0-9]{8}$/', (string) $goal['id'] ) ? $goal['id'] : bin2hex( random_bytes( 4 ) );

		if ( '' === $name || '' === $value ) {
			return null;
		}
		if ( 'event' === $type && ! in_array( $value, self::EVENT_TYPES, true ) ) {
			return null;
		}
		if ( 'page' === $type ) {
			$value = '/' . ltrim( $value, '/' );
			if ( 'equals' === $match && strlen( $value ) > 1 ) {
				$value = untrailingslashit( $value );
			}
		}

		return array(
			'id'    => $id,
			'name'  => $name,
			'type'  => $type,
			'match' => $match,
			'value' => mb_substr( $value, 0, 255 ),
			'label' => mb_substr( $label, 0, 190 ),
		);
	}

	/**
	 * SQL condition on visits alias v for a goal.
	 *
	 * @param array $goal Goal.
	 * @return array{0:string,1:array}
	 */
	public static function match_sql( array $goal ) {
		global $wpdb;

		if ( 'event' === $goal['type'] ) {
			$sql  = 'EXISTS (SELECT 1 FROM ' . Store::table( 'events' ) . ' eg WHERE eg.visit_id = v.visit_id AND eg.type = %s';
			$args = array( $goal['value'] );
			if ( '' !== $goal['label'] ) {
				$sql   .= ' AND eg.label LIKE %s';
				$args[] = '%' . $wpdb->esc_like( $goal['label'] ) . '%';
			}
			return array( $sql . ')', $args );
		}

		$sql = 'EXISTS (SELECT 1 FROM ' . Store::table( 'hits' ) . ' hg WHERE hg.visit_id = v.visit_id AND ';
		if ( 'starts' === $goal['match'] ) {
			return array( $sql . 'hg.path LIKE %s)', array( $wpdb->esc_like( $goal['value'] ) . '%' ) );
		}
		if ( 'contains' === $goal['match'] ) {
			return array( $sql . 'hg.path LIKE %s)', array( '%' . $wpdb->esc_like( $goal['value'] ) . '%' ) );
		}
		return array( $sql . '(hg.path = %s OR hg.path = %s))', array( $goal['value'], trailingslashit( $goal['value'] ) ) );
	}
}
