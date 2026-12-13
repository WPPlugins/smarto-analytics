<?php
/**
 * Setup checklist on the Overview for site managers.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Core\Store;
use WPSmarto\Analytics\Data\Goals;
use WPSmarto\Analytics\Data\Query;
use WPSmarto\Analytics\Integrations\Commerce\Commerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Steps found from the settings and data. Steps the plugin cannot see (the
 * privacy policy text) are marked done by hand.
 */
final class Checklist {

	const MANUAL = array( 'privacy' );

	/**
	 * Steps for the current user, or null for people who cannot change settings.
	 *
	 * @return array|null hidden, items (id, label, help, done, manual, optional, link).
	 */
	public static function get() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return null;
		}
		$prefs    = Prefs::get();
		$manual   = (array) $prefs['checklist']['done'];
		$settings = admin_url( 'admin.php?page=' . Settings::SLUG );
		$roles    = (array) Options::get( 'exclude_roles', array() );
		$items    = array();

		$counting = (int) Options::get( 'enabled' );
		$items[]  = self::item(
			'first_visit',
			__( 'Count your first visit', 'smarto-analytics' ),
			$counting ? __( 'Your own visits are not counted while you are logged in. Open your site in a private window and the visit shows here within a minute.', 'smarto-analytics' ) : __( 'Counting is turned off. Turn on "Count visits on this site" in Tracking.', 'smarto-analytics' ),
			$counting && self::has_visits(),
			$counting ? '' : $settings . '#sa-tracking'
		);
		$items[]  = self::item(
			'exclude_self',
			__( 'Leave out your own visits', 'smarto-analytics' ),
			__( 'Visits of administrators are left out by default. Leave out other team roles too, so your numbers show real visitors.', 'smarto-analytics' ),
			in_array( 'administrator', $roles, true ) || Options::get( 'exclude_logged_in' ),
			$settings . '#sa-tracking'
		);
		$items[]  = self::item(
			'goal',
			__( 'Add a goal', 'smarto-analytics' ),
			__( 'A goal counts the visits that reach a page or do something, like sending a form or clicking a phone number.', 'smarto-analytics' ),
			(bool) Goals::all(),
			'#/goals'
		);
		if ( Commerce::active() ) {
			$items[] = self::item(
				'first_order',
				__( 'Record your first order', 'smarto-analytics' ),
				__( 'Orders link to the visit that made them, so you see which sources and pages bring sales. Place a test order or wait for the first one.', 'smarto-analytics' ),
				Query::has_orders(),
				''
			);
		}
		$items[] = self::item(
			'email',
			__( 'Get a summary by email', 'smarto-analytics' ),
			__( 'A weekly or monthly email with your visitors, top pages and sources.', 'smarto-analytics' ),
			(bool) Options::get( 'email_enabled' ),
			$settings . '#sa-emails'
		);
		$items[] = self::item(
			'privacy',
			__( 'Add the analytics text to your privacy policy', 'smarto-analytics' ),
			__( 'Smarto Analytics adds suggested text to the WordPress privacy policy guide. Copy it into your policy, then mark this step as done.', 'smarto-analytics' ),
			in_array( 'privacy', $manual, true ),
			admin_url( 'options-privacy.php?tab=policyguide' ),
			true
		);
		$items[] = self::item(
			'google',
			__( 'Optional: see your Google searches', 'smarto-analytics' ),
			__( 'Add a Google service account key to see your Search Console searches and GA4 age, gender and interests here.', 'smarto-analytics' ),
			\WPSmarto\Analytics\Google\Api::connected(),
			$settings . '#sa-gdata',
			false,
			true
		);

		return array(
			'hidden' => (int) $prefs['checklist']['hidden'],
			'items'  => $items,
		);
	}

	/**
	 * One step.
	 *
	 * @param string $id       Id.
	 * @param string $label    Label.
	 * @param string $help     Help text.
	 * @param bool   $done     Done.
	 * @param string $link     Where to do it.
	 * @param bool   $manual   Marked done by hand.
	 * @param bool   $optional Not needed for the list to count as done.
	 * @return array
	 */
	private static function item( $id, $label, $help, $done, $link, $manual = false, $optional = false ) {
		return array(
			'id'       => $id,
			'label'    => $label,
			'help'     => $help,
			'done'     => $done ? 1 : 0,
			'manual'   => $manual ? 1 : 0,
			'optional' => $optional ? 1 : 0,
			'link'     => $link,
		);
	}

	/**
	 * Whether any pageview was ever counted.
	 *
	 * @return bool
	 */
	private static function has_visits() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tiny check.
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', Store::table( 'hits' ) ) ) ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- tiny check.
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', Store::table( 'daily' ) ) );
	}
}
