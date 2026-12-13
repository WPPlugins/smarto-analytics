<?php
/**
 * Gravity Forms submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gravity Forms.
 */
final class Gravity_Forms extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'gravity';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Gravity Forms';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return class_exists( 'GFForms' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'gform_after_submission', array( $this, 'sent' ), 10, 2 );
	}

	/**
	 * A form was sent.
	 *
	 * @param array $entry Entry (unused).
	 * @param array $form  Form.
	 */
	public function sent( $entry, $form ) {
		unset( $entry );
		if ( is_array( $form ) && isset( $form['id'] ) ) {
			$this->record( $form['id'], $form['title'] ?? '' );
		}
	}
}
