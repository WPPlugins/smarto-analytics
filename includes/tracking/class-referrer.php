<?php
/**
 * Referrer and campaign analysis: source host, channel and AI assistant.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a referrer, UTM tags and click ids into a clean source host, a
 * channel and, for AI assistant traffic, the assistant's name.
 */
final class Referrer {

	private const CHANNELS = array(
		'direct'         => 'Direct',
		'organic_search' => 'Organic search',
		'paid_search'    => 'Paid search',
		'social'         => 'Social',
		'paid_social'    => 'Paid social',
		'ai'             => 'AI assistants',
		'email'          => 'Email',
		'referral'       => 'Referral',
		'display'        => 'Display',
		'video'          => 'Video',
		'affiliate'      => 'Affiliate',
		'sms'            => 'SMS',
		'push'           => 'Push',
		'campaign'       => 'Other campaigns',
	);

	private const UTM_KEYS = array( 'source', 'medium', 'campaign', 'term', 'content' );

	private const ALIASES = array(
		't.co'                  => 'x.com',
		'twitter.com'           => 'x.com',
		'fb.me'                 => 'facebook.com',
		'fb.com'                => 'facebook.com',
		'youtu.be'              => 'youtube.com',
		'lnkd.in'               => 'linkedin.com',
		'out.reddit.com'        => 'reddit.com',
		'old.reddit.com'        => 'reddit.com',
		'new.reddit.com'        => 'reddit.com',
		'redd.it'               => 'reddit.com',
		'pin.it'                => 'pinterest.com',
		'vm.tiktok.com'         => 'tiktok.com',
		'away.vk.com'           => 'vk.com',
		'chat.openai.com'       => 'chatgpt.com',
		'chat.deepseek.com'     => 'deepseek.com',
		'bard.google.com'       => 'gemini.google.com',
		'images.google.com'     => 'google.com',
		'search.yahoo.co.jp'    => 'yahoo.co.jp',
		'search.naver.com'      => 'naver.com',
		'm.search.naver.com'    => 'naver.com',
		'search.daum.net'       => 'daum.net',
		'search.seznam.cz'      => 'seznam.cz',
		'search.aol.com'        => 'aol.com',
		'wap.sogou.com'         => 'sogou.com',
		'ya.ru'                 => 'yandex.com',
		'lite.qwant.com'        => 'qwant.com',
		'eu.startpage.com'      => 'startpage.com',
		'us.startpage.com'      => 'startpage.com',
		'outlook.office365.com' => 'outlook.office.com',
	);

	private const ANDROID_APPS = array(
		'com.google.android.gm'                   => 'mail.google.com',
		'com.google.android.googlequicksearchbox' => 'google.com',
		'com.google.android.youtube'              => 'youtube.com',
		'com.openai.chatgpt'                      => 'chatgpt.com',
		'ai.perplexity.app.android'               => 'perplexity.ai',
		'com.anthropic.claude'                    => 'claude.ai',
		'com.google.android.apps.bard'            => 'gemini.google.com',
		'com.microsoft.copilot'                   => 'copilot.microsoft.com',
		'com.deepseek.chat'                       => 'deepseek.com',
		'ai.x.grok'                               => 'grok.com',
		'com.facebook.katana'                     => 'facebook.com',
		'com.facebook.lite'                       => 'facebook.com',
		'com.facebook.orca'                       => 'messenger.com',
		'com.instagram.android'                   => 'instagram.com',
		'com.instagram.barcelona'                 => 'threads.net',
		'com.twitter.android'                     => 'x.com',
		'com.linkedin.android'                    => 'linkedin.com',
		'com.reddit.frontpage'                    => 'reddit.com',
		'com.pinterest'                           => 'pinterest.com',
		'com.slack'                               => 'slack.com',
		'com.zhiliaoapp.musically'                => 'tiktok.com',
		'com.snapchat.android'                    => 'snapchat.com',
		'org.telegram.messenger'                  => 't.me',
		'com.whatsapp'                            => 'whatsapp.com',
		'com.discord'                             => 'discord.com',
		'com.microsoft.bing'                      => 'bing.com',
		'com.duckduckgo.mobile.android'           => 'duckduckgo.com',
		'com.microsoft.office.outlook'            => 'outlook.live.com',
		'com.yahoo.mobile.client.android.mail'    => 'mail.yahoo.com',
	);

	/**
	 * Subdomain prefixes removed when what is left is a known network.
	 */
	private const PREFIXES = array( 'm.', 'l.', 'lm.', 'mobile.', 'search.' );

	private const AI_HOSTS = array(
		'ChatGPT'         => array( 'chatgpt.com', 'openai.com' ),
		'Perplexity'      => array( 'perplexity.ai', 'perplexity.com' ),
		'Claude'          => array( 'claude.ai', 'claude.com' ),
		'Gemini'          => array( 'gemini.google.com', 'aistudio.google.com', 'notebooklm.google.com', 'bard.google.com' ),
		'Copilot'         => array( 'copilot.microsoft.com', 'copilot.com', 'copilot.cloud.microsoft', 'm365.cloud.microsoft', 'edgeservices.bing.com' ),
		'Grok'            => array( 'grok.com', 'x.ai' ),
		'DeepSeek'        => array( 'deepseek.com' ),
		'Meta AI'         => array( 'meta.ai' ),
		'Le Chat'         => array( 'chat.mistral.ai', 'mistral.ai' ),
		'Qwen'            => array( 'qwen.ai', 'chat.qwen.ai', 'tongyi.aliyun.com' ),
		'Kimi'            => array( 'kimi.com', 'kimi.ai', 'moonshot.cn' ),
		'Doubao'          => array( 'doubao.com' ),
		'ERNIE'           => array( 'yiyan.baidu.com' ),
		'Other assistant' => array( 'poe.com', 'you.com', 'phind.com', 'duck.ai', 'genspark.ai', 'felo.ai', 'iask.ai', 'andisearch.com', 'consensus.app', 'elicit.com', 'scite.ai', 'liner.com', 'monica.im', 'manus.im', 'devv.ai', 'chat.z.ai', 'chatglm.cn', 'pi.ai', 'character.ai' ),
	);

	private const AI_SOURCES = array(
		'chatgpt'    => 'ChatGPT',
		'openai'     => 'ChatGPT',
		'perplexity' => 'Perplexity',
		'claude'     => 'Claude',
		'gemini'     => 'Gemini',
		'bard'       => 'Gemini',
		'copilot'    => 'Copilot',
		'grok'       => 'Grok',
		'deepseek'   => 'DeepSeek',
		'kimi'       => 'Kimi',
		'qwen'       => 'Qwen',
		'mistral'    => 'Le Chat',
		'lechat'     => 'Le Chat',
		'le_chat'    => 'Le Chat',
		'metaai'     => 'Meta AI',
		'meta_ai'    => 'Meta AI',
	);

	private const SEARCH_HOSTS = array( 'google.com', 'bing.com', 'duckduckgo.com', 'yahoo.com', 'ecosia.org', 'search.brave.com', 'kagi.com', 'baidu.com', 'yandex.com', 'startpage.com', 'qwant.com', 'naver.com', 'seznam.cz', 'sogou.com', 'so.com', 'daum.net', 'mojeek.com', 'aol.com', 'yahoo.co.jp', 'ask.com', 'presearch.com', 'swisscows.com', 'metager.org', 'coccoc.com', 'petalsearch.com' );

	private const SOCIAL_HOSTS = array( 'facebook.com', 'instagram.com', 'x.com', 'linkedin.com', 'reddit.com', 'pinterest.com', 'tiktok.com', 'threads.net', 'threads.com', 'mastodon.social', 'bsky.app', 'tumblr.com', 'quora.com', 'vk.com', 'weibo.com', 'snapchat.com', 'messenger.com', 't.me', 'telegram.org', 'whatsapp.com', 'discord.com', 'news.ycombinator.com', 'slack.com' );

	private const VIDEO_HOSTS = array( 'youtube.com', 'vimeo.com', 'twitch.tv', 'dailymotion.com' );

	private const EMAIL_HOSTS = array( 'mail.google.com', 'outlook.live.com', 'outlook.office.com', 'mail.yahoo.com', 'substack.com', 'beehiiv.com', 'mailchi.mp', 'mailchimp.com', 'list-manage.com', 'kit.com', 'ck.page', 'convertkit.com', 'sendinblue.com', 'brevo.com' );

	private const EMAIL_REGEX = '~^(?:web)?mail\.|^email\.|(?:^|\.)(?:convertkit|sendinblue|brevo|mailerlite|klaviyo)[a-z0-9-]*\.~';

	private const DISPLAY_HOSTS = array( 'doubleclick.net', 'googlesyndication.com', 'googleadservices.com', 'taboola.com', 'outbrain.com', 'criteo.com', 'adnxs.com', 'adsrvr.org', 'amazon-adsystem.com' );

	/**
	 * Payment gateways. Entries with a dot match that domain and its
	 * subdomains; entries without one match a host label that starts with it.
	 */
	private const IGNORED = array( 'paypal.com', 'paypal.me', 'stripe.com', 'link.com', 'klarna.com', 'razorpay.com', 'mollie.com', 'squareup.com', 'square.link', 'adyen.com', 'braintreegateway.com', 'payu', 'paytm', '2checkout', 'sagepay', 'opayo', 'authorize.net', 'worldpay', 'afterpay', 'clearpay', 'affirm.com', 'sezzle.com', 'paddle.com', 'lemonsqueezy.com', 'polar.sh', 'mercadopago', 'yoco', 'paystack', 'flutterwave', 'ccavenue', 'sslcommerz', 'bkash', 'checkout.com', 'payfast', 'skrill', 'zip.co', 'pay.google.com', 'pay.amazon.com' );

	private const MEDIUMS = array(
		'cpc'            => 'paid',
		'ppc'            => 'paid',
		'paid'           => 'paid',
		'paidsearch'     => 'paid',
		'paid_search'    => 'paid',
		'sem'            => 'paid',
		'paid_social'    => 'paid_social',
		'paidsocial'     => 'paid_social',
		'social_paid'    => 'paid_social',
		'display'        => 'display',
		'banner'         => 'display',
		'cpm'            => 'display',
		'programmatic'   => 'display',
		'retargeting'    => 'display',
		'remarketing'    => 'display',
		'email'          => 'email',
		'e_mail'         => 'email',
		'newsletter'     => 'email',
		'mail'           => 'email',
		'social'         => 'social',
		'social_network' => 'social',
		'social_media'   => 'social',
		'sm'             => 'social',
		'organic'        => 'organic_search',
		'affiliate'      => 'affiliate',
		'affiliates'     => 'affiliate',
		'partner'        => 'affiliate',
		'partners'       => 'affiliate',
		'video'          => 'video',
		'sms'            => 'sms',
		'text'           => 'sms',
		'push'           => 'push',
		'web_push'       => 'push',
		'notification'   => 'push',
		'notifications'  => 'push',
		'referral'       => 'referral',
		'link'           => 'referral',
		'ai'             => 'ai',
		'llm'            => 'ai',
		'chatbot'        => 'ai',
		'assistant'      => 'ai',
	);

	private const SEARCH_SOURCE_REGEX = '~^(?:googleads|google|adwords|gads|bing|msn|microsoft|yahoo|duckduckgo|ddg|baidu|yandex|ecosia|brave|kagi|naver|seznam|sogou|startpage|qwant|aol|daum|mojeek)(?![a-z])~';

	private const SOCIAL_SOURCE_REGEX = '~^(?:facebook|fb|instagram|ig|meta|linkedin|lnkd|twitter|tiktok|reddit|pinterest|snapchat|snap|threads|quora|vk|telegram|whatsapp|discord|tumblr|bluesky|bsky|mastodon|weibo|wechat|line|messenger|x)(?![a-z])~';

	private const VIDEO_SOURCE_REGEX = '~^(?:youtube|yt|vimeo|twitch|dailymotion)(?![a-z])~';

	private const EMAIL_SOURCE_REGEX = '~^(?:newsletter|email|e-mail|mailchimp|klaviyo|brevo|sendinblue|convertkit|beehiiv|substack|mailerlite)(?![a-z])~';

	private const PAID_SEARCH_IDS = array( 'gclid', 'gbraid', 'wbraid', 'dclid', 'msclkid' );

	private const PAID_SOCIAL_IDS = array( 'ttclid', 'twclid', 'li_fat_id' );

	/**
	 * Lookup maps built once per request.
	 *
	 * @var array|null
	 */
	private static $maps = null;

	/**
	 * Analyzes where a visit came from.
	 *
	 * @param string $referrer  Full referrer URL or android-app:// referrer.
	 * @param array  $utm       source, medium, campaign, term, content.
	 * @param string $site_host This site's host.
	 * @param array  $click_ids Click id parameter names present in the landing URL.
	 * @return array host, path, channel, ai, utm.
	 */
	public static function analyze( string $referrer, array $utm, string $site_host, array $click_ids = array() ): array {
		$utm  = self::clean_utm( $utm );
		$host = '';
		$path = '';

		$referrer = trim( $referrer );
		if ( '' !== $referrer ) {
			list( $raw, $host, $path ) = self::parse_referrer( $referrer );
			if ( '' !== $host && ( self::is_internal( $raw, $site_host ) || self::is_ignored( $raw ) || self::is_ignored( $host ) ) ) {
				$host = '';
				$path = '';
			}
		}

		$ids = array();
		foreach ( $click_ids as $key => $value ) {
			$ids[] = strtolower( is_string( $key ) ? $key : (string) $value );
		}

		$ai      = '' !== $host ? self::ai_for_host( $host ) : self::ai_for_source( $utm['source'] );
		$channel = '';

		if ( '' !== $utm['medium'] ) {
			$channel = self::channel_from_medium( $utm['medium'], $utm['source'], $ai );
		} elseif ( array_intersect( self::PAID_SEARCH_IDS, $ids ) ) {
			$channel = 'paid_search';
		} elseif ( array_intersect( self::PAID_SOCIAL_IDS, $ids ) ) {
			$channel = 'paid_social';
		} elseif ( '' === $host && ( in_array( 'fbclid', $ids, true ) || in_array( 'igshid', $ids, true ) ) ) {
			$host    = in_array( 'igshid', $ids, true ) ? 'instagram.com' : 'facebook.com';
			$channel = 'social';
		} elseif ( '' === $host ) {
			$channel = self::channel_from_source( $utm['source'], $ai );
		} else {
			$channel = self::channel_from_host( $host, $ai );
		}

		return array(
			'host'    => $host,
			'path'    => $path,
			'channel' => $channel,
			'ai'      => $ai,
			'utm'     => $utm,
		);
	}

	/**
	 * Channel keys with plain English labels. The caller translates them.
	 *
	 * @return array Channel key => label.
	 */
	public static function channels(): array {
		return self::CHANNELS;
	}

	/**
	 * Whether a host is a web search engine.
	 *
	 * @param string $host Host name.
	 * @return bool
	 */
	public static function is_search_host( string $host ): bool {
		return isset( self::maps()['search'][ self::normalize_host( $host ) ] );
	}

	/**
	 * Whether a host is a social network or messenger.
	 *
	 * @param string $host Host name.
	 * @return bool
	 */
	public static function is_social_host( string $host ): bool {
		return null !== self::suffix_match( self::normalize_host( $host ), self::maps()['social'] );
	}

	/**
	 * Lowercases a host and folds known network variants to one name.
	 *
	 * @param string $host Host name.
	 * @return string
	 */
	public static function normalize_host( string $host ): string {
		$host = rtrim( strtolower( trim( $host ) ), '.' );
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		foreach ( self::PREFIXES as $prefix ) {
			if ( 0 === strpos( $host, $prefix ) ) {
				$rest = substr( $host, strlen( $prefix ) );
				if ( self::is_known( $rest ) ) {
					$host = $rest;
				}
				break;
			}
		}
		return self::fold( $host );
	}

	/**
	 * Splits a referrer into raw host, normalized host and path.
	 *
	 * @param string $referrer Referrer.
	 * @return array
	 */
	private static function parse_referrer( string $referrer ): array {
		if ( 0 === stripos( $referrer, 'android-app://' ) ) {
			$package = strtolower( (string) strtok( substr( $referrer, 14 ), '/?#' ) );
			if ( ! preg_match( '~^[a-z0-9_.]+$~', $package ) ) {
				return array( '', '', '' );
			}
			return array( $package, self::ANDROID_APPS[ $package ] ?? substr( $package, 0, 190 ), '' );
		}

		if ( false === strpos( $referrer, '://' ) ) {
			$referrer = 'https://' . ltrim( $referrer, '/' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- kept free of WordPress calls so it runs and tests without WordPress.
		$parts  = parse_url( $referrer );
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		$raw    = isset( $parts['host'] ) ? rtrim( strtolower( $parts['host'] ), '.' ) : '';
		if ( ( 'http' !== $scheme && 'https' !== $scheme ) || ! preg_match( '~^[a-z0-9][a-z0-9.-]*$~', $raw ) ) {
			return array( '', '', '' );
		}
		$path = isset( $parts['path'] ) ? self::truncate( $parts['path'], 190 ) : '';

		return array( $raw, substr( self::normalize_host( $raw ), 0, 190 ), $path );
	}

	/**
	 * Whether a host is this site.
	 *
	 * @param string $host      Raw referrer host.
	 * @param string $site_host Site host.
	 * @return bool
	 */
	private static function is_internal( string $host, string $site_host ): bool {
		$site_host = strtolower( trim( $site_host ) );
		$site_host = (string) preg_replace( '~:\d+$~', '', $site_host );
		if ( '' === $site_host ) {
			return false;
		}
		if ( 0 === strpos( $site_host, 'www.' ) ) {
			$site_host = substr( $site_host, 4 );
		}
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		return $host === $site_host;
	}

	/**
	 * Whether a host is a payment gateway that should not count as a source.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function is_ignored( string $host ): bool {
		$maps = self::maps();
		if ( null !== self::suffix_match( $host, $maps['ignored'] ) ) {
			return true;
		}
		return '' !== $maps['ignored_regex'] && (bool) preg_match( $maps['ignored_regex'], $host );
	}

	/**
	 * Picks the channel when utm_medium is set.
	 *
	 * @param string $medium Medium, lowercased.
	 * @param string $source Source, lowercased.
	 * @param string $ai     Assistant label or empty.
	 * @return string
	 */
	private static function channel_from_medium( string $medium, string $source, string $ai ): string {
		$rule = self::MEDIUMS[ str_replace( array( '-', ' ' ), '_', $medium ) ] ?? '';
		if ( 'paid' === $rule ) {
			$kind = self::source_kind( $source );
			if ( 'social' === $kind ) {
				return 'paid_social';
			}
			return 'video' === $kind ? 'video' : 'paid_search';
		}
		if ( '' !== $rule ) {
			return $rule;
		}
		return ( '' !== $ai || 'ai' === self::source_kind( $source ) ) ? 'ai' : 'campaign';
	}

	/**
	 * Picks the channel from utm_source alone, when there is no referrer.
	 *
	 * @param string $source Source, lowercased.
	 * @param string $ai     Assistant label or empty.
	 * @return string
	 */
	private static function channel_from_source( string $source, string $ai ): string {
		if ( '' !== $ai ) {
			return 'ai';
		}
		if ( '' === $source ) {
			return 'direct';
		}
		$map = array(
			'search' => 'organic_search',
			'social' => 'social',
			'video'  => 'video',
			'email'  => 'email',
		);
		return $map[ self::source_kind( $source ) ] ?? 'campaign';
	}

	/**
	 * Picks the channel from the referrer host.
	 *
	 * @param string $host Normalized host.
	 * @param string $ai   Assistant label or empty.
	 * @return string
	 */
	private static function channel_from_host( string $host, string $ai ): string {
		if ( '' !== $ai ) {
			return 'ai';
		}
		$maps = self::maps();
		if ( null !== self::suffix_match( $host, $maps['email'] ) || preg_match( self::EMAIL_REGEX, $host ) ) {
			return 'email';
		}
		if ( null !== self::suffix_match( $host, $maps['display'] ) ) {
			return 'display';
		}
		if ( isset( $maps['search'][ $host ] ) ) {
			return 'organic_search';
		}
		if ( null !== self::suffix_match( $host, $maps['video'] ) ) {
			return 'video';
		}
		if ( null !== self::suffix_match( $host, $maps['social'] ) ) {
			return 'social';
		}
		return 'referral';
	}

	/**
	 * Sorts a utm_source value into ai, search, social, video, email or ''.
	 *
	 * @param string $source Source, lowercased.
	 * @return string
	 */
	private static function source_kind( string $source ): string {
		if ( '' === $source ) {
			return '';
		}
		if ( '' !== self::ai_for_source( $source ) ) {
			return 'ai';
		}
		if ( false !== strpos( $source, '.' ) ) {
			$host = self::normalize_host( $source );
			$maps = self::maps();
			if ( isset( $maps['search'][ $host ] ) ) {
				return 'search';
			}
			if ( null !== self::suffix_match( $host, $maps['social'] ) ) {
				return 'social';
			}
			if ( null !== self::suffix_match( $host, $maps['video'] ) ) {
				return 'video';
			}
			if ( null !== self::suffix_match( $host, $maps['email'] ) ) {
				return 'email';
			}
			return '';
		}
		if ( preg_match( self::SEARCH_SOURCE_REGEX, $source ) ) {
			return 'search';
		}
		if ( preg_match( self::SOCIAL_SOURCE_REGEX, $source ) ) {
			return 'social';
		}
		if ( preg_match( self::VIDEO_SOURCE_REGEX, $source ) ) {
			return 'video';
		}
		if ( preg_match( self::EMAIL_SOURCE_REGEX, $source ) ) {
			return 'email';
		}
		return '';
	}

	/**
	 * Assistant label for a normalized host.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private static function ai_for_host( string $host ): string {
		return (string) self::suffix_match( $host, self::maps()['ai'] );
	}

	/**
	 * Assistant label for a utm_source value.
	 *
	 * @param string $source Source, lowercased.
	 * @return string
	 */
	private static function ai_for_source( string $source ): string {
		if ( '' === $source ) {
			return '';
		}
		if ( isset( self::AI_SOURCES[ $source ] ) ) {
			return self::AI_SOURCES[ $source ];
		}
		return false !== strpos( $source, '.' ) ? self::ai_for_host( self::normalize_host( $source ) ) : '';
	}

	/**
	 * Cleans UTM values: length, case, unfilled template macros.
	 *
	 * @param array $utm Raw values, with or without the utm_ prefix.
	 * @return array
	 */
	private static function clean_utm( array $utm ): array {
		$out = array();
		foreach ( self::UTM_KEYS as $key ) {
			$value = $utm[ $key ] ?? $utm[ 'utm_' . $key ] ?? '';
			$value = is_scalar( $value ) ? trim( (string) preg_replace( '~[\x00-\x1F\x7F]~', '', (string) $value ) ) : '';
			if ( '' !== $value && preg_match( '~\{\{?[^{}]*\}\}?|\$\{[^}]*\}~', rawurldecode( $value ) ) ) {
				$value = '';
			}
			$value = self::truncate( $value, 100 );
			if ( 'source' === $key || 'medium' === $key ) {
				$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/**
	 * Whether a host, with a prefix removed, is a network we know.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function is_known( string $host ): bool {
		$folded = self::fold( $host );
		if ( $folded !== $host ) {
			return true;
		}
		$maps = self::maps();
		return isset( $maps['search'][ $host ] )
			|| null !== self::suffix_match( $host, $maps['social'] )
			|| null !== self::suffix_match( $host, $maps['video'] )
			|| null !== self::suffix_match( $host, $maps['ai'] );
	}

	/**
	 * Folds aliases and country or regional variants to one host.
	 *
	 * @param string $host Host without www.
	 * @return string
	 */
	private static function fold( string $host ): string {
		if ( isset( self::ALIASES[ $host ] ) ) {
			return self::ALIASES[ $host ];
		}
		if ( false !== strpos( $host, 'google.' ) && preg_match( '~^google\.(?:com?\.)?[a-z]{2,3}$~', $host ) ) {
			return 'google.com';
		}
		if ( false !== strpos( $host, 'bing.com' ) && preg_match( '~^[a-z]{2}\.bing\.com$~', $host ) ) {
			return 'bing.com';
		}
		if ( false !== strpos( $host, 'yahoo.com' ) && preg_match( '~^(?:[a-z]{2}\.)?(?:search\.)?yahoo\.com$~', $host ) ) {
			return 'yahoo.com';
		}
		if ( false !== strpos( $host, 'yandex.' ) && preg_match( '~^yandex\.[a-z]{2,3}(?:\.[a-z]{2})?$~', $host ) ) {
			return 'yandex.com';
		}
		if ( false !== strpos( $host, '.duckduckgo.com' ) && preg_match( '~^[a-z]+\.duckduckgo\.com$~', $host ) ) {
			return 'duckduckgo.com';
		}
		return $host;
	}

	/**
	 * Looks a host and each of its parent domains up in a map.
	 *
	 * @param string $host Host.
	 * @param array  $map  Host => value.
	 * @return mixed|null
	 */
	private static function suffix_match( string $host, array $map ) {
		while ( '' !== $host ) {
			if ( isset( $map[ $host ] ) ) {
				return $map[ $host ];
			}
			$dot = strpos( $host, '.' );
			if ( false === $dot ) {
				break;
			}
			$host = substr( $host, $dot + 1 );
		}
		return null;
	}

	/**
	 * Builds the lookup maps once, applying the filters.
	 *
	 * @return array
	 */
	private static function maps(): array {
		if ( null !== self::$maps ) {
			return self::$maps;
		}

		$assistants = self::AI_HOSTS;
		$ignored    = self::IGNORED;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered   = apply_filters( 'smarto_analytics_ai_assistants', $assistants );
			$assistants = is_array( $filtered ) ? $filtered : $assistants;
			$filtered   = apply_filters( 'smarto_analytics_ignored_referrers', $ignored );
			$ignored    = is_array( $filtered ) ? $filtered : $ignored;
		}

		$ai = array();
		foreach ( $assistants as $label => $hosts ) {
			foreach ( (array) $hosts as $host ) {
				$ai[ strtolower( (string) $host ) ] = (string) $label;
			}
		}

		$ignored_hosts  = array();
		$ignored_brands = array();
		foreach ( $ignored as $entry ) {
			$entry = strtolower( trim( (string) $entry ) );
			if ( '' === $entry ) {
				continue;
			}
			if ( false !== strpos( $entry, '.' ) ) {
				$ignored_hosts[ $entry ] = true;
			} else {
				$ignored_brands[] = preg_quote( $entry, '~' );
			}
		}

		self::$maps = array(
			'ai'            => $ai,
			'search'        => array_fill_keys( self::SEARCH_HOSTS, true ),
			'social'        => array_fill_keys( self::SOCIAL_HOSTS, true ),
			'video'         => array_fill_keys( self::VIDEO_HOSTS, true ),
			'email'         => array_fill_keys( self::EMAIL_HOSTS, true ),
			'display'       => array_fill_keys( self::DISPLAY_HOSTS, true ),
			'ignored'       => $ignored_hosts,
			'ignored_regex' => $ignored_brands ? '~(?:^|\.)(?:' . implode( '|', $ignored_brands ) . ')[a-z0-9-]*\.~' : '',
		);
		return self::$maps;
	}

	/**
	 * Cuts a string to a length without breaking a multibyte character.
	 *
	 * @param string $value  Value.
	 * @param int    $length Maximum length.
	 * @return string
	 */
	private static function truncate( string $value, int $length ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $length, 'UTF-8' );
		}
		return substr( $value, 0, $length );
	}
}
