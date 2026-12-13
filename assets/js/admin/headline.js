/**
 * Smarto Analytics: headline check in the block editor sidebar.
 *
 * Scores the post title with simple, local checks (length, words, numbers,
 * strong words, the kind of headline). Nothing is sent anywhere.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data ) {
		return;
	}

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var useSelect = wp.data.useSelect;
	var PluginPanel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	var D = 'smarto-analytics';
	var ENGLISH = !! ( window.smartoAnalyticsHeadline && window.smartoAnalyticsHeadline.english );

	if ( ! PluginPanel || ! useSelect ) {
		return;
	}

	// Words that make people feel something or promise a result.
	var STRONG = ( 'amazing best better biggest boost breakthrough brilliant easy effortless essential exclusive fast faster fastest free genius guaranteed hidden honest huge incredible insider instantly little-known love lucky mistakes must never new perfect powerful proven quick quickly rare remarkable revealed save secret secrets shocking simple smart smarter stop stunning success surprising surprisingly terrible top ultimate unbelievable unusual urgent useful warning winning wonderful worst wrong you your' ).split( ' ' );
	var FILLER = ( 'very really just actually basically simply literally totally quite rather somewhat' ).split( ' ' );
	var STARTS = ( 'how why what when which who where should can is are do does' ).split( ' ' );
	var KINDS = ( 'guide tips ways steps reasons ideas examples lessons mistakes checklist tutorial review vs versus' ).split( ' ' );

	function words( title ) {
		return title.toLowerCase().replace( /[^\p{L}\p{N}\s'-]/gu, ' ' ).split( /\s+/ ).filter( Boolean );
	}

	/** Each check: points earned, points possible, and a tip when it is not met. */
	function analyze( title ) {
		var list = words( title );
		var length = Array.from( title ).length;
		var checks = [];

		var lengthPoints = length >= 40 && length <= 65 ? 25 : ( length >= 30 && length <= 75 ? 12 : 0 );
		checks.push( { label: __( 'Length', D ), points: lengthPoints, max: 25, detail: sprintf( __( '%d characters', D ), length ),
			tip: length < 40 ? __( 'A little short. Titles of 40 to 65 characters say more and still fit in search results.', D ) : __( 'Search results cut titles at about 60 characters. Keep the main point at the start.', D ) } );

		var count = list.length;
		checks.push( { label: __( 'Words', D ), points: count >= 6 && count <= 13 ? 15 : ( count >= 4 && count <= 16 ? 7 : 0 ), max: 15, detail: sprintf( __( '%d words', D ), count ),
			tip: count < 6 ? __( 'Most clear headlines have 6 to 13 words.', D ) : __( 'Try to say it in 13 words or fewer.', D ) } );

		checks.push( { label: __( 'Number', D ), points: /\d/.test( title ) ? 10 : 0, max: 10, detail: /\d/.test( title ) ? __( 'Has a number', D ) : __( 'No number', D ),
			tip: __( 'A number, like "7 ways" or "in 2026", tells readers exactly what they get.', D ) } );

		var shouting = ( title.match( /\b[A-Z]{4,}\b/g ) || [] ).length > 1 || /[!?]{2,}/.test( title );
		checks.push( { label: __( 'Calm tone', D ), points: shouting ? 0 : 10, max: 10, detail: shouting ? __( 'Capitals or !! found', D ) : __( 'No shouting', D ),
			tip: __( 'Words in capitals and "!!" look like spam. Use them once at most.', D ) } );

		if ( ENGLISH ) {
			var strong = list.filter( function ( w ) {
				return -1 !== STRONG.indexOf( w );
			} );
			checks.push( { label: __( 'Strong words', D ), points: strong.length ? 15 : 0, max: 15, detail: strong.length ? strong.slice( 0, 3 ).join( ', ' ) : __( 'None', D ),
				tip: __( 'Add a word that promises a result or sparks interest, like "easy", "proven", "mistakes" or "you".', D ) } );

			var kind = -1 !== STARTS.indexOf( list[ 0 ] ) || /\?\s*$/.test( title ) || list.some( function ( w ) {
				return -1 !== KINDS.indexOf( w );
			} );
			checks.push( { label: __( 'Clear kind', D ), points: kind ? 10 : 0, max: 10, detail: kind ? __( 'Question, how-to or list', D ) : __( 'Not clear yet', D ),
				tip: __( 'Readers click more when they know what kind of post it is: a how-to, a question, a list, a guide or a review.', D ) } );

			var filler = list.filter( function ( w ) {
				return -1 !== FILLER.indexOf( w );
			} );
			checks.push( { label: __( 'No filler', D ), points: filler.length ? 0 : 15, max: 15, detail: filler.length ? filler.join( ', ' ) : __( 'None', D ),
				tip: __( 'Words like "very", "really" and "just" add length without meaning. Remove them.', D ) } );
		}
		var got = checks.reduce( function ( s, c ) {
			return s + c.points;
		}, 0 );
		var max = checks.reduce( function ( s, c ) {
			return s + c.max;
		}, 0 );
		return { score: Math.round( ( 100 * got ) / max ), checks: checks, length: length };
	}

	// Plugin colors: good, fair, needs work.
	var COLORS = { good: '#237556', fair: '#8f5e06', poor: '#c13c22' };

	function Panel() {
		var title = useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'title' ) || '';
		}, [] );
		var text = String( title ).trim();
		if ( ! text ) {
			return el( 'p', {}, __( 'Write a title to see its score.', D ) );
		}
		var result = analyze( text );
		var band = result.score >= 70 ? 'good' : ( result.score >= 40 ? 'fair' : 'poor' );
		var bandText = { good: __( 'Good', D ), fair: __( 'Fair', D ), poor: __( 'Needs work', D ) }[ band ];
		var preview = Array.from( text ).length > 60 ? Array.from( text ).slice( 0, 57 ).join( '' ).trim() + '...' : text;

		return el( 'div', {},
			el( 'p', { style: { display: 'flex', alignItems: 'baseline', gap: '8px', margin: '0 0 8px' } },
				el( 'strong', { style: { fontSize: '28px', lineHeight: '1', color: COLORS[ band ] } }, String( result.score ) ),
				el( 'span', { style: { color: COLORS[ band ], fontWeight: '600' } }, bandText ),
				el( 'span', { className: 'screen-reader-text' }, __( 'out of 100', D ) )
			),
			el( 'div', { role: 'presentation', style: { height: '6px', borderRadius: '3px', background: '#e3ecfc', overflow: 'hidden', margin: '0 0 12px' } },
				el( 'span', { style: { display: 'block', height: '100%', width: result.score + '%', background: COLORS[ band ] } } )
			),
			el( 'ul', { style: { margin: '0 0 12px', padding: 0, listStyle: 'none' } }, result.checks.map( function ( c ) {
				var met = c.points === c.max;
				return el( 'li', { key: c.label, style: { margin: '0 0 8px' } },
					el( 'span', { style: { display: 'flex', justifyContent: 'space-between', gap: '8px' } },
						el( 'span', {}, el( 'span', { 'aria-hidden': 'true', style: { color: met ? COLORS.good : ( c.points ? COLORS.fair : COLORS.poor ) } }, met ? '✓ ' : '○ ' ), c.label ),
						el( 'span', { style: { color: '#5f676e' } }, c.detail )
					),
					met ? null : el( 'span', { style: { display: 'block', color: '#5f676e', fontSize: '12px', marginTop: '2px' } }, c.tip )
				);
			} ) ),
			el( 'p', { style: { margin: '0 0 4px', fontWeight: '600' } }, __( 'In search results', D ) ),
			el( 'p', { style: { margin: '0 0 8px', color: '#0c4ee8', fontSize: '15px', lineHeight: '1.3' } }, preview ),
			ENGLISH ? null : el( 'p', { style: { color: '#5f676e', fontSize: '12px' } }, __( 'The word checks work for English titles; for your language only length, words, numbers and tone are scored.', D ) ),
			el( 'p', { style: { color: '#5f676e', fontSize: '12px', margin: 0 } }, __( 'A guide, not a rule: a clear title for your readers matters most. Checked in your browser only.', D ) )
		);
	}

	wp.plugins.registerPlugin( 'smarto-analytics-headline', {
		render: function () {
			return el( PluginPanel, { name: 'smarto-analytics-headline', title: __( 'Headline check', D ) }, el( Panel ) );
		}
	} );

	// Exposed for tests.
	window.smartoAnalyticsHeadlineAnalyze = analyze;
}( window.wp ) );
