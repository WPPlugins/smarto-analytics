<?php
/**
 * Fluent Forms submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fluent Forms.
 */
final class Fluent_Forms extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'fluent';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Fluent Forms';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'FLUENTFORM_VERSION' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'fluentform/submission_inserted', array( $this, 'sent' ), 10, 3 );
	}

	/**
	 * A form was sent.
	 *
	 * @param int    $entry_id  Entry id (unused).
	 * @param array  $form_data Data (unused).
	 * @param object $form      Form.
	 */
	public function sent( $entry_id, $form_data, $form ) {
		unset( $entry_id, $form_data );
		if ( is_object( $form ) && isset( $form->id ) ) {
			$this->record( $form->id, $form->title ?? '' );
		}
	}
}
