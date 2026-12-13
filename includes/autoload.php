<?php
/**
 * Class autoloader.
 *
 * Maps WPSmarto\Analytics\Sub_Dir\Class_Name to includes/sub-dir/class-class-name.php.
 *
 * @package WPSmarto\Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'WPSmarto\\Analytics\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$class = array_pop( $parts );
		$dirs  = array_map(
			static function ( $part ) {
				return strtolower( str_replace( '_', '-', $part ) );
			},
			$parts
		);

		$file = SMARTO_ANALYTICS_PATH . 'includes/' . ( $dirs ? implode( '/', $dirs ) . '/' : '' ) . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
