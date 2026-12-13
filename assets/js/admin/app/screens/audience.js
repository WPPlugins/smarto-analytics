/**
 * Smarto Analytics dashboard: Audience screen (countries, devices, new and returning).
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

	SA.screens.audience = function ( d ) {
		var content = SA.els.content;
		content.appendChild( SA.card( __( 'Countries', D ), SA.table( 'country', d.country.rows, [ COL.visits, COL.visitors, COL.bounce ], { csvName: 'countries' } ) ) );
		content.appendChild( h( 'div', { class: 'sa-grid' },
			SA.donut( __( 'New and returning', D ), 'returning', d.returning ),
			SA.donut( __( 'Devices', D ), 'device', d.device ),
			SA.donut( __( 'Signed in', D ), 'logged_in', d.logged_in ),
			SA.card( __( 'Browsers', D ), SA.topList( 'browser', d.browser, 'visits', 10 ) ),
			SA.card( __( 'Operating systems', D ), SA.topList( 'os', d.os, 'visits', 10 ) ),
			SA.card( __( 'Screen sizes', D ), SA.topList( 'screen', d.screen, 'visits', 10 ) ),
			SA.card( __( 'Browser languages', D ), SA.topList( 'language', d.language, 'visits', 10 ) )
		) );
		content.appendChild( h( 'p', { class: 'sa-help' }, SA.boot.consent ?
			__( 'Visitors who gave statistics consent are recognized when they come back on another day. Everyone else is recognized again only on the same day.', D ) :
			__( 'Without cookies, a visitor is recognized again only on the same day. Turn on consent mode in Settings to recognize visitors who allow statistics on later days too.', D )
		) );
	};
}() );
