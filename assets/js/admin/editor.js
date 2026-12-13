/**
 * Smarto Analytics: block editor sidebar panel with the post's views.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var PluginPanel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	var D = 'smarto-analytics';

	if ( ! PluginPanel ) {
		return;
	}

	function Panel() {
		var postId = wp.data.select( 'core/editor' ).getCurrentPostId();
		var status = wp.data.select( 'core/editor' ).getEditedPostAttribute( 'status' );
		var state = useState( null );
		var data = state[ 0 ];
		var setData = state[ 1 ];
		var errState = useState( '' );

		useEffect( function () {
			if ( ! postId || 'publish' !== status ) {
				return;
			}
			wp.apiFetch( { path: '/smarto-analytics/v1/post/' + postId } ).then( setData ).catch( function () {
				errState[ 1 ]( __( 'Stats could not be loaded.', D ) );
			} );
		}, [ postId, status ] );

		if ( 'publish' !== status ) {
			return el( 'p', {}, __( 'Views appear here once the post is published.', D ) );
		}
		if ( errState[ 0 ] ) {
			return el( 'p', {}, errState[ 0 ] );
		}
		if ( ! data ) {
			return el( 'p', {}, __( 'Loading...', D ) );
		}

		var fmt = new Intl.NumberFormat( document.documentElement.lang || 'en' );
		var rows = [
			[ __( 'Today', D ), data.today ],
			[ __( 'Last 7 days', D ), data.week ],
			[ __( 'Last 30 days', D ), data.month ]
		];

		return el( 'div', {},
			el( 'table', { style: { width: '100%', borderCollapse: 'collapse' } },
				el( 'tbody', {}, rows.map( function ( r ) {
					return el( 'tr', { key: r[ 0 ] },
						el( 'td', { style: { padding: '4px 0' } }, r[ 0 ] ),
						el( 'td', { style: { padding: '4px 0', textAlign: 'right', fontWeight: 600 } }, fmt.format( r[ 1 ] ) )
					);
				} ) )
			),
			data.sources && data.sources.length ? el( 'div', { style: { marginTop: '12px' } },
				el( 'strong', {}, __( 'Top referrers, 30 days', D ) ),
				el( 'ul', { style: { margin: '6px 0 0' } }, data.sources.map( function ( s ) {
					return el( 'li', { key: s.label, style: { display: 'flex', justifyContent: 'space-between' } },
						el( 'span', {}, s.label ),
						el( 'span', {}, fmt.format( s.visits ) )
					);
				} ) )
			) : null,
			el( 'p', { style: { marginTop: '12px' } }, el( 'a', { href: data.url }, __( 'Open full stats', D ) ) ),
			el( 'p', { style: { color: '#757575', fontSize: '12px' } }, sprintf( __( 'Pageviews of %s.', D ), data.path ) )
		);
	}

	wp.plugins.registerPlugin( 'smarto-analytics-panel', {
		render: function () {
			return el( PluginPanel, { name: 'smarto-analytics-panel', title: __( 'Views', D ), icon: 'chart-area' }, el( Panel ) );
		}
	} );
}( window.wp ) );
