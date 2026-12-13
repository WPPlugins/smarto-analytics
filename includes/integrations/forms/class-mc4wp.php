<?php
/**
 * MC4WP: Mailchimp for WordPress submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MC4WP: Mailchimp for WordPress.
 */
final class MC4WP extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'mc4wp';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'MC4WP: Mailchimp for WordPress';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'MC4WP_VERSION' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'mc4wp_form_success', array( $this, 'sent' ), 10, 1 );
	}

	/**
	 * A form was sent.
	 *
	 * @param object $form Form.
	 */
	public function sent( $form ) {
		if ( is_object( $form ) && ! empty( $form->ID ) ) {
			$this->record( (int) $form->ID, isset( $form->name ) ? (string) $form->name : '' );
		}
	}
}
