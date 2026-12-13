<?php
/**
 * Checks that counting works.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Installer;
use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Core\Store;
use WPSmarto\Analytics\Data\Rollup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Health checks for the settings screen and WordPress Site Health.
 * The two loopback checks are cached for an hour.
 */
final class Health {

	const CACHE = 'smarto_analytics_health';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'site_health' ) );
	}

	/**
	 * Readable status.
	 *
	 * @param string $status good|recommended|critical.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'good'        => __( 'Good', 'smarto-analytics' ),
			'recommended' => __( 'Worth a look', 'smarto-analytics' ),
			'critical'    => __( 'Needs attention', 'smarto-analytics' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * Forgets cached loopback results.
	 */
	public static function clear_cache() {
		delete_transient( self::CACHE );
	}

	/**
	 * All checks.
	 *
	 * @return array[] Each: id, label, status, message.
	 */
	public static function checks() {
		$checks   = array();
		$checks[] = self::check_enabled();
		$checks[] = self::check_tables();
		$loop     = self::loopback();
		$checks[] = $loop['tracker'];
		$checks[] = $loop['endpoint'];
		$checks[] = self::check_data();
		$checks[] = self::check_cron();
		$checks[] = self::check_rollup();
		return $checks;
	}

	/**
	 * Builds one check.
	 *
	 * @param string $id      Id.
	 * @param string $label   Label.
	 * @param string $status  Status.
	 * @param string $message Message.
	 * @return array
	 */
	private static function item( $id, $label, $status, $message ) {
		return array(
			'id'      => $id,
			'label'   => $label,
			'status'  => $status,
			'message' => $message,
		);
	}

	/**
	 * Tracking switch.
	 *
	 * @return array
	 */
	private static function check_enabled() {
		return Options::get( 'enabled' )
			? self::item( 'enabled', __( 'Counting is on', 'smarto-analytics' ), 'good', __( 'Visits are being counted.', 'smarto-analytics' ) )
			: self::item( 'enabled', __( 'Counting is off', 'smarto-analytics' ), 'critical', __( 'Turn on "Count visits on this site" in Tracking.', 'smarto-analytics' ) );
	}

	/**
	 * Tables exist.
	 *
	 * @return array
	 */
	private static function check_tables() {
		if ( Installer::missing_tables() ) {
			Installer::install();
			$still = Installer::missing_tables();
			if ( $still ) {
				return self::item(
					'tables',
					__( 'Database tables', 'smarto-analytics' ),
					'critical',
					/* translators: %s: table names. */
					sprintf( __( 'These tables could not be created, so visits are not counted: %s. Ask your host whether the database user may create tables.', 'smarto-analytics' ), implode( ', ', $still ) )
				);
			}
			return self::item( 'tables', __( 'Database tables', 'smarto-analytics' ), 'recommended', __( 'Some tables were missing. They were created again.', 'smarto-analytics' ) );
		}
		return self::item( 'tables', __( 'Database tables', 'smarto-analytics' ), 'good', __( 'All tables are in place.', 'smarto-analytics' ) );
	}

	/**
	 * Fetches the home page and posts an empty beacon, cached for an hour.
	 *
	 * @return array{tracker:array,endpoint:array}
	 */
	private static function loopback() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) && isset( $cached['tracker'], $cached['endpoint'] ) ) {
			return $cached;
		}

		$label_tracker = __( 'Tracker on your pages', 'smarto-analytics' );
		$page          = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'   => 10,
				'sslverify' => false,
				'headers'   => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $page ) ) {
			$tracker = self::item( 'tracker', $label_tracker, 'recommended', __( 'The home page could not be loaded from the server to check. This is common on local sites and does not stop counting.', 'smarto-analytics' ) );
		} else {
			$body = (string) wp_remote_retrieve_body( $page );
			if ( false !== strpos( $body, 'smarto-analytics/assets/js/tracker.js' ) || false !== strpos( $body, 'window.smartoAnalytics' ) ) {
				$tracker = self::item( 'tracker', $label_tracker, 'good', __( 'The tracker is on the home page.', 'smarto-analytics' ) );
			} else {
				$tracker = self::item( 'tracker', $label_tracker, 'critical', __( 'The tracker was not found on the home page. If you use a cache plugin, clear its cache. If the home page is excluded in Tracking, this is expected.', 'smarto-analytics' ) );
			}
		}

		$label_endpoint = __( 'Counting address answers', 'smarto-analytics' );
		$beacon         = wp_remote_post(
			rest_url( 'smarto-analytics/v1/collect' ),
			array(
				'timeout'   => 10,
				'sslverify' => false,
				'body'      => '{}',
				'headers'   => array( 'Content-Type' => 'text/plain' ),
			)
		);
		$code           = is_wp_error( $beacon ) ? 0 : (int) wp_remote_retrieve_response_code( $beacon );
		if ( 204 === $code ) {
			$endpoint = self::item( 'endpoint', $label_endpoint, 'good', __( 'Visitors\' browsers can send visits to this site.', 'smarto-analytics' ) );
		} elseif ( 0 === $code ) {
			$endpoint = self::item( 'endpoint', $label_endpoint, 'recommended', __( 'The check could not reach the site from the server. This is common on local sites.', 'smarto-analytics' ) );
		} else {
			/* translators: %d: HTTP status code. */
			$endpoint = self::item( 'endpoint', $label_endpoint, 'critical', sprintf( __( 'The counting address answered with code %d. A security plugin or firewall may be blocking the WordPress REST API for visitors.', 'smarto-analytics' ), $code ) );
		}

		$result = array(
			'tracker'  => $tracker,
			'endpoint' => $endpoint,
		);
		set_transient( self::CACHE, $result, HOUR_IN_SECONDS );
		return $result;
	}

	/**
	 * Recent pageviews arriving.
	 *
	 * @return array
	 */
	private static function check_data() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- health check.
		$last  = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(created_at) FROM %i', Store::table( 'hits' ) ) );
		$label = __( 'Visits arriving', 'smarto-analytics' );
		if ( ! $last ) {
			return self::item( 'data', $label, 'recommended', __( 'No visits yet. Your own visits are not counted while you are logged in, so open the site in a private window to test.', 'smarto-analytics' ) );
		}
		$ago = time() - strtotime( $last . ' UTC' );
		/* translators: %s: time ago, like "5 mins". */
		$message = sprintf( __( 'Last visit counted %s ago.', 'smarto-analytics' ), human_time_diff( time() - $ago ) );
		return self::item( 'data', $label, $ago > 3 * DAY_IN_SECONDS ? 'recommended' : 'good', $message );
	}

	/**
	 * WP-Cron running.
	 *
	 * @return array
	 */
	private static function check_cron() {
		$state = get_option( 'smarto_analytics_cron' );
		$label = __( 'Scheduled tasks', 'smarto-analytics' );
		if ( ! is_array( $state ) || empty( $state['time'] ) ) {
			$installed = strtotime( (string) get_option( 'smarto_analytics_installed' ) . ' UTC' );
			if ( $installed && time() - $installed < 2 * HOUR_IN_SECONDS ) {
				return self::item( 'cron', $label, 'good', __( 'The first hourly run has not happened yet.', 'smarto-analytics' ) );
			}
			return self::item( 'cron', $label, 'critical', __( 'The hourly task has not run. WordPress scheduled tasks may be turned off (DISABLE_WP_CRON) without a server cron job.', 'smarto-analytics' ) );
		}
		if ( time() - (int) $state['time'] > 3 * HOUR_IN_SECONDS ) {
			return self::item( 'cron', $label, 'critical', __( 'The hourly task last ran more than 3 hours ago. Check that WordPress scheduled tasks run.', 'smarto-analytics' ) );
		}
		if ( ! empty( $state['errors'] ) ) {
			return self::item( 'cron', $label, 'recommended', implode( ' ', array_map( 'sanitize_text_field', (array) $state['errors'] ) ) );
		}
		/* translators: %s: time ago. */
		return self::item( 'cron', $label, 'good', sprintf( __( 'Last run %s ago.', 'smarto-analytics' ), human_time_diff( (int) $state['time'] ) ) );
	}

	/**
	 * Summaries up to date.
	 *
	 * @return array
	 */
	private static function check_rollup() {
		$through   = Rollup::through();
		$label     = __( 'Daily summaries', 'smarto-analytics' );
		$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
		if ( '' === $through ) {
			return self::item( 'rollup', $label, 'good', __( 'The first summary is made the day after the first visit.', 'smarto-analytics' ) );
		}
		$behind = (int) ( ( strtotime( $yesterday ) - strtotime( $through ) ) / DAY_IN_SECONDS );
		if ( $behind > 2 ) {
			/* translators: %d: number of days. */
			return self::item( 'rollup', $label, 'recommended', sprintf( _n( 'Summaries are %d day behind. Reports still show live numbers.', 'Summaries are %d days behind. Reports still show live numbers.', $behind, 'smarto-analytics' ), $behind ) );
		}
		return self::item( 'rollup', $label, 'good', __( 'Up to date.', 'smarto-analytics' ) );
	}

	/**
	 * Adds one direct test to Site Health.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function site_health( $tests ) {
		$tests['direct']['smarto_analytics'] = array(
			'label' => __( 'Smarto Analytics', 'smarto-analytics' ),
			'test'  => array( __CLASS__, 'site_health_result' ),
		);
		return $tests;
	}

	/**
	 * Site Health result: the worst of our checks.
	 *
	 * @return array
	 */
	public static function site_health_result() {
		$worst  = 'good';
		$issues = array();
		foreach ( self::checks() as $check ) {
			if ( 'critical' === $check['status'] ) {
				$worst = 'critical';
			} elseif ( 'recommended' === $check['status'] && 'good' === $worst ) {
				$worst = 'recommended';
			}
			if ( 'good' !== $check['status'] ) {
				$issues[] = '<li>' . esc_html( $check['label'] . ': ' . $check['message'] ) . '</li>';
			}
		}
		return array(
			'label'       => 'good' === $worst ? __( 'Smarto Analytics is counting visits', 'smarto-analytics' ) : __( 'Smarto Analytics needs a look', 'smarto-analytics' ),
			'status'      => $worst,
			'badge'       => array(
				'label' => __( 'Analytics', 'smarto-analytics' ),
				'color' => 'blue',
			),
			'description' => $issues ? '<ul>' . implode( '', $issues ) . '</ul>' : '<p>' . esc_html__( 'All checks passed.', 'smarto-analytics' ) . '</p>',
			'actions'     => '<a href="' . esc_url( admin_url( 'admin.php?page=' . Settings::SLUG . '#sa-health' ) ) . '">' . esc_html__( 'Open analytics health', 'smarto-analytics' ) . '</a>',
			'test'        => 'smarto_analytics',
		);
	}
}
