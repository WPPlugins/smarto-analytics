<?php
/**
 * Campaign tags on links in the RSS feed.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Frontend;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * When turned on, feed links carry utm_source=rss, utm_medium=rss and the post
 * slug as campaign, so feed readers show up as their own campaign.
 */
final class Rss {

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( Options::get( 'rss_utm' ) ) {
			add_filter( 'the_permalink_rss', array( __CLASS__, 'tag' ) );
		}
	}

	/**
	 * Adds the campaign tags to one feed link.
	 *
	 * @param string $url Post link.
	 * @return string
	 */
	public static function tag( $url ) {
		$post = get_post();
		return add_query_arg(
			array(
				'utm_source'   => 'rss',
				'utm_medium'   => 'rss',
				'utm_campaign' => $post ? $post->post_name : 'feed',
			),
			$url
		);
	}
}
