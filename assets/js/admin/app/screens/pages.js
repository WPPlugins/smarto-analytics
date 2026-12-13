/**
 * Smarto Analytics dashboard: Pages screen (all pages, landing pages, exit pages).
 */
( function () {
	'use strict';

	var SA = window.SmartoAnalyticsApp;
	if ( ! SA ) {
		return;
	}
	var __ = SA.__;
	var D = SA.D;
	var COL = SA.COL;

	SA.screens.pages = function ( d ) {
		SA.tableScreen( d, {
			title: __( 'Pages', D ),
			tabs: [
				[ 'page', __( 'All pages', D ) ],
				[ 'entry', __( 'Landing pages', D ) ],
				[ 'exit', __( 'Exit pages', D ) ]
			],
			dimFor: function ( tab ) {
				return tab;
			},
			columns: function ( tab ) {
				if ( 'page' === tab ) {
					return [ COL.pageviews, COL.visitors, COL.entrances, COL.exits, COL.exitRate, COL.avgTime, COL.scroll ];
				}
				return [ COL.visits, COL.bounce, COL.avgVisit ];
			}
		} );
	};
}() );
