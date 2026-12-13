<?php
/**
 * Ninja Forms submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ninja Forms.
 */
final class Ninja_Forms extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'ninja';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Ninja Forms';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return class_exists( 'Ninja_Forms' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'ninja_forms_after_submission', array( $this, 'sent' ) );
	}

	/**
	 * A form was sent.
	 *
	 * @param array $data Submission data.
	 */
	public function sent( $data ) {
		if ( is_array( $data ) && isset( $data['form_id'] ) ) {
			$this->record( $data['form_id'], $data['settings']['title'] ?? '' );
		}
	}
}
