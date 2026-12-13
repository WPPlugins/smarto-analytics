<?php
/**
 * Base for one form plugin.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Integrations\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A form plugin: how to detect it and which "sent successfully" hook to listen to.
 * To support a new form plugin, add a class in this folder and list it in Forms::PROVIDERS.
 */
abstract class Provider {

	/**
	 * Short key stored with each submission, such as "cf7".
	 *
	 * @return string
	 */
	abstract public function key();

	/**
	 * Name shown in Settings.
	 *
	 * @return string
	 */
	abstract public function name();

	/**
	 * Whether the form plugin is active.
	 *
	 * @return bool
	 */
	abstract public function active();

	/**
	 * Adds the hooks that report a successful submission.
	 */
	abstract public function register();

	/**
	 * Records a submission.
	 *
	 * @param mixed  $form_id Form id.
	 * @param string $name    Form name.
	 */
	protected function record( $form_id, $name ) {
		Forms::record( $this->key(), $form_id, $name );
	}
}
