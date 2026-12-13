/**
 * Smarto Analytics dashboard: Events screen (clicks, downloads, contact links, forms, 404, search).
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

	/** What the detail under a label means per event type. */
	function detailText( tab, detail ) {
		if ( ! detail ) {
			return '';
		}
		if ( '404' === tab ) {
			return SA.sprintf( __( 'Linked from %s', D ), detail );
		}
		if ( 'form' === tab ) {
			return '';
		}
		return detail;
	}

	SA.screens.events = function ( d ) {
		SA.tableScreen( d, {
			title: __( 'Events', D ),
			tabs: Object.keys( SA.EVENT_LABELS ).map( function ( key ) {
				return [ key, SA.EVENT_LABELS[ key ] ];
			} ),
			counts: d.counts,
			dimFor: function ( tab ) {
				return 'ev_' + tab;
			},
			columns: function () {
				return [ SA.COL.events, SA.COL.visits ];
			},
			labelCell: function ( r ) {
				var sub = detailText( d.tab, r.detail );
				return [ h( 'span', { class: 'sa-cell-main' }, r.label ), sub ? h( 'span', { class: 'sa-cell-sub' }, sub ) : null ];
			},
			empty: 'media' === d.tab ? __( 'No video or audio plays in this period. Plays of your own players and of YouTube, Vimeo and similar embeds are counted.', D ) : 'form' === d.tab ? __( 'No form submissions yet. Supported form plugins are listed in Settings, Events.', D ) : __( 'Nothing recorded in this period.', D )
		} );
	};
}() );
