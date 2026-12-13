/**
 * Smarto Analytics dashboard: header, menu, loading and start-up. Loaded last.
 */
( function () {
	'use strict';

	var SA = window.SmartoAnalyticsApp;
	if ( ! SA ) {
		return;
	}
	var h = SA.h;
	var __ = SA.__;
	var D = SA.D;
	var boot = SA.boot;
	var state = SA.state;
	var els = SA.els;
	var root = SA.root;

	var RANGES = [
		[ 'today', __( 'Today', D ) ],
		[ 'yesterday', __( 'Yesterday', D ) ],
		[ 'thisweek', __( 'This week', D ) ],
		[ 'lastweek', __( 'Last week', D ) ],
		[ '7d', __( 'Last 7 days', D ) ],
		[ '30d', __( 'Last 30 days', D ) ],
		[ '60d', __( 'Last 60 days', D ) ],
		[ '90d', __( 'Last 90 days', D ) ],
		[ 'month', __( 'This month', D ) ],
		[ 'lastmonth', __( 'Last month', D ) ],
		[ '3m', __( 'Last 3 months', D ) ],
		[ '6m', __( 'Last 6 months', D ) ],
		[ '12m', __( 'Last 12 months', D ) ],
		[ 'thisyear', __( 'This year', D ) ],
		[ 'lastyear', __( 'Last year', D ) ],
		[ 'all', __( 'All time', D ) ],
		[ 'custom', __( 'Custom range', D ) ]
	];

	var INTERVALS = [
		[ 'auto', __( 'Automatic', D ) ],
		[ 'day', __( 'By day', D ) ],
		[ 'week', __( 'By week', D ) ],
		[ 'month', __( 'By month', D ) ]
	];

	var NAV = [
		[ 'overview', __( 'Overview', D ), 'dashboard' ],
		[ 'realtime', __( 'Realtime', D ), 'clock' ],
		[ 'pages', __( 'Pages', D ), 'media-document' ],
		[ 'content', __( 'Content', D ), 'admin-post' ],
		[ 'sources', __( 'Sources', D ), 'share' ],
		[ 'ai', __( 'AI traffic', D ), 'lightbulb' ],
		[ 'audience', __( 'Audience', D ), 'admin-site-alt3' ],
		[ 'engagement', __( 'Engagement', D ), 'visibility' ],
		[ 'events', __( 'Events', D ), 'external' ],
		[ 'forms', __( 'Forms', D ), 'feedback' ],
		[ 'goals', __( 'Goals', D ), 'flag' ],
		[ 'revenue', __( 'Revenue', D ), 'cart' ],
		[ 'google', __( 'Google', D ), 'google' ],
		[ 'year', __( 'Year in review', D ), 'calendar-alt' ],
		[ 'links', __( 'Campaign links', D ), 'admin-links' ],
		[ 'bots', __( 'Bots', D ), 'shield' ]
	].filter( function ( item ) {
		if ( 'revenue' === item[ 0 ] && ! boot.hasShop ) {
			return false;
		}
		if ( 'google' === item[ 0 ] && ! boot.google ) {
			return false;
		}
		// Realtime is site-wide; the other screens follow what the server allows this user.
		if ( 'realtime' === item[ 0 ] ) {
			return 'all' === boot.access;
		}
		// Built in the browser, so open to everyone who sees stats.
		if ( 'links' === item[ 0 ] ) {
			return true;
		}
		return ! boot.screens || -1 !== boot.screens.indexOf( item[ 0 ] );
	} );

	SA.screenName = function ( screen ) {
		var item = NAV.filter( function ( x ) {
			return x[ 0 ] === screen;
		} )[ 0 ];
		return item ? item[ 1 ] : screen;
	};

	SA.rangeName = function ( range ) {
		var item = RANGES.filter( function ( x ) {
			return x[ 0 ] === range;
		} )[ 0 ];
		return item ? item[ 1 ] : range;
	};

	SA.navScreens = function () {
		return NAV.map( function ( item ) {
			return item[ 0 ];
		} );
	};

	/* ---------- Theme ---------- */

	var themeQuery = window.matchMedia ? window.matchMedia( '(prefers-color-scheme: dark)' ) : null;

	function applyTheme() {
		var choice = SA.store( 'theme' ) || 'light';
		var dark = 'dark' === choice || ( 'auto' === choice && themeQuery && themeQuery.matches );
		root.setAttribute( 'data-theme', dark ? 'dark' : 'light' );
		SA.charts.forEach( function ( c ) {
			if ( c && c.update ) {
				c.update();
			}
		} );
	}

	SA.applyTheme = applyTheme;

	if ( themeQuery && themeQuery.addEventListener ) {
		themeQuery.addEventListener( 'change', applyTheme );
	}

	/* ---------- Header and menu ---------- */

	function select( label, items, current, onChange ) {
		return h( 'select', {
			class: 'sa-select',
			'aria-label': label,
			onchange: function ( e ) {
				onChange( e.target.value );
			}
		}, items.map( function ( item ) {
			return h( 'option', { value: item[ 0 ], selected: item[ 0 ] === current }, item[ 1 ] );
		} ) );
	}

	function buildShell() {
		root.innerHTML = '';

		var rangeSelect = select( __( 'Date range', D ), RANGES, state.range, function ( value ) {
			state.range = value;
			SA.store( 'range', value );
			els.custom.hidden = 'custom' !== value;
			state.offset = 0;
			if ( 'custom' !== value ) {
				SA.load();
			}
		} );

		var fromInput = h( 'input', { type: 'date', class: 'sa-input', value: state.from, max: boot.today, 'aria-label': __( 'From', D ) } );
		var toInput = h( 'input', { type: 'date', class: 'sa-input', value: state.to || boot.today, max: boot.today, 'aria-label': __( 'To', D ) } );
		els.custom = h( 'span', { class: 'sa-range-custom', hidden: 'custom' !== state.range },
			fromInput, toInput,
			h( 'button', {
				type: 'button',
				class: 'sa-button',
				onclick: function () {
					state.from = fromInput.value;
					state.to = toInput.value;
					SA.store( 'from', state.from );
					SA.store( 'to', state.to );
					SA.load();
				}
			}, __( 'Apply', D ) )
		);

		var intervalSelect = select( __( 'Chart interval', D ), INTERVALS, state.interval, function ( value ) {
			state.interval = value;
			SA.store( 'interval', value );
			SA.load();
		} );

		els.dates = [ rangeSelect, els.custom, intervalSelect ];
		els.compare = h( 'button', {
			type: 'button',
			class: 'sa-button',
			'aria-pressed': state.compare ? 'true' : 'false',
			title: __( 'Compare with the period before', D ),
			onclick: function () {
				state.compare = ! state.compare;
				SA.store( 'compare', state.compare ? '1' : '0' );
				els.compare.setAttribute( 'aria-pressed', state.compare ? 'true' : 'false' );
				SA.load();
			}
		}, __( 'Compare', D ) );

		var themeSelect = select( __( 'Color theme', D ), [
			[ 'auto', __( 'Auto theme', D ) ],
			[ 'light', __( 'Light', D ) ],
			[ 'dark', __( 'Dark', D ) ]
		], SA.store( 'theme' ) || 'light', function ( value ) {
			SA.store( 'theme', value );
			applyTheme();
		} );

		els.live = 'all' === boot.access ? h( 'button', {
			type: 'button',
			class: 'sa-live',
			onclick: function () {
				SA.go( 'realtime' );
			}
		}, h( 'span', { class: 'sa-live-dot', 'aria-hidden': 'true' } ), h( 'span', { class: 'sa-live-text' }, '...' ) ) : null;

		root.appendChild( h( 'header', { class: 'sa-header' },
			h( 'div', { class: 'sa-brand' }, h( 'span', { class: 'sa-logo', 'aria-hidden': 'true' } ), h( 'h2', { style: { margin: '0', 'font-size': '20px' } }, __( 'Analytics', D ) ), els.live ),
			h( 'div', { class: 'sa-controls' }, rangeSelect, els.custom, intervalSelect, els.compare, SA.savedMenu(), SA.exportMenu(), themeSelect,
				boot.canManage ? h( 'a', { class: 'sa-button', href: boot.settingsUrl }, __( 'Settings', D ) ) : null )
		) );

		els.favorites = h( 'div', { class: 'sa-nav-group', hidden: true } );
		els.nav = h( 'nav', { class: 'sa-nav', 'aria-label': __( 'Reports', D ) }, els.favorites, h( 'ul', {}, NAV.map( function ( item ) {
			return h( 'li', {}, h( 'button', {
				type: 'button',
				'data-screen': item[ 0 ],
				onclick: function () {
					SA.go( item[ 0 ] );
				}
			}, h( 'span', { class: 'dashicons dashicons-' + item[ 2 ], 'aria-hidden': 'true' } ), item[ 1 ] ) );
		} ) ) );

		els.filters = h( 'div', { class: 'sa-filters', 'aria-label': __( 'Filters', D ) } );
		els.notices = h( 'div', {} );
		els.content = h( 'div', { class: 'sa-content' } );
		els.status = h( 'div', { class: 'screen-reader-text sa-live-region', role: 'status', 'aria-live': 'polite' } );

		if ( ! boot.trackingOn ) {
			root.appendChild( h( 'div', { class: 'sa-notice is-warn' }, h( 'p', {}, __( 'Counting is turned off in Settings. New visits are not being recorded.', D ) ) ) );
		}
		if ( 'own' === boot.access ) {
			root.appendChild( h( 'div', { class: 'sa-notice' }, h( 'p', {}, __( 'You see the stats of the posts you wrote.', D ) ) ) );
		}
		root.appendChild( h( 'div', { class: 'sa-layout' }, els.nav, h( 'main', { class: 'sa-main' }, els.filters, els.notices, els.content ) ) );
		root.appendChild( els.status );
		SA.drawFavorites();
	}

	/** Draws the header again (after a saved report changes the dates) and loads. */
	SA.rebuild = function () {
		buildShell();
		applyTheme();
		SA.load();
	};

	SA.go = function ( screen ) {
		state.screen = screen;
		state.offset = 0;
		state.search = '';
		state.sort = '';
		SA.writeHash();
		SA.load();
	};

	function updateHeader() {
		Array.prototype.forEach.call( els.nav.querySelectorAll( 'button[data-screen]' ), function ( btn ) {
			if ( btn.getAttribute( 'data-screen' ) === state.screen ) {
				btn.setAttribute( 'aria-current', 'page' );
			} else {
				btn.removeAttribute( 'aria-current' );
			}
		} );
		// Compare only shows where a screen uses the period before.
		els.compare.hidden = -1 === SA.COMPARE_SCREENS.indexOf( state.screen );
		els.dates.forEach( function ( el ) {
			el.hidden = -1 !== OWN_DATES.indexOf( state.screen ) || ( el === els.custom && 'custom' !== state.range );
		} );
	}

	/* ---------- Loading ---------- */

	/** Screens drawn in the browser without a report request. */
	var LOCAL_SCREENS = [ 'realtime', 'links' ];

	/** Screens with their own dates, where the date controls do not apply. */
	var OWN_DATES = [ 'year', 'links' ];

	var requestId = 0;
	var prefetching = '';

	function prefetch() {
		var base = SA.encode( SA.baseParams() );
		var screens = SA.navScreens().filter( function ( s ) {
			return -1 === LOCAL_SCREENS.concat( [ 'google', 'year' ] ).indexOf( s ) && s !== state.screen && ! state.tabs[ s ] && ! SA.cached( s );
		} );
		if ( ! screens.length || prefetching === base ) {
			return;
		}
		prefetching = base;
		SA.apiFetch( { path: '/smarto-analytics/v1/batch?' + base + '&screens=' + screens.join( ',' ) } ).then( function ( all ) {
			if ( SA.encode( SA.baseParams() ) !== base ) {
				return;
			}
			Object.keys( all || {} ).forEach( function ( s ) {
				if ( ! state.tabs[ s ] ) {
					SA.remember( s, all[ s ] );
				}
			} );
		} ).catch( function () {} ).then( function () {
			if ( prefetching === base ) {
				prefetching = '';
			}
		} );
	}

	function renderNotices( data ) {
		els.notices.innerHTML = '';
		if ( data.filtered && data.from < data.rawStart ) {
			els.notices.appendChild( h( 'div', { class: 'sa-notice' }, h( 'p', {}, SA.sprintf(
				__( 'Filters use detailed visit data, which is kept for %d days. Days before %s are not included.', D ),
				boot.rawDays,
				SA.shortDate( data.rawStart )
			) ) ) );
		}
	}

	SA.load = function () {
		updateHeader();
		SA.renderFilters();
		var id = ++requestId;
		root.classList.add( 'sa-is-loading' );
		els.status.textContent = __( 'Loading', D );

		if ( -1 !== LOCAL_SCREENS.indexOf( state.screen ) ) {
			SA.clearCharts();
			els.notices.innerHTML = '';
			SA.screens[ state.screen ]();
			root.classList.remove( 'sa-is-loading' );
			return;
		}

		var screen = state.screen;
		var hit = SA.cached( screen );
		var request = hit ? Promise.resolve( hit ) : SA.fetchScreen( screen ).then( function ( data ) {
			SA.remember( screen, data );
			return data;
		} );

		request.then( function ( data ) {
			if ( id !== requestId ) {
				return;
			}
			SA.clearCharts();
			els.content.innerHTML = '';
			SA.lastData = data;
			renderNotices( data );
			SA.screens[ screen ]( data );
			root.classList.remove( 'sa-is-loading' );
			els.status.textContent = __( 'Report loaded', D );
			prefetch();
		} ).catch( function ( err ) {
			if ( id !== requestId ) {
				return;
			}
			root.classList.remove( 'sa-is-loading' );
			els.content.innerHTML = '';
			els.content.appendChild( h( 'div', { class: 'sa-notice is-error' }, h( 'p', {}, ( err && err.message ) || __( 'The report could not be loaded.', D ) ) ) );
		} );
	};

	/* ---------- Live pill ---------- */

	SA.setLive = function ( count ) {
		if ( ! els.live ) {
			return;
		}
		els.live.querySelector( '.sa-live-text' ).textContent = SA.sprintf( SA._n( '%s online', '%s online', count, D ), SA.num( count ) );
	};

	function pollLive() {
		if ( document.hidden || ! els.live ) {
			return;
		}
		SA.apiFetch( { path: '/smarto-analytics/v1/realtime' } ).then( function ( d ) {
			SA.setLive( d.online );
		} ).catch( function () {} );
	}

	/* ---------- Start ---------- */

	SA.parseHash();
	buildShell();
	applyTheme();
	SA.load();
	pollLive();
	setInterval( pollLive, 60000 );
	window.addEventListener( 'hashchange', function () {
		SA.parseHash();
		SA.load();
	} );
}() );
