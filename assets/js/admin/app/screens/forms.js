/**
 * Smarto Analytics dashboard: Forms screen (views, starts, submissions,
 * conversion rate and abandonment per form, and where submissions come from).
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

	function count( key, label ) {
		return { key: key, label: label, value: function ( r ) {
			return +r[ key ] || 0;
		} };
	}

	SA.screens.forms = function ( d ) {
		var content = SA.els.content;
		var forms = d.forms || [];
		var totals = forms.reduce( function ( t, f ) {
			t.views += f.views;
			t.starts += f.starts;
			t.submissions += f.submissions;
			t.visits += f.visits;
			return t;
		}, { views: 0, starts: 0, submissions: 0, visits: 0 } );

		content.appendChild( h( 'div', { class: 'sa-kpis' },
			SA.kpi( __( 'Form views', D ), num( totals.views ) ),
			SA.kpi( __( 'Started', D ), num( totals.starts ) ),
			SA.kpi( __( 'Submissions', D ), num( totals.submissions ) ),
			SA.kpi( __( 'Conversion rate', D ), SA.pct( totals.visits, totals.views, 1 ), null, { title: __( 'Visits that sent a form, out of visits that saw one.', D ) } )
		) );

		content.appendChild( SA.card( __( 'Forms', D ), SA.table( 'form', forms, [
			count( 'submissions', __( 'Submissions', D ) ),
			count( 'views', __( 'Views', D ) ),
			count( 'starts', __( 'Started', D ) ),
			{ key: 'rate', label: __( 'Conversion rate', D ), value: function ( r ) {
				return r.views ? r.visits / r.views : 0;
			}, format: function ( r ) {
				return r.views ? SA.pct( r.visits, r.views, 1 ) : '-';
			} },
			{ key: 'abandon', label: __( 'Abandoned', D ), value: function ( r ) {
				return r.starts ? ( r.starts - Math.min( r.starts, r.finished ) ) / r.starts : 0;
			}, format: function ( r ) {
				return r.starts ? SA.pct( r.starts - Math.min( r.starts, r.finished ), r.starts, 0 ) : '-';
			} }
		], {
			labelHeader: __( 'Form', D ),
			csvName: 'forms',
			labelCell: function ( r ) {
				return [ h( 'span', { class: 'sa-cell-main' }, r.title ), h( 'span', { class: 'sa-cell-sub' }, r.plugin ) ];
			},
			empty: __( 'No form views or submissions in this period. Supported form plugins are listed in Settings, Events.', D )
		} ) ) );
		content.appendChild( h( 'p', { class: 'sa-help' }, __( 'A view counts when half the form is on screen; started means someone typed in it; abandoned means started but not sent in the same visit.', D ) ) );

		content.appendChild( SA.trendChart( __( 'Submissions over time', D ), d.trend, {
			nameFor: function () {
				return __( 'Submissions', D );
			}
		} ) );
		content.appendChild( h( 'div', { class: 'sa-grid' },
			SA.card( __( 'Submissions by channel', D ), SA.table( 'channel', d.channels || [], [ count( 'submissions', __( 'Submissions', D ) ) ], { csvName: 'forms-channels' } ) ),
			SA.card( __( 'Submissions by landing page', D ), SA.table( 'entry', d.landing || [], [ count( 'submissions', __( 'Submissions', D ) ) ], { labelHeader: __( 'Landing page', D ), csvName: 'forms-landing' } ) )
		) );
	};
}() );
