/**
 * Smarto Analytics dashboard: Google screen (Search Console searches and
 * pages, and GA4 age, gender and interests, read with the owner's key).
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
	var num = SA.num;
	var state = SA.state;

	var TABS = [
		[ 'queries', __( 'Searches', D ) ],
		[ 'pages', __( 'Pages in search', D ) ],
		[ 'devices', __( 'Search by device', D ) ],
		[ 'age', __( 'Age', D ) ],
		[ 'gender', __( 'Gender', D ) ],
		[ 'interests', __( 'Interests', D ) ]
	];

	var GENDER = {
		male: __( 'Male', D ),
		female: __( 'Female', D ),
		unknown: __( 'Unknown', D )
	};

	function count( key, label ) {
		return { key: key, label: label, value: function ( r ) {
			return +r[ key ] || 0;
		} };
	}

	var SEARCH_COLS = [
		count( 'clicks', __( 'Clicks', D ) ),
		count( 'impressions', __( 'Impressions', D ) ),
		{ key: 'ctr', xlsx: 'pct', label: __( 'CTR', D ), value: function ( r ) {
			return +r.ctr || 0;
		}, format: function ( r ) {
			return ( Math.round( ( +r.ctr || 0 ) * 1000 ) / 10 ) + '%';
		} },
		{ key: 'position', xlsx: 'num', label: __( 'Position', D ), value: function ( r ) {
			return +r.position || 0;
		}, format: function ( r ) {
			return r.position ? String( r.position ) : '-';
		} }
	];

	function label( tab, value ) {
		if ( 'devices' === tab ) {
			return SA.DEVICES[ String( value ).toLowerCase() ] || value;
		}
		if ( 'gender' === tab ) {
			return GENDER[ value ] || value;
		}
		return '(not set)' === value || '' === value ? __( '(not set)', D ) : value;
	}

	function rowsFor( tab, rows ) {
		return ( rows || [] ).map( function ( r ) {
			return Object.assign( {}, r, { title: label( tab, r.label ) } );
		} );
	}

	SA.screens.google = function ( d ) {
		var content = SA.els.content;
		var tab = d.tab;

		content.appendChild( SA.tabs( TABS, tab, function ( next ) {
			state.tabs.google = next;
			SA.load();
		} ) );

		if ( ! d.connected ) {
			content.appendChild( h( 'div', { class: 'sa-notice' }, h( 'p', {}, __( 'Connect your Google account with a service account key in Analytics, Settings, Google data to see your searches from Search Console and the age, gender and interests from Google Analytics.', D ) ) ) );
			return;
		}
		if ( d.error ) {
			content.appendChild( h( 'div', { class: 'sa-notice is-error' }, h( 'p', {}, d.error ) ) );
			return;
		}

		var search = -1 !== [ 'queries', 'pages', 'devices' ].indexOf( tab );
		if ( search ) {
			var t = d.totals || {};
			var p = d.previous || null;
			content.appendChild( h( 'div', { class: 'sa-kpis' },
				SA.kpi( __( 'Clicks from Google', D ), num( t.clicks || 0 ), p ? SA.delta( t.clicks, p.clicks ) : null ),
				SA.kpi( __( 'Impressions', D ), num( t.impressions || 0 ), p ? SA.delta( t.impressions, p.impressions ) : null ),
				SA.kpi( __( 'Click rate (CTR)', D ), ( Math.round( ( +t.ctr || 0 ) * 1000 ) / 10 ) + '%', p ? SA.delta( t.ctr, p.ctr ) : null ),
				SA.kpi( __( 'Average position', D ), t.position ? String( Math.round( t.position * 10 ) / 10 ) : '-', p ? SA.delta( t.position, p.position, true ) : null )
			) );
			var cols = SEARCH_COLS.slice();
			if ( d.rows && d.rows.some( function ( r ) {
				return undefined !== r.prev;
			} ) ) {
				cols.push( SA.COL.growth( 'clicks' ) );
			}
			content.appendChild( SA.card( TABS.filter( function ( x ) {
				return x[ 0 ] === tab;
			} )[ 0 ][ 1 ], SA.table( 'google_' + tab, rowsFor( tab, d.rows ), cols, {
				labelHeader: { queries: __( 'Search', D ), pages: __( 'Page', D ), devices: __( 'Device', D ) }[ tab ],
				labelCell: function ( r ) {
					var main = 'pages' === tab && r.url ? h( 'a', { href: r.url, target: '_blank', rel: 'noopener noreferrer' }, r.title ) : h( 'span', {}, r.title );
					return [ h( 'span', { class: 'sa-cell-main' }, main ) ];
				},
				csvName: 'google-' + tab,
				empty: __( 'Google has no search data for this period yet.', D )
			} ) ) );
			var help = __( 'From Google Search Console. Clicks are visits from Google search, impressions are how often your site showed in results. Google adds new days 2 to 3 days late, and leaves out rare searches to protect privacy.', D );
			if ( d.to >= d.lateDay ) {
				help += ' ' + __( 'The last days of this period may still be missing.', D );
			}
			content.appendChild( h( 'p', { class: 'sa-help' }, help ) );
			return;
		}

		if ( ! d.ga4 ) {
			content.appendChild( h( 'div', { class: 'sa-notice' }, h( 'p', {}, __( 'Enter your GA4 property ID in Analytics, Settings, Google data to see age, gender and interests.', D ) ) ) );
			return;
		}
		var rows = rowsFor( tab, d.rows );
		var cols2 = [ count( 'users', __( 'Users', D ) ), count( 'sessions', __( 'Sessions', D ) ) ];
		var body = SA.table( 'google_' + tab, rows, cols2, {
			labelHeader: { age: __( 'Age', D ), gender: __( 'Gender', D ), interests: __( 'Interest', D ) }[ tab ],
			labelCell: function ( r ) {
				return [ h( 'span', { class: 'sa-cell-main' }, r.title ) ];
			},
			csvName: 'google-' + tab,
			empty: __( 'Google returns no data here yet. Age, gender and interests need Google signals turned on in GA4, and Google hides groups too small to keep people anonymous.', D )
		} );
		if ( 'gender' === tab && rows.length ) {
			var chartEl = h( 'div', {} );
			content.appendChild( h( 'div', { class: 'sa-grid' }, SA.card( __( 'Gender', D ), chartEl ), SA.card( __( 'Users', D ), body ) ) );
			SA.chart( 'donut', chartEl, { rows: rows.map( function ( r ) {
				return { label: r.title, value: r.users };
			} ) }, { label: __( 'Gender', D ) } );
		} else {
			content.appendChild( SA.card( TABS.filter( function ( x ) {
				return x[ 0 ] === tab;
			} )[ 0 ][ 1 ], body ) );
		}
		content.appendChild( h( 'p', { class: 'sa-help' }, __( 'From Google Analytics 4, which estimates age, gender and interests for visitors signed in to Google with ad personalization on. Smarto Analytics never collects these itself.', D ) ) );
	};
}() );
