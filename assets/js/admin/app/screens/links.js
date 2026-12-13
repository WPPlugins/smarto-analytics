/**
 * Smarto Analytics dashboard: Campaign links (UTM link builder with a QR
 * code). Built in the browser; saved links are kept per user.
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
	var boot = SA.boot;
	var state = SA.state;

	var FIELDS = [
		[ 'source', __( 'Source', D ), __( 'Where the link is shared, like newsletter, facebook or partner-site. Needed.', D ) ],
		[ 'medium', __( 'Medium', D ), __( 'The kind of link, like email, social, cpc or qr.', D ) ],
		[ 'campaign', __( 'Campaign', D ), __( 'The name of the promotion, like spring-sale.', D ) ],
		[ 'term', __( 'Term', D ), __( 'Optional: the paid keyword.', D ) ],
		[ 'content', __( 'Content', D ), __( 'Optional: tells two links in the same campaign apart, like header-button.', D ) ]
	];

	var PRESETS = [
		[ '', __( 'Choose a preset (optional)', D ), {} ],
		[ 'newsletter', __( 'Email newsletter', D ), { source: 'newsletter', medium: 'email' } ],
		[ 'facebook', __( 'Facebook post', D ), { source: 'facebook', medium: 'social' } ],
		[ 'instagram', __( 'Instagram bio or story', D ), { source: 'instagram', medium: 'social' } ],
		[ 'linkedin', __( 'LinkedIn post', D ), { source: 'linkedin', medium: 'social' } ],
		[ 'x', __( 'X post', D ), { source: 'x', medium: 'social' } ],
		[ 'youtube', __( 'YouTube description', D ), { source: 'youtube', medium: 'video' } ],
		[ 'qr', __( 'Printed QR code', D ), { source: 'print', medium: 'qr' } ],
		[ 'ads', __( 'Paid search ad', D ), { source: 'google', medium: 'cpc' } ]
	];

	/** The link, or an error message. */
	function build( values ) {
		var url;
		try {
			url = new URL( values.url.trim() );
		} catch ( e ) {
			return { error: __( 'Enter the full address of the page, starting with https://.', D ) };
		}
		if ( 'http:' !== url.protocol && 'https:' !== url.protocol ) {
			return { error: __( 'Enter the full address of the page, starting with https://.', D ) };
		}
		if ( ! values.source.trim() ) {
			return { error: __( 'Enter a source.', D ) };
		}
		FIELDS.forEach( function ( f ) {
			var value = values[ f[ 0 ] ].trim();
			url.searchParams.delete( 'utm_' + f[ 0 ] );
			if ( value ) {
				url.searchParams.set( 'utm_' + f[ 0 ], value );
			}
		} );
		return { url: url.toString(), host: url.host };
	}

	/* ---------- QR code ---------- */

	function matrix( text ) {
		if ( ! window.qrcode ) {
			return null;
		}
		window.qrcode.stringToBytes = window.qrcode.stringToBytesFuncs[ 'UTF-8' ];
		var qr = window.qrcode( 0, 'M' );
		qr.addData( text, 'Byte' );
		qr.make();
		var size = qr.getModuleCount();
		var rows = [];
		for ( var r = 0; r < size; r++ ) {
			var row = [];
			for ( var c = 0; c < size; c++ ) {
				row.push( qr.isDark( r, c ) );
			}
			rows.push( row );
		}
		return rows;
	}

	// Four modules of white space around the code, as scanners expect.
	var QUIET = 4;

	function drawCanvas( canvas, rows, pixels ) {
		var count = rows.length + QUIET * 2;
		var scale = Math.max( 1, Math.floor( pixels / count ) );
		canvas.width = canvas.height = count * scale;
		var ctx = canvas.getContext( '2d' );
		ctx.fillStyle = '#ffffff';
		ctx.fillRect( 0, 0, canvas.width, canvas.height );
		ctx.fillStyle = '#000000';
		rows.forEach( function ( row, r ) {
			row.forEach( function ( dark, c ) {
				if ( dark ) {
					ctx.fillRect( ( c + QUIET ) * scale, ( r + QUIET ) * scale, scale, scale );
				}
			} );
		} );
	}

	SA.qrSvg = function ( rows ) {
		var count = rows.length + QUIET * 2;
		var path = '';
		rows.forEach( function ( row, r ) {
			row.forEach( function ( dark, c ) {
				if ( dark ) {
					path += 'M' + ( c + QUIET ) + ' ' + ( r + QUIET ) + 'h1v1h-1z';
				}
			} );
		} );
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + count + ' ' + count + '" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#ffffff"/><path d="' + path + '" fill="#000000"/></svg>';
	};
	SA.qrMatrix = matrix;

	function save( name, href ) {
		var a = h( 'a', { href: href, download: name } );
		document.body.appendChild( a );
		a.click();
		setTimeout( function () {
			a.remove();
		}, 500 );
	}

	function copy( text, button ) {
		var done = function () {
			var label = button.textContent;
			button.textContent = __( 'Copied', D );
			setTimeout( function () {
				button.textContent = label;
			}, 1500 );
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( done ).catch( function () {} );
		}
	}

	function slug( text ) {
		return String( text || 'link' ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' ).slice( 0, 40 ) || 'link';
	}

	/** Opens Sources on the campaign tab, filtered to this campaign. */
	function seeVisits( campaign ) {
		state.screen = 'sources';
		state.tabs.sources = 'utm_campaign';
		state.filters = campaign ? { campaign: { op: 'is', values: [ campaign ] } } : {};
		state.offset = 0;
		SA.writeHash();
		SA.load();
	}

	SA.screens.links = function () {
		var content = SA.els.content;
		content.innerHTML = '';
		var values = { url: boot.siteUrl || '', source: '', medium: '', campaign: '', term: '', content: '' };
		var inputs = {};
		var resultBox = h( 'div', { class: 'sa-link-result' } );
		var listCard = h( 'div', {} );

		function field( key, label, help, type ) {
			var id = 'sa-utm-' + key;
			inputs[ key ] = h( 'input', { id: id, type: type || 'text', class: 'sa-input', value: values[ key ], autocomplete: 'off', spellcheck: 'false' } );
			inputs[ key ].addEventListener( 'input', function () {
				values[ key ] = inputs[ key ].value;
				drawResult();
			} );
			return h( 'div', { class: 'sa-link-field' }, h( 'label', { for: id }, label ), inputs[ key ], help ? h( 'p', { class: 'sa-help' }, help ) : null );
		}

		var preset = h( 'select', { class: 'sa-select', 'aria-label': __( 'Preset', D ) }, PRESETS.map( function ( p ) {
			return h( 'option', { value: p[ 0 ] }, p[ 1 ] );
		} ) );
		preset.addEventListener( 'change', function () {
			var chosen = PRESETS.filter( function ( p ) {
				return p[ 0 ] === preset.value;
			} )[ 0 ];
			Object.keys( chosen[ 2 ] ).forEach( function ( key ) {
				values[ key ] = chosen[ 2 ][ key ];
				inputs[ key ].value = values[ key ];
			} );
			drawResult();
		} );

		var qrSize = '400';

		function drawResult() {
			resultBox.innerHTML = '';
			var anyValue = FIELDS.some( function ( f ) {
				return values[ f[ 0 ] ].trim();
			} );
			if ( ! anyValue ) {
				resultBox.appendChild( SA.emptyState( __( 'Fill in at least the source to get your link.', D ) ) );
				return;
			}
			var out = build( values );
			if ( out.error ) {
				resultBox.appendChild( h( 'div', { class: 'sa-notice is-warn' }, h( 'p', {}, out.error ) ) );
				return;
			}
			var siteHost = '';
			try {
				siteHost = new URL( boot.siteUrl ).host;
			} catch ( e ) {}
			var linkInput = h( 'input', { type: 'text', class: 'sa-input sa-link-url', readonly: true, value: out.url, 'aria-label': __( 'Your campaign link', D ) } );
			linkInput.addEventListener( 'focus', function () {
				linkInput.select();
			} );
			var copyButton = h( 'button', { type: 'button', class: 'sa-button is-primary', onclick: function () {
				copy( out.url, copyButton );
			} }, __( 'Copy link', D ) );
			var msg = h( 'p', { class: 'sa-help', role: 'status' } );
			var saveButton = h( 'button', { type: 'button', class: 'sa-button', onclick: function () {
				var list = [ {
					id: ( Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 ) ).slice( 0, 20 ),
					url: out.url,
					campaign: values.campaign.trim(),
					source: values.source.trim(),
					medium: values.medium.trim(),
					created: SA.boot.today
				} ].concat( ( SA.prefs.links || [] ).filter( function ( l ) {
					return l.url !== out.url;
				} ) ).slice( 0, 50 );
				SA.savePref( 'links', list ).then( function () {
					msg.textContent = __( 'Saved to your links.', D );
					drawList();
				} ).catch( function () {
					msg.textContent = __( 'Could not save. Try again.', D );
				} );
			} }, __( 'Save link', D ) );

			resultBox.appendChild( h( 'div', { class: 'sa-link-row' }, linkInput, copyButton, saveButton ) );
			resultBox.appendChild( msg );
			if ( siteHost && out.host !== siteHost ) {
				resultBox.appendChild( h( 'div', { class: 'sa-notice is-warn' }, h( 'p', {}, __( 'This link goes to another site, so its visits are counted there, not here.', D ) ) ) );
			}
			if ( values.source !== values.source.toLowerCase() || values.medium !== values.medium.toLowerCase() || values.campaign !== values.campaign.toLowerCase() ) {
				resultBox.appendChild( h( 'p', { class: 'sa-help' }, __( 'Tip: use lowercase. "Newsletter" and "newsletter" show as two different sources.', D ) ) );
			}

			var rows = matrix( out.url );
			if ( ! rows ) {
				return;
			}
			var canvas = h( 'canvas', { class: 'sa-qr', role: 'img', 'aria-label': __( 'QR code of the link', D ) } );
			drawCanvas( canvas, rows, 240 );
			var sizeSelect = h( 'select', { class: 'sa-select', 'aria-label': __( 'Image size', D ) }, [ [ '400', __( 'Small (about 400 px)', D ) ], [ '1000', __( 'Medium (about 1000 px)', D ) ], [ '2000', __( 'Large for print (about 2000 px)', D ) ] ].map( function ( o ) {
				return h( 'option', { value: o[ 0 ], selected: o[ 0 ] === qrSize }, o[ 1 ] );
			} ) );
			sizeSelect.addEventListener( 'change', function () {
				qrSize = sizeSelect.value;
			} );
			var name = 'qr-' + slug( values.campaign || values.source );
			resultBox.appendChild( h( 'div', { class: 'sa-qr-box' },
				canvas,
				h( 'div', {},
					h( 'p', { class: 'sa-muted' }, __( 'Scan to test it. Use a QR code on flyers, posters and packaging, with "qr" as the medium, to count the visits it brings.', D ) ),
					h( 'div', { class: 'sa-link-row' },
						sizeSelect,
						h( 'button', { type: 'button', class: 'sa-button', onclick: function () {
							var big = h( 'canvas', {} );
							drawCanvas( big, rows, +qrSize );
							save( name + '.png', big.toDataURL( 'image/png' ) );
						} }, __( 'Download PNG', D ) ),
						h( 'button', { type: 'button', class: 'sa-button', onclick: function () {
							var href = URL.createObjectURL( new Blob( [ SA.qrSvg( rows ) ], { type: 'image/svg+xml' } ) );
							save( name + '.svg', href );
							setTimeout( function () {
								URL.revokeObjectURL( href );
							}, 1000 );
						} }, __( 'Download SVG', D ) )
					)
				)
			) );
		}

		function drawList() {
			listCard.innerHTML = '';
			var list = SA.prefs.links || [];
			if ( ! list.length ) {
				listCard.appendChild( SA.emptyState( __( 'Links you save show here, so you can copy them again and see the visits each campaign brings.', D ) ) );
				return;
			}
			listCard.appendChild( h( 'ul', { class: 'sa-link-list' }, list.map( function ( l ) {
				var copyButton = h( 'button', { type: 'button', class: 'sa-button is-small', onclick: function () {
					copy( l.url, copyButton );
				} }, __( 'Copy', D ) );
				return h( 'li', {},
					h( 'div', { class: 'sa-link-list-main' },
						h( 'strong', {}, l.campaign || l.source ),
						h( 'span', { class: 'sa-cell-sub' }, [ l.source, l.medium ].filter( Boolean ).join( ' / ' ) + ', ' + SA.shortDate( l.created ) ),
						h( 'code', {}, l.url )
					),
					h( 'div', { class: 'sa-link-row' },
						copyButton,
						l.campaign ? h( 'button', { type: 'button', class: 'sa-button is-small', onclick: function () {
							seeVisits( l.campaign );
						} }, __( 'See visits', D ) ) : null,
						h( 'button', { type: 'button', class: 'sa-button is-small', 'aria-label': SA.sprintf( __( 'Delete %s', D ), l.campaign || l.source ), onclick: function () {
							SA.savePref( 'links', list.filter( function ( x ) {
								return x.id !== l.id;
							} ) ).then( drawList ).catch( function () {} );
						} }, __( 'Delete', D ) )
					)
				);
			} ) ) );
		}

		content.appendChild( h( 'p', { class: 'sa-help' }, __( 'Add campaign tags to the links you share, so the Sources screen shows which newsletter, post, ad or flyer brought each visit.', D ) ) );
		content.appendChild( h( 'div', { class: 'sa-grid' },
			SA.card( __( 'Build a link', D ), [
				field( 'url', __( 'Page address', D ), null, 'url' ),
				h( 'div', { class: 'sa-link-field' }, preset ),
				FIELDS.map( function ( f ) {
					return field( f[ 0 ], f[ 1 ], f[ 2 ] );
				} )
			] ),
			SA.card( __( 'Your link', D ), resultBox )
		) );
		content.appendChild( SA.card( __( 'Saved links', D ), listCard, { span: true } ) );
		drawResult();
		drawList();
	};
}() );
