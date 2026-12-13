<?php
/**
 * Kadence Blocks forms submissions.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kadence Blocks forms.
 */
final class Kadence_Blocks extends Provider {

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key() {
		return 'kadence';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return 'Kadence Blocks forms';
	}

	/**
	 * Whether it is active.
	 *
	 * @return bool
	 */
	public function active() {
		return defined( 'KADENCE_BLOCKS_VERSION' );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'kadence_blocks_form_submission', array( $this, 'sent' ), 10, 4 );
		add_action( 'kadence_blocks_advanced_form_submission', array( $this, 'advanced' ), 10, 3 );
	}

	/**
	 * A form was sent.
	 *
	 * @param array  $form_args Form settings (unused).
	 * @param array  $fields    Fields (unused).
	 * @param string $form_id   Form block id.
	 * @param int    $post_id   Page with the form.
	 */
	public function sent( $form_args, $fields, $form_id, $post_id ) {
		unset( $form_args, $fields );
		/* translators: %s: page title. */
		$this->record( (string) $form_id, sprintf( __( 'Form on %s', 'smarto-analytics' ), get_the_title( (int) $post_id ) ) );
	}

	/**
	 * An advanced (saved) form was sent.
	 *
	 * @param array $form_args Form settings (unused).
	 * @param array $fields    Fields (unused).
	 * @param int   $post_id   Form post id.
	 */
	public function advanced( $form_args, $fields, $post_id ) {
		unset( $form_args, $fields );
		$this->record( (int) $post_id, get_the_title( (int) $post_id ) );
	}
}
