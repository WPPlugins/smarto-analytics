<?php
/**
 * User agent parser: browser, OS and device type.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads browser, OS and device type from a user agent string with plain
 * string checks, so it stays cheap on every tracked pageview.
 */
final class User_Agent {

	/**
	 * Browsers in match order: label, needles, version tokens.
	 *
	 * In-app browsers and Chromium based browsers come first because their
	 * user agents also carry the Chrome or Safari token.
	 */
	private const BROWSERS = array(
		array( 'Facebook app', array( 'FBAN/', 'FBAV/', 'FB_IAB/', 'FBIOS' ), array( 'FBAV/' ) ),
		array( 'Instagram app', array( 'Instagram ' ), array( 'Instagram ' ) ),
		array( 'TikTok app', array( 'musical_ly', 'BytedanceWebview', 'TikTok ' ), array( 'TikTok ' ) ),
		array( 'LinkedIn app', array( 'LinkedInApp' ), array( 'LinkedInApp/' ) ),
		array( 'Snapchat app', array( 'Snapchat' ), array( 'Snapchat/' ) ),
		array( 'Pinterest app', array( '[Pinterest/', 'Pinterest for ' ), array() ),
		array( 'Line app', array( ' Line/' ), array( ' Line/' ) ),
		array( 'WeChat app', array( 'MicroMessenger/' ), array( 'MicroMessenger/' ) ),
		array( 'Edge', array( 'EdgiOS/', 'EdgA/', 'Edg/', 'Edge/' ), array( 'EdgiOS/', 'EdgA/', 'Edg/', 'Edge/' ) ),
		array( 'Samsung Internet', array( 'SamsungBrowser/' ), array( 'SamsungBrowser/' ) ),
		array( 'Opera', array( 'OPR/', 'OPiOS/', 'OPT/', 'Opera' ), array( 'OPR/', 'OPiOS/', 'OPT/', 'Version/', 'Opera Mini/', 'Opera/' ) ),
		array( 'Vivaldi', array( 'Vivaldi/' ), array( 'Vivaldi/' ) ),
		array( 'Brave', array( 'Brave/', ' Brave ' ), array( 'Brave/', 'Chrome/' ) ),
		array( 'Yandex', array( 'YaBrowser/', 'YaSearchBrowser/' ), array( 'YaBrowser/', 'YaSearchBrowser/' ) ),
		array( 'UC Browser', array( 'UCBrowser/', 'UCWEB', 'UBrowser/' ), array( 'UCBrowser/', 'UBrowser/' ) ),
		array( 'DuckDuckGo', array( 'DuckDuckGo/', ' Ddg/' ), array( 'DuckDuckGo/', ' Ddg/' ) ),
		array( 'Firefox', array( 'FxiOS/', 'Firefox/' ), array( 'FxiOS/', 'Firefox/' ) ),
		array( 'Internet Explorer', array( 'MSIE ', 'Trident/' ), array( 'MSIE ', 'rv:' ) ),
		array( 'Chrome', array( 'CriOS/', 'Chrome/', 'Chromium/' ), array( 'CriOS/', 'Chrome/', 'Chromium/' ) ),
		array( 'Safari', array( 'Safari/' ), array( 'Version/' ) ),
	);

	private const TV_REGEX = '~SmartTV|SMART-TV|Smart-TV|SmartTv|AppleTV|Apple TV|CrKey|BRAVIA|Roku|\bAFT[A-Z]|HbbTV|GoogleTV|Android ?TV|NetCast|Web0S|Opera TV|\bVIDAA\b|PlayStation [345]|Xbox|Tizen[^)]*\bTV\b|\bTV\b[^)]*Tizen|webOS[^)]*\bTV\b|\bTV\b[^)]*webOS~';

	private const WINDOWS_VERSIONS = array(
		'10.0' => '10',
		'6.3'  => '8.1',
		'6.2'  => '8',
		'6.1'  => '7',
		'6.0'  => 'Vista',
		'5.2'  => 'XP',
		'5.1'  => 'XP',
	);

	/**
	 * Recent results, keyed by user agent.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Parses a user agent.
	 *
	 * @param string $ua User agent string.
	 * @return array browser, browser_version (major), os, os_version (major), device (desktop, mobile, tablet or tv).
	 */
	public static function parse( string $ua ): array {
		$ua = trim( $ua );
		if ( isset( self::$cache[ $ua ] ) ) {
			return self::$cache[ $ua ];
		}

		list( $browser, $browser_version ) = self::browser( $ua );
		list( $os, $os_version )           = self::os( $ua );

		$result = array(
			'browser'         => $browser,
			'browser_version' => $browser_version,
			'os'              => $os,
			'os_version'      => $os_version,
			'device'          => self::device( $ua ),
		);

		if ( count( self::$cache ) >= 64 ) {
			self::$cache = array();
		}
		self::$cache[ $ua ] = $result;

		return $result;
	}

	/**
	 * Finds the browser name and major version.
	 *
	 * @param string $ua User agent.
	 * @return array Name and version.
	 */
	private static function browser( string $ua ): array {
		if ( '' === $ua ) {
			return array( 'Other', '' );
		}
		foreach ( self::BROWSERS as $row ) {
			foreach ( $row[1] as $needle ) {
				if ( false === strpos( $ua, $needle ) ) {
					continue;
				}
				// Old Android stock browser carries only the Safari token.
				if ( 'Safari' === $row[0] && false !== strpos( $ua, 'Android' ) ) {
					return array( 'Other', '' );
				}
				return array( $row[0], self::version( $ua, $row[2] ) );
			}
		}
		return array( 'Other', '' );
	}

	/**
	 * Finds the OS name and major version.
	 *
	 * @param string $ua User agent.
	 * @return array Name and version.
	 */
	private static function os( string $ua ): array {
		if ( false !== strpos( $ua, 'HarmonyOS' ) || false !== strpos( $ua, 'OpenHarmony' ) ) {
			return array( 'HarmonyOS', self::match( '~HarmonyOS[ /]?(\d+)~', $ua ) );
		}
		if ( false !== strpos( $ua, 'Windows' ) ) {
			$nt = self::match( '~Windows NT (\d+\.\d+)~', $ua );
			return array( 'Windows', self::WINDOWS_VERSIONS[ $nt ] ?? '' );
		}
		if ( false !== strpos( $ua, 'iPad' ) ) {
			return array( 'iPadOS', self::match( '~ OS (\d+)[_.]~', $ua ) );
		}
		if ( false !== strpos( $ua, 'iPhone' ) || false !== strpos( $ua, 'iPod' ) ) {
			return array( 'iOS', self::match( '~ OS (\d+)[_.]~', $ua ) );
		}
		if ( false !== strpos( $ua, 'CrOS' ) ) {
			return array( 'ChromeOS', '' );
		}
		if ( false !== strpos( $ua, 'Android' ) ) {
			return array( 'Android', self::match( '~Android[ /]?(\d+)~', $ua ) );
		}
		if ( false !== strpos( $ua, 'Macintosh' ) || false !== strpos( $ua, 'Mac OS X' ) ) {
			$version = '';
			if ( preg_match( '~Mac OS X (\d+)[_.](\d+)~', $ua, $m ) ) {
				$version = '10' === $m[1] ? $m[1] . '.' . $m[2] : $m[1];
			}
			return array( 'macOS', $version );
		}
		if ( false !== strpos( $ua, 'Ubuntu' ) ) {
			return array( 'Ubuntu', '' );
		}
		if ( false !== strpos( $ua, 'Linux' ) || false !== strpos( $ua, 'X11' ) ) {
			return array( 'Linux', '' );
		}
		return array( 'Other', '' );
	}

	/**
	 * Finds the device type.
	 *
	 * @param string $ua User agent.
	 * @return string desktop, mobile, tablet or tv.
	 */
	private static function device( string $ua ): string {
		if ( '' === $ua ) {
			return 'desktop';
		}
		if ( preg_match( self::TV_REGEX, $ua ) ) {
			return 'tv';
		}
		if ( false !== strpos( $ua, 'iPad' )
			|| false !== strpos( $ua, 'Kindle' )
			|| false !== strpos( $ua, 'Silk/' )
			|| false !== strpos( $ua, 'PlayBook' )
			|| ( false !== stripos( $ua, 'tablet' ) && false === strpos( $ua, 'Tablet PC' ) )
		) {
			return 'tablet';
		}
		$mobile = false !== strpos( $ua, 'Mobile' );
		if ( ! $mobile && false !== strpos( $ua, 'Android' ) ) {
			return 'tablet';
		}
		if ( $mobile
			|| false !== strpos( $ua, 'iPhone' )
			|| false !== strpos( $ua, 'iPod' )
			|| false !== strpos( $ua, 'Opera Mini' )
			|| false !== strpos( $ua, 'BlackBerry' )
			|| false !== strpos( $ua, 'BB10' )
			|| false !== strpos( $ua, 'Windows Phone' )
		) {
			return 'mobile';
		}
		return 'desktop';
	}

	/**
	 * Reads the major version number that follows the first token found.
	 *
	 * @param string $ua     User agent.
	 * @param array  $tokens Tokens such as "Chrome/".
	 * @return string Major version or empty string.
	 */
	private static function version( string $ua, array $tokens ): string {
		foreach ( $tokens as $token ) {
			$pos = strpos( $ua, $token );
			if ( false === $pos ) {
				continue;
			}
			if ( preg_match( '~^\s?v?(\d+)~', substr( $ua, $pos + strlen( $token ), 12 ), $m ) ) {
				return $m[1];
			}
		}
		return '';
	}

	/**
	 * Returns the first capture of a regex or an empty string.
	 *
	 * @param string $regex Pattern with one group.
	 * @param string $ua    User agent.
	 * @return string
	 */
	private static function match( string $regex, string $ua ): string {
		return preg_match( $regex, $ua, $m ) ? $m[1] : '';
	}
}
