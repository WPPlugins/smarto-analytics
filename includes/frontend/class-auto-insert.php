<?php
/**
 * View counter and popular posts added to posts without a block.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Frontend;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Both are off until turned on in Settings, On your site. They only touch the
 * main content of a single post of the chosen types.
 */
final class Auto_Insert {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
	}

	/**
	 * Adds the view count and the list.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function content( $content ) {
		$where = (string) Options::get( 'views_auto', 'off' );
		$list  = (int) Options::get( 'popular_auto', 0 );
		if ( ( 'off' === $where && ! $list ) || is_admin() || is_feed() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post || (int) $post->ID !== (int) get_queried_object_id() || post_password_required( $post ) ) {
			return $content;
		}

		if ( in_array( $where, array( 'before', 'after' ), true ) && in_array( $post->post_type, (array) Options::get( 'views_auto_types', array() ), true ) ) {
			$views = Popular_Posts::views_shortcode(
				array(
					'id'     => $post->ID,
					'period' => (string) Options::get( 'views_auto_period', 'all' ),
				)
			);
			if ( '' !== $views ) {
				Popular_Posts::enqueue_style();
				$views   = '<p class="sa-views-auto">' . $views . '</p>';
				$content = 'before' === $where ? $views . $content : $content . $views;
			}
		}

		if ( $list && in_array( $post->post_type, (array) Options::get( 'popular_auto_types', array() ), true ) ) {
			$html = Popular_Posts::html(
				array(
					'count'     => (int) Options::get( 'popular_auto_count', 5 ),
					'period'    => '30d',
					'postType'  => $post->post_type,
					'showViews' => 0,
					'title'     => (string) Options::get( 'popular_auto_title', '' ),
					'display'   => (string) Options::get( 'popular_auto_display', 'list' ),
					'hideEmpty' => 1,
				)
			);
			if ( '' !== $html ) {
				Popular_Posts::enqueue_style();
				$content .= '<div class="sa-popular sa-popular-auto">' . $html . '</div>';
			}
		}
		return $content;
	}
}
