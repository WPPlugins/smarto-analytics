/**
 * Smarto Analytics dashboard: AI traffic screen (assistants, AI crawlers, llms.txt).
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
	var COL = SA.COL;

	function requests() {
		return { key: 'hits', sortKey: 'hits', label: __( 'Requests', D ), value: function ( r ) {
			return r.hits;
		} };
	}

	SA.screens.ai = function ( d ) {
		var share = d.share;
		var content = SA.els.content;
		content.appendChild( h( 'div', { class: 'sa-kpis' },
			SA.kpi( __( 'Visits from AI assistants', D ), num( share.ai ) ),
			SA.kpi( __( 'Share of all visits', D ), SA.pct( share.ai, share.total ) ),
			SA.kpi( __( 'Assistants sending visitors', D ), num( d.assistants.total ) ),
			SA.kpi( __( 'AI crawler requests', D ), num( d.crawlers.reduce( function ( sum, r ) {
				return sum + ( +r.hits );
			}, 0 ) ) )
		) );
		content.appendChild( h( 'div', { class: 'sa-grid' },
			SA.donut( __( 'Assistants', D ), 'ai', d.assistants ),
			SA.trendChart( __( 'AI visits over time', D ), d.trend, {} )
		) );
		content.appendChild( SA.card( __( 'Pages AI assistants send people to', D ), SA.table( 'ai_page', d.pages.rows, [ COL.visits, COL.bounce, COL.avgVisit ], {
			labelHeader: __( 'Landing page', D ),
			csvName: 'ai-pages',
			empty: __( 'No visits from AI assistants in this period.', D )
		} ) ) );

		content.appendChild( h( 'div', { class: 'sa-grid' },
			SA.card( __( 'AI crawlers and fetchers', D ), SA.table( 'bot', d.crawlers.map( function ( r ) {
				return { label: r.label, kind: r.kind, hits: +r.hits };
			} ), [ requests() ], {
				csvName: 'ai-crawlers',
				labelCell: function ( r ) {
					return [ h( 'span', { class: 'sa-cell-main' }, r.label ), h( 'span', { class: 'sa-cell-sub' }, SA.labelFor( 'kind', r.kind ) ) ];
				},
				empty: __( 'No AI crawlers seen in this period. Pages served from a page cache are not seen by WordPress, so these counts are a minimum.', D )
			} ) ),
			SA.card( __( 'Pages AI crawlers read', D ), SA.table( 'bot', d.readPages.map( function ( r ) {
				return { label: r.label, hits: +r.hits, top: r.top, bots: +r.bots };
			} ), [ requests() ], {
				csvName: 'ai-crawled-pages',
				labelCell: function ( r ) {
					return [ h( 'span', { class: 'sa-cell-main' }, r.label ), h( 'span', { class: 'sa-cell-sub' }, SA.sprintf( SA._n( '%1$d crawler, mostly %2$s', '%1$d crawlers, mostly %2$s', r.bots, D ), r.bots, r.top ) ) ];
				}
			} ) )
		) );
		if ( d.llms && d.llms.length ) {
			content.appendChild( SA.card( __( 'llms.txt readers', D ), SA.table( 'bot', d.llms.map( function ( r ) {
				return { label: r.label, path: r.path, hits: +r.hits };
			} ), [ requests() ], {
				csvName: 'llms-readers',
				labelCell: function ( r ) {
					return [ h( 'span', { class: 'sa-cell-main' }, r.label ), h( 'span', { class: 'sa-cell-sub' }, r.path ) ];
				}
			} ) ) );
		}
	};
}() );
