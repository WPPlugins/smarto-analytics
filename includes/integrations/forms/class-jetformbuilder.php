<?php
/**
 * JetFormBuilder submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * JetFormBuilder.
 */
final class JetFormBuilder extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'jetform';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'JetFormBuilder';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'JET_FORM_BUILDER_PATH' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'jet-form-builder/form-handler/after-send', array( $this, 'sent' ), 10, 2 );
	}

	/**
	 * A form was sent.
	 *
	 * @param object $handler Form handler.
	 * @param bool   $success Whether the form was sent.
	 */
	public function sent( $handler, $success ) {
		if ( $success && is_object( $handler ) && ! empty( $handler->form_id ) ) {
			$this->record( (int) $handler->form_id, get_the_title( (int) $handler->form_id ) );
		}
	}
}
