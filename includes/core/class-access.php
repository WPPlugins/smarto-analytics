<?php
/**
 * Who may see which stats.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access per role: all stats, only the stats of the user's own posts, or none.
 * Administrators always see everything and alone may change settings.
 */
final class Access {

	const ALL  = 'all';
	const OWN  = 'own';
	const NONE = 'none';

	/** Report screens shown to people who see only their own posts. */
	const OWN_SCREENS = array( 'overview', 'pages', 'content', 'sources', 'audience', 'engagement' );

	/**
	 * Saved level per role, or the levels the older "who can see stats" choice meant.
	 *
	 * @return array role => level.
	 */
	public static function roles() {
		$saved = Options::get( 'access_roles' );
		if ( is_array( $saved ) ) {
			return $saved;
		}
		$cap = (string) Options::get( 'view_cap', 'manage_options' );
		$out = array();
		foreach ( wp_roles()->roles as $role => $info ) {
			$caps         = isset( $info['capabilities'] ) ? (array) $info['capabilities'] : array();
			$out[ $role ] = 'manage_options' !== $cap && ! empty( $caps[ $cap ] ) ? self::ALL : self::NONE;
		}
		return $out;
	}

	/**
	 * Access level of a user.
	 *
	 * @param \WP_User|null $user User (current user when null).
	 * @return string all, own or none.
	 */
	public static function level( $user = null ) {
		$user = $user ? $user : wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return self::NONE;
		}
		if ( user_can( $user, 'manage_options' ) ) {
			return self::ALL;
		}
		$roles = self::roles();
		$level = self::NONE;
		foreach ( (array) $user->roles as $role ) {
			$value = $roles[ $role ] ?? self::NONE;
			if ( self::ALL === $value ) {
				return self::ALL;
			}
			if ( self::OWN === $value ) {
				$level = self::OWN;
			}
		}
		return $level;
	}

	/**
	 * The user may open the stats.
	 *
	 * @return bool
	 */
	public static function can_view() {
		return self::NONE !== self::level();
	}

	/**
	 * The user sees every stat of the site.
	 *
	 * @return bool
	 */
	public static function sees_all() {
		return self::ALL === self::level();
	}

	/**
	 * The user sees only the stats of posts they wrote.
	 *
	 * @return bool
	 */
	public static function own_only() {
		return self::OWN === self::level();
	}
}
