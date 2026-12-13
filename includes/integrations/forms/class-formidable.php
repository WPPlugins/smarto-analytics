<?php
/**
 * Formidable Forms submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formidable Forms.
 */
final class Formidable extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'formidable';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Formidable Forms';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return class_exists( 'FrmForm' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'frm_after_create_entry', array( $this, 'sent' ), 30, 2 );
	}

	/**
	 * A form was sent.
	 *
	 * @param int $entry_id Entry id (unused).
	 * @param int $form_id  Form id.
	 */
	public function sent( $entry_id, $form_id ) {
		unset( $entry_id );
		$name = '';
		if ( class_exists( 'FrmForm' ) && method_exists( 'FrmForm', 'getName' ) ) {
			$name = (string) \FrmForm::getName( $form_id );
		}
		$this->record( (int) $form_id, $name );
	}
}
