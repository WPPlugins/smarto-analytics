/**
 * Smarto Analytics dashboard: Content screen (views by author, content type,
 * category, tag and how long ago it was published).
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

	/** Tab => filter key, so clicking a row filters every report by it. */
	var FILTER_FOR = {
		author: 'post_author',
		type: 'post_type',
		category: 'post_cat',
		tag: 'post_tag'
	};

	var posts = { key: 'posts', sortKey: 'posts', label: __( 'Posts', D ), value: function ( r ) {
		return +r.posts || 0;
	} };
	var perPost = { key: 'perPost', sortKey: 'per_post', label: __( 'Views per post', D ), value: function ( r ) {
		return r.posts ? r.pageviews / r.posts : 0;
	}, format: function ( r ) {
		return r.posts ? SA.num( Math.round( r.pageviews / r.posts ) ) : '-';
	} };
	var views = { key: 'pageviews', sortKey: 'pageviews', label: __( 'Views', D ), value: function ( r ) {
		return +r.pageviews || 0;
	} };

	SA.screens.content = function ( d ) {
		var key = FILTER_FOR[ d.tab ];
		// Names seen here also label the filter chips.
		if ( key ) {
			d.table.rows.forEach( function ( r ) {
				if ( r.title ) {
					SA.NAMES[ key ][ r.label ] = r.title;
				}
			} );
		}

		SA.tableScreen( d, {
			title: __( 'Content', D ),
			tabs: [
				[ 'author', __( 'Authors', D ) ],
				[ 'type', __( 'Content types', D ) ],
				[ 'category', __( 'Categories', D ) ],
				[ 'tag', __( 'Tags', D ) ],
				[ 'age', __( 'Post age', D ) ]
			],
			counts: d.counts,
			dimFor: function ( tab ) {
				return 'content_' + tab;
			},
			columns: function () {
				return [ views, posts, perPost, COL.avgTime, COL.scroll ];
			},
			labelHeader: function ( tab ) {
				return { author: __( 'Author', D ), type: __( 'Content type', D ), category: __( 'Category', D ), tag: __( 'Tag', D ), age: __( 'Published', D ) }[ tab ];
			},
			labelCell: function ( r ) {
				var name = r.title || r.label;
				var main = key ? h( 'button', {
					type: 'button',
					class: 'sa-link',
					title: __( 'Filter by this', D ),
					onclick: function () {
						SA.addFilter( key, r.label );
					}
				}, name ) : h( 'span', {}, name );
				return [ h( 'span', { class: 'sa-cell-main' }, main ) ];
			},
			empty: __( 'No views of posts or pages in this period.', D )
		} );

		SA.els.content.appendChild( h( 'p', { class: 'sa-help' }, __( 'Views of single posts, pages and products, grouped by what they are now: a post that moved to another category takes its earlier views with it. A post in two categories counts in both. Archive pages and the home page are not part of these groups.', D ) ) );
	};
}() );
