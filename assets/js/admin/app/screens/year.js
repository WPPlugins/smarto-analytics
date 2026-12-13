/**
 * Smarto Analytics dashboard: Year in Review (one calendar year, compared
 * with the same days of the year before).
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

	function change( now, before, invert ) {
		if ( ! before ) {
			return now ? h( 'span', { class: 'sa-delta is-up' }, __( 'new', D ) ) : null;
		}
		var rounded = Math.round( ( ( now - before ) / before ) * 100 );
		var good = invert ? rounded < 0 : rounded > 0;
		return h( 'span', { class: 'sa-delta ' + ( 0 === rounded ? 'is-flat' : good ? 'is-up' : 'is-down' ), title: __( 'Compared with the same days of the year before', D ) }, ( rounded > 0 ? '+' : '' ) + rounded + '%' );
	}

	function utc( ymd ) {
		var p = String( ymd ).split( '-' );
		return new Date( Date.UTC( +p[ 0 ], +p[ 1 ] - 1, +p[ 2 ] ) );
	}

	function monthName( ymd ) {
		return utc( ymd ).toLocaleDateString( SA.locale, { month: 'long', timeZone: 'UTC' } );
	}

	function dayName( ymd ) {
		return utc( ymd ).toLocaleDateString( SA.locale, { weekday: 'long', month: 'long', day: 'numeric', timeZone: 'UTC' } );
	}

	function weekdayName( day ) {
		// 1 January 2023 was a Sunday.
		return new Date( Date.UTC( 2023, 0, 1 + day ) ).toLocaleDateString( SA.locale, { weekday: 'long', timeZone: 'UTC' } );
	}

	function highlights( d ) {
		var t = d.totals;
		var b = d.busiest;
		var items = [];
		if ( t.visitors ) {
			items.push( SA.sprintf( __( '%1$s visitors came to your site, viewing %2$s pages.', D ), num( t.visitors ), num( t.pageviews ) ) );
		}
		if ( b.month ) {
			items.push( SA.sprintf( __( 'Your busiest month was %1$s, with %2$s visitors.', D ), monthName( b.month.label ), num( b.month.visitors ) ) );
		}
		if ( b.day ) {
			items.push( SA.sprintf( __( 'Your busiest day was %1$s, with %2$s visitors.', D ), dayName( b.day.date ), num( b.day.visitors ) ) );
		}
		if ( b.weekday ) {
			items.push( SA.sprintf( __( 'Most visitors came on %s.', D ), weekdayName( b.weekday.day ) ) );
		}
		if ( d.newPosts && d.newPosts.length ) {
			items.push( SA.sprintf( __( 'Your most read new post was "%1$s", with %2$s views.', D ), d.newPosts[ 0 ].title, num( d.newPosts[ 0 ].pageviews ) ) );
		}
		if ( d.countries && d.countries.total ) {
			items.push( SA.sprintf( SA._n( 'Visitors came from %s country.', 'Visitors came from %s countries.', d.countries.total, D ), num( d.countries.total ) ) );
		}
		if ( d.previous && d.previous.visitors && t.visitors ) {
			var diff = Math.round( ( ( t.visitors - d.previous.visitors ) / d.previous.visitors ) * 100 );
			items.push( diff >= 0 ? SA.sprintf( __( 'That is %d%% more visitors than the same days of %d.', D ), diff, d.year - 1 ) : SA.sprintf( __( 'That is %d%% fewer visitors than the same days of %d.', D ), -diff, d.year - 1 ) );
		}
		return items;
	}

	SA.screens.year = function ( d ) {
		var content = SA.els.content;
		var t = d.totals;
		var p = d.previous || {};

		if ( d.years.length > 1 ) {
			content.appendChild( SA.tabs( d.years.map( function ( y ) {
				return [ String( y ), String( y ) ];
			} ), String( d.year ), function ( next ) {
				state.tabs.year = next;
				SA.load();
			} ) );
		}
		content.appendChild( h( 'div', { class: 'sa-year-head' },
			h( 'h2', {}, SA.sprintf( __( '%d in review', D ), d.year ) ),
			d.partial ? h( 'p', { class: 'sa-muted' }, SA.sprintf( __( 'So far this year, through %s. Changes compare with the same days of last year.', D ), SA.shortDate( d.to ) ) ) : h( 'p', { class: 'sa-muted' }, SA.sprintf( __( 'Changes compare with %d.', D ), d.year - 1 ) )
		) );

		content.appendChild( h( 'div', { class: 'sa-kpis' },
			SA.kpi( __( 'Visitors', D ), num( t.visitors ), change( t.visitors, p.visitors ) ),
			SA.kpi( __( 'Visits', D ), num( t.visits ), change( t.visits, p.visits ) ),
			SA.kpi( __( 'Pageviews', D ), num( t.pageviews ), change( t.pageviews, p.pageviews ) ),
			SA.kpi( __( 'Avg. visit', D ), SA.duration( t.visits ? t.duration / t.visits : 0 ), change( t.visits ? t.duration / t.visits : 0, p.visits ? p.duration / p.visits : 0 ) )
		) );

		if ( ! t.pageviews ) {
			content.appendChild( h( 'div', { class: 'sa-notice' }, h( 'p', {}, __( 'No visits were counted in this year.', D ) ) ) );
			return;
		}

		var items = highlights( d );
		content.appendChild( SA.card( __( 'Highlights', D ), h( 'ul', { class: 'sa-year-highlights' }, items.map( function ( text ) {
			return h( 'li', {}, text );
		} ) ), { span: true } ) );

		var chartEl = h( 'div', {} );
		content.appendChild( SA.card( __( 'Visitors by month', D ), chartEl ) );
		SA.chart( 'line', chartEl, {
			labels: d.months.labels.map( function ( label ) {
				return SA.bucketLabel( label, 'month' );
			} ),
			series: [
				{ name: __( 'Visitors', D ), values: d.months.visitors, area: true },
				{ name: __( 'Pageviews', D ), values: d.months.pageviews }
			]
		}, { label: __( 'Visitors by month', D ), height: 260, bars: true } );

		var newPosts = SA.table( 'post', d.newPosts.map( function ( r ) {
			return Object.assign( {}, r, { title: r.title || '#' + r.label } );
		} ), [ SA.COL.pageviews ], {
			labelHeader: __( 'Post', D ),
			csvName: 'year-new-posts',
			labelCell: function ( r ) {
				return [ h( 'span', { class: 'sa-cell-main' }, h( 'a', { href: r.url, target: '_blank', rel: 'noopener noreferrer' }, r.title ) ), h( 'span', { class: 'sa-cell-sub' }, r.type + ', ' + SA.shortDate( r.published ) ) ];
			},
			empty: __( 'No posts first published this year have views yet.', D )
		} );

		content.appendChild( h( 'div', { class: 'sa-grid' },
			SA.card( __( 'Top pages', D ), SA.topList( 'page', d.pages, 'pageviews', 10 ) ),
			SA.card( __( 'Best new posts', D ), newPosts ),
			SA.donut( __( 'Channels', D ), 'channel', d.channels ),
			SA.card( __( 'Top referrers', D ), SA.topList( 'referrer', d.referrers, 'visits' ) ),
			SA.card( __( 'Countries', D ), SA.topList( 'country', d.countries, 'visits' ) ),
			SA.donut( __( 'Devices', D ), 'device', d.devices )
		) );
		content.appendChild( h( 'p', { class: 'sa-help' }, __( 'Tip: use Export to save this review as a PDF or an Excel file.', D ) ) );
	};
}() );
