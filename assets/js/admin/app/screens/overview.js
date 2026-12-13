/**
 * Smarto Analytics dashboard: Overview screen.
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
	var state = SA.state;
	var num = SA.num;

	var KINDS = {
		manual: __( 'Note', D ),
		content: __( 'Published', D ),
		plugin: __( 'Plugin', D ),
		theme: __( 'Theme', D ),
		core: __( 'WordPress', D ),
		alert: __( 'Alert', D )
	};

	/** Chart point of a note: its hour on a one-day chart, else the bucket its date falls in. */
	function noteIndex( note, labels, unit ) {
		if ( 'hour' === unit ) {
			return note.hour;
		}
		var index = -1;
		labels.forEach( function ( label, i ) {
			if ( String( label ) <= note.date ) {
				index = i;
			}
		} );
		return index;
	}

	function chartNotes( notes, cur ) {
		var byIndex = {};
		( notes || [] ).forEach( function ( note ) {
			var i = noteIndex( note, cur.labels, cur.unit );
			if ( i < 0 ) {
				return;
			}
			byIndex[ i ] = byIndex[ i ] || [];
			byIndex[ i ].push( { text: KINDS[ note.kind ] + ': ' + note.text, alert: 'alert' === note.kind } );
		} );
		return Object.keys( byIndex ).map( function ( i ) {
			return { index: +i, items: byIndex[ i ] };
		} );
	}

	function alertsBanner( alerts ) {
		var box = h( 'div', { class: 'sa-notice is-warn sa-alerts', role: 'status' },
			h( 'p', { class: 'sa-alerts-title' }, SA.sprintf( SA._n( '%d new alert', '%d new alerts', alerts.length, D ), alerts.length ) ),
			h( 'ul', { class: 'sa-alerts-list' }, alerts.map( function ( a ) {
				return h( 'li', {}, h( 'span', { class: 'sa-muted' }, SA.shortDate( a.date ) + ' ' ), a.text );
			} ) ),
			h( 'button', { type: 'button', class: 'sa-button is-small', onclick: function () {
				SA.apiFetch( { path: '/smarto-analytics/v1/alerts/seen', method: 'POST' } ).then( function () {
					box.remove();
					SA.forgetAll();
					var badge = document.querySelector( '#toplevel_page_smarto-analytics .awaiting-mod' );
					if ( badge ) {
						badge.remove();
					}
				} );
			} }, __( 'Mark as read', D ) )
		);
		return box;
	}

	function notesCard( d ) {
		var notes = ( d.notes || [] ).slice().reverse();
		var msg = h( 'p', { class: 'sa-help', 'aria-live': 'polite' } );
		var date = h( 'input', { type: 'date', class: 'sa-input', value: d.to, max: SA.boot.today, 'aria-label': __( 'Date of the note', D ), required: true } );
		var text = h( 'input', { type: 'text', class: 'sa-input sa-note-text', maxlength: 255, placeholder: __( 'What happened? For example: newsletter sent, ad campaign started', D ), 'aria-label': __( 'Note', D ), required: true } );
		var form = h( 'form', {
			class: 'sa-note-form',
			onsubmit: function ( e ) {
				e.preventDefault();
				if ( ! text.value.trim() || ! date.value ) {
					text.focus();
					return;
				}
				msg.textContent = __( 'Saving...', D );
				SA.apiFetch( { path: '/smarto-analytics/v1/notes', method: 'POST', data: { date: date.value, text: text.value.trim() } } ).then( function () {
					SA.forgetAll();
					SA.load();
				} ).catch( function ( err ) {
					msg.textContent = ( err && err.message ) || __( 'The note could not be saved.', D );
				} );
			}
		}, date, text, h( 'button', { type: 'submit', class: 'sa-button is-primary is-small' }, __( 'Add note', D ) ) );

		var list = notes.length ? h( 'ul', { class: 'sa-notes' }, notes.map( function ( note ) {
			return h( 'li', { class: 'sa-note is-' + note.kind },
				h( 'span', { class: 'sa-note-meta' }, SA.shortDate( note.date ), ' ', h( 'span', { class: 'sa-note-kind' }, KINDS[ note.kind ] ) ),
				h( 'span', { class: 'sa-note-body' }, note.text, note.author ? h( 'span', { class: 'sa-muted' }, ' (' + note.author + ')' ) : null ),
				note.canDelete ? h( 'button', {
					type: 'button',
					class: 'sa-button is-small is-link',
					'aria-label': __( 'Delete this note', D ),
					onclick: function () {
						SA.apiFetch( { path: '/smarto-analytics/v1/notes/' + note.id, method: 'DELETE' } ).then( function () {
							SA.forgetAll();
							SA.load();
						} ).catch( function ( err ) {
							msg.textContent = ( err && err.message ) || __( 'The note could not be deleted.', D );
						} );
					}
				}, __( 'Delete', D ) ) : null
			);
		} ) ) : SA.emptyState( __( 'No notes in this period. Notes show on the chart above, so you can see what changed on a day.', D ) );

		return SA.card( __( 'Notes', D ), [ form, msg, list ], { span: true } );
	}

	/* Cards below the chart: default order, and the ones hidden until picked. */
	var CARDS = [ 'pages', 'sources', 'countries', 'devices', 'browsers', 'returning', 'landing', 'campaigns', 'notes', 'bots' ];
	var HIDDEN_FIRST = [ 'landing', 'campaigns' ];

	function cardNames() {
		return {
			pages: __( 'Top pages', D ),
			sources: __( 'Sources', D ),
			countries: __( 'Countries', D ),
			devices: __( 'Devices', D ),
			browsers: __( 'Browsers', D ),
			returning: __( 'New and returning', D ),
			landing: __( 'Landing pages', D ),
			campaigns: __( 'Campaigns', D ),
			notes: __( 'Notes', D ),
			bots: __( 'Bots left out', D )
		};
	}

	/** Saved order, with cards added later placed at the end in their default state. */
	function layout() {
		var saved = SA.prefs.dashboard || {};
		var known = Array.isArray( saved.order ) && saved.order.length > 0;
		var order = known ? saved.order.filter( function ( id ) {
			return -1 !== CARDS.indexOf( id );
		} ) : [];
		var hidden = known && Array.isArray( saved.hidden ) ? saved.hidden.slice() : HIDDEN_FIRST.slice();
		CARDS.forEach( function ( id ) {
			if ( -1 === order.indexOf( id ) ) {
				order.push( id );
				if ( known && -1 !== HIDDEN_FIRST.indexOf( id ) && -1 === hidden.indexOf( id ) ) {
					hidden.push( id );
				}
			}
		} );
		return { order: order, hidden: hidden };
	}

	function customize( grid, cards ) {
		var names = cardNames();
		var current = layout();

		function apply() {
			grid.innerHTML = '';
			current.order.forEach( function ( id ) {
				if ( cards[ id ] && -1 === current.hidden.indexOf( id ) ) {
					grid.appendChild( cards[ id ] );
				}
			} );
			SA.savePref( 'dashboard', { order: current.order, hidden: current.hidden } ).catch( function () {} );
		}

		return SA.popover( __( 'Customize', D ), function ( panel ) {
			function draw() {
				panel.innerHTML = '';
				panel.appendChild( h( 'p', { class: 'sa-pop-title' }, __( 'Cards on the Overview', D ) ) );
				var list = h( 'ul', { class: 'sa-custom-list' } );
				current.order.forEach( function ( id, i ) {
					if ( ! cards[ id ] ) {
						return;
					}
					var box = h( 'input', { type: 'checkbox', checked: -1 === current.hidden.indexOf( id ) } );
					box.addEventListener( 'change', function () {
						current.hidden = current.hidden.filter( function ( x ) {
							return x !== id;
						} );
						if ( ! box.checked ) {
							current.hidden.push( id );
						}
						apply();
					} );
					function move( step ) {
						var to = i + step;
						if ( to < 0 || to >= current.order.length ) {
							return;
						}
						current.order.splice( i, 1 );
						current.order.splice( to, 0, id );
						apply();
						draw();
						var again = panel.querySelector( '[data-move="' + id + ( step < 0 ? '-up' : '-down' ) + '"]' );
						if ( again && ! again.disabled ) {
							again.focus();
						}
					}
					list.appendChild( h( 'li', {},
						h( 'label', { class: 'sa-pop-check' }, box, ' ', names[ id ] ),
						h( 'span', { class: 'sa-custom-move' },
							h( 'button', { type: 'button', class: 'sa-star', 'data-move': id + '-up', disabled: 0 === i, 'aria-label': SA.sprintf( __( 'Move %s up', D ), names[ id ] ), onclick: function () {
								move( -1 );
							} }, h( 'span', { class: 'dashicons dashicons-arrow-up-alt2', 'aria-hidden': 'true' } ) ),
							h( 'button', { type: 'button', class: 'sa-star', 'data-move': id + '-down', disabled: i === current.order.length - 1, 'aria-label': SA.sprintf( __( 'Move %s down', D ), names[ id ] ), onclick: function () {
								move( 1 );
							} }, h( 'span', { class: 'dashicons dashicons-arrow-down-alt2', 'aria-hidden': 'true' } ) )
						)
					) );
				} );
				panel.appendChild( list );
				panel.appendChild( h( 'button', { type: 'button', class: 'sa-button is-small', onclick: function () {
					current = { order: CARDS.slice(), hidden: HIDDEN_FIRST.slice() };
					apply();
					draw();
				} }, __( 'Back to the default', D ) ) );
			}
			draw();
		}, { small: true, title: __( 'Customize the Overview', D ) } );
	}

	SA.screens.overview = function ( d ) {
		var cur = d.current;
		var prev = d.previous ? d.previous.totals : null;
		var t = cur.totals;
		var p = prev || {};
		var els = SA.els;

		var metrics = [
			[ 'visitors', __( 'Visitors', D ), num( t.visitors ), SA.delta( t.visitors, p.visitors ) ],
			[ 'visits', __( 'Visits', D ), num( t.visits ), SA.delta( t.visits, p.visits ) ],
			[ 'pageviews', __( 'Pageviews', D ), num( t.pageviews ), SA.delta( t.pageviews, p.pageviews ) ]
		];
		var kpis = h( 'div', { class: 'sa-kpis' },
			metrics.map( function ( m ) {
				return SA.kpi( m[ 1 ], m[ 2 ], m[ 3 ], {
					pressed: state.metric === m[ 0 ],
					title: 'visitors' === m[ 0 ] && d.from !== d.to ? __( 'Visitors are counted per day: someone who comes back on another day counts again.', D ) : null,
					onclick: function () {
						state.metric = m[ 0 ];
						SA.screens.overview( d );
					}
				} );
			} ),
			SA.kpi( __( 'Views per visit', D ), t.visits ? ( t.pageviews / t.visits ).toFixed( 1 ) : '0', SA.delta( t.visits ? t.pageviews / t.visits : 0, prev && p.visits ? p.pageviews / p.visits : null ) ),
			SA.kpi( __( 'Bounce rate', D ), SA.pct( t.bounces, t.visits, 0 ), SA.delta( t.visits ? t.bounces / t.visits : 0, prev && p.visits ? p.bounces / p.visits : null, true ) ),
			SA.kpi( __( 'Avg. visit', D ), SA.duration( t.visits ? t.duration / t.visits : 0 ), SA.delta( t.visits ? t.duration / t.visits : 0, prev && p.visits ? p.duration / p.visits : null ) )
		);

		SA.clearCharts();
		els.content.innerHTML = '';
		if ( d.alerts && d.alerts.length ) {
			els.content.appendChild( alertsBanner( d.alerts ) );
		}
		var setup = SA.checklistCard();
		if ( setup ) {
			els.content.appendChild( setup );
		}
		els.content.appendChild( kpis );
		if ( d.from !== d.to ) {
			els.content.appendChild( h( 'p', { class: 'sa-help' }, __( 'Visitors are counted per day without cookies, so a person who comes back on another day counts again.', D ) ) );
		}

		var chartEl = h( 'div', {} );
		var metricName = { visitors: __( 'Visitors', D ), visits: __( 'Visits', D ), pageviews: __( 'Pageviews', D ) }[ state.metric ];
		els.content.appendChild( SA.card( null, chartEl ) );
		var series = [ { name: metricName, values: cur[ state.metric ], area: true } ];
		if ( d.previous ) {
			series.push( { name: __( 'Previous period', D ), values: d.previous[ state.metric ].slice( 0, cur.labels.length ), compare: true } );
		}
		SA.chart( 'line', chartEl, {
			labels: cur.labels.map( function ( label ) {
				return SA.bucketLabel( label, cur.unit );
			} ),
			series: series,
			notes: chartNotes( d.notes, cur )
		}, { label: metricName, height: 280, bars: cur.labels.length <= 14 && 'hour' !== cur.unit } );

		if ( ! t.pageviews ) {
			els.content.appendChild( h( 'div', { class: 'sa-notice' }, h( 'p', {}, __( 'No visits in this period yet. Your own visits are not counted while you are logged in as an administrator or editor; open the site in a private window to see a visit appear.', D ) ) ) );
		}

		var sourceTab = state.tabs.overviewSource || 'channels';
		var sourceBody = h( 'div', {} );
		var sourceCard = SA.card( __( 'Sources', D ), [ SA.tabs( [
			[ 'channels', __( 'Channels', D ) ],
			[ 'referrers', __( 'Referrers', D ) ],
			[ 'ai', __( 'AI assistants', D ) ]
		], sourceTab, function ( tab ) {
			state.tabs.overviewSource = tab;
			SA.screens.overview( d );
		} ), sourceBody ] );
		sourceBody.appendChild( SA.topList( { channels: 'channel', referrers: 'referrer', ai: 'ai' }[ sourceTab ], d[ sourceTab ], 'visits' ) );

		var botNote = d.bots ? h( 'p', { class: 'sa-help' }, SA.sprintf( SA._n( '%s bot request was not counted.', '%s bot requests were not counted.', d.bots, D ), num( d.bots ) ) ) : null;
		var allStats = 'all' === SA.boot.access;

		var cards = {
			pages: SA.card( __( 'Top pages', D ), SA.topList( 'page', d.pages, 'pageviews' ), { tools: h( 'button', { type: 'button', class: 'sa-button is-small', onclick: function () {
				SA.go( 'pages' );
			} }, __( 'All pages', D ) ) } ),
			sources: sourceCard,
			countries: SA.card( __( 'Countries', D ), SA.topList( 'country', d.countries, 'visits' ) ),
			devices: SA.donut( __( 'Devices', D ), 'device', d.devices ),
			browsers: SA.card( __( 'Browsers', D ), SA.topList( 'browser', d.browsers, 'visits' ) ),
			returning: SA.donut( __( 'New and returning', D ), 'returning', d.returning ),
			landing: d.landing ? SA.card( __( 'Landing pages', D ), SA.topList( 'entry', d.landing, 'visits' ) ) : null,
			campaigns: d.campaigns ? SA.card( __( 'Campaigns', D ), SA.topList( 'utm_campaign', d.campaigns, 'visits' ) ) : null,
			notes: d.notes ? notesCard( d ) : null,
			bots: allStats ? SA.card( __( 'Bots left out', D ), [ h( 'p', {}, __( 'Bots, crawlers and scripts are never counted as visitors.', D ) ), botNote, h( 'button', { type: 'button', class: 'sa-button is-small', onclick: function () {
				SA.go( 'bots' );
			} }, __( 'See bots', D ) ) ] ) : null
		};
		var grid = h( 'div', { class: 'sa-grid' } );
		var view = layout();
		view.order.forEach( function ( id ) {
			if ( cards[ id ] && -1 === view.hidden.indexOf( id ) ) {
				grid.appendChild( cards[ id ] );
			}
		} );
		els.content.appendChild( h( 'div', { class: 'sa-table-tools is-end' }, customize( grid, cards ) ) );
		els.content.appendChild( grid );
	};
}() );
