<?php
/**
 * Bot, crawler and AI agent detection.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sorts non-human user agents into kinds (AI fetchers, AI crawlers, search
 * engines and so on). All signatures are joined into one regex, so a user
 * agent is scanned once.
 */
final class Bot_Detector {

	private const KINDS = array(
		'ai_fetcher' => 'AI assistant visits',
		'ai_crawler' => 'AI crawlers',
		'search'     => 'Search engines',
		'seo'        => 'SEO tools',
		'preview'    => 'Link previews and feeds',
		'monitor'    => 'Monitoring and scanners',
		'library'    => 'Scripts and HTTP libraries',
		'headless'   => 'Headless browsers',
		'other'      => 'Other bots',
	);

	/**
	 * Signatures in priority order: regex fragment (no delimiters, no
	 * capturing groups, matched case-insensitively), kind, label.
	 */
	private const SIGNATURES = array(
		// Fetches made because a person asked an AI assistant.
		array( 'ChatGPT-User', 'ai_fetcher', 'ChatGPT' ),
		array( 'Perplexity-User', 'ai_fetcher', 'Perplexity' ),
		array( 'Claude-User', 'ai_fetcher', 'Claude' ),
		array( 'MistralAI-User', 'ai_fetcher', 'Le Chat' ),
		array( 'DuckAssistBot', 'ai_fetcher', 'DuckAssist' ),
		array( 'Meta-ExternalFetcher', 'ai_fetcher', 'Meta AI' ),
		array( 'Gemini-Deep-Research', 'ai_fetcher', 'Gemini' ),
		array( 'Google-Agent', 'ai_fetcher', 'Google agent' ),
		array( 'Amzn-User', 'ai_fetcher', 'Amazon assistant' ),

		array( 'GPTBot', 'ai_crawler', 'GPTBot' ),
		array( 'OAI-SearchBot', 'ai_crawler', 'OAI-SearchBot' ),
		array( 'Claude-SearchBot', 'ai_crawler', 'Claude-SearchBot' ),
		array( 'ClaudeBot', 'ai_crawler', 'ClaudeBot' ),
		array( 'anthropic-ai', 'ai_crawler', 'Anthropic' ),
		array( 'PerplexityBot', 'ai_crawler', 'PerplexityBot' ),
		array( 'CCBot', 'ai_crawler', 'Common Crawl' ),
		array( 'Google-Extended', 'ai_crawler', 'Google-Extended' ),
		array( 'Google-CloudVertexBot', 'ai_crawler', 'Google Vertex AI' ),
		array( 'GoogleOther', 'ai_crawler', 'GoogleOther' ),
		array( 'Applebot-Extended', 'ai_crawler', 'Applebot-Extended' ),
		array( 'Bytespider', 'ai_crawler', 'Bytespider' ),
		array( 'Amazonbot', 'ai_crawler', 'Amazonbot' ),
		array( 'Amzn-SearchBot', 'ai_crawler', 'Amazon search' ),
		array( 'meta-externalagent', 'ai_crawler', 'Meta-ExternalAgent' ),
		array( 'FacebookBot', 'ai_crawler', 'FacebookBot' ),
		array( 'cohere-ai|cohere-training-data-crawler', 'ai_crawler', 'Cohere' ),
		array( 'Diffbot', 'ai_crawler', 'Diffbot' ),
		array( 'YouBot', 'ai_crawler', 'YouBot' ),
		array( 'DeepSeekBot', 'ai_crawler', 'DeepSeekBot' ),
		array( 'xAI-Bot|GrokBot', 'ai_crawler', 'Grok' ),
		array( 'TikTokSpider', 'ai_crawler', 'TikTokSpider' ),
		array( 'AI2Bot', 'ai_crawler', 'AI2Bot' ),
		array( 'Timpibot', 'ai_crawler', 'Timpi' ),
		array( 'ImagesiftBot', 'ai_crawler', 'ImagesiftBot' ),
		array( 'Kangaroo Bot', 'ai_crawler', 'Kangaroo Bot' ),
		array( 'PanguBot', 'ai_crawler', 'PanguBot' ),
		array( 'webzio', 'ai_crawler', 'Webz.io' ),
		array( 'omgili', 'ai_crawler', 'Omgili' ),
		array( 'img2dataset', 'ai_crawler', 'img2dataset' ),
		array( 'FirecrawlAgent', 'ai_crawler', 'Firecrawl' ),
		array( 'iaskspider', 'ai_crawler', 'iAsk' ),
		array( 'ChatGLM-Spider', 'ai_crawler', 'ChatGLM' ),

		array( 'Googlebot', 'search', 'Googlebot' ),
		array( 'Google-InspectionTool', 'search', 'Google-InspectionTool' ),
		array( 'Storebot-Google', 'search', 'Storebot-Google' ),
		array( 'bingbot|msnbot', 'search', 'Bingbot' ),
		array( 'BingPreview', 'search', 'BingPreview' ),
		array( 'DuckDuckBot|DuckDuckGo-Favicons-Bot', 'search', 'DuckDuckBot' ),
		array( 'Applebot', 'search', 'Applebot' ),
		array( 'Yandex(?:Bot|Images|Mobile|Metrika|Video|Media|News|Favicons|Turbo|Additional|RenderResources|Webmaster|Direct|Accessibility|Blogs|Market|Pagechecker|Screenshot)', 'search', 'YandexBot' ),
		array( 'Baiduspider', 'search', 'Baiduspider' ),
		array( 'Sogou[ \w-]*spider', 'search', 'Sogou' ),
		array( '360Spider|HaosouSpider', 'search', '360Spider' ),
		array( 'SeznamBot', 'search', 'SeznamBot' ),
		array( 'PetalBot', 'search', 'PetalBot' ),
		array( '\bYeti/', 'search', 'Naver Yeti' ),
		array( 'coccocbot', 'search', 'Coc Coc' ),
		array( 'Qwantbot|Qwantify', 'search', 'Qwantbot' ),
		array( 'MojeekBot', 'search', 'MojeekBot' ),
		array( 'ia_archiver|archive\.org_bot', 'search', 'Internet Archive' ),
		array( 'Yahoo! Slurp|\bSlurp\b', 'search', 'Yahoo Slurp' ),
		array( 'Daumoa', 'search', 'Daum' ),
		array( 'YisouSpider', 'search', 'Yisou' ),
		array( 'Linespider', 'search', 'Linespider' ),

		array( 'AhrefsBot|AhrefsSiteAudit', 'seo', 'AhrefsBot' ),
		array( 'SemrushBot|SplitSignalBot', 'seo', 'SemrushBot' ),
		array( 'MJ12bot', 'seo', 'MJ12bot' ),
		array( '\bDotBot', 'seo', 'DotBot' ),
		array( 'rogerbot', 'seo', 'Moz rogerbot' ),
		array( 'BLEXBot', 'seo', 'BLEXBot' ),
		array( 'Screaming Frog', 'seo', 'Screaming Frog' ),
		array( 'SiteAuditBot', 'seo', 'SiteAuditBot' ),
		array( 'serpstatbot', 'seo', 'Serpstat' ),
		array( 'DataForSeoBot', 'seo', 'DataForSeoBot' ),
		array( 'Barkrowler', 'seo', 'Barkrowler' ),
		array( 'SEOkicks', 'seo', 'SEOkicks' ),
		array( 'Sitebulb', 'seo', 'Sitebulb' ),
		array( 'MegaIndex', 'seo', 'MegaIndex' ),
		array( 'Seekport', 'seo', 'Seekport' ),
		array( 'SERankingBacklinksBot', 'seo', 'SE Ranking' ),
		array( 'linkdexbot', 'seo', 'Linkdex' ),

		array( 'facebookexternalhit|Facebot', 'preview', 'Facebook' ),
		array( 'Twitterbot', 'preview', 'Twitterbot' ),
		array( 'LinkedInBot', 'preview', 'LinkedInBot' ),
		array( 'Slackbot|Slack-ImgProxy', 'preview', 'Slack' ),
		array( 'Discordbot', 'preview', 'Discord' ),
		array( 'TelegramBot', 'preview', 'Telegram' ),
		array( 'WhatsApp', 'preview', 'WhatsApp' ),
		array( 'redditbot', 'preview', 'Reddit' ),
		array( 'Pinterestbot|Pinterest/0\.', 'preview', 'Pinterest' ),
		array( 'SkypeUriPreview', 'preview', 'Skype and Teams' ),
		array( 'Embedly', 'preview', 'Embedly' ),
		array( 'Iframely', 'preview', 'Iframely' ),
		array( 'Mastodon/', 'preview', 'Mastodon' ),
		array( 'Cardyb|Bluesky', 'preview', 'Bluesky' ),
		array( 'Snap URL Preview', 'preview', 'Snapchat' ),
		array( 'vkShare', 'preview', 'VK' ),
		array( 'Bitlybot', 'preview', 'Bitly' ),
		array( 'Yahoo Link Preview', 'preview', 'Yahoo' ),
		array( 'Mattermost', 'preview', 'Mattermost' ),
		array( 'Feedly', 'preview', 'Feedly' ),
		array( 'Inoreader', 'preview', 'Inoreader' ),
		array( 'NewsBlur', 'preview', 'NewsBlur' ),
		array( 'Feedbin', 'preview', 'Feedbin' ),
		array( 'FreshRSS', 'preview', 'FreshRSS' ),
		array( 'Tiny Tiny RSS', 'preview', 'Tiny Tiny RSS' ),
		array( 'Feedspot', 'preview', 'Feedspot' ),
		array( 'Superfeedr', 'preview', 'Superfeedr' ),
		array( 'FeedFetcher-Google', 'preview', 'Google feeds' ),
		array( 'Google-Read-Aloud', 'preview', 'Google Read Aloud' ),

		array( 'AdsBot-Google', 'monitor', 'AdsBot-Google' ),
		array( 'Mediapartners-Google', 'monitor', 'Google AdSense' ),
		array( 'APIs-Google', 'monitor', 'APIs-Google' ),
		array( 'Google-Site-Verification', 'monitor', 'Google Site Verification' ),
		array( 'Google Favicon', 'monitor', 'Google Favicon' ),
		array( 'adidxbot', 'monitor', 'Bing Ads' ),
		array( 'Lighthouse', 'monitor', 'Lighthouse' ),
		array( 'Page ?Speed', 'monitor', 'PageSpeed Insights' ),
		array( 'GTmetrix', 'monitor', 'GTmetrix' ),
		array( 'Pingdom', 'monitor', 'Pingdom' ),
		array( 'UptimeRobot', 'monitor', 'UptimeRobot' ),
		array( 'StatusCake', 'monitor', 'StatusCake' ),
		array( 'Site24x7', 'monitor', 'Site24x7' ),
		array( 'Better ?Uptime', 'monitor', 'Better Uptime' ),
		array( 'Uptime-Kuma', 'monitor', 'Uptime Kuma' ),
		array( 'Uptime\.com|Uptimebot', 'monitor', 'Uptime.com' ),
		array( 'Freshping', 'monitor', 'Freshping' ),
		array( 'Checkly', 'monitor', 'Checkly' ),
		array( 'OhDear', 'monitor', 'Oh Dear' ),
		array( 'Jetpack', 'monitor', 'Jetpack' ),
		array( 'WP Rocket', 'monitor', 'WP Rocket preload' ),
		array( 'lscache_runner|LiteSpeed', 'monitor', 'LiteSpeed Cache crawler' ),
		array( 'ManageWP', 'monitor', 'ManageWP' ),
		array( 'MainWP', 'monitor', 'MainWP' ),
		array( 'WP-?Umbrella', 'monitor', 'WP Umbrella' ),
		array( 'Cloudflare|(?-i:\bCF-[A-Z][A-Za-z]+)', 'monitor', 'Cloudflare' ),
		array( 'Datadog', 'monitor', 'Datadog' ),
		array( 'New ?Relic', 'monitor', 'New Relic' ),
		array( 'WPScan', 'monitor', 'WPScan' ),
		array( 'Nuclei', 'monitor', 'Nuclei' ),
		array( 'sqlmap', 'monitor', 'sqlmap' ),
		array( 'Nikto', 'monitor', 'Nikto' ),
		array( 'zgrab', 'monitor', 'ZGrab' ),
		array( 'Censys', 'monitor', 'Censys' ),
		array( 'Shodan', 'monitor', 'Shodan' ),
		array( 'Expanse', 'monitor', 'Expanse' ),
		array( 'masscan', 'monitor', 'masscan' ),
		array( '\bNmap\b', 'monitor', 'Nmap' ),
		array( 'InternetMeasurement', 'monitor', 'InternetMeasurement' ),
		array( 'l9explore|l9tcpid|LeakIX', 'monitor', 'LeakIX' ),
		array( 'ModatScanner', 'monitor', 'Modat' ),
		array( 'Wappalyzer', 'monitor', 'Wappalyzer' ),
		array( 'BuiltWith', 'monitor', 'BuiltWith' ),
		array( 'Detectify', 'monitor', 'Detectify' ),
		array( 'Qualys', 'monitor', 'Qualys' ),
		array( 'Acunetix', 'monitor', 'Acunetix' ),
		array( 'Netsparker|Invicti', 'monitor', 'Invicti' ),
		array( 'WhatWeb', 'monitor', 'WhatWeb' ),

		array( '\bcurl/', 'library', 'curl' ),
		array( '\bWget', 'library', 'Wget' ),
		array( 'python-requests', 'library', 'Python Requests' ),
		array( 'Python-urllib', 'library', 'Python urllib' ),
		array( 'aiohttp', 'library', 'aiohttp' ),
		array( 'python-httpx|\bhttpx\b', 'library', 'HTTPX' ),
		array( 'Go-http-client', 'library', 'Go HTTP client' ),
		array( 'node-fetch', 'library', 'node-fetch' ),
		array( '\baxios/', 'library', 'Axios' ),
		array( '\bundici\b', 'library', 'Undici' ),
		array( 'okhttp', 'library', 'OkHttp' ),
		array( '\bJava/', 'library', 'Java' ),
		array( 'Apache-HttpClient', 'library', 'Apache HttpClient' ),
		array( 'GuzzleHttp', 'library', 'Guzzle' ),
		array( '\bPHP/\d', 'library', 'PHP' ),
		array( '\bWordPress/\d', 'library', 'WordPress' ),
		array( 'libwww-perl|lwp-trivial', 'library', 'Perl LWP' ),
		array( '\bRuby\b', 'library', 'Ruby' ),
		array( 'Scrapy', 'library', 'Scrapy' ),
		array( 'PostmanRuntime', 'library', 'Postman' ),
		array( 'insomnia', 'library', 'Insomnia' ),
		array( 'HTTPie', 'library', 'HTTPie' ),
		array( '\bDeno/', 'library', 'Deno' ),
		array( '\bBun/', 'library', 'Bun' ),
		array( '\bDart/', 'library', 'Dart' ),
		array( '\breqwest\b', 'library', 'reqwest' ),
		array( '\bcolly\b', 'library', 'Colly' ),
		array( 'http\.rb', 'library', 'http.rb' ),
		array( 'Faraday', 'library', 'Faraday' ),
		array( 'WinHttp', 'library', 'WinHTTP' ),

		array( 'HeadlessChrome', 'headless', 'Headless Chrome' ),
		array( 'PhantomJS', 'headless', 'PhantomJS' ),
		array( 'Puppeteer', 'headless', 'Puppeteer' ),
		array( 'Playwright', 'headless', 'Playwright' ),
		array( 'Selenium', 'headless', 'Selenium' ),
		array( 'SlimerJS', 'headless', 'SlimerJS' ),
		array( '\bCypress/', 'headless', 'Cypress' ),
	);

	/**
	 * Device brands whose names end in a bot-like word.
	 */
	private const SAFE_BRANDS = array( 'CUBOT' );

	private const GENERIC_WORDS = 'bot|crawler|spider|scraper|slurp|fetcher|indexer|archiver';

	/**
	 * Compiled signatures: regex and row data. Null until first use.
	 *
	 * @var array|null
	 */
	private static $compiled = null;

	/**
	 * Recent results, keyed by user agent.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Classifies a user agent.
	 *
	 * @param string $ua User agent string.
	 * @return array|null Null for a normal browser, else kind and label.
	 */
	public static function classify( string $ua ): ?array {
		$ua = trim( $ua );
		if ( strlen( $ua ) < 10 ) {
			return array(
				'kind'  => 'other',
				'label' => 'Empty user agent',
			);
		}
		if ( array_key_exists( $ua, self::$cache ) ) {
			return self::$cache[ $ua ];
		}

		$result = self::match_signature( $ua );
		if ( null === $result ) {
			$result = self::match_generic( $ua );
		}

		if ( count( self::$cache ) >= 64 ) {
			self::$cache = array();
		}
		self::$cache[ $ua ] = $result;

		return $result;
	}

	/**
	 * Bot kinds with plain English labels. The caller translates them.
	 *
	 * @return array Kind key => label.
	 */
	public static function kinds(): array {
		return self::KINDS;
	}

	/**
	 * Checks request headers for signs of a non-human or non-visible load.
	 *
	 * @param array $server A $_SERVER-like array.
	 * @return string|null prefetch, headless, no_headers or null.
	 */
	public static function header_reason( array $server ): ?string {
		foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_MOZ' ) as $key ) {
			if ( empty( $server[ $key ] ) || ! is_string( $server[ $key ] ) ) {
				continue;
			}
			$value = strtolower( $server[ $key ] );
			if ( false !== strpos( $value, 'prefetch' ) || false !== strpos( $value, 'prerender' ) ) {
				return 'prefetch';
			}
		}
		if ( ! empty( $server['HTTP_SEC_CH_UA'] ) && is_string( $server['HTTP_SEC_CH_UA'] ) && false !== stripos( $server['HTTP_SEC_CH_UA'], 'HeadlessChrome' ) ) {
			return 'headless';
		}
		if ( empty( $server['HTTP_ACCEPT_LANGUAGE'] ) && empty( $server['HTTP_ACCEPT_ENCODING'] ) ) {
			return 'no_headers';
		}
		return null;
	}

	/**
	 * Runs the combined signature regex and keeps the highest priority hit.
	 *
	 * @param string $ua User agent.
	 * @return array|null
	 */
	private static function match_signature( string $ua ): ?array {
		$compiled = self::compiled();
		if ( null === $compiled || ! preg_match_all( $compiled['regex'], $ua, $matches, PREG_SET_ORDER ) ) {
			return null;
		}
		$best = PHP_INT_MAX;
		foreach ( $matches as $set ) {
			// The last filled group is the alternative that matched; group 1 is row 0.
			$best = min( $best, count( $set ) - 2 );
		}
		return $compiled['rows'][ $best ] ?? null;
	}

	/**
	 * Catches bots that are not in the signature list.
	 *
	 * @param string $ua User agent.
	 * @return array|null
	 */
	private static function match_generic( string $ua ): ?array {
		$clean = str_ireplace( self::SAFE_BRANDS, '', $ua );
		// The first parenthesis of an Android user agent holds the device model, where brand names live.
		$clean = (string) preg_replace( '~^([^(]*)\((?=[^)]*Android)[^)]*\)~', '$1()', $clean );

		$hit = preg_match( '~(?:' . self::GENERIC_WORDS . ')(?![a-z])~i', $clean )
			|| preg_match( '~\+https?://|\([^)]*https?://|\([^)]*[\w.+-]+@[\w-]+\.[a-z]~i', $clean )
			|| ( false !== stripos( $clean, 'compatible;' ) && ! preg_match( '~MSIE|Trident|Konqueror|Windows|Macintosh|X11|Linux|Android|iPhone|iPad|CrOS~', $clean ) );

		if ( ! $hit ) {
			return null;
		}
		return array(
			'kind'  => 'other',
			'label' => self::generic_label( $clean ),
		);
	}

	/**
	 * Pulls the bot's own product name out of a user agent.
	 *
	 * @param string $ua User agent with device models removed.
	 * @return string
	 */
	private static function generic_label( string $ua ): string {
		$label = '';
		if ( preg_match( '~([A-Za-z][\w.-]*?(?:' . self::GENERIC_WORDS . '))(?![a-z])~i', $ua, $m ) ) {
			$label = $m[1];
		} elseif ( preg_match( '~compatible;\s*([A-Za-z][\w .-]{1,40}?)\s*(?:/|;|\))~', $ua, $m ) ) {
			$label = $m[1];
		} elseif ( preg_match_all( '~(?:^|[\s(;])([A-Za-z][\w.-]{1,40})/\d~', $ua, $all ) ) {
			foreach ( $all[1] as $name ) {
				if ( ! in_array( $name, array( 'Mozilla', 'AppleWebKit', 'Chrome', 'Safari', 'Gecko', 'Version', 'Mobile', 'KHTML' ), true ) ) {
					$label = $name;
					break;
				}
			}
		}
		$label = trim( (string) preg_replace( '~[^\w .-]~', '', $label ) );
		return '' === $label ? 'Unnamed bot' : substr( $label, 0, 60 );
	}

	/**
	 * Builds the combined regex once per request, from the filtered list.
	 *
	 * @return array|null
	 */
	private static function compiled(): ?array {
		if ( null !== self::$compiled ) {
			return self::$compiled ? self::$compiled : null;
		}
		$list = self::SIGNATURES;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'smarto_analytics_bot_signatures', $list );
			if ( is_array( $filtered ) ) {
				$list = $filtered;
			}
		}
		$compiled = self::compile( $list );
		if ( null === $compiled && self::SIGNATURES !== $list ) {
			$compiled = self::compile( self::SIGNATURES );
		}
		// False marks "already tried" so a broken list is not rebuilt on every call.
		self::$compiled = null === $compiled ? false : $compiled;
		return $compiled;
	}

	/**
	 * Joins signature rows into one regex with one capturing group per row.
	 *
	 * @param array $signatures Rows of array( pattern, kind, label ) or with those keys.
	 * @return array|null
	 */
	private static function compile( array $signatures ): ?array {
		$parts = array();
		$rows  = array();
		foreach ( $signatures as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$pattern = (string) ( $row['pattern'] ?? $row[0] ?? '' );
			$kind    = (string) ( $row['kind'] ?? $row[1] ?? 'other' );
			$label   = (string) ( $row['label'] ?? $row[2] ?? '' );
			if ( '' === $pattern ) {
				continue;
			}
			// Extra capturing groups would shift the group numbers used to find the row.
			$pattern = (string) preg_replace( '/(?<!\\\\)\((?![?*])/', '(?:', $pattern );
			$pattern = (string) preg_replace( '/(?<!\\\\)~/', '\\~', $pattern );

			$parts[] = $pattern;
			$rows[]  = array(
				'kind'  => isset( self::KINDS[ $kind ] ) ? $kind : 'other',
				'label' => '' === $label ? 'Unnamed bot' : $label,
			);
		}
		if ( empty( $parts ) ) {
			return null;
		}
		$regex = '~(' . implode( ')|(', $parts ) . ')~i';
		if ( false === preg_match( $regex, '' ) ) {
			return null;
		}
		return array(
			'regex' => $regex,
			'rows'  => $rows,
		);
	}
}
