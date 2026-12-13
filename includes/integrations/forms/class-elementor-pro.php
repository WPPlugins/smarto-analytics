<?php
/**
 * Elementor Pro forms submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor Pro forms.
 */
final class Elementor_Pro extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'elementor';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Elementor Pro forms';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'ELEMENTOR_PRO_VERSION' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'elementor_pro/forms/new_record', array( $this, 'sent' ), 10, 1 );
	}

	/**
	 * A form was sent.
	 *
	 * @param object $record Form record.
	 */
	public function sent( $record ) {
		if ( is_object( $record ) && method_exists( $record, 'get_form_settings' ) ) {
			$this->record( (string) $record->get_form_settings( 'id' ), (string) $record->get_form_settings( 'form_name' ) );
		}
	}
}
