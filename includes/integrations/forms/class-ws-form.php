<?php
/**
 * WS Form submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WS Form.
 */
final class WS_Form extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'wsform';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'WS Form';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'WS_FORM_VERSION' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'wsf_submit_post_complete', array( $this, 'sent' ), 10, 1 );
	}

	/**
	 * A form was sent.
	 *
	 * @param object $submit Submission.
	 */
	public function sent( $submit ) {
		if ( is_object( $submit ) && ! empty( $submit->form_id ) ) {
			$this->record( (int) $submit->form_id, isset( $submit->form_object->label ) ? (string) $submit->form_object->label : '' );
		}
	}
}
