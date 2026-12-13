<?php
/**
 * Suggested privacy policy text.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds text to the WordPress privacy policy guide, matching the settings.
 */
final class Privacy {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
	}

	/**
	 * Registers the suggested text.
	 */
	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$days = (int) Options::get( 'retention_raw', 180 );

		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. Check it against your own setup and the law where you and your visitors are.', 'smarto-analytics' ) . '</p>';
		$text .= '<h2>' . esc_html__( 'Website statistics', 'smarto-analytics' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'We count visits to this website with Smarto Analytics, which runs on our own server. The statistics are not shared with anyone else.', 'smarto-analytics' ) . '</p>';
		$text .= '<p>' . esc_html__( 'When you view a page, we record the page, the website that linked to it, campaign tags in the link, your country (from your browser\'s time zone or our hosting provider), browser, operating system, device type, screen width and language, how long the page was open and how far you scrolled. We also record clicks on links to other websites, downloads, contact links such as email and phone, video and audio plays, and whether you were signed in to this website.', 'smarto-analytics' ) . '</p>';
		$text .= '<p>' . esc_html__( 'No cookies are used for this. To tell visits apart on the same day, a code is made from your IP address, your browser\'s user agent and a random value that is replaced every day. Your IP address is not stored, and the code cannot be used to recognize you on another day.', 'smarto-analytics' ) . '</p>';
		if ( Options::get( 'consent_mode' ) ) {
			$text .= '<p>' . esc_html__( 'If you allow statistics in our cookie banner, a random id is kept in your browser\'s local storage so we can count returning visitors. If you do not allow it, nothing is stored in your browser.', 'smarto-analytics' ) . '</p>';
		}
		if ( Options::get( 'respect_dnt' ) ) {
			$text .= '<p>' . esc_html__( 'If your browser sends a Do Not Track or Global Privacy Control signal, your visit is not counted.', 'smarto-analytics' ) . '</p>';
		}
		$text .= '<p>' . esc_html__( 'When you send a form, we record the name of the form (never what you typed). When you place an order, we link it to your visit so we can see which pages and campaigns lead to sales.', 'smarto-analytics' ) . '</p>';
		/* translators: %d: number of days. */
		$text .= '<p>' . esc_html( sprintf( __( 'Detailed visit records are deleted after %d days. Daily totals without any visitor details are kept.', 'smarto-analytics' ), $days ) ) . '</p>';
		if ( \WPSmarto\Analytics\Google\Ga4::active() ) {
			$text .= '<h2>' . esc_html__( 'Google Analytics', 'smarto-analytics' ) . '</h2>';
			$text .= '<p>' . esc_html__( 'We also use Google Analytics 4, a service of Google. Your browser sends Google the pages you view, the website that linked to us, your browser and device details and your IP address, and Google sets cookies to recognize your browser. Purchases and form submissions are sent to Google from our server together with that cookie id. See Google\'s privacy policy: https://policies.google.com/privacy', 'smarto-analytics' ) . '</p>';
			if ( Options::get( 'ga4_wait_consent' ) ) {
				$text .= '<p>' . esc_html__( 'Google Analytics stores cookies only after you allow statistics in our cookie banner.', 'smarto-analytics' ) . '</p>';
			}
		}

		wp_add_privacy_policy_content( __( 'Smarto Analytics', 'smarto-analytics' ), wp_kses_post( $text ) );
	}
}
