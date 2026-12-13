<?php
/**
 * Settings and goals to a file, and back.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Admin;

use WPSmarto\Analytics\Core\Options;
use WPSmarto\Analytics\Data\Goals;
use WPSmarto\Analytics\Data\Rollup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A JSON file with the settings and goals, to copy a setup to another site or
 * keep a backup. Secrets (the GA4 API secret, the Google key) never go in it.
 */
final class Settings_Transfer {

	const EXPORT = 'smarto_analytics_settings_export';
	const IMPORT = 'smarto_analytics_settings_import';
	const FORMAT = 1;
	const SECRET = array( 'ga4_api_secret' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::EXPORT, array( __CLASS__, 'export' ) );
		add_action( 'admin_post_' . self::IMPORT, array( __CLASS__, 'import' ) );
	}

	/**
	 * The file contents.
	 *
	 * @return array
	 */
	public static function data() {
		$settings = Options::all();
		foreach ( self::SECRET as $key ) {
			unset( $settings[ $key ] );
		}
		return array(
			'plugin'   => 'smarto-analytics',
			'format'   => self::FORMAT,
			'version'  => SMARTO_ANALYTICS_VERSION,
			'site'     => home_url( '/' ),
			'exported' => gmdate( 'c' ),
			'settings' => $settings,
			'goals'    => Goals::all(),
		);
	}

	/**
	 * Sends the file.
	 */
	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export these settings.', 'smarto-analytics' ), 403 );
		}
		check_admin_referer( self::EXPORT );
		$host = sanitize_key( str_replace( '.', '-', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="smarto-analytics-settings-' . $host . '-' . wp_date( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( self::data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Reads an uploaded file and applies it.
	 */
	public static function import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'smarto-analytics' ), 403 );
		}
		check_admin_referer( self::IMPORT );

		$file = isset( $_FILES['sa_file'] ) && is_array( $_FILES['sa_file'] ) ? $_FILES['sa_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the temporary path and size are read, and the contents are checked below.
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( empty( $file ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $tmp || ! is_uploaded_file( $tmp ) || (int) ( $file['size'] ?? 0 ) > 512 * KB_IN_BYTES ) {
			self::redirect( 'importfile' );
		}
		$data = json_decode( (string) file_get_contents( $tmp ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads the uploaded file from its temporary path.
		$result = self::apply(
			is_array( $data ) ? $data : array(),
			! empty( $_POST['sa_settings'] ),
			! empty( $_POST['sa_goals'] )
		);
		self::redirect( is_wp_error( $result ) ? 'importfile' : 'imported' );
	}

	/**
	 * Applies a decoded file. Settings go through the same cleaning as the
	 * settings form; anything the file leaves out keeps its current value.
	 *
	 * @param array $data     Decoded file.
	 * @param bool  $settings Import the settings.
	 * @param bool  $goals    Replace the goals.
	 * @return true|\WP_Error
	 */
	public static function apply( array $data, $settings, $goals ) {
		if ( 'smarto-analytics' !== ( $data['plugin'] ?? '' ) || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return new \WP_Error( 'smarto_analytics_import', __( 'This is not a Smarto Analytics settings file.', 'smarto-analytics' ) );
		}
		if ( $settings ) {
			$known = array_merge( Options::defaults(), array( 'access_roles' => array() ) );
			$in    = array_merge( Options::all(), array_intersect_key( $data['settings'], $known ) );
			// Secrets are never taken from a file; the saved ones stay.
			foreach ( self::SECRET as $key ) {
				unset( $in[ $key ] );
			}
			Options::update( Settings::sanitize( $in ) );
			\WPSmarto\Analytics\Google\Api::forget_cache();
		}
		if ( $goals && isset( $data['goals'] ) && is_array( $data['goals'] ) ) {
			Goals::save( $data['goals'] );
			Rollup::rebuild_recent();
		}
		return true;
	}

	/**
	 * Export and import forms for the Data section.
	 */
	public static function render() {
		$post = esc_url( admin_url( 'admin-post.php' ) );
		echo '<h3 class="sa-settings-group">' . esc_html__( 'Settings backup', 'smarto-analytics' ) . '</h3>';
		echo '<p class="sa-muted">' . esc_html__( 'Save your settings and goals to a file, to copy them to another site or keep a backup. The file leaves out the GA4 API secret and the Google key; enter those again on the other site.', 'smarto-analytics' ) . '</p>';
		echo '<div class="sa-tool-row"><form method="post" action="' . $post . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		wp_nonce_field( self::EXPORT );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::EXPORT ) . '">';
		echo '<button type="submit" class="sa-button">' . esc_html__( 'Download settings file', 'smarto-analytics' ) . '</button></form></div>';

		echo '<form method="post" action="' . $post . '" enctype="multipart/form-data" class="sa-inline-form sa-import-form" data-sa-confirm="' . esc_attr__( 'Replace the settings on this site with the ones in the file?', 'smarto-analytics' ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		wp_nonce_field( self::IMPORT );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::IMPORT ) . '">';
		echo '<label>' . esc_html__( 'Settings file', 'smarto-analytics' ) . ' <input type="file" name="sa_file" accept=".json,application/json" required></label> ';
		echo '<label><input type="checkbox" name="sa_settings" value="1" checked> ' . esc_html__( 'Settings', 'smarto-analytics' ) . '</label> ';
		echo '<label><input type="checkbox" name="sa_goals" value="1" checked> ' . esc_html__( 'Goals (replaces the goals on this site)', 'smarto-analytics' ) . '</label> ';
		echo '<button type="submit" class="sa-button">' . esc_html__( 'Import', 'smarto-analytics' ) . '</button></form>';
	}

	/**
	 * Back to the settings screen.
	 *
	 * @param string $notice Notice key.
	 */
	private static function redirect( $notice ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => Settings::SLUG,
					'sa_notice' => $notice,
				),
				admin_url( 'admin.php' )
			) . '#sa-data'
		);
		exit;
	}
}
