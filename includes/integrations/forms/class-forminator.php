<?php
/**
 * Forminator submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Forminator.
 */
final class Forminator extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'forminator';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Forminator';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'FORMINATOR_VERSION' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'forminator_custom_form_submit_before_set_fields', array( $this, 'sent' ), 10, 3 );
	}

	/**
	 * A form was sent.
	 *
	 * @param object $entry   Entry (unused).
	 * @param int    $form_id Form id.
	 * @param array  $fields  Fields (unused).
	 */
	public function sent( $entry, $form_id, $fields ) {
		unset( $entry, $fields );
		// The form name lives in Forminator's settings; the post title is a slug.
		$model = class_exists( 'Forminator_API' ) ? \Forminator_API::get_form( (int) $form_id ) : null;
		$name  = is_object( $model ) && ! is_wp_error( $model ) && ! empty( $model->settings['formName'] ) ? (string) $model->settings['formName'] : get_the_title( (int) $form_id );
		$this->record( (int) $form_id, $name );
	}
}
