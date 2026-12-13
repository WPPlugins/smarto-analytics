/**
 * Smarto Analytics dashboard: Bots screen (everything that was left out of the counts).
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

	SA.screens.bots = function ( d ) {
		var content = SA.els.content;
		var total = d.by_kind.reduce( function ( sum, r ) {
			return sum + ( +r.hits );
		}, 0 );
		var ai = d.by_kind.reduce( function ( sum, r ) {
			return sum + ( 0 === r.label.indexOf( 'ai_' ) ? +r.hits : 0 );
		}, 0 );
		content.appendChild( h( 'div', { class: 'sa-kpis' },
			SA.kpi( __( 'Bot requests left out', D ), num( total ) ),
			SA.kpi( __( 'From AI crawlers and fetchers', D ), num( ai ) ),
			SA.kpi( __( 'Bots per 100 pageviews', D ), d.pageviews ? Math.round( ( 100 * total ) / d.pageviews ) : '-' )
		) );
		content.appendChild( h( 'p', { class: 'sa-help' }, __( 'Bots are never counted as visitors. Pages served from a page cache are not seen by WordPress, so crawler counts are a minimum. Filters do not apply here.', D ) ) );
		content.appendChild( h( 'div', { class: 'sa-grid' },
			SA.donut( __( 'What kind of bots', D ), 'kind', { rows: d.by_kind.map( function ( r ) {
				return { label: r.label, visits: +r.hits };
			} ) } ),
			SA.trendChart( __( 'Bot requests over time', D ), d.trend, {
				stacked: true,
				nameFor: function ( name ) {
					return SA.labelFor( 'kind', name );
				}
			} )
		) );
		content.appendChild( SA.card( __( 'Bots by name', D ), SA.table( 'bot', d.by_name.map( function ( r ) {
			return { label: r.label, kind: r.kind, hits: +r.hits };
		} ), [ { key: 'hits', label: __( 'Requests', D ), value: function ( r ) {
			return r.hits;
		} } ], {
			csvName: 'bots',
			labelCell: function ( r ) {
				return [ h( 'span', { class: 'sa-cell-main' }, r.label ), h( 'span', { class: 'sa-cell-sub' }, SA.labelFor( 'kind', r.kind ) ) ];
			},
			empty: __( 'No bots seen in this period.', D )
		} ) ) );
	};
}() );
