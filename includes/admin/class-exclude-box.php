<?php
/**
 * "Do not count this page" box in the editor.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets editors leave single pages out of the stats (and out of Google
 * Analytics when that is on), for example a thank-you page shown to staff.
 */
final class Exclude_Box {

	const META = '_smarto_analytics_exclude';

	const NONCE = 'smarto_analytics_exclude';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * Adds the box to public post types.
	 */
	public static function add() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$types = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			)
		);
		unset( $types['attachment'] );
		add_meta_box( 'smarto-analytics-exclude', __( 'Analytics', 'smarto-analytics' ), array( __CLASS__, 'render' ), array_values( $types ), 'side', 'low' );
	}

	/**
	 * Box content.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		echo '<label><input type="checkbox" name="smarto_analytics_exclude" value="1" ' . checked( (bool) get_post_meta( $post->ID, self::META, true ), true, false ) . '> ' . esc_html__( 'Do not count visits to this page', 'smarto-analytics' ) . '</label>';
	}

	/**
	 * Saves the choice.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_others_posts' ) || ! current_user_can( 'edit_post', $post_id ) || ! $post ) {
			return;
		}
		if ( ! empty( $_POST['smarto_analytics_exclude'] ) ) {
			update_post_meta( $post_id, self::META, 1 );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}
}
