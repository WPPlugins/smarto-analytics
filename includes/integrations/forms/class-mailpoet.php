<?php
/**
 * MailPoet forms submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MailPoet forms.
 */
final class MailPoet extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'mailpoet';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'MailPoet forms';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'MAILPOET_VERSION' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'mailpoet_subscription_after_subscribe', array( $this, 'sent' ), 10, 4 );
	}

	/**
	 * A form was sent.
	 *
	 * @param object $subscriber Subscriber (unused).
	 * @param array  $data       Form data (unused).
	 * @param array  $segments   Lists (unused).
	 * @param object $form       Form.
	 */
	public function sent( $subscriber, $data, $segments, $form ) {
		unset( $subscriber, $data, $segments );
		if ( is_object( $form ) && method_exists( $form, 'getId' ) ) {
			$this->record( (int) $form->getId(), method_exists( $form, 'getName' ) ? (string) $form->getName() : '' );
		}
	}
}
