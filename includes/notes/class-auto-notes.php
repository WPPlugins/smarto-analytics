<?php
/**
 * Notes added by themselves when the site changes.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Notes;

use WPSmarto\Analytics\Core\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Publishing, plugin and theme changes and updates, and WordPress updates,
 * so a jump or dip in a chart can be read next to what changed that day.
 */
final class Auto_Notes {

	/**
	 * Hooks, when automatic notes are on.
	 */
	public static function init() {
		if ( ! Options::get( 'notes_auto' ) ) {
			return;
		}
		add_action( 'transition_post_status', array( __CLASS__, 'published' ), 10, 3 );
		add_action( 'activated_plugin', array( __CLASS__, 'activated' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'deactivated' ) );
		add_action( 'switch_theme', array( __CLASS__, 'theme' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'updated' ), 10, 2 );
		add_action( '_core_updated_successfully', array( __CLASS__, 'core' ) );
	}

	/**
	 * First publish of a post, page or other public content.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public static function published( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof \WP_Post || wp_is_post_revision( $post ) || ! is_post_type_viewable( $post->post_type ) || 'attachment' === $post->post_type ) {
			return;
		}
		$type = get_post_type_object( $post->post_type );
		Notes::add(
			array(
				'kind' => 'content',
				/* translators: 1: content type such as Post, 2: title. */
				'text' => sprintf( __( '%1$s published: %2$s', 'smarto-analytics' ), $type ? $type->labels->singular_name : $post->post_type, get_the_title( $post ) ),
				'ref'  => 'post:' . $post->ID,
			)
		);
	}

	/**
	 * Name of a plugin from its file.
	 *
	 * @param string $file Plugin file relative to the plugins folder.
	 * @return array{0:string,1:string} Name and version.
	 */
	private static function plugin( $file ) {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$path = WP_PLUGIN_DIR . '/' . $file;
		$data = file_exists( $path ) ? get_plugin_data( $path, false, false ) : array();
		return array( ! empty( $data['Name'] ) ? $data['Name'] : dirname( $file ), (string) ( $data['Version'] ?? '' ) );
	}

	/**
	 * Plugin activated.
	 *
	 * @param string $file Plugin file.
	 */
	public static function activated( $file ) {
		Notes::add(
			array(
				'kind' => 'plugin',
				/* translators: %s: plugin name. */
				'text' => sprintf( __( 'Plugin activated: %s', 'smarto-analytics' ), self::plugin( $file )[0] ),
			)
		);
	}

	/**
	 * Plugin deactivated.
	 *
	 * @param string $file Plugin file.
	 */
	public static function deactivated( $file ) {
		Notes::add(
			array(
				'kind' => 'plugin',
				/* translators: %s: plugin name. */
				'text' => sprintf( __( 'Plugin deactivated: %s', 'smarto-analytics' ), self::plugin( $file )[0] ),
			)
		);
	}

	/**
	 * Theme switched.
	 *
	 * @param string $name New theme name.
	 */
	public static function theme( $name ) {
		Notes::add(
			array(
				'kind' => 'theme',
				/* translators: %s: theme name. */
				'text' => sprintf( __( 'Theme changed to %s', 'smarto-analytics' ), $name ),
			)
		);
	}

	/**
	 * Plugin and theme updates, by hand or automatic.
	 *
	 * @param mixed $upgrader Upgrader.
	 * @param array $extra    Hook extra: type, action, plugins, themes.
	 */
	public static function updated( $upgrader, $extra ) {
		if ( ! is_array( $extra ) || 'update' !== ( $extra['action'] ?? '' ) ) {
			return;
		}
		if ( 'plugin' === ( $extra['type'] ?? '' ) ) {
			$files = ! empty( $extra['plugins'] ) ? (array) $extra['plugins'] : ( ! empty( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
			foreach ( $files as $file ) {
				list( $name, $version ) = self::plugin( (string) $file );
				Notes::add(
					array(
						'kind' => 'plugin',
						/* translators: 1: plugin name, 2: version. */
						'text' => '' !== $version ? sprintf( __( 'Plugin updated: %1$s %2$s', 'smarto-analytics' ), $name, $version ) : sprintf( /* translators: %s: plugin name. */ __( 'Plugin updated: %s', 'smarto-analytics' ), $name ),
						'ref'  => 'update:plugin:' . $file . ':' . $version,
					)
				);
			}
		} elseif ( 'theme' === ( $extra['type'] ?? '' ) ) {
			$slugs = ! empty( $extra['themes'] ) ? (array) $extra['themes'] : ( ! empty( $extra['theme'] ) ? array( $extra['theme'] ) : array() );
			foreach ( $slugs as $slug ) {
				$theme = wp_get_theme( (string) $slug );
				Notes::add(
					array(
						'kind' => 'theme',
						/* translators: 1: theme name, 2: version. */
						'text' => sprintf( __( 'Theme updated: %1$s %2$s', 'smarto-analytics' ), $theme->exists() ? $theme->get( 'Name' ) : $slug, $theme->exists() ? $theme->get( 'Version' ) : '' ),
						'ref'  => 'update:theme:' . $slug . ':' . ( $theme->exists() ? $theme->get( 'Version' ) : '' ),
					)
				);
			}
		}
	}

	/**
	 * WordPress updated.
	 *
	 * @param string $version New version.
	 */
	public static function core( $version ) {
		Notes::add(
			array(
				'kind' => 'core',
				/* translators: %s: WordPress version. */
				'text' => sprintf( __( 'WordPress updated to %s', 'smarto-analytics' ), $version ),
				'ref'  => 'update:core:' . $version,
			)
		);
	}
}
