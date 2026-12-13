<?php
/**
 * SureForms submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SureForms.
 */
final class SureForms extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'sureforms';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'SureForms';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'SRFM_VER' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'srfm_form_submit', array( $this, 'sent' ), 10, 1 );
	}

	/**
	 * A form was sent.
	 *
	 * @param array $response Submission response.
	 */
	public function sent( $response ) {
		if ( is_array( $response ) && ! empty( $response['form_id'] ) ) {
			$this->record( (int) $response['form_id'], (string) ( $response['form_name'] ?? '' ) );
		}
	}
}
