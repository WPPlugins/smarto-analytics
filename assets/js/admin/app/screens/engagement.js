/**
 * Smarto Analytics dashboard: Engagement screen (scroll, time on page, busy hours, Web Vitals).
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
	var COL = SA.COL;

	function vitalBadge( metric, value ) {
		if ( null === value || undefined === value ) {
			return h( 'span', { class: 'sa-badge' }, __( 'No data', D ) );
		}
		var limits = { lcp: [ 2500, 4000 ], inp: [ 200, 500 ], cls: [ 100, 250 ] }[ metric ];
		if ( value <= limits[ 0 ] ) {
			return h( 'span', { class: 'sa-badge is-good' }, __( 'Good', D ) );
		}
		if ( value <= limits[ 1 ] ) {
			return h( 'span', { class: 'sa-badge is-warn' }, __( 'Needs work', D ) );
		}
		return h( 'span', { class: 'sa-badge is-bad' }, __( 'Poor', D ) );
	}

	function vitalValue( metric, value ) {
		if ( null === value || undefined === value ) {
			return '-';
		}
		if ( 'cls' === metric ) {
			return ( value / 1000 ).toFixed( 2 );
		}
		return value >= 1000 ? ( value / 1000 ).toFixed( 1 ) + ' s' : Math.round( value ) + ' ms';
	}

	function buckets( rows, order, labelFor ) {
		return order.map( function ( key ) {
			var row = rows.filter( function ( r ) {
				return r.label === key;
			} )[ 0 ];
			return { label: labelFor( key ), value: row ? +row.pageviews : 0 };
		} );
	}

	function barChart( el, rows, title ) {
		SA.chart( 'bars', el, {
			labels: rows.map( function ( r ) {
				return r.label;
			} ),
			series: [ { name: __( 'Pageviews', D ), values: rows.map( function ( r ) {
				return r.value;
			} ) } ]
		}, { label: title, height: 220 } );
	}

	SA.screens.engagement = function ( d ) {
		var content = SA.els.content;
		var scrollEl = h( 'div', {} );
		var timeEl = h( 'div', {} );
		var heatEl = h( 'div', {} );
		var scrollRows = buckets( d.scroll.rows, [ '0-25', '25-50', '50-75', '75-99', '100' ], function ( key ) {
			return '100' === key ? __( 'Read to the end', D ) : key + '%';
		} );
		var timeRows = buckets( d.time.rows, [ '0-10s', '10-30s', '30-60s', '1-3m', '3-10m', '10m+' ], function ( key ) {
			return key;
		} );

		content.appendChild( h( 'div', { class: 'sa-grid' },
			SA.card( __( 'How far people scroll', D ), scrollEl ),
			SA.card( __( 'Time on page', D ), timeEl )
		) );
		if ( scrollRows.some( function ( r ) {
			return r.value;
		} ) ) {
			barChart( scrollEl, scrollRows, __( 'How far people scroll', D ) );
			barChart( timeEl, timeRows, __( 'Time on page', D ) );
		} else {
			scrollEl.appendChild( SA.emptyState() );
			timeEl.appendChild( SA.emptyState() );
		}

		var days = [ __( 'Mon', D ), __( 'Tue', D ), __( 'Wed', D ), __( 'Thu', D ), __( 'Fri', D ), __( 'Sat', D ), __( 'Sun', D ) ];
		var hours = [];
		for ( var i = 0; i < 24; i++ ) {
			hours.push( ( i < 10 ? '0' : '' ) + i );
		}
		content.appendChild( SA.card( __( 'When people visit', D ), heatEl ) );
		SA.chart( 'heatmap', heatEl, { rows: days, cols: hours, values: d.heatmap }, { label: __( 'Pageviews by weekday and hour', D ), seriesName: __( 'Pageviews', D ) } );

		var v = d.vitals || {};
		var metrics = [
			[ 'lcp', __( 'Loading (LCP)', D ), __( 'Time until the main content shows.', D ) ],
			[ 'inp', __( 'Responsiveness (INP)', D ), __( 'Delay after a tap, click or key press.', D ) ],
			[ 'cls', __( 'Visual stability (CLS)', D ), __( 'How much the page jumps while loading.', D ) ]
		];
		content.appendChild( SA.card( __( 'Page speed from real visitors', D ), [
			h( 'div', { class: 'sa-vitals' }, metrics.map( function ( m ) {
				var all = ( v[ m[ 0 ] ] && v[ m[ 0 ] ].all ) || {};
				var phone = ( v[ m[ 0 ] ] && v[ m[ 0 ] ].mobile ) || {};
				var desk = ( v[ m[ 0 ] ] && v[ m[ 0 ] ].desktop ) || {};
				var split = [];
				if ( null !== phone.p75 && undefined !== phone.p75 ) {
					split.push( SA.sprintf( __( 'Phones: %s', D ), vitalValue( m[ 0 ], phone.p75 ) ) );
				}
				if ( null !== desk.p75 && undefined !== desk.p75 ) {
					split.push( SA.sprintf( __( 'Desktops: %s', D ), vitalValue( m[ 0 ], desk.p75 ) ) );
				}
				return h( 'div', { class: 'sa-vital' },
					h( 'span', { class: 'sa-muted' }, m[ 1 ] ),
					h( 'strong', {}, vitalValue( m[ 0 ], all.p75 ) ),
					vitalBadge( m[ 0 ], all.p75 ),
					h( 'p', { class: 'sa-help' }, m[ 2 ] ),
					split.length ? h( 'p', { class: 'sa-help' }, split.join( ', ' ) ) : null
				);
			} ) ),
			h( 'p', { class: 'sa-help' }, __( 'The value 75% of page loads are faster than, the same measure search engines use.', D ) )
		] ) );

		if ( v.slow_pages && v.slow_pages.length ) {
			content.appendChild( SA.card( __( 'Slowest pages', D ), SA.table( 'page', v.slow_pages.map( function ( r ) {
				return { label: r.label, lcp: +r.lcp, loads: +r.loads };
			} ), [
				{ key: 'lcp', label: __( 'Avg. loading', D ), value: function ( r ) {
					return r.lcp;
				}, format: function ( r ) {
					return vitalValue( 'lcp', r.lcp );
				} },
				{ key: 'loads', label: __( 'Page loads', D ), value: function ( r ) {
					return r.loads;
				} }
			], { csvName: 'slowest-pages' } ) ) );
		}

		content.appendChild( SA.card( __( 'Engagement by page', D ), SA.table( 'page', d.pages.rows, [ COL.pageviews, COL.avgTime, COL.scroll ], { csvName: 'engagement-pages' } ) ) );
	};
}() );
