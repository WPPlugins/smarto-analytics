<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- block.json asset file name is set by WordPress.
/**
 * Editor script dependencies for the Popular Posts block.
 *
 * @package WPSmarto\Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
	'version'      => '1.0.0',
);
