<?php
/**
 * Everest Forms submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everest Forms.
 */
final class Everest_Forms extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'everest';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Everest Forms';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'EVF_VERSION' ) || function_exists( 'evf' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'everest_forms_process_complete', array( $this, 'sent' ), 10, 4 );
	}

	/**
	 * A form was sent.
	 *
	 * @param array $fields    Fields (unused).
	 * @param array $entry     Entry (unused).
	 * @param array $form_data Form data.
	 * @param int   $entry_id  Entry id (unused).
	 */
	public function sent( $fields, $entry, $form_data, $entry_id = 0 ) {
		unset( $fields, $entry, $entry_id );
		if ( is_array( $form_data ) && isset( $form_data['id'] ) ) {
			$this->record( (int) $form_data['id'], (string) ( $form_data['settings']['form_title'] ?? '' ) );
		}
	}
}
