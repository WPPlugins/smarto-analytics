/**
 * Smarto Analytics dashboard: Realtime screen (last 30 minutes, refreshed every 30 seconds).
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

	SA.screens.realtime = function () {
		var wrap = h( 'div', {} );
		SA.els.content.innerHTML = '';
		SA.els.content.appendChild( wrap );

		function draw( d ) {
			SA.destroyCharts();
			wrap.innerHTML = '';
			wrap.appendChild( h( 'div', { class: 'sa-kpis' },
				SA.kpi( __( 'Online now', D ), num( d.online ) ),
				SA.kpi( __( 'Visitors, last 30 minutes', D ), num( d.visitors ) ),
				SA.kpi( __( 'Pageviews, last 30 minutes', D ), num( d.views ) )
			) );
			var barEl = h( 'div', {} );
			wrap.appendChild( SA.card( __( 'Pageviews per minute', D ), barEl ) );
			SA.chart( 'bars', barEl, {
				labels: d.minutes.map( function ( v, i ) {
					return SA.sprintf( __( '%d min ago', D ), 30 - i );
				} ),
				series: [ { name: __( 'Pageviews', D ), values: d.minutes } ]
			}, { label: __( 'Pageviews per minute', D ), height: 180 } );

			wrap.appendChild( h( 'div', { class: 'sa-grid' },
				SA.card( __( 'Pages now', D ), SA.table( 'page', d.pages, [ SA.COL.pageviews ], { csvName: 'realtime-pages' } ) ),
				SA.card( __( 'Sources now', D ), SA.table( 'channel', d.sources.map( function ( r ) {
					return { label: r.label, visits: r.visits };
				} ), [ SA.COL.visits ], { csvName: 'realtime-sources', labelCell: function ( r ) {
					return ( SA.boot.channels && SA.boot.channels[ r.label ] ) || r.label;
				} } ) )
			) );

			var recent = d.recent || [];
			wrap.appendChild( SA.card( __( 'Latest visits', D ), recent.length ? h( 'div', { class: 'sa-table-wrap' }, h( 'table', { class: 'sa-table' },
				h( 'thead', {}, h( 'tr', {},
					h( 'th', { scope: 'col' }, __( 'Pages', D ) ),
					h( 'th', { scope: 'col' }, __( 'Source', D ) ),
					h( 'th', { scope: 'col' }, __( 'Country', D ) ),
					h( 'th', { scope: 'col' }, __( 'Device', D ) ),
					h( 'th', { scope: 'col' }, __( 'Pageviews', D ) )
				) ),
				h( 'tbody', {}, recent.map( function ( v ) {
					return h( 'tr', {},
						h( 'td', {}, h( 'span', { class: 'sa-cell-main' }, v.exit_path ), v.entry_path !== v.exit_path ? h( 'span', { class: 'sa-cell-sub' }, SA.sprintf( __( 'Landed on %s', D ), v.entry_path ) ) : null ),
						h( 'td', {}, v.ai || v.referrer_host || SA.labelFor( 'channel', v.channel ) ),
						h( 'td', {}, SA.countryName( v.country ) ),
						h( 'td', {}, SA.labelFor( 'device', v.device ) + ', ' + v.browser ),
						h( 'td', {}, num( v.pageviews ) )
					);
				} ) )
			) ) : SA.emptyState( __( 'Nobody in the last 30 minutes.', D ) ) ) );
		}

		function tick() {
			if ( 'realtime' !== SA.state.screen || document.hidden ) {
				return;
			}
			SA.apiFetch( { path: '/smarto-analytics/v1/realtime' } ).then( function ( d ) {
				if ( 'realtime' === SA.state.screen ) {
					draw( d );
					SA.setLive( d.online );
				}
			} ).catch( function () {} );
		}

		var timer = setInterval( tick, 30000 );
		SA.timers.push( timer );
		tick();
	};
}() );
