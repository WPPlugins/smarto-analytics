/**
 * Smarto Analytics dashboard: filters (the bar, the "Add filter" form and the URL).
 *
 * A filter is key => { op: is|not|has, values: [...] }. In the URL a key starts
 * with "!" for "is not" and "~" for "contains": #/pages?country=US&!device=mobile.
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
	var state = SA.state;

	/** Table dimension => filter key, so clicking a row filters by it. */
	SA.FILTER_DIMS = {
		channel: 'channel',
		referrer: 'referrer',
		search: 'referrer',
		social: 'referrer',
		ai: 'ai',
		country: 'country',
		device: 'device',
		browser: 'browser',
		os: 'os',
		language: 'language',
		utm_campaign: 'campaign',
		utm_source: 'source',
		utm_medium: 'medium',
		utm_term: 'term',
		utm_content: 'content',
		page: 'page',
		entry: 'entry',
		exit: 'exit',
		ai_page: 'entry',
		returning: 'returning',
		logged_in: 'logged_in'
	};

	/** Filter keys: name, the dimension used for labels, and fixed choices when there are any. */
	SA.FILTERS = {
		page: { name: __( 'Page', D ), dim: 'page' },
		entry: { name: __( 'Landing page', D ), dim: 'page' },
		exit: { name: __( 'Exit page', D ), dim: 'page' },
		channel: { name: __( 'Channel', D ), dim: 'channel', choices: function () {
			return Object.keys( SA.boot.channels || {} );
		} },
		referrer: { name: __( 'Referrer', D ), dim: 'referrer' },
		ai: { name: __( 'AI assistant', D ), dim: 'ai' },
		source: { name: __( 'UTM source', D ), dim: 'utm_source' },
		medium: { name: __( 'UTM medium', D ), dim: 'utm_medium' },
		campaign: { name: __( 'UTM campaign', D ), dim: 'utm_campaign' },
		term: { name: __( 'UTM term', D ), dim: 'utm_term' },
		content: { name: __( 'UTM content', D ), dim: 'utm_content' },
		country: { name: __( 'Country', D ), dim: 'country', hint: __( 'Two-letter code, for example US or DE', D ) },
		device: { name: __( 'Device', D ), dim: 'device', choices: function () {
			return Object.keys( SA.DEVICES );
		} },
		browser: { name: __( 'Browser', D ), dim: 'browser' },
		os: { name: __( 'Operating system', D ), dim: 'os' },
		language: { name: __( 'Browser language', D ), dim: 'language', hint: __( 'Language code, for example en or de', D ) },
		returning: { name: __( 'New or returning', D ), dim: 'returning', exact: true, choices: function () {
			return [ '0', '1' ];
		} },
		logged_in: { name: __( 'Signed in', D ), dim: 'logged_in', exact: true, choices: function () {
			return [ '1', '0' ];
		} },
		post_author: contentFilter( __( 'Viewed a post by', D ), 'post_author' ),
		post_type: contentFilter( __( 'Viewed content type', D ), 'post_type' ),
		post_cat: contentFilter( __( 'Viewed category', D ), 'post_cat' ),
		post_tag: contentFilter( __( 'Viewed tag', D ), 'post_tag' ),
		event: { name: __( 'Did something', D ), dim: 'event', exact: true, choices: function () {
			return SA.boot.eventTypes || [];
		} }
	};

	/** A content filter: picks from the names the site has (no "contains", values are ids). */
	function contentFilter( name, key ) {
		return { name: name, dim: key, exact: true, choices: function () {
			return Object.keys( SA.NAMES[ key ] ).sort( function ( a, b ) {
				return String( SA.NAMES[ key ][ a ] ).localeCompare( String( SA.NAMES[ key ][ b ] ) );
			} );
		} };
	}

	var OPS = {
		is: __( 'is', D ),
		not: __( 'is not', D ),
		has: __( 'contains', D )
	};

	/* ---------- URL ---------- */

	SA.parseHash = function () {
		var hash = window.location.hash.replace( /^#\/?/, '' );
		var parts = hash.split( '?' );
		var allowed = SA.navScreens();
		state.screen = -1 !== allowed.indexOf( parts[ 0 ] ) ? parts[ 0 ] : allowed[ 0 ];
		state.filters = {};
		if ( ! parts[ 1 ] ) {
			return;
		}
		parts[ 1 ].split( '&' ).forEach( function ( pair ) {
			var kv = pair.split( '=' );
			var key = decodeURIComponent( kv[ 0 ] || '' );
			var op = 'is';
			if ( '!' === key.charAt( 0 ) || '~' === key.charAt( 0 ) ) {
				op = '!' === key.charAt( 0 ) ? 'not' : 'has';
				key = key.slice( 1 );
			}
			if ( SA.FILTERS[ key ] && kv[ 1 ] !== undefined ) {
				state.filters[ key ] = { op: op, values: decodeURIComponent( kv[ 1 ] ).split( '|' ) };
			}
		} );
	};

	SA.writeHash = function () {
		var query = Object.keys( state.filters ).map( function ( key ) {
			var f = state.filters[ key ];
			var prefix = 'not' === f.op ? '!' : 'has' === f.op ? '~' : '';
			return encodeURIComponent( prefix + key ) + '=' + encodeURIComponent( f.values.join( '|' ) );
		} ).join( '&' );
		var hash = '#/' + state.screen + ( query ? '?' + query : '' );
		if ( window.location.hash !== hash ) {
			window.history.replaceState( null, '', hash );
		}
	};

	/* ---------- Changes ---------- */

	SA.addFilter = function ( key, value, op ) {
		state.filters[ key ] = { op: op || 'is', values: [ String( value ) ] };
		state.offset = 0;
		SA.writeHash();
		SA.load();
	};

	SA.removeFilter = function ( key ) {
		delete state.filters[ key ];
		state.offset = 0;
		SA.writeHash();
		SA.load();
	};

	/* ---------- Bar ---------- */

	function chipText( key ) {
		var f = state.filters[ key ];
		var def = SA.FILTERS[ key ];
		var value = f.values.map( function ( v ) {
			return 'has' === f.op ? '"' + v + '"' : SA.labelFor( def.dim, v );
		} ).join( ', ' );
		return def.name + ' ' + OPS[ f.op ] + ' ' + value;
	}

	function builder( close ) {
		var keySelect = h( 'select', { class: 'sa-select', 'aria-label': __( 'Filter by', D ) }, Object.keys( SA.FILTERS ).map( function ( key ) {
			return h( 'option', { value: key }, SA.FILTERS[ key ].name );
		} ) );
		var opSelect = h( 'select', { class: 'sa-select', 'aria-label': __( 'How to match', D ) } );
		var valueWrap = h( 'span', {} );
		var valueField = null;

		// Fixed choices get a list; "contains" and free values get a text box.
		function drawValue() {
			var def = SA.FILTERS[ keySelect.value ];
			valueWrap.innerHTML = '';
			if ( def.choices && 'has' !== opSelect.value ) {
				valueField = h( 'select', { class: 'sa-select', 'aria-label': __( 'Value', D ) }, def.choices().map( function ( v ) {
					return h( 'option', { value: v }, SA.labelFor( def.dim, v ) );
				} ) );
			} else {
				valueField = h( 'input', { type: 'text', class: 'sa-input', 'aria-label': __( 'Value', D ), placeholder: def.hint || '' } );
			}
			valueWrap.appendChild( valueField );
		}

		function drawOps() {
			var def = SA.FILTERS[ keySelect.value ];
			opSelect.innerHTML = '';
			Object.keys( OPS ).forEach( function ( op ) {
				if ( 'has' !== op || ! def.exact ) {
					opSelect.appendChild( h( 'option', { value: op }, OPS[ op ] ) );
				}
			} );
			drawValue();
		}

		keySelect.addEventListener( 'change', drawOps );
		opSelect.addEventListener( 'change', drawValue );
		drawOps();

		return h( 'form', {
			class: 'sa-filter-builder',
			onsubmit: function ( e ) {
				e.preventDefault();
				var value = String( valueField.value || '' ).trim();
				if ( ! value ) {
					valueField.focus();
					return;
				}
				close();
				SA.addFilter( keySelect.value, 'country' === keySelect.value && 'has' !== opSelect.value ? value.toUpperCase() : value, opSelect.value );
			}
		}, keySelect, opSelect, valueWrap,
		h( 'button', { type: 'submit', class: 'sa-button is-primary is-small' }, __( 'Apply', D ) ),
		h( 'button', { type: 'button', class: 'sa-button is-small', onclick: close }, __( 'Cancel', D ) ) );
	}

	SA.renderFilters = function () {
		var bar = SA.els.filters;
		bar.innerHTML = '';
		var keys = Object.keys( state.filters );
		keys.forEach( function ( key ) {
			bar.appendChild( h( 'span', { class: 'sa-chip' },
				chipText( key ),
				h( 'button', {
					type: 'button',
					'aria-label': SA.sprintf( __( 'Remove filter %s', D ), SA.FILTERS[ key ].name ),
					onclick: function () {
						SA.removeFilter( key );
					}
				}, '×' )
			) );
		} );
		if ( 'realtime' === state.screen || 'bots' === state.screen ) {
			return;
		}
		var slot = h( 'span', { class: 'sa-filter-slot' } );
		var addButton = h( 'button', {
			type: 'button',
			class: 'sa-button is-small',
			onclick: function () {
				addButton.hidden = true;
				slot.appendChild( builder( function () {
					slot.innerHTML = '';
					addButton.hidden = false;
					addButton.focus();
				} ) );
				var first = slot.querySelector( 'select' );
				if ( first ) {
					first.focus();
				}
			}
		}, __( '+ Add filter', D ) );
		bar.appendChild( addButton );
		bar.appendChild( slot );
		if ( keys.length ) {
			bar.appendChild( h( 'button', {
				type: 'button',
				class: 'sa-button is-small',
				onclick: function () {
					state.filters = {};
					state.offset = 0;
					SA.writeHash();
					SA.load();
				}
			}, __( 'Clear filters', D ) ) );
		}
	};
}() );
