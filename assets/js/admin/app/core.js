/**
 * Smarto Analytics dashboard: shared helpers, labels, state and data loading.
 *
 * The dashboard is split into small files that share one namespace,
 * window.SmartoAnalyticsApp. Load order: core, filters, ui, screens/*, main.
 * Plain DOM, no build step.
 */
( function () {
	'use strict';

	var root = document.getElementById( 'smarto-analytics-app' );
	if ( ! root || ! window.wp || ! window.wp.apiFetch || ! window.SmartoCharts ) {
		return;
	}

	var boot = window.smartoAnalyticsBoot || {};
	var i18n = window.wp.i18n;
	var __ = i18n.__;
	var D = 'smarto-analytics';
	var Charts = window.SmartoCharts;

	var SA = ( window.SmartoAnalyticsApp = {
		boot: boot,
		root: root,
		__: __,
		_n: i18n._n,
		sprintf: i18n.sprintf,
		D: D,
		Charts: Charts,
		apiFetch: window.wp.apiFetch,
		screens: {},
		els: {},
		charts: [],
		timers: []
	} );

	/* ---------- DOM ---------- */

	function append( el, children ) {
		children.forEach( function ( child ) {
			if ( null === child || undefined === child || false === child ) {
				return;
			}
			if ( Array.isArray( child ) ) {
				append( el, child );
			} else if ( 'object' === typeof child ) {
				el.appendChild( child );
			} else {
				el.appendChild( document.createTextNode( String( child ) ) );
			}
		} );
	}

	SA.h = function ( tag, attrs ) {
		var el = document.createElement( tag );
		var children = Array.prototype.slice.call( arguments, 2 );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( null === value || undefined === value || false === value ) {
				return;
			}
			if ( 'class' === key ) {
				el.className = value;
			} else if ( 'text' === key ) {
				el.textContent = value;
			} else if ( 0 === key.indexOf( 'on' ) && 'function' === typeof value ) {
				el.addEventListener( key.slice( 2 ), value );
			} else if ( 'style' === key && 'object' === typeof value ) {
				Object.keys( value ).forEach( function ( prop ) {
					el.style.setProperty( prop, value[ prop ] );
				} );
			} else {
				el.setAttribute( key, true === value ? '' : value );
			}
		} );
		append( el, children );
		return el;
	};

	SA.store = function ( key, value ) {
		try {
			if ( undefined === value ) {
				return window.localStorage.getItem( 'smartoAnalytics.' + key );
			}
			window.localStorage.setItem( 'smartoAnalytics.' + key, value );
		} catch ( e ) {}
		return null;
	};

	/* ---------- Formatting ---------- */

	var locale = document.documentElement.lang || 'en';
	var numberFmt = new Intl.NumberFormat( locale );
	SA.locale = locale;

	SA.num = function ( n ) {
		return numberFmt.format( n || 0 );
	};

	SA.pct = function ( part, whole, digits ) {
		if ( ! whole ) {
			return '0%';
		}
		return ( ( 100 * part ) / whole ).toFixed( undefined === digits ? 1 : digits ).replace( /\.0$/, '' ) + '%';
	};

	SA.duration = function ( seconds ) {
		return Charts.formatDuration( Math.round( seconds || 0 ) );
	};

	var regionNames = null;
	var languageNames = null;
	try {
		regionNames = new Intl.DisplayNames( [ locale ], { type: 'region' } );
		languageNames = new Intl.DisplayNames( [ locale ], { type: 'language' } );
	} catch ( e ) {}

	SA.countryName = function ( code ) {
		if ( ! code ) {
			return __( 'Unknown', D );
		}
		try {
			return regionNames ? regionNames.of( code ) : code;
		} catch ( e ) {
			return code;
		}
	};

	SA.languageName = function ( code ) {
		if ( ! code ) {
			return __( 'Unknown', D );
		}
		try {
			return languageNames ? languageNames.of( code ) : code;
		} catch ( e ) {
			return code;
		}
	};

	SA.money = function ( minor, currency ) {
		var value = ( minor || 0 ) / Math.pow( 10, currency && currency.decimals !== undefined ? currency.decimals : 2 );
		try {
			return new Intl.NumberFormat( locale, { style: 'currency', currency: ( currency && currency.code ) || 'USD' } ).format( value );
		} catch ( e ) {
			return value.toFixed( 2 );
		}
	};

	function utcDate( ymd ) {
		var parts = String( ymd ).split( '-' );
		return new Date( Date.UTC( +parts[ 0 ], +parts[ 1 ] - 1, +parts[ 2 ] ) );
	}

	SA.shortDate = function ( ymd ) {
		return utcDate( ymd ).toLocaleDateString( locale, { month: 'short', day: 'numeric', timeZone: 'UTC' } );
	};

	/** Chart label for a bucket: an hour, a day, the first day of a week, or a month. */
	SA.bucketLabel = function ( label, unit ) {
		if ( 'hour' === unit ) {
			return label;
		}
		if ( 'month' === unit ) {
			return utcDate( label ).toLocaleDateString( locale, { month: 'short', year: 'numeric', timeZone: 'UTC' } );
		}
		if ( 'week' === unit ) {
			return SA.sprintf( __( 'Week of %s', D ), SA.shortDate( label ) );
		}
		return SA.shortDate( label );
	};

	/* ---------- Labels ---------- */

	SA.DEVICES = {
		desktop: __( 'Desktop', D ),
		mobile: __( 'Mobile', D ),
		tablet: __( 'Tablet', D ),
		tv: __( 'TV', D )
	};

	SA.SCREENS_W = {
		xs: __( 'Phones (under 576px)', D ),
		sm: __( 'Large phones (576 to 767px)', D ),
		md: __( 'Tablets (768 to 1023px)', D ),
		lg: __( 'Laptops (1024 to 1439px)', D ),
		xl: __( 'Desktops (1440 to 1919px)', D ),
		xxl: __( 'Large screens (1920px and up)', D )
	};

	SA.RETURNING = {
		0: __( 'New visitors', D ),
		1: __( 'Returning visitors', D )
	};

	SA.LOGGED_IN = {
		0: __( 'Not signed in', D ),
		1: __( 'Signed in', D )
	};

	/** Content filter keys and the Content screen tab each one belongs to. */
	SA.CONTENT_KEYS = {
		post_author: 'author',
		post_type: 'type',
		post_cat: 'category',
		post_tag: 'tag'
	};

	/** Names of authors, post types, categories and tags seen so far (filled from boot data and the Content screen). */
	SA.NAMES = { post_author: {}, post_type: {}, post_cat: {}, post_tag: {} };
	Object.keys( SA.NAMES ).forEach( function ( key ) {
		var known = ( boot.content && boot.content[ key ] ) || {};
		Object.keys( known ).forEach( function ( value ) {
			SA.NAMES[ key ][ value ] = known[ value ];
		} );
	} );

	SA.EVENT_LABELS = {
		outbound: __( 'Outbound links', D ),
		affiliate: __( 'Affiliate links', D ),
		download: __( 'Downloads', D ),
		email: __( 'Email links', D ),
		phone: __( 'Phone links', D ),
		whatsapp: __( 'WhatsApp', D ),
		messaging: __( 'Messaging apps', D ),
		form: __( 'Forms', D ),
		media: __( 'Video and audio', D ),
		'404': __( 'Missing pages', D ),
		search: __( 'Site search', D ),
		search_none: __( 'Searches with no results', D )
	};

	/** Shop steps that can be used as goals (not shown as Events tabs). */
	SA.SHOP_LABELS = {
		add_to_cart: __( 'Added to cart', D ),
		checkout: __( 'Started checkout', D )
	};

	SA.labelFor = function ( dim, value ) {
		switch ( dim ) {
			case 'channel':
				return ( boot.channels && boot.channels[ value ] ) || value;
			case 'country':
				return SA.countryName( value );
			case 'device':
				return SA.DEVICES[ value ] || value || __( 'Unknown', D );
			case 'screen':
				return SA.SCREENS_W[ value ] || value;
			case 'language':
				return SA.languageName( value );
			case 'returning':
				return SA.RETURNING[ value ] || value;
			case 'logged_in':
				return SA.LOGGED_IN[ value ] || value;
			case 'post_author':
			case 'post_type':
			case 'post_cat':
			case 'post_tag':
				return SA.NAMES[ dim ][ value ] || '#' + value;
			case 'event':
				return SA.EVENT_LABELS[ value ] || value;
			case 'kind':
				return ( boot.botKinds && boot.botKinds[ value ] ) || value;
			case 'referrer':
				return value || __( 'Direct', D );
			default:
				return '' === value ? __( '(not set)', D ) : value;
		}
	};

	/* ---------- State ---------- */

	SA.state = {
		screen: 'overview',
		range: SA.store( 'range' ) || '7d',
		from: SA.store( 'from' ) || '',
		to: SA.store( 'to' ) || '',
		interval: SA.store( 'interval' ) || 'auto',
		compare: '0' !== SA.store( 'compare' ),
		filters: {},
		tabs: {},
		offset: 0,
		search: '',
		sort: '',
		order: 'desc',
		metric: 'visitors'
	};

	/** Screens whose tables or charts use the previous period. */
	SA.COMPARE_SCREENS = [ 'overview', 'pages', 'content', 'sources', 'events', 'google' ];

	/* ---------- Charts ---------- */

	/** Removes the charts but keeps refresh timers running (Realtime redraws itself). */
	SA.destroyCharts = function () {
		SA.charts.forEach( function ( c ) {
			if ( c && c.destroy ) {
				c.destroy();
			}
		} );
		SA.charts = [];
	};

	/** Removes the charts and stops the timers of the screen being left. */
	SA.clearCharts = function () {
		SA.destroyCharts();
		SA.exports = [];
		SA.timers.forEach( clearInterval );
		SA.timers = [];
	};

	SA.chart = function ( type, el, data, options ) {
		var opts = Object.assign( {
			i18n: {
				viewTable: __( 'View as table', D ),
				viewChart: __( 'View as chart', D ),
				other: __( 'Other', D ),
				total: __( 'Total', D ),
				empty: __( 'No data for this period', D ),
				label: __( 'Label', D ),
				value: __( 'Value', D ),
				share: __( 'Share', D ),
				less: __( 'Less', D ),
				more: __( 'More', D ),
				notes: __( 'Notes', D )
			}
		}, options || {} );
		var c = Charts[ type ]( el, data, opts );
		SA.charts.push( c );
		return c;
	};

	/* ---------- Data ---------- */

	SA.baseParams = function () {
		var state = SA.state;
		var params = {
			range: state.range,
			compare: state.compare ? 1 : 0,
			interval: state.interval
		};
		if ( 'custom' === state.range ) {
			params.from = state.from;
			params.to = state.to;
		}
		if ( Object.keys( state.filters ).length ) {
			params.filters = JSON.stringify( state.filters );
		}
		return params;
	};

	SA.encode = function ( params ) {
		return Object.keys( params ).map( function ( k ) {
			return encodeURIComponent( k ) + '=' + encodeURIComponent( params[ k ] );
		} ).join( '&' );
	};

	// Screens other than the open one are always fetched with their defaults.
	SA.query = function ( extra, screen ) {
		var state = SA.state;
		var current = ! screen || screen === state.screen;
		var target = screen || state.screen;
		var params = Object.assign( SA.baseParams(), { limit: 25, offset: current ? state.offset : 0 } );
		if ( state.tabs[ target ] ) {
			params.tab = state.tabs[ target ];
		}
		if ( current && state.search ) {
			params.search = state.search;
		}
		if ( current && state.sort ) {
			params.sort = state.sort;
			params.order = state.order;
		}
		return SA.encode( Object.assign( params, extra || {} ) );
	};

	SA.fetchScreen = function ( screen, extra ) {
		return SA.apiFetch( { path: '/smarto-analytics/v1/stats/' + screen + '?' + SA.query( extra ) } );
	};

	/* Reports are kept for two minutes, so moving between screens is instant. */
	var cache = {};
	var CACHE_MS = 120000;

	SA.cacheKey = function ( screen ) {
		return screen + '?' + SA.query( null, screen );
	};

	SA.cached = function ( screen ) {
		var entry = cache[ SA.cacheKey( screen ) ];
		return entry && Date.now() - entry.time < CACHE_MS ? entry.data : null;
	};

	SA.remember = function ( screen, data ) {
		cache[ SA.cacheKey( screen ) ] = { time: Date.now(), data: data };
	};

	SA.forgetAll = function () {
		cache = {};
	};
}() );
