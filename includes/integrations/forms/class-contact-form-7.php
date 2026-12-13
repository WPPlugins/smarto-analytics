<?php
/**
 * Contact Form 7 submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact Form 7.
 */
final class Contact_Form_7 extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'cf7';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Contact Form 7';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'WPCF7_VERSION' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'wpcf7_mail_sent', array( $this, 'sent' ) );
	}

	/**
	 * A form was sent.
	 *
	 * @param object $form Form.
	 */
	public function sent( $form ) {
		if ( is_object( $form ) && method_exists( $form, 'id' ) ) {
			$this->record( $form->id(), method_exists( $form, 'title' ) ? $form->title() : '' );
		}
	}
}
