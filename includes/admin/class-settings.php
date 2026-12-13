<?php
/**
 * Settings screen.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Access;
use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Core\Store;
use WPSmarto\Analytics\Data\Rollup;
use WPSmarto\Analytics\Integrations\Forms\Forms;
use WPSmarto\Analytics\Integrations\Commerce\Commerce;
use WPSmarto\Analytics\Integrations\Commerce\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-rendered settings form, saved through admin-post with a nonce.
 */
final class Settings {

	const SLUG   = 'smarto-analytics-settings';
	const ACTION = 'smarto_analytics_save';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_smarto_analytics_tool', array( __CLASS__, 'tool' ) );
	}

	/**
	 * Settings sections: id => [ label, dashicon, group ]. Settings are saved
	 * with the Save button; tools run on their own.
	 *
	 * @return array
	 */
	private static function sections() {
		return array(
			'tracking' => array( __( 'Tracking', 'smarto-analytics' ), 'chart-line', 'settings' ),
			'privacy'  => array( __( 'Privacy', 'smarto-analytics' ), 'privacy', 'settings' ),
			'events'   => array( __( 'Events', 'smarto-analytics' ), 'external', 'settings' ),
			'google'   => array( __( 'Google Analytics', 'smarto-analytics' ), 'google', 'settings' ),
			'gdata'    => array( __( 'Google data', 'smarto-analytics' ), 'database', 'settings' ),
			'display'  => array( __( 'Access and display', 'smarto-analytics' ), 'visibility', 'settings' ),
			'site'     => array( __( 'On your site', 'smarto-analytics' ), 'admin-appearance', 'settings' ),
			'emails'   => array( __( 'Emails', 'smarto-analytics' ), 'email', 'settings' ),
			'alerts'   => array( __( 'Alerts and notes', 'smarto-analytics' ), 'bell', 'settings' ),
			'data'     => array( __( 'Data', 'smarto-analytics' ), 'database-export', 'tools' ),
			'health'   => array( __( 'Health', 'smarto-analytics' ), 'heart', 'tools' ),
		);
	}

	/**
	 * Status shown next to a section in the menu.
	 *
	 * @param string $id     Section id.
	 * @param array  $o      Options.
	 * @param array  $checks Health checks.
	 * @return array|null [ text, state ] with state on, off, warn or bad.
	 */
	private static function badge( $id, array $o, array $checks ) {
		$on  = __( 'On', 'smarto-analytics' );
		$off = __( 'Off', 'smarto-analytics' );
		switch ( $id ) {
			case 'tracking':
				return $o['enabled'] ? array( $on, 'on' ) : array( $off, 'bad' );
			case 'google':
				return $o['ga4_enabled'] && '' !== $o['ga4_id'] ? array( $on, 'on' ) : array( $off, 'off' );
			case 'gdata':
				return \WPSmarto\Analytics\Google\Api::connected() ? array( __( 'Connected', 'smarto-analytics' ), 'on' ) : array( $off, 'off' );
			case 'site':
				return 'off' !== $o['views_auto'] || $o['popular_auto'] ? array( $on, 'on' ) : array( $off, 'off' );
			case 'emails':
				return $o['email_enabled'] ? array( $on, 'on' ) : array( $off, 'off' );
			case 'alerts':
				return $o['alerts_enabled'] ? array( $on, 'on' ) : array( $off, 'off' );
			case 'health':
				$bad  = count( wp_list_filter( $checks, array( 'status' => 'critical' ) ) );
				$warn = count( wp_list_filter( $checks, array( 'status' => 'recommended' ) ) );
				if ( ! $bad && ! $warn ) {
					return array( __( 'OK', 'smarto-analytics' ), 'on' );
				}
				/* translators: %d: number of health checks to look at. */
				return array( sprintf( _n( '%d to check', '%d to check', $bad + $warn, 'smarto-analytics' ), $bad + $warn ), $bad ? 'bad' : 'warn' );
		}
		return null;
	}

	/**
	 * Starts fields that show only while another setting is on.
	 *
	 * @param string $rule A setting key (on when ticked), or key!=value for a select.
	 */
	private static function when( $rule ) {
		echo '<div class="sa-dep" data-sa-when="' . esc_attr( $rule ) . '">';
	}

	/**
	 * Ends fields started with when().
	 */
	private static function end_when() {
		echo '</div>';
	}

	/**
	 * Small heading inside a section.
	 *
	 * @param string $text Heading.
	 */
	private static function group( $text ) {
		echo '<h3 class="sa-settings-group">' . esc_html( $text ) . '</h3>';
	}

	/**
	 * Renders the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o = Options::all();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$notice = isset( $_GET['sa_notice'] ) ? sanitize_key( wp_unslash( $_GET['sa_notice'] ) ) : '';
		$notes  = array(
			'saved'      => __( 'Settings saved.', 'smarto-analytics' ),
			'rebuilt'    => __( 'Summaries will be rebuilt within the hour from the raw data that is still kept.', 'smarto-analytics' ),
			'deleted'    => __( 'All analytics data was deleted.', 'smarto-analytics' ),
			'emailed'    => __( 'A test summary email was sent.', 'smarto-analytics' ),
			'nomail'     => __( 'The test email could not be sent. Check that this site can send email.', 'smarto-analytics' ),
			'rechecked'  => __( 'Health checks ran again.', 'smarto-analytics' ),
			'imported'   => __( 'Settings imported.', 'smarto-analytics' ),
			'importfile' => __( 'The file could not be imported. Choose a settings file downloaded from Smarto Analytics (JSON, up to 512 KB).', 'smarto-analytics' ),
			'checklist'  => __( 'The setup checklist shows on the Overview again.', 'smarto-analytics' ),
		);

		echo '<div class="wrap sa-wrap"><div class="sa-app sa-settings">';
		echo '<header class="sa-header"><div class="sa-brand"><span class="sa-logo" aria-hidden="true"></span><h1>' . esc_html__( 'Analytics settings', 'smarto-analytics' ) . '</h1></div>';
		echo '<a class="sa-button" href="' . esc_url( admin_url( 'admin.php?page=' . Admin::SLUG ) ) . '">' . esc_html__( 'Open stats', 'smarto-analytics' ) . '</a></header>';

		if ( isset( $notes[ $notice ] ) ) {
			$class = in_array( $notice, array( 'nomail', 'importfile' ), true ) ? 'sa-notice is-error' : 'sa-notice';
			echo '<div class="' . esc_attr( $class ) . '" role="status"><p>' . esc_html( $notes[ $notice ] ) . '</p></div>';
		}
		if ( 'google' === $notice ) {
			$result = get_transient( 'smarto_analytics_google_result_' . get_current_user_id() );
			if ( is_array( $result ) ) {
				echo '<div class="sa-notice ' . ( $result['ok'] ? '' : 'is-error' ) . '" role="status">';
				foreach ( (array) $result['lines'] as $line ) {
					echo '<p>' . esc_html( $line ) . '</p>';
				}
				echo '</div>';
			}
		}

		$checks = Health::checks();
		$groups = array(
			'settings' => __( 'Settings', 'smarto-analytics' ),
			'tools'    => __( 'Tools', 'smarto-analytics' ),
		);
		echo '<div class="sa-settings-layout"><aside class="sa-settings-side">';
		echo '<div class="sa-settings-search"><label class="screen-reader-text" for="sa-settings-search">' . esc_html__( 'Search settings', 'smarto-analytics' ) . '</label>';
		echo '<span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" id="sa-settings-search" class="sa-input" placeholder="' . esc_attr__( 'Search settings', 'smarto-analytics' ) . '" autocomplete="off"></div>';
		echo '<nav class="sa-settings-nav" aria-label="' . esc_attr__( 'Settings sections', 'smarto-analytics' ) . '">';
		foreach ( $groups as $group => $group_label ) {
			echo '<p class="sa-nav-title">' . esc_html( $group_label ) . '</p><ul>';
			foreach ( self::sections() as $id => $section ) {
				if ( $group !== $section[2] ) {
					continue;
				}
				$badge = self::badge( $id, $o, $checks );
				echo '<li><a href="#sa-' . esc_attr( $id ) . '" data-sa-nav="' . esc_attr( $id ) . '"><span class="dashicons dashicons-' . esc_attr( $section[1] ) . '" aria-hidden="true"></span><span class="sa-nav-label">' . esc_html( $section[0] ) . '</span>';
				if ( $badge ) {
					echo '<span class="sa-badge is-' . esc_attr( $badge[1] ) . '">' . esc_html( $badge[0] ) . '</span>';
				}
				echo '</a></li>';
			}
			echo '</ul>';
		}
		echo '</nav></aside><div class="sa-settings-main">';
		echo '<p class="sa-settings-empty sa-notice" hidden role="status">' . esc_html__( 'No settings match your search.', 'smarto-analytics' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sa-settings-form" data-sa-settings>';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';

		self::section_tracking( $o );
		self::section_privacy( $o );
		self::section_events( $o );
		self::section_google( $o );
		self::section_google_data( $o );
		self::section_display( $o );
		self::section_site( $o );
		self::section_emails( $o );
		self::section_alerts( $o );

		echo '<div class="sa-savebar" data-sa-savebar><span class="sa-savebar-status" role="status" aria-live="polite"></span>';
		echo '<button type="button" class="sa-button" data-sa-discard hidden>' . esc_html__( 'Discard changes', 'smarto-analytics' ) . '</button>';
		echo '<button type="submit" class="sa-button is-primary">' . esc_html__( 'Save changes', 'smarto-analytics' ) . '</button></div>';
		echo '</form>';

		self::section_data();
		self::section_health( $checks );

		echo '</div></div></div></div>';
	}

	/**
	 * Card start.
	 *
	 * @param string $id    Section id.
	 * @param string $title Title.
	 * @param string $intro Intro text.
	 */
	private static function open( $id, $title, $intro = '' ) {
		echo '<section class="sa-card sa-settings-card" id="sa-' . esc_attr( $id ) . '"><h2>' . esc_html( $title ) . '</h2>';
		if ( '' !== $intro ) {
			echo '<p class="sa-muted">' . esc_html( $intro ) . '</p>';
		}
	}

	/**
	 * Checkbox row.
	 *
	 * @param array  $o     Options.
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 */
	private static function checkbox( array $o, $key, $label, $help = '' ) {
		echo '<div class="sa-field sa-field-check"><label><input type="checkbox" name="sa[' . esc_attr( $key ) . ']" value="1" ' . checked( ! empty( $o[ $key ] ), true, false ) . '> ' . esc_html( $label ) . '</label>';
		if ( '' !== $help ) {
			echo '<p class="sa-help">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Textarea row.
	 *
	 * @param array  $o     Options.
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 */
	private static function textarea( array $o, $key, $label, $help = '' ) {
		$id = 'sa-' . $key;
		echo '<div class="sa-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<textarea id="' . esc_attr( $id ) . '" name="sa[' . esc_attr( $key ) . ']" rows="3">' . esc_textarea( (string) $o[ $key ] ) . '</textarea>';
		if ( '' !== $help ) {
			echo '<p class="sa-help">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Select row.
	 *
	 * @param array  $o       Options.
	 * @param string $key     Key.
	 * @param string $label   Label.
	 * @param array  $choices Value => label.
	 * @param string $help    Help text.
	 */
	private static function select( array $o, $key, $label, array $choices, $help = '' ) {
		$id = 'sa-' . $key;
		echo '<div class="sa-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $id ) . '" name="sa[' . esc_attr( $key ) . ']">';
		foreach ( $choices as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '" ' . selected( (string) $o[ $key ], (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
		if ( '' !== $help ) {
			echo '<p class="sa-help">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Tracking section.
	 *
	 * @param array $o Options.
	 */
	private static function section_tracking( array $o ) {
		self::open( 'tracking', __( 'Tracking', 'smarto-analytics' ) );
		self::checkbox( $o, 'enabled', __( 'Count visits on this site', 'smarto-analytics' ), __( 'Turning this off stops counting right away. Your stats stay.', 'smarto-analytics' ) );
		self::group( __( 'Leave out', 'smarto-analytics' ) );

		echo '<fieldset class="sa-field"><legend>' . esc_html__( 'Leave out visits from these roles while logged in', 'smarto-analytics' ) . '</legend><div class="sa-checks">';
		foreach ( wp_roles()->get_names() as $role => $name ) {
			$on = in_array( $role, (array) $o['exclude_roles'], true );
			echo '<label><input type="checkbox" name="sa[exclude_roles][]" value="' . esc_attr( $role ) . '" ' . checked( $on, true, false ) . '> ' . esc_html( translate_user_role( $name ) ) . '</label>';
		}
		echo '</div></fieldset>';

		self::checkbox( $o, 'exclude_logged_in', __( 'Leave out every logged-in user', 'smarto-analytics' ) );
		self::textarea( $o, 'exclude_ips', __( 'Leave out these IP addresses', 'smarto-analytics' ), __( 'One per line. Exact addresses, ranges like 192.168.1.0/24, or wildcards like 10.0.*.', 'smarto-analytics' ) );
		self::textarea( $o, 'exclude_paths', __( 'Leave out these pages', 'smarto-analytics' ), __( 'One path per line, * matches anything. Example: /checkout/*', 'smarto-analytics' ) );
		self::group( __( 'Advanced', 'smarto-analytics' ) );
		self::select(
			$o,
			'ip_source',
			__( 'Visitor address comes from', 'smarto-analytics' ),
			array(
				'auto'       => __( 'Automatic (recommended)', 'smarto-analytics' ),
				'remote'     => __( 'Direct connection only', 'smarto-analytics' ),
				'cloudflare' => __( 'Cloudflare header', 'smarto-analytics' ),
				'forwarded'  => __( 'X-Forwarded-For header', 'smarto-analytics' ),
				'real_ip'    => __( 'X-Real-IP header', 'smarto-analytics' ),
			),
			__( 'The address is only used to tell visitors apart. It is never stored.', 'smarto-analytics' )
		);
		self::textarea( $o, 'query_allowlist', __( 'Keep these URL parameters in page addresses', 'smarto-analytics' ), __( 'Other parameters are removed so one page is counted once. Post and page ids (p, page_id) and categories are always kept.', 'smarto-analytics' ) );
		echo '</section>';
	}

	/**
	 * Privacy section.
	 *
	 * @param array $o Options.
	 */
	private static function section_privacy( array $o ) {
		self::open( 'privacy', __( 'Privacy', 'smarto-analytics' ), __( 'No cookies by default. Visitors are told apart with a code made from a random value that changes every day, so nobody can be followed from one day to the next. IP addresses are never stored.', 'smarto-analytics' ) );
		$consent_help = function_exists( 'wp_has_consent' )
			? __( 'Your cookie banner works with the WP Consent API. Visitors who allow statistics get a random id in their browser, so they are recognized when they come back on another day. Everyone else is counted without it.', 'smarto-analytics' )
			: __( 'Needs a cookie banner plugin that supports the WP Consent API. Until one is active, this setting has no effect.', 'smarto-analytics' );
		self::checkbox( $o, 'consent_mode', __( 'Recognize returning visitors who give statistics consent', 'smarto-analytics' ), $consent_help );
		self::checkbox( $o, 'respect_dnt', __( 'Do not count visitors who send Do Not Track or Global Privacy Control', 'smarto-analytics' ) );
		self::select(
			$o,
			'retention_raw',
			__( 'Keep detailed visit data for', 'smarto-analytics' ),
			array(
				30  => __( '30 days', 'smarto-analytics' ),
				90  => __( '90 days', 'smarto-analytics' ),
				180 => __( '180 days', 'smarto-analytics' ),
				365 => __( '1 year', 'smarto-analytics' ),
				730 => __( '2 years', 'smarto-analytics' ),
			),
			__( 'Daily summaries are kept forever. Filters and realtime use the detailed data, so they reach back this far.', 'smarto-analytics' )
		);
		self::select(
			$o,
			'retention_bots',
			__( 'Keep bot counts for', 'smarto-analytics' ),
			array(
				30  => __( '30 days', 'smarto-analytics' ),
				90  => __( '90 days', 'smarto-analytics' ),
				180 => __( '180 days', 'smarto-analytics' ),
				365 => __( '1 year', 'smarto-analytics' ),
			)
		);
		self::checkbox( $o, 'delete_on_uninstall', __( 'Delete all analytics data when the plugin is deleted', 'smarto-analytics' ), __( 'Off by default, so reinstalling keeps your history.', 'smarto-analytics' ) );
		echo '<p class="sa-help">' . wp_kses_post(
			sprintf(
				/* translators: %s: link to the privacy policy guide. */
				__( 'Suggested text for your privacy policy is in the %s.', 'smarto-analytics' ),
				'<a href="' . esc_url( admin_url( 'options-privacy.php?tab=policyguide' ) ) . '">' . esc_html__( 'privacy policy guide', 'smarto-analytics' ) . '</a>'
			)
		) . '</p>';
		echo '</section>';
	}

	/**
	 * Events section.
	 *
	 * @param array $o Options.
	 */
	private static function section_events( array $o ) {
		self::open( 'events', __( 'Events', 'smarto-analytics' ), __( 'What else is counted besides page views. Each one shows on the Events screen and can be used as a goal.', 'smarto-analytics' ) );
		self::group( __( 'Clicks', 'smarto-analytics' ) );
		self::checkbox( $o, 'track_outbound', __( 'Clicks on links to other sites', 'smarto-analytics' ) );
		self::checkbox( $o, 'track_downloads', __( 'File downloads', 'smarto-analytics' ), __( 'PDF, documents, spreadsheets, archives, audio, video and similar files.', 'smarto-analytics' ) );
		self::checkbox( $o, 'track_contact', __( 'Email, phone, WhatsApp and messaging app links', 'smarto-analytics' ) );
		self::checkbox( $o, 'track_affiliate', __( 'Affiliate link clicks', 'smarto-analytics' ) );
		self::when( 'track_affiliate' );
		self::textarea( $o, 'affiliate_paths', __( 'Affiliate link paths', 'smarto-analytics' ), __( 'Links on your own site that start with one of these paths count as affiliate clicks, for example /go/ or /recommend/. One per line.', 'smarto-analytics' ) );
		self::end_when();
		self::checkbox( $o, 'rss_utm', __( 'Tag links in your RSS feed', 'smarto-analytics' ), __( 'Adds utm_source=rss to feed links, so visits from feed readers show as their own campaign.', 'smarto-analytics' ) );

		$forms = Forms::detected();
		self::group( __( 'Forms, media and pages', 'smarto-analytics' ) );
		self::checkbox(
			$o,
			'track_forms',
			__( 'Form submissions', 'smarto-analytics' ),
			$forms
				/* translators: %s: list of form plugins. */
				? sprintf( __( 'Found: %s. Only the form name is recorded, never what people type.', 'smarto-analytics' ), implode( ', ', $forms ) )
				/* translators: %s: list of form plugins. */
				: sprintf( __( 'Works with %s. Only the form name is recorded. Views, starts and submissions give each form its conversion rate on the Forms screen.', 'smarto-analytics' ), implode( ', ', array_diff_key( Forms::names(), array( 'custom' => 1 ) ) ) )
		);
		self::checkbox( $o, 'track_media', __( 'Video and audio plays', 'smarto-analytics' ), __( 'Counts the first play of each video or audio player on a page: your own uploads and YouTube, Vimeo and similar embeds. Background videos that play by themselves without sound are not counted.', 'smarto-analytics' ) );
		self::checkbox( $o, 'track_404', __( 'Missing pages (404)', 'smarto-analytics' ) );
		self::checkbox( $o, 'track_search', __( 'Site searches', 'smarto-analytics' ) );
		self::checkbox( $o, 'track_vitals', __( 'Page speed from real visitors (Core Web Vitals)', 'smarto-analytics' ) );
		self::group( __( 'Bots and shop', 'smarto-analytics' ) );
		self::checkbox( $o, 'track_bots', __( 'Count bots and AI crawlers', 'smarto-analytics' ), __( 'Counts by name and page only. Bots are never counted as visitors either way.', 'smarto-analytics' ) );
		self::checkbox(
			$o,
			'track_woocommerce',
			__( 'Shop orders, carts and product views', 'smarto-analytics' ),
			Commerce::detected()
				/* translators: %s: list of shop plugins. */
				? sprintf( __( 'Found: %s. Links each order to the visit that made it, with products, coupons and refunds.', 'smarto-analytics' ), implode( ', ', Commerce::detected() ) )
				: __( 'Works with WooCommerce, Easy Digital Downloads, GiveWP, LifterLMS, MemberPress and Restrict Content. None is active.', 'smarto-analytics' )
		);
		echo '</section>';
	}

	/**
	 * Google Analytics section.
	 *
	 * @param array $o Options.
	 */
	private static function section_google( array $o ) {
		self::open( 'google', __( 'Google Analytics', 'smarto-analytics' ), __( 'Optional. Smarto Analytics counts everything on its own; turn this on to also send your visits to Google Analytics 4.', 'smarto-analytics' ) );
		self::checkbox( $o, 'ga4_enabled', __( 'Send visits and events to Google Analytics 4', 'smarto-analytics' ), __( 'Loads Google\'s tag (gtag.js) for counted visitors, with the same exclusions as above. Google receives page views, the visitor\'s IP address and browser details. Add Google Analytics to your privacy policy.', 'smarto-analytics' ) );
		self::when( 'ga4_enabled' );

		$id = 'sa-ga4_id';
		echo '<div class="sa-field"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Measurement ID', 'smarto-analytics' ) . '</label>';
		echo '<input type="text" id="' . esc_attr( $id ) . '" name="sa[ga4_id]" value="' . esc_attr( (string) $o['ga4_id'] ) . '" placeholder="G-XXXXXXXXXX" class="regular-text" autocomplete="off" spellcheck="false">';
		echo '<p class="sa-help">' . esc_html__( 'In Google Analytics: Admin, Data streams, your web stream. It starts with G-.', 'smarto-analytics' ) . '</p></div>';

		$secret = (string) $o['ga4_api_secret'];
		$id     = 'sa-ga4_api_secret';
		echo '<div class="sa-field"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Measurement Protocol API secret', 'smarto-analytics' ) . '</label>';
		echo '<input type="password" id="' . esc_attr( $id ) . '" name="sa[ga4_api_secret]" value="" class="regular-text" autocomplete="new-password" placeholder="' . esc_attr( '' !== $secret ? __( 'Saved. Leave empty to keep it.', 'smarto-analytics' ) : '' ) . '">';
		if ( '' !== $secret ) {
			echo '<label class="sa-inline-check"><input type="checkbox" name="sa[ga4_api_secret_clear]" value="1"> ' . esc_html__( 'Remove the saved secret', 'smarto-analytics' ) . '</label>';
		}
		echo '<p class="sa-help">' . esc_html__( 'Needed for purchases, refunds and form submissions, which happen on your server. In Google Analytics: Admin, Data streams, your web stream, Measurement Protocol API secrets, Create.', 'smarto-analytics' ) . '</p></div>';

		self::checkbox( $o, 'ga4_server_events', __( 'Send purchases, refunds and form submissions from the server', 'smarto-analytics' ), __( 'Sent only for visitors who already have a Google Analytics cookie, so people who did not allow it are not sent.', 'smarto-analytics' ) );
		self::checkbox( $o, 'ga4_wait_consent', __( 'Wait for cookie consent (Google Consent Mode)', 'smarto-analytics' ), __( 'Google stores nothing until your cookie banner reports statistics consent through the WP Consent API.', 'smarto-analytics' ) );
		self::textarea( $o, 'ga4_cross_domains', __( 'Other domains of the same site (cross-domain measurement)', 'smarto-analytics' ), __( 'For example a shop on another domain. One domain per line.', 'smarto-analytics' ) );
		echo '<p class="sa-help">' . esc_html__( 'Google Analytics records page views, scrolling, outbound clicks, file downloads and site searches by itself (enhanced measurement). Smarto Analytics adds email, phone, WhatsApp, messaging and affiliate clicks, missing pages, form submissions, purchases and refunds.', 'smarto-analytics' ) . '</p>';
		self::end_when();
		echo '</section>';
	}

	/**
	 * Google data section: the service account key and the properties to read.
	 *
	 * @param array $o Options.
	 */
	private static function section_google_data( array $o ) {
		self::open( 'gdata', __( 'Google data', 'smarto-analytics' ), __( 'Optional. Shows your Google Search Console searches and the age, gender and interests from Google Analytics 4 on the Google screen. Your site reads them from Google with your own key; nothing goes through anyone else.', 'smarto-analytics' ) );
		echo '<ol class="sa-steps">';
		echo '<li>' . esc_html__( 'In Google Cloud (console.cloud.google.com), pick or create a project and turn on the Google Search Console API and the Google Analytics Data API.', 'smarto-analytics' ) . '</li>';
		echo '<li>' . esc_html__( 'Open IAM and admin, Service accounts, create a service account, then Keys, Add key, Create new key, JSON. A file downloads.', 'smarto-analytics' ) . '</li>';
		echo '<li>' . esc_html__( 'Add the service account email as a user: in Search Console under Settings, Users and permissions (Restricted is enough), and in Google Analytics under Admin, Property access management (Viewer).', 'smarto-analytics' ) . '</li>';
		echo '<li>' . esc_html__( 'Paste the whole file below and save.', 'smarto-analytics' ) . '</li>';
		echo '</ol>';

		$email = \WPSmarto\Analytics\Google\Credentials::email();
		echo '<div class="sa-field"><label for="sa-google_key">' . esc_html__( 'Service account key (JSON)', 'smarto-analytics' ) . '</label>';
		echo '<textarea id="sa-google_key" name="sa[google_key]" rows="4" autocomplete="off" spellcheck="false" placeholder="' . esc_attr( '' !== $email ? __( 'Saved. Leave empty to keep it.', 'smarto-analytics' ) : '{ "type": "service_account", ... }' ) . '"></textarea>';
		if ( '' !== $email ) {
			/* translators: %s: service account email. */
			echo '<p class="sa-help">' . esc_html( sprintf( __( 'Saved key of %s. It is stored encrypted and never shown again.', 'smarto-analytics' ), $email ) ) . '</p>';
			echo '<label class="sa-inline-check"><input type="checkbox" name="sa[google_key_clear]" value="1"> ' . esc_html__( 'Remove the saved key', 'smarto-analytics' ) . '</label>';
		} elseif ( \WPSmarto\Analytics\Google\Credentials::unreadable() ) {
			echo '<p class="sa-help">' . esc_html__( 'A key is saved but cannot be read any more, usually because the security keys in wp-config.php changed. Paste the key file again.', 'smarto-analytics' ) . '</p>';
		}
		echo '</div>';

		$id = 'sa-gsc_property';
		echo '<div class="sa-field"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Search Console property', 'smarto-analytics' ) . '</label>';
		echo '<input type="text" id="' . esc_attr( $id ) . '" name="sa[gsc_property]" value="' . esc_attr( (string) $o['gsc_property'] ) . '" class="regular-text" autocomplete="off" spellcheck="false" placeholder="sc-domain:example.com">';
		echo '<p class="sa-help">' . esc_html__( 'Leave empty to use the property of this site\'s domain. Otherwise sc-domain:example.com for a domain property or https://www.example.com/ for an address property.', 'smarto-analytics' ) . '</p></div>';

		$id = 'sa-ga4_property';
		echo '<div class="sa-field"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'GA4 property ID', 'smarto-analytics' ) . '</label>';
		echo '<input type="text" id="' . esc_attr( $id ) . '" name="sa[ga4_property]" value="' . esc_attr( (string) $o['ga4_property'] ) . '" class="regular-text" inputmode="numeric" autocomplete="off" placeholder="123456789">';
		echo '<p class="sa-help">' . esc_html__( 'Only numbers, not the G- measurement ID. In Google Analytics: Admin, Property details. Age, gender and interests need Google signals turned on in GA4.', 'smarto-analytics' ) . '</p></div>';
		echo '</section>';
	}

	/**
	 * Access and display section.
	 *
	 * @param array $o Options.
	 */
	private static function section_display( array $o ) {
		self::open( 'display', __( 'Access and display', 'smarto-analytics' ) );
		$levels = array(
			Access::NONE => __( 'No access', 'smarto-analytics' ),
			Access::ALL  => __( 'All stats', 'smarto-analytics' ),
			Access::OWN  => __( 'Only their own posts', 'smarto-analytics' ),
		);
		$saved  = Access::roles();
		echo '<fieldset class="sa-field"><legend>' . esc_html__( 'Who can see stats', 'smarto-analytics' ) . '</legend><div class="sa-access-grid">';
		foreach ( wp_roles()->get_names() as $role => $name ) {
			if ( 'administrator' === $role ) {
				continue;
			}
			$id = 'sa-access-' . $role;
			echo '<div class="sa-access-row"><label for="' . esc_attr( $id ) . '">' . esc_html( translate_user_role( $name ) ) . '</label><select id="' . esc_attr( $id ) . '" name="sa[access_roles][' . esc_attr( $role ) . ']">';
			foreach ( $levels as $value => $text ) {
				echo '<option value="' . esc_attr( $value ) . '" ' . selected( $saved[ $role ] ?? Access::NONE, $value, false ) . '>' . esc_html( $text ) . '</option>';
			}
			echo '</select></div>';
		}
		echo '</div><p class="sa-help">' . esc_html__( 'Administrators always see all stats and alone can change settings and goals. "Only their own posts" shows the overview, pages, sources, audience and engagement for the posts that person wrote.', 'smarto-analytics' ) . '</p></fieldset>';
		self::group( __( 'In WordPress', 'smarto-analytics' ) );
		self::checkbox( $o, 'admin_bar', __( 'Show stats in the admin bar (today\'s visitors and the views of the page you are on)', 'smarto-analytics' ) );
		self::checkbox( $o, 'post_column', __( 'Show a Views column in post and page lists', 'smarto-analytics' ) );
		self::checkbox( $o, 'dashboard_widget', __( 'Show a stats widget on the WordPress dashboard', 'smarto-analytics' ) );
		self::checkbox( $o, 'headline_check', __( 'Show a headline check in the block editor', 'smarto-analytics' ), __( 'Scores the post title as you write and gives tips. It runs in your browser; the title is not sent anywhere.', 'smarto-analytics' ) );
		echo '</section>';
	}

	/**
	 * Public post types for the front-end choices.
	 *
	 * @return array name => label
	 */
	private static function public_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$types[ $type->name ] = $type->labels->name;
			}
		}
		return $types;
	}

	/**
	 * Post type boxes.
	 *
	 * @param array  $o     Options.
	 * @param string $key   Key.
	 * @param string $label Legend.
	 */
	private static function type_boxes( array $o, $key, $label ) {
		echo '<fieldset class="sa-field"><legend>' . esc_html( $label ) . '</legend><div class="sa-checks">';
		foreach ( self::public_types() as $name => $text ) {
			echo '<label><input type="checkbox" name="sa[' . esc_attr( $key ) . '][]" value="' . esc_attr( $name ) . '" ' . checked( in_array( $name, (array) $o[ $key ], true ), true, false ) . '> ' . esc_html( $text ) . '</label>';
		}
		echo '</div></fieldset>';
	}

	/**
	 * View counter and popular posts on the front end.
	 *
	 * @param array $o Options.
	 */
	private static function section_site( array $o ) {
		self::open( 'site', __( 'On your site', 'smarto-analytics' ), __( 'Show view counts and popular posts to your visitors without adding a block. Both are off until you turn them on. The Popular Posts block, the widget and the [smarto_analytics_popular] and [smarto_analytics_views] shortcodes work either way.', 'smarto-analytics' ) );
		self::group( __( 'View counter', 'smarto-analytics' ) );
		self::select(
			$o,
			'views_auto',
			__( 'Show the number of views', 'smarto-analytics' ),
			array(
				'off'    => __( 'Off', 'smarto-analytics' ),
				'before' => __( 'Before the content', 'smarto-analytics' ),
				'after'  => __( 'After the content', 'smarto-analytics' ),
			)
		);
		self::when( 'views_auto!=off' );
		self::select(
			$o,
			'views_auto_period',
			__( 'Views counted over', 'smarto-analytics' ),
			array(
				'all' => __( 'All time', 'smarto-analytics' ),
				'30d' => __( 'Last 30 days', 'smarto-analytics' ),
			)
		);
		self::type_boxes( $o, 'views_auto_types', __( 'Show it on', 'smarto-analytics' ) );
		self::end_when();

		self::group( __( 'Popular posts under each post', 'smarto-analytics' ) );
		self::checkbox( $o, 'popular_auto', __( 'Show the most viewed posts of the last 30 days under each post', 'smarto-analytics' ), __( 'The list shows posts of the same type as the one being read, leaves out that post, and only shows once there are views.', 'smarto-analytics' ) );
		self::when( 'popular_auto' );
		self::type_boxes( $o, 'popular_auto_types', __( 'Show it on', 'smarto-analytics' ) );
		$id = 'sa-popular_auto_title';
		echo '<div class="sa-field"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Heading', 'smarto-analytics' ) . '</label><input type="text" id="' . esc_attr( $id ) . '" name="sa[popular_auto_title]" value="' . esc_attr( (string) $o['popular_auto_title'] ) . '" placeholder="' . esc_attr__( 'For example: Popular right now', 'smarto-analytics' ) . '" maxlength="100"></div>';
		self::select( $o, 'popular_auto_count', __( 'Number of posts', 'smarto-analytics' ), array_combine( range( 3, 10 ), range( 3, 10 ) ) );
		self::select(
			$o,
			'popular_auto_display',
			__( 'Look', 'smarto-analytics' ),
			array(
				'list'    => __( 'Numbered list', 'smarto-analytics' ),
				'cards'   => __( 'Cards with images', 'smarto-analytics' ),
				'compact' => __( 'Compact', 'smarto-analytics' ),
			)
		);
		self::end_when();
		echo '</section>';
	}

	/**
	 * Emails section.
	 *
	 * @param array $o Options.
	 */
	private static function section_emails( array $o ) {
		self::open( 'emails', __( 'Summary email', 'smarto-analytics' ), __( 'A short report with visitors, top pages and sources. It contains no tracking pixel.', 'smarto-analytics' ) );
		self::checkbox( $o, 'email_enabled', __( 'Send a summary email', 'smarto-analytics' ) );
		self::when( 'email_enabled' );
		self::select(
			$o,
			'email_frequency',
			__( 'How often', 'smarto-analytics' ),
			array(
				'weekly'  => __( 'Weekly, on Monday morning', 'smarto-analytics' ),
				'monthly' => __( 'Monthly, on the 1st', 'smarto-analytics' ),
			)
		);
		self::textarea(
			$o,
			'email_recipients',
			__( 'Send to', 'smarto-analytics' ),
			/* translators: %s: site admin email. */
			sprintf( __( 'One email address per line. Leave empty to use %s.', 'smarto-analytics' ), get_option( 'admin_email' ) )
		);
		echo '<p class="sa-help">' . esc_html__( 'Use "Send a test summary email" under Data to see how it looks.', 'smarto-analytics' ) . '</p>';
		self::end_when();
		echo '</section>';
	}

	/**
	 * Alerts and notes section.
	 *
	 * @param array $o Options.
	 */
	private static function section_alerts( array $o ) {
		self::open( 'alerts', __( 'Alerts and notes', 'smarto-analytics' ), __( 'Alerts appear at the top of your stats and as notes on the chart. They compare a day with the same weekday of the weeks before, and stay quiet while the numbers are too small to judge.', 'smarto-analytics' ) );
		self::checkbox( $o, 'alerts_enabled', __( 'Watch for unusual changes', 'smarto-analytics' ) );
		self::when( 'alerts_enabled' );
		self::group( __( 'Alert me when', 'smarto-analytics' ) );
		self::checkbox( $o, 'alert_traffic', __( 'Visits dropped or rose sharply', 'smarto-analytics' ) );
		self::checkbox( $o, 'alert_conversions', __( 'Form submissions or goal conversions dropped', 'smarto-analytics' ) );
		self::checkbox( $o, 'alert_revenue', __( 'Revenue dropped', 'smarto-analytics' ) );
		self::checkbox( $o, 'alert_tracking', __( 'No visits counted for hours', 'smarto-analytics' ), __( 'Usually a cache, security or cookie plugin blocking the tracker.', 'smarto-analytics' ) );
		self::checkbox( $o, 'alert_404', __( 'A wave of visits to missing pages', 'smarto-analytics' ), __( 'Often a broken link, a changed permalink or a bot scanning the site.', 'smarto-analytics' ) );
		self::group( __( 'How sensitive', 'smarto-analytics' ) );
		self::select(
			$o,
			'alert_drop',
			__( 'Alert on a drop of', 'smarto-analytics' ),
			array(
				25 => '25%',
				40 => '40%',
				50 => '50%',
				70 => '70%',
			)
		);
		self::select(
			$o,
			'alert_spike',
			__( 'Alert on a rise in visits of', 'smarto-analytics' ),
			array(
				50  => '50%',
				100 => '100%',
				200 => '200%',
				0   => __( 'Never', 'smarto-analytics' ),
			)
		);
		self::group( __( 'By email', 'smarto-analytics' ) );
		self::checkbox( $o, 'alerts_email', __( 'Also send alerts by email', 'smarto-analytics' ) );
		self::when( 'alerts_email' );
		self::textarea(
			$o,
			'alerts_recipients',
			__( 'Send alerts to', 'smarto-analytics' ),
			__( 'One email address per line. Leave empty to use the summary email addresses, or the site admin email.', 'smarto-analytics' )
		);
		self::end_when();
		self::end_when();
		self::group( __( 'Notes', 'smarto-analytics' ) );
		self::checkbox( $o, 'notes_auto', __( 'Add notes when the site changes', 'smarto-analytics' ), __( 'A note on the chart when you publish, change or update a plugin or theme, or update WordPress. You can also write your own notes on the Overview screen.', 'smarto-analytics' ) );
		echo '</section>';
	}

	/**
	 * Data tools (separate forms).
	 */
	private static function section_data() {
		global $wpdb;
		self::open( 'data', __( 'Data', 'smarto-analytics' ), __( 'Download your data, back up your settings and run maintenance. These buttons work on their own; you do not need to save.', 'smarto-analytics' ) );

		$size = 0;
		foreach ( Store::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- size info on the settings screen.
			$size += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT DATA_LENGTH + INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $table ) );
		}
		$through = Rollup::through();
		echo '<p class="sa-muted">' . esc_html(
			sprintf(
				/* translators: 1: database size, 2: date. */
				__( 'Analytics tables use %1$s. Summaries are complete through %2$s.', 'smarto-analytics' ),
				size_format( $size, 1 ),
				'' !== $through ? date_i18n( get_option( 'date_format' ), strtotime( $through ) ) : __( 'not yet', 'smarto-analytics' )
			)
		) . '</p>';

		$post = esc_url( admin_url( 'admin-post.php' ) );

		echo '<h3 class="sa-settings-group">' . esc_html__( 'Export data', 'smarto-analytics' ) . '</h3>';
		echo '<form method="post" action="' . $post . '" class="sa-inline-form">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		wp_nonce_field( Export::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( Export::ACTION ) . '">';
		echo '<label>' . esc_html__( 'What', 'smarto-analytics' ) . ' <select name="kind"><option value="daily">' . esc_html__( 'Daily totals', 'smarto-analytics' ) . '</option><option value="visits">' . esc_html__( 'Visits', 'smarto-analytics' ) . '</option><option value="pageviews">' . esc_html__( 'Pageviews', 'smarto-analytics' ) . '</option><option value="events">' . esc_html__( 'Events', 'smarto-analytics' ) . '</option></select></label> ';
		echo '<label>' . esc_html__( 'From', 'smarto-analytics' ) . ' <input type="date" name="from" value="' . esc_attr( wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ) ) . '"></label> ';
		echo '<label>' . esc_html__( 'To', 'smarto-analytics' ) . ' <input type="date" name="to" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label> ';
		echo '<button type="submit" class="sa-button">' . esc_html__( 'Download CSV', 'smarto-analytics' ) . '</button></form>';

		Settings_Transfer::render();

		echo '<h3 class="sa-settings-group">' . esc_html__( 'Maintenance', 'smarto-analytics' ) . '</h3><div class="sa-tool-row">';
		self::tool_button( 'test_email', __( 'Send a test summary email', 'smarto-analytics' ) );
		self::tool_button( 'rebuild', __( 'Rebuild summaries', 'smarto-analytics' ) );
		if ( \WPSmarto\Analytics\Google\Api::connected() ) {
			self::tool_button( 'google_test', __( 'Test the Google connection', 'smarto-analytics' ) );
		}
		$prefs = Prefs::get();
		if ( $prefs['checklist']['hidden'] ) {
			self::tool_button( 'checklist', __( 'Show the setup checklist again', 'smarto-analytics' ) );
		}
		echo '</div>';

		echo '<div class="sa-danger"><h3 class="sa-settings-group">' . esc_html__( 'Delete data', 'smarto-analytics' ) . '</h3>';
		echo '<p class="sa-muted">' . esc_html__( 'Deletes every visit, event, order link, bot count, note and summary. Settings and goals stay. This cannot be undone, so download what you want to keep first.', 'smarto-analytics' ) . '</p>';
		echo '<form method="post" action="' . $post . '" class="sa-inline-form" data-sa-confirm="' . esc_attr__( 'Delete every visit, event, order link, bot count, note and summary? This cannot be undone.', 'smarto-analytics' ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		wp_nonce_field( 'smarto_analytics_tool' );
		echo '<input type="hidden" name="action" value="smarto_analytics_tool"><input type="hidden" name="tool" value="delete_all">';
		echo '<button type="submit" class="sa-button is-danger">' . esc_html__( 'Delete all analytics data', 'smarto-analytics' ) . '</button></form></div>';
		echo '</section>';
	}

	/**
	 * Small form with one button.
	 *
	 * @param string $tool  Tool id.
	 * @param string $label Label.
	 */
	private static function tool_button( $tool, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'smarto_analytics_tool' );
		echo '<input type="hidden" name="action" value="smarto_analytics_tool"><input type="hidden" name="tool" value="' . esc_attr( $tool ) . '">';
		echo '<button type="submit" class="sa-button">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Health section.
	 *
	 * @param array $checks Health checks.
	 */
	private static function section_health( array $checks ) {
		self::open( 'health', __( 'Health', 'smarto-analytics' ), __( 'Checks that counting works on this site.', 'smarto-analytics' ) );
		echo '<ul class="sa-health">';
		foreach ( $checks as $check ) {
			echo '<li class="sa-health-item is-' . esc_attr( $check['status'] ) . '"><span class="sa-health-dot" aria-hidden="true"></span><div><strong>' . esc_html( $check['label'] ) . '</strong>';
			echo '<span class="screen-reader-text"> (' . esc_html( Health::status_label( $check['status'] ) ) . ')</span>';
			echo '<p>' . esc_html( $check['message'] ) . '</p></div></li>';
		}
		echo '</ul><div class="sa-tool-row">';
		self::tool_button( 'recheck', __( 'Run the checks again', 'smarto-analytics' ) );
		echo '</div></section>';
	}

	/**
	 * Saves the main form.
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'smarto-analytics' ), 403 );
		}
		check_admin_referer( self::ACTION );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized below.
		$in = isset( $_POST['sa'] ) && is_array( $_POST['sa'] ) ? wp_unslash( $_POST['sa'] ) : array();

		Options::update( self::sanitize( $in ) );

		// The Google key lives in its own option, encrypted, never in the settings array.
		\WPSmarto\Analytics\Google\Api::forget_cache();
		if ( ! empty( $in['google_key_clear'] ) ) {
			\WPSmarto\Analytics\Google\Credentials::clear();
		} elseif ( '' !== trim( (string) ( $in['google_key'] ?? '' ) ) ) {
			$creds = \WPSmarto\Analytics\Google\Credentials::parse( (string) $in['google_key'] );
			if ( is_wp_error( $creds ) || ! \WPSmarto\Analytics\Google\Credentials::save( $creds ) ) {
				self::google_result( false, array( is_wp_error( $creds ) ? $creds->get_error_message() : __( 'The key could not be stored. This server needs the OpenSSL extension.', 'smarto-analytics' ) ) );
				self::redirect( 'google', 'gdata' );
			}
			self::google_result( true, array( __( 'Google key saved. Run "Test the Google connection" below to check what it can read.', 'smarto-analytics' ) ) );
			self::redirect( 'google', 'gdata' );
		}
		self::redirect( 'saved' );
	}

	/**
	 * Cleans submitted values. Unticked boxes save as off.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	public static function sanitize( array $in ) {
		$bools = array( 'enabled', 'exclude_logged_in', 'respect_dnt', 'consent_mode', 'track_outbound', 'track_downloads', 'track_contact', 'track_affiliate', 'track_forms', 'track_media', 'track_404', 'track_search', 'track_vitals', 'track_bots', 'track_woocommerce', 'rss_utm', 'admin_bar', 'post_column', 'dashboard_widget', 'email_enabled', 'delete_on_uninstall', 'ga4_enabled', 'ga4_server_events', 'ga4_wait_consent', 'notes_auto', 'headline_check', 'popular_auto', 'alerts_enabled', 'alert_traffic', 'alert_conversions', 'alert_revenue', 'alert_tracking', 'alert_404', 'alerts_email' );
		$out   = array();
		foreach ( $bools as $key ) {
			$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
		}

		$ga4_id        = strtoupper( trim( sanitize_text_field( (string) ( $in['ga4_id'] ?? '' ) ) ) );
		$out['ga4_id'] = \WPSmarto\Analytics\Google\Ga4::valid_id( $ga4_id ) ? $ga4_id : '';
		if ( ! empty( $in['ga4_api_secret_clear'] ) ) {
			$out['ga4_api_secret'] = '';
		} elseif ( '' !== trim( (string) ( $in['ga4_api_secret'] ?? '' ) ) ) {
			// An empty field keeps the saved secret; it is never printed back into the page.
			$out['ga4_api_secret'] = substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $in['ga4_api_secret'] ), 0, 100 );
		}
		$domains                  = array_filter( array_map( 'sanitize_text_field', preg_split( '/[\s,]+/', (string) ( $in['ga4_cross_domains'] ?? '' ) ) ) );
		$out['ga4_cross_domains'] = implode( "\n", array_slice( array_unique( $domains ), 0, 20 ) );
		$paths                    = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) ( $in['affiliate_paths'] ?? '' ) ) as $path ) {
			$path = '/' . trim( sanitize_text_field( $path ), " /\t" );
			if ( '/' !== $path ) {
				$paths[] = trailingslashit( $path );
			}
		}
		$out['affiliate_paths'] = implode( "\n", array_slice( array_unique( $paths ), 0, 20 ) );

		$roles                = array_keys( wp_roles()->get_names() );
		$out['exclude_roles'] = array_values( array_intersect( $roles, array_map( 'sanitize_key', (array) ( $in['exclude_roles'] ?? array() ) ) ) );

		foreach ( array( 'exclude_ips', 'exclude_paths', 'query_allowlist' ) as $key ) {
			$out[ $key ] = sanitize_textarea_field( (string) ( $in[ $key ] ?? '' ) );
		}
		$out['query_allowlist'] = implode( "\n", array_filter( array_map( 'sanitize_key', preg_split( '/[\r\n,]+/', $out['query_allowlist'] ) ) ) );

		$emails = array();
		foreach ( preg_split( '/[\r\n,;]+/', (string) ( $in['email_recipients'] ?? '' ) ) as $email ) {
			$email = sanitize_email( trim( $email ) );
			if ( is_email( $email ) ) {
				$emails[] = $email;
			}
		}
		$out['email_recipients'] = implode( "\n", array_slice( array_unique( $emails ), 0, 20 ) );
		$alert_emails            = array();
		foreach ( preg_split( '/[\r\n,;]+/', (string) ( $in['alerts_recipients'] ?? '' ) ) as $email ) {
			$email = sanitize_email( trim( $email ) );
			if ( is_email( $email ) ) {
				$alert_emails[] = $email;
			}
		}
		$out['alerts_recipients'] = implode( "\n", array_slice( array_unique( $alert_emails ), 0, 20 ) );
		$drop                     = (int) ( $in['alert_drop'] ?? 40 );
		$out['alert_drop']        = in_array( $drop, array( 25, 40, 50, 70 ), true ) ? $drop : 40;
		$spike                    = (int) ( $in['alert_spike'] ?? 100 );
		$out['alert_spike']       = in_array( $spike, array( 0, 50, 100, 200 ), true ) ? $spike : 100;
		$property                 = trim( sanitize_text_field( (string) ( $in['gsc_property'] ?? '' ) ) );
		$out['gsc_property']      = ( 0 === strpos( $property, 'sc-domain:' ) || wp_http_validate_url( $property ) ) ? mb_substr( $property, 0, 200 ) : '';
		$out['ga4_property']      = substr( preg_replace( '/\D/', '', (string) ( $in['ga4_property'] ?? '' ) ), 0, 20 );
		$types                    = array_keys( self::public_types() );
		$out['views_auto']        = in_array( $in['views_auto'] ?? '', array( 'off', 'before', 'after' ), true ) ? $in['views_auto'] : 'off';
		$out['views_auto_period'] = 'all' === ( $in['views_auto_period'] ?? 'all' ) ? 'all' : '30d';
		$out['views_auto_types']  = array_values( array_intersect( $types, array_map( 'sanitize_key', (array) ( $in['views_auto_types'] ?? array() ) ) ) );
		$out['popular_auto_types'] = array_values( array_intersect( $types, array_map( 'sanitize_key', (array) ( $in['popular_auto_types'] ?? array() ) ) ) );
		$out['popular_auto_count'] = min( 10, max( 3, (int) ( $in['popular_auto_count'] ?? 5 ) ) );
		$out['popular_auto_title'] = mb_substr( sanitize_text_field( (string) ( $in['popular_auto_title'] ?? '' ) ), 0, 100 );
		$out['popular_auto_display'] = in_array( $in['popular_auto_display'] ?? '', \WPSmarto\Analytics\Frontend\Popular_Posts::DISPLAYS, true ) ? $in['popular_auto_display'] : 'list';

		$out['ip_source']       = in_array( $in['ip_source'] ?? '', array( 'auto', 'remote', 'cloudflare', 'forwarded', 'real_ip' ), true ) ? $in['ip_source'] : 'auto';
		$out['access_roles'] = array();
		foreach ( $roles as $role ) {
			$level                        = sanitize_key( (string) ( $in['access_roles'][ $role ] ?? Access::NONE ) );
			$out['access_roles'][ $role ] = in_array( $level, array( Access::ALL, Access::OWN ), true ) ? $level : Access::NONE;
		}
		unset( $out['access_roles']['administrator'] );
		$out['email_frequency'] = in_array( $in['email_frequency'] ?? '', array( 'weekly', 'monthly' ), true ) ? $in['email_frequency'] : 'weekly';
		$raw                    = (int) ( $in['retention_raw'] ?? 180 );
		$out['retention_raw']   = in_array( $raw, array( 30, 90, 180, 365, 730 ), true ) ? $raw : 180;
		$bots                   = (int) ( $in['retention_bots'] ?? 180 );
		$out['retention_bots']  = in_array( $bots, array( 30, 90, 180, 365 ), true ) ? $bots : 180;

		return $out;
	}

	/**
	 * Maintenance buttons.
	 */
	public static function tool() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'smarto-analytics' ), 403 );
		}
		check_admin_referer( 'smarto_analytics_tool' );
		$tool = isset( $_POST['tool'] ) ? sanitize_key( wp_unslash( $_POST['tool'] ) ) : '';

		switch ( $tool ) {
			case 'rebuild':
				Rollup::rebuild_recent();
				self::redirect( 'rebuilt' );
				break;
			case 'test_email':
				self::redirect( Summary_Email::send( true ) ? 'emailed' : 'nomail' );
				break;
			case 'recheck':
				Health::clear_cache();
				self::redirect( 'rechecked', 'health' );
				break;
			case 'delete_all':
				self::delete_all();
				self::redirect( 'deleted' );
				break;
			case 'checklist':
				$prefs = Prefs::get();
				Prefs::set( 'checklist', array_merge( $prefs['checklist'], array( 'hidden' => 0 ) ) );
				self::redirect( 'checklist' );
				break;
			case 'google_test':
				$result = \WPSmarto\Analytics\Google\Connection_Test::run();
				self::google_result( $result['ok'], $result['lines'] );
				self::redirect( 'google', 'gdata' );
				break;
		}
		self::redirect( '' );
	}

	/**
	 * Keeps a Google message for the next screen of this user.
	 *
	 * @param bool     $ok    Success.
	 * @param string[] $lines Lines to show.
	 */
	private static function google_result( $ok, array $lines ) {
		set_transient(
			'smarto_analytics_google_result_' . get_current_user_id(),
			array(
				'ok'    => (bool) $ok,
				'lines' => array_values( array_map( 'strval', $lines ) ),
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Empties every analytics table and the stored post view counts.
	 */
	public static function delete_all() {
		global $wpdb;
		foreach ( Store::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- owner asked to delete all data.
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );
		}
		delete_post_meta_by_key( '_smarto_analytics_views_30d' );
		delete_post_meta_by_key( '_smarto_analytics_views_total' );
		WooCommerce::delete_order_meta();
		delete_option( Rollup::MARKER );
		delete_option( 'smarto_analytics_resummarize' );
		foreach ( array( 'smarto_analytics_bar', 'smarto_analytics_bar_posts', 'smarto_analytics_widget', 'smarto_analytics_health' ) as $transient ) {
			delete_transient( $transient );
		}
	}

	/**
	 * Back to the settings screen.
	 *
	 * @param string $notice Notice key.
	 * @param string $anchor Section anchor.
	 */
	private static function redirect( $notice, $anchor = '' ) {
		$url = add_query_arg(
			array(
				'page'      => self::SLUG,
				'sa_notice' => $notice,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url . ( $anchor ? '#sa-' . $anchor : '' ) );
		exit;
	}
}
