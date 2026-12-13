/**
 * Smarto Analytics dashboard: Sources screen (channels, referrers, search, social, UTM).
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

	SA.screens.sources = function ( d ) {
		SA.els.content.appendChild( SA.trendChart( __( 'Visits by channel', D ), d.trend, {
			stacked: true,
			nameFor: function ( name ) {
				return SA.labelFor( 'channel', name );
			}
		} ) );
		SA.tableScreen( d, {
			title: __( 'Sources', D ),
			tabs: [
				[ 'channel', __( 'Channels', D ) ],
				[ 'referrer', __( 'Referrers', D ) ],
				[ 'search', __( 'Search engines', D ) ],
				[ 'social', __( 'Social networks', D ) ],
				[ 'utm_source', __( 'UTM source', D ) ],
				[ 'utm_medium', __( 'UTM medium', D ) ],
				[ 'utm_campaign', __( 'UTM campaign', D ) ],
				[ 'utm_term', __( 'UTM term', D ) ],
				[ 'utm_content', __( 'UTM content', D ) ]
			],
			dimFor: function ( tab ) {
				return tab;
			},
			columns: function () {
				return [ COL.visits, COL.visitors, COL.bounce, COL.avgVisit ];
			}
		} );
	};
}() );
