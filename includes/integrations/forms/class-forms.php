<?php
/**
 * Form submissions from popular form plugins.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Tracking\Bot_Detector;
use WPSmarto\Analytics\Tracking\Collector;
use WPSmarto\Analytics\Tracking\Exclusions;
use WPSmarto\Analytics\Tracking\Identity;
use WPSmarto\Analytics\Tracking\Recorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Listens to each form plugin's own "sent successfully" hook. Field values
 * are never read: only the form name and id.
 */
final class Forms {

	/**
	 * Supported form plugins, one class each in this folder.
	 */
	const PROVIDERS = array(
		Contact_Form_7::class,
		WPForms::class,
		Gravity_Forms::class,
		Fluent_Forms::class,
		Formidable::class,
		Ninja_Forms::class,
		Elementor_Pro::class,
		Forminator::class,
		JetFormBuilder::class,
		Kadence_Blocks::class,
		SureForms::class,
		WS_Form::class,
		Everest_Forms::class,
		MailPoet::class,
		MC4WP::class,
	);

	/**
	 * Provider objects.
	 *
	 * @return Provider[]
	 */
	public static function providers() {
		static $list = null;
		if ( null === $list ) {
			$list = array();
			foreach ( self::PROVIDERS as $class ) {
				$list[] = new $class();
			}
		}
		return $list;
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! Options::get( 'track_forms' ) ) {
			return;
		}
		foreach ( self::providers() as $provider ) {
			if ( $provider->active() ) {
				$provider->register();
			}
		}
		// For forms of any other plugin or theme: do_action( 'smarto_analytics_track_form', $form_id, $form_name ).
		add_action( 'smarto_analytics_track_form', array( __CLASS__, 'custom' ), 10, 2 );
	}

	/**
	 * A form a developer reports with the smarto_analytics_track_form action.
	 *
	 * @param mixed  $form_id Form id.
	 * @param string $name    Form name.
	 */
	public static function custom( $form_id, $name = '' ) {
		self::record( 'custom', sanitize_key( (string) $form_id ), (string) $name );
	}

	/**
	 * Every supported form plugin by key => name (for reports).
	 *
	 * @return array
	 */
	public static function names() {
		$out = array( 'custom' => __( 'Custom form', 'smarto-analytics' ) );
		foreach ( self::providers() as $provider ) {
			$out[ $provider->key() ] = $provider->name();
		}
		return $out;
	}

	/**
	 * Detected form plugins (for the settings screen).
	 *
	 * @return string[]
	 */
	public static function detected() {
		$found = array();
		foreach ( self::providers() as $provider ) {
			if ( $provider->active() ) {
				$found[] = $provider->name();
			}
		}
		return $found;
	}

	/**
	 * Records a submission against the visitor's current visit.
	 *
	 * @param string $plugin  Plugin key.
	 * @param mixed  $form_id Form id.
	 * @param string $name    Form name.
	 */
	public static function record( $plugin, $form_id, $name ) {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( null !== Bot_Detector::classify( $ua ) || Exclusions::user( get_current_user_id() ) || Exclusions::ip( Identity::ip() ) ) {
			return;
		}
		$name = '' !== trim( (string) $name ) ? (string) $name : sprintf( '#%s', $form_id );
		/**
		 * A form was sent by a counted visitor (runs in the visitor's own request).
		 *
		 * @param string $plugin  Form plugin key.
		 * @param mixed  $form_id Form id.
		 * @param string $name    Form name.
		 */
		do_action( 'smarto_analytics_form_submitted', $plugin, $form_id, $name );

		$visit = Recorder::current_visit();
		if ( ! $visit ) {
			return;
		}
		$path = $visit->exit_path;
		if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$from = Collector::path_from_url( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) );
			if ( '' !== $from ) {
				$path = $from;
			}
		}
		Recorder::event( $visit->visit_id, '', 'form', $name, $plugin . ':' . $form_id, $path );
	}
}
