/**
 * Smarto Analytics tracker.
 *
 * Sends a pageview once a real person is on the page (an input event, or the
 * page stayed visible for a moment), then time, scroll depth and Web Vitals
 * when the page is hidden. No cookies. Only in consent mode, and only after
 * statistics consent, a random id is kept in localStorage.
 */
( function () {
	'use strict';

	var cfg = window.smartoAnalytics;
	if ( ! cfg || ! cfg.endpoint || ! window.JSON ) {
		return;
	}

	var nav = window.navigator;
	var doc = document;

	// Automated browsers and do-not-track.
	if ( nav.webdriver || /headless|phantomjs|slimerjs|electron/i.test( nav.userAgent ) ) {
		return;
	}
	if ( cfg.dnt && ( '1' === nav.doNotTrack || '1' === window.doNotTrack || true === nav.globalPrivacyControl ) ) {
		return;
	}

	var DWELL_MS = 1500;
	var ID_KEY = 'smarto_analytics_id';

	var view = null;
	var sent = false;
	var interacted = false;
	var visibleMs = 0;
	var visibleSince = null;
	var maxScroll = 0;
	var vitals = { lcp: 0, inp: 0, cls: 0, clsSet: false };
	var dwellTimer = null;
	var formsWatched = false;

	function randomId( bytes ) {
		var arr = new Uint8Array( bytes );
		( window.crypto || window.msCrypto ).getRandomValues( arr );
		return Array.prototype.map.call( arr, function ( b ) {
			return ( '0' + b.toString( 16 ) ).slice( -2 );
		} ).join( '' );
	}

	function send( data ) {
		var body = JSON.stringify( data );
		if ( nav.sendBeacon ) {
			try {
				if ( nav.sendBeacon( cfg.endpoint, body ) ) {
					return;
				}
			} catch ( e ) {}
		}
		if ( window.fetch ) {
			window.fetch( cfg.endpoint, {
				method: 'POST',
				body: body,
				keepalive: true,
				credentials: 'same-origin',
				headers: { 'Content-Type': 'text/plain' }
			} ).catch( function () {} );
		}
	}

	function consentId() {
		if ( ! cfg.consent || 'function' !== typeof window.wp_has_consent ) {
			return '';
		}
		try {
			if ( ! window.wp_has_consent( 'statistics' ) ) {
				window.localStorage.removeItem( ID_KEY );
				return '';
			}
			var id = window.localStorage.getItem( ID_KEY );
			if ( ! id || ! /^[a-f0-9]{32}$/.test( id ) ) {
				id = randomId( 16 );
				window.localStorage.setItem( ID_KEY, id );
			}
			return id;
		} catch ( e ) {
			return '';
		}
	}

	function timezone() {
		try {
			return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
		} catch ( e ) {
			return '';
		}
	}

	function scrollPercent() {
		var el = doc.documentElement;
		var body = doc.body;
		var height = Math.max( el.scrollHeight, body ? body.scrollHeight : 0 );
		var seen = ( window.pageYOffset || el.scrollTop ) + window.innerHeight;
		if ( height <= window.innerHeight ) {
			return 100;
		}
		return Math.min( 100, Math.round( ( seen / height ) * 100 ) );
	}

	function startView( isFirst ) {
		view = {
			id: randomId( 8 ),
			url: window.location.href,
			referrer: isFirst ? doc.referrer : view ? view.url : '',
			page: isFirst ? cfg.page || {} : {}
		};
		sent = false;
		visibleMs = 0;
		maxScroll = 0;
		visibleSince = 'visible' === doc.visibilityState ? Date.now() : null;
		armDwell();
	}

	function armDwell() {
		clearTimeout( dwellTimer );
		if ( 'visible' === doc.visibilityState ) {
			dwellTimer = setTimeout( function () {
				trySend( 'd' );
			}, Math.max( 0, DWELL_MS - visibleMs ) );
		}
	}

	function trySend( how ) {
		if ( sent || ! view || 'visible' !== doc.visibilityState ) {
			return;
		}
		sent = true;
		clearTimeout( dwellTimer );
		var data = {
			t: 'pv',
			v: view.id,
			u: view.url,
			r: view.referrer,
			ti: doc.title,
			w: window.screen ? window.screen.width : 0,
			l: nav.language || '',
			z: timezone(),
			h: how
		};
		var flags = {};
		if ( view.page.id ) {
			data.p = view.page.id;
		}
		if ( view.page.nf ) {
			flags.nf = 1;
		}
		if ( view.page.s ) {
			flags.s = view.page.s;
			flags.sf = view.page.sf ? 1 : 0;
		}
		data.f = flags;
		if ( view.page.shop ) {
			data.sh = view.page.shop;
		}
		var cid = consentId();
		if ( cid ) {
			data.c = cid;
		}
		send( data );
		maxScroll = Math.max( maxScroll, scrollPercent() );
		if ( ! formsWatched ) {
			formsWatched = true;
			watchForms();
		}
	}

	function onInteract( e ) {
		if ( e && false === e.isTrusted ) {
			return;
		}
		interacted = true;
		trySend( 'i' );
	}

	function totalVisible() {
		return visibleMs + ( visibleSince ? Date.now() - visibleSince : 0 );
	}

	function sendLeave() {
		if ( ! sent || ! view ) {
			return;
		}
		var data = {
			t: 'lv',
			v: view.id,
			d: Math.round( totalVisible() / 1000 ),
			s: Math.max( maxScroll, scrollPercent() )
		};
		if ( cfg.vitals ) {
			if ( vitals.lcp ) {
				data.lcp = Math.round( vitals.lcp );
			}
			if ( vitals.inp ) {
				data.inp = Math.round( vitals.inp );
			}
			if ( vitals.clsSet ) {
				data.cls = Math.round( vitals.cls * 1000 );
			}
		}
		send( data );
	}

	function onVisibility() {
		if ( 'hidden' === doc.visibilityState ) {
			if ( visibleSince ) {
				visibleMs += Date.now() - visibleSince;
				visibleSince = null;
			}
			clearTimeout( dwellTimer );
			sendLeave();
		} else {
			visibleSince = Date.now();
			armDwell();
		}
	}

	function watchVitals() {
		if ( ! cfg.vitals || ! window.PerformanceObserver ) {
			return;
		}
		var types = window.PerformanceObserver.supportedEntryTypes || [];
		try {
			if ( types.indexOf( 'largest-contentful-paint' ) > -1 ) {
				new window.PerformanceObserver( function ( list ) {
					var entries = list.getEntries();
					var last = entries[ entries.length - 1 ];
					if ( last ) {
						vitals.lcp = last.renderTime || last.loadTime || last.startTime;
					}
				} ).observe( { type: 'largest-contentful-paint', buffered: true } );
			}
			if ( types.indexOf( 'layout-shift' ) > -1 ) {
				var sessionValue = 0;
				var sessionEntries = [];
				vitals.clsSet = true;
				new window.PerformanceObserver( function ( list ) {
					list.getEntries().forEach( function ( entry ) {
						if ( entry.hadRecentInput ) {
							return;
						}
						var first = sessionEntries[ 0 ];
						var last = sessionEntries[ sessionEntries.length - 1 ];
						if ( last && entry.startTime - last.startTime < 1000 && entry.startTime - first.startTime < 5000 ) {
							sessionValue += entry.value;
							sessionEntries.push( entry );
						} else {
							sessionValue = entry.value;
							sessionEntries = [ entry ];
						}
						vitals.cls = Math.max( vitals.cls, sessionValue );
					} );
				} ).observe( { type: 'layout-shift', buffered: true } );
			}
			if ( types.indexOf( 'event' ) > -1 ) {
				new window.PerformanceObserver( function ( list ) {
					list.getEntries().forEach( function ( entry ) {
						if ( entry.interactionId ) {
							vitals.inp = Math.max( vitals.inp, entry.duration );
						}
					} );
				} ).observe( { type: 'event', buffered: true, durationThreshold: 40 } );
			}
		} catch ( e ) {}
	}

	var DOWNLOAD_EXT = /\.(pdf|docx?|xlsx?|pptx?|odt|ods|csv|txt|rtf|zip|rar|7z|gz|tar|dmg|exe|msi|pkg|apk|deb|iso|mp3|wav|m4a|mp4|mov|avi|webm|epub|mobi|psd|ai|eps|svg|key|numbers|pages)(\?|#|$)/i;

	function isAffiliate( path ) {
		var lower = String( path ).toLowerCase();
		return ( cfg.affiliate || [] ).some( function ( prefix ) {
			return 0 === lower.indexOf( prefix );
		} );
	}

	// GA4's own enhanced measurement already records outbound clicks and
	// downloads, so only the clicks it cannot see are sent to it.
	var GA_EVENTS = {
		email: 'email_link_click',
		phone: 'phone_link_click',
		whatsapp: 'whatsapp_click',
		messaging: 'messaging_click',
		affiliate: 'affiliate_link_click'
	};

	function toGoogle( ev ) {
		if ( ! cfg.ga4 || 'function' !== typeof window.gtag || ! GA_EVENTS[ ev.k ] ) {
			return;
		}
		window.gtag( 'event', GA_EVENTS[ ev.k ], { link_url: ev.l, link_text: ev.x || '' } );
	}

	function classify( link ) {
		var href = link.getAttribute( 'href' ) || '';
		var lower = href.toLowerCase();
		var text = ( link.innerText || link.getAttribute( 'aria-label' ) || '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 80 );

		if ( cfg.clicks.contact ) {
			if ( 0 === lower.indexOf( 'mailto:' ) ) {
				return { k: 'email', l: href.slice( 7 ).split( '?' )[ 0 ], x: text };
			}
			if ( 0 === lower.indexOf( 'tel:' ) ) {
				return { k: 'phone', l: href.slice( 4 ).replace( /[^\d+]/g, '' ), x: text };
			}
			if ( 0 === lower.indexOf( 'whatsapp:' ) || /^https?:\/\/(wa\.me|wa\.link|api\.whatsapp\.com|chat\.whatsapp\.com|web\.whatsapp\.com)\//.test( lower ) ) {
				return { k: 'whatsapp', l: href.split( '?' )[ 0 ].replace( /^https?:\/\//, '' ), x: text };
			}
			if ( /^(sms|mms|tg|viber|skype|signal|line|fb-messenger|weixin):/.test( lower ) || /^https?:\/\/(t\.me|telegram\.me|m\.me|signal\.me|line\.me)\//.test( lower ) ) {
				return { k: 'messaging', l: href.split( '?' )[ 0 ].replace( /^https?:\/\//, '' ), x: text };
			}
		}

		var url;
		try {
			url = new URL( href, window.location.href );
		} catch ( e ) {
			return null;
		}
		if ( 'http:' !== url.protocol && 'https:' !== url.protocol ) {
			return null;
		}
		var own = url.hostname.replace( /^www\./, '' ) === String( cfg.host ).replace( /^www\./, '' ) || url.hostname === window.location.hostname;

		if ( cfg.clicks.affiliate && own && isAffiliate( url.pathname ) ) {
			return { k: 'affiliate', l: url.pathname.slice( 0, 255 ), x: text };
		}
		if ( cfg.clicks.download && ( DOWNLOAD_EXT.test( url.pathname ) || link.hasAttribute( 'download' ) ) ) {
			return { k: 'download', l: ( own ? url.pathname : url.hostname + url.pathname ).slice( 0, 255 ), x: text };
		}
		if ( cfg.clicks.outbound && ! own ) {
			return { k: 'outbound', l: ( url.hostname + url.pathname ).slice( 0, 255 ), x: text };
		}
		return null;
	}

	function onClick( e ) {
		if ( ! e.isTrusted || ! sent ) {
			return;
		}
		var link = e.target && e.target.closest ? e.target.closest( 'a[href]' ) : null;
		if ( ! link ) {
			return;
		}
		var ev = classify( link );
		if ( ev ) {
			ev.t = 'ev';
			ev.v = view.id;
			send( ev );
			toGoogle( ev );
		}
	}

	/*
	 * Form views and starts. Each rule finds a form plugin's form and its id,
	 * written the same way as the server writes the submission ("plugin:id"),
	 * so views, starts and submissions line up per form.
	 */
	function attr( el, name ) {
		return el.getAttribute( name ) || '';
	}

	function inputValue( el, name ) {
		var input = el.querySelector( 'input[name="' + name + '"]' );
		return input ? input.value : '';
	}

	function idFrom( value, pattern ) {
		var m = String( value ).match( pattern );
		return m ? m[ 1 ] : '';
	}

	var FORM_RULES = [
		[ 'cf7', 'form.wpcf7-form', function ( f ) {
			return inputValue( f, '_wpcf7' );
		} ],
		[ 'wpforms', 'form.wpforms-form', function ( f ) {
			return attr( f, 'data-formid' );
		} ],
		[ 'gravity', 'form[id^="gform_"]', function ( f ) {
			return idFrom( f.id, /^gform_(\d+)$/ );
		} ],
		[ 'fluent', 'form.frm-fluent-form', function ( f ) {
			return attr( f, 'data-form_id' );
		} ],
		[ 'formidable', 'form.frm-show-form', function ( f ) {
			return inputValue( f, 'form_id' );
		} ],
		[ 'ninja', '.nf-form-cont', function ( f ) {
			return idFrom( f.id, /^nf-form-(\d+)-cont$/ );
		} ],
		[ 'elementor', 'form.elementor-form', function ( f ) {
			return inputValue( f, 'form_id' );
		} ],
		[ 'forminator', 'form.forminator-custom-form', function ( f ) {
			return attr( f, 'data-form-id' );
		} ],
		[ 'jetform', 'form.jet-form-builder', function ( f ) {
			return attr( f, 'data-form-id' );
		} ],
		[ 'kadence', 'form.kb-form, form.kb-adv-form', function ( f ) {
			return inputValue( f, '_kb_adv_form_post_id' ) || inputValue( f, '_kb_form_id' );
		} ],
		[ 'sureforms', 'form.srfm-form', function ( f ) {
			return inputValue( f, 'form-id' );
		} ],
		[ 'wsform', 'form.wsf-form', function ( f ) {
			return attr( f, 'data-id' );
		} ],
		[ 'everest', 'form.everest-form', function ( f ) {
			return attr( f, 'data-formid' ) || idFrom( f.id, /^evf-form-(\d+)$/ );
		} ],
		[ 'mailpoet', 'form.mailpoet_form', function ( f ) {
			return inputValue( f, 'data[form_id]' );
		} ],
		[ 'mc4wp', 'form.mc4wp-form', function ( f ) {
			return inputValue( f, '_mc4wp_form_id' );
		} ]
	];

	var seenForms = {};

	function formName( f ) {
		var label = attr( f, 'aria-label' ) || attr( f, 'name' ) || attr( f, 'data-title' );
		if ( ! label ) {
			var heading = f.querySelector( 'h1, h2, h3, h4, legend' );
			label = heading ? heading.textContent : '';
		}
		return label.replace( /\s+/g, ' ' ).trim().slice( 0, 80 );
	}

	function formEvent( kind, key, f ) {
		var mark = kind + '|' + key;
		if ( ! sent || seenForms[ mark ] ) {
			return;
		}
		seenForms[ mark ] = true;
		send( { t: 'ev', v: view.id, k: kind, l: key, x: formName( f ) } );
	}

	function scanForms() {
		if ( ! cfg.clicks.forms ) {
			return;
		}
		FORM_RULES.forEach( function ( rule ) {
			Array.prototype.forEach.call( doc.querySelectorAll( rule[ 1 ] ), function ( f ) {
				if ( f.getAttribute( 'data-sa-form' ) ) {
					return;
				}
				var id = rule[ 2 ]( f );
				if ( ! id ) {
					return;
				}
				var key = rule[ 0 ] + ':' + id;
				f.setAttribute( 'data-sa-form', key );
				// A view counts once at least half the form is on screen.
				if ( window.IntersectionObserver ) {
					var seen = new window.IntersectionObserver( function ( entries ) {
						entries.forEach( function ( entry ) {
							if ( entry.isIntersecting ) {
								formEvent( 'form_view', key, f );
								seen.disconnect();
							}
						} );
					}, { threshold: 0.5 } );
					seen.observe( f );
				} else {
					formEvent( 'form_view', key, f );
				}
				var start = function ( e ) {
					if ( e.isTrusted ) {
						formEvent( 'form_view', key, f );
						formEvent( 'form_start', key, f );
					}
				};
				f.addEventListener( 'focusin', start, { once: true } );
				f.addEventListener( 'input', start, { once: true } );
			} );
		} );
	}

	// Some forms are drawn by their own script after the page loads; look again for a few seconds.
	function watchForms() {
		var tries = 0;
		var timer = setInterval( function () {
			scanForms();
			if ( ++tries >= 5 ) {
				clearInterval( timer );
			}
		}, 2000 );
		scanForms();
	}

	/*
	 * Video and audio plays: the first play of each player per page view.
	 * Players on this site report "play"; embedded players are another site's
	 * frame, so a click into a known video or audio frame counts as its play.
	 */
	var MEDIA_HOSTS = /(^|\.)(youtube\.com|youtube-nocookie\.com|youtu\.be|vimeo\.com|wistia\.com|wistia\.net|loom\.com|dailymotion\.com|twitch\.tv|tiktok\.com|soundcloud\.com|spotify\.com|bandcamp\.com|ted\.com|videopress\.com|mediadelivery\.net)$/;
	var seenMedia = {};

	function mediaEvent( label, detail ) {
		var mark = view.id + '|' + label;
		if ( ! sent || ! label || seenMedia[ mark ] ) {
			return;
		}
		seenMedia[ mark ] = true;
		send( { t: 'ev', v: view.id, k: 'media', l: label.slice( 0, 255 ), x: String( detail || '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 120 ) } );
	}

	/** The video's own address for an embed frame ("youtube.com/watch?v=..."), or '' for other frames. */
	function embedLabel( src ) {
		var url;
		try {
			url = new URL( src, window.location.href );
		} catch ( e ) {
			return '';
		}
		var host = url.hostname.replace( /^(www|m|player|embed)\./, '' );
		if ( ! MEDIA_HOSTS.test( host ) ) {
			return '';
		}
		var m = url.pathname.match( /\/embed\/([\w-]{6,})/ );
		if ( m && /youtube/.test( host ) ) {
			return 'youtube.com/watch?v=' + m[ 1 ];
		}
		m = url.pathname.match( /\/video\/(\d+)/ );
		if ( m && 'vimeo.com' === host ) {
			return 'vimeo.com/' + m[ 1 ];
		}
		return host + url.pathname;
	}

	function onPlay( e ) {
		var el = e.target;
		if ( ! el || ( 'VIDEO' !== el.tagName && 'AUDIO' !== el.tagName ) ) {
			return;
		}
		// Background videos play by themselves without sound.
		if ( el.muted && ( el.autoplay || el.loop || ! el.controls ) ) {
			return;
		}
		var src = el.currentSrc || el.src || '';
		var label = window.location.pathname + '#' + el.tagName.toLowerCase();
		var file = '';
		if ( /^https?:/i.test( src ) ) {
			try {
				var url = new URL( src );
				label = url.hostname === window.location.hostname ? url.pathname : url.hostname + url.pathname;
				file = decodeURIComponent( url.pathname.split( '/' ).pop() || '' );
			} catch ( err ) {}
		}
		var figure = el.closest ? el.closest( 'figure' ) : null;
		var caption = figure ? figure.querySelector( 'figcaption' ) : null;
		var detail = el.getAttribute( 'title' ) || el.getAttribute( 'aria-label' ) || ( caption ? caption.textContent : '' ) || file;
		var first = sent && ! seenMedia[ view.id + '|' + label ];
		mediaEvent( label, detail );
		// GA4 sees YouTube embeds itself, not players on this site.
		if ( first && 'VIDEO' === el.tagName && cfg.ga4 && 'function' === typeof window.gtag ) {
			window.gtag( 'event', 'video_start', { video_url: src, video_title: String( detail ).slice( 0, 100 ), video_provider: 'html5' } );
		}
	}

	function watchEmbeds() {
		var last = null;
		var timer = null;
		function check() {
			var el = doc.activeElement;
			if ( el && 'IFRAME' === el.tagName && el !== last ) {
				last = el;
				mediaEvent( embedLabel( el.src || el.getAttribute( 'data-src' ) || '' ), el.getAttribute( 'title' ) || '' );
			}
		}
		window.addEventListener( 'blur', function () {
			setTimeout( check, 0 );
			// Moving from one frame into another does not blur the window again.
			clearInterval( timer );
			timer = setInterval( check, 1000 );
		} );
		window.addEventListener( 'focus', function () {
			clearInterval( timer );
			last = null;
		} );
	}

	function watchHistory() {
		var push = window.history.pushState;
		if ( ! push ) {
			return;
		}
		window.history.pushState = function () {
			var before = window.location.pathname + window.location.search;
			var result = push.apply( this, arguments );
			var after = window.location.pathname + window.location.search;
			if ( before !== after && interacted ) {
				sendLeave();
				startView( false );
				interacted = false;
			}
			return result;
		};
		window.addEventListener( 'popstate', function () {
			if ( view && view.url !== window.location.href ) {
				sendLeave();
				startView( false );
			}
		} );
	}

	function init() {
		[ 'pointerdown', 'keydown', 'touchstart', 'wheel' ].forEach( function ( type ) {
			window.addEventListener( type, onInteract, { passive: true, capture: true } );
		} );
		window.addEventListener( 'scroll', function () {
			if ( sent ) {
				maxScroll = Math.max( maxScroll, scrollPercent() );
			}
		}, { passive: true } );
		doc.addEventListener( 'visibilitychange', onVisibility );
		window.addEventListener( 'pagehide', sendLeave );
		doc.addEventListener( 'click', onClick, true );
		doc.addEventListener( 'auxclick', onClick, true );
		if ( cfg.clicks.media ) {
			doc.addEventListener( 'play', onPlay, true );
			watchEmbeds();
		}
		watchVitals();
		watchHistory();
		startView( true );
	}

	if ( 'prerender' === doc.visibilityState ) {
		doc.addEventListener( 'prerenderingchange', init, { once: true } );
	} else {
		init();
	}
}() );
