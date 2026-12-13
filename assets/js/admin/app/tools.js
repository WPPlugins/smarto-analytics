/**
 * Smarto Analytics dashboard: saved reports and favorites, the column
 * chooser, Excel and PDF export, and the setup checklist.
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

	/* ---------- Per-user choices ---------- */

	var prefs = boot.prefs || {};
	SA.prefs = {
		saved: Array.isArray( prefs.saved ) ? prefs.saved : [],
		// PHP sends an empty map as a list.
		columns: prefs.columns && ! Array.isArray( prefs.columns ) ? prefs.columns : {},
		checklist: prefs.checklist || { hidden: 0, done: [] },
		dashboard: prefs.dashboard && ! Array.isArray( prefs.dashboard ) ? prefs.dashboard : {},
		links: Array.isArray( prefs.links ) ? prefs.links : []
	};

	SA.savePref = function ( key, value ) {
		SA.prefs[ key ] = value;
		return SA.apiFetch( { path: '/smarto-analytics/v1/prefs', method: 'POST', data: { key: key, value: value } } ).then( function ( r ) {
			var stored = r && r.value;
			SA.prefs[ key ] = ( 'columns' === key || 'dashboard' === key ) && Array.isArray( stored ) ? {} : stored;
			return SA.prefs[ key ];
		} );
	};

	/* ---------- Popover ---------- */

	var openPop = null;

	function closePop() {
		if ( openPop ) {
			openPop.panel.hidden = true;
			openPop.button.setAttribute( 'aria-expanded', 'false' );
			openPop = null;
		}
	}

	document.addEventListener( 'click', function ( e ) {
		if ( openPop && ! openPop.wrap.contains( e.target ) ) {
			closePop();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && openPop ) {
			var button = openPop.button;
			closePop();
			button.focus();
		}
	} );

	/** A button that opens a small panel; fill( panel, close ) builds it each time. */
	SA.popover = function ( label, fill, opts ) {
		opts = opts || {};
		var panel = h( 'div', { class: 'sa-pop' + ( opts.left ? ' is-left' : '' ), role: 'dialog', 'aria-label': opts.title || label, hidden: true } );
		var button = h( 'button', { type: 'button', class: 'sa-button' + ( opts.small ? ' is-small' : '' ), 'aria-expanded': 'false' }, label );
		var wrap = h( 'span', { class: 'sa-pop-wrap' }, button, panel );
		var self = { wrap: wrap, button: button, panel: panel };
		button.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			if ( openPop === self ) {
				closePop();
				return;
			}
			closePop();
			panel.innerHTML = '';
			fill( panel, closePop );
			panel.hidden = false;
			button.setAttribute( 'aria-expanded', 'true' );
			openPop = self;
			var first = panel.querySelector( 'input, button, select, a' );
			if ( first ) {
				first.focus();
			}
		} );
		return wrap;
	};

	/* ---------- Column chooser ---------- */

	SA.visibleColumns = function ( key, columns ) {
		var hidden = SA.prefs.columns[ key ] || [];
		var visible = columns.filter( function ( c ) {
			return -1 === hidden.indexOf( c.key );
		} );
		return visible.length ? visible : columns;
	};

	SA.columnPicker = function ( key, columns, onChange ) {
		if ( columns.length < 2 ) {
			return null;
		}
		return SA.popover( __( 'Columns', D ), function ( panel ) {
			var hidden = ( SA.prefs.columns[ key ] || [] ).slice();
			panel.appendChild( h( 'p', { class: 'sa-pop-title' }, __( 'Show these columns', D ) ) );
			columns.forEach( function ( c ) {
				var box = h( 'input', { type: 'checkbox', checked: -1 === hidden.indexOf( c.key ) } );
				box.addEventListener( 'change', function () {
					var next = hidden.filter( function ( k ) {
						return k !== c.key;
					} );
					if ( ! box.checked ) {
						next.push( c.key );
					}
					// One column always stays.
					if ( next.length >= columns.length ) {
						box.checked = true;
						return;
					}
					hidden = next;
					var all = Object.assign( {}, SA.prefs.columns );
					if ( hidden.length ) {
						all[ key ] = hidden;
					} else {
						delete all[ key ];
					}
					SA.savePref( 'columns', all ).catch( function () {} );
					onChange();
				} );
				panel.appendChild( h( 'label', { class: 'sa-pop-check' }, box, ' ', c.label ) );
			} );
		}, { small: true, title: __( 'Choose columns', D ) } );
	};

	/* ---------- Export ---------- */

	/** Tables on the open screen register here so "Excel" can put each one on a sheet. */
	SA.exports = [];

	SA.rowName = function ( dim, r ) {
		return r.title && r.title !== r.label ? r.title + ' (' + r.label + ')' : r.title || SA.labelFor( dim, r.label );
	};

	function cellText( value ) {
		return value && 'object' === typeof value && value.textContent !== undefined ? value.textContent : String( value );
	}

	/** One cell for Excel: numbers stay numbers, with a percent, time or money format. */
	function xlsxCell( c, r ) {
		var value = c.value( r );
		if ( 'number' === typeof value && ! isFinite( value ) ) {
			return c.format ? cellText( c.format( r ) ) : '';
		}
		switch ( c.xlsx ) {
			case 'pct':
				return { v: value, s: 'pct' };
			case 'pct100':
				return { v: value / 100, s: 'pct' };
			case 'time':
				return { v: value / 86400, s: 'time' };
			case 'money':
				return { v: value / ( c.xlsxScale || 100 ), s: 'money' };
			case 'num':
				return { v: value };
		}
		if ( c.format ) {
			return cellText( c.format( r ) );
		}
		return { v: value, s: 'int' };
	}

	SA.tableSheet = function ( name, dim, rows, columns, labelHeader ) {
		var out = [ [ { v: labelHeader || __( 'Name', D ), s: 'head' } ].concat( columns.map( function ( c ) {
			return { v: c.label, s: 'head' };
		} ) ) ];
		rows.forEach( function ( r ) {
			out.push( [ SA.rowName( dim, r ) ].concat( columns.map( function ( c ) {
				return xlsxCell( c, r );
			} ) ) );
		} );
		return { name: name, rows: out, freeze: 1 };
	};

	function fileStamp() {
		var d = SA.lastData || {};
		return state.screen + ( d.from ? '-' + d.from + ( d.to && d.to !== d.from ? '-' + d.to : '' ) : '' );
	}

	SA.downloadXlsx = function ( name, dim, rows, columns, labelHeader ) {
		SA.xlsx.download( 'smarto-analytics-' + name + '.xlsx', [ SA.tableSheet( name, dim, rows, columns, labelHeader ) ] );
	};

	function longDate( ymd ) {
		var parts = String( ymd ).split( '-' );
		return new Date( Date.UTC( +parts[ 0 ], +parts[ 1 ] - 1, +parts[ 2 ] ) ).toLocaleDateString( SA.locale, { year: 'numeric', month: 'long', day: 'numeric', timeZone: 'UTC' } );
	}

	SA.periodText = function () {
		var d = SA.lastData || {};
		if ( ! d.from ) {
			return '';
		}
		return d.from === d.to ? longDate( d.from ) : SA.sprintf( __( '%1$s to %2$s', D ), longDate( d.from ), longDate( d.to ) );
	};

	SA.filterText = function () {
		return Array.prototype.map.call( SA.els.filters.querySelectorAll( '.sa-chip' ), function ( chip ) {
			return chip.firstChild ? chip.firstChild.textContent : '';
		} ).filter( Boolean ).join( '; ' );
	};

	/** Sheet name of a registered table: its card title and the open tab. */
	function exportName( entry ) {
		var card = entry.el.closest( '.sa-card' );
		var title = card && card.querySelector( '.sa-card-head h3' );
		var tab = card && card.querySelector( '[role="tab"][aria-selected="true"]' );
		var parts = [];
		if ( title ) {
			parts.push( title.textContent );
		}
		if ( tab && tab.firstChild ) {
			parts.push( tab.firstChild.textContent );
		}
		return parts.join( ' - ' ) || entry.name;
	}

	/** Every table on the open screen, one sheet each, after a summary sheet. */
	SA.exportScreen = function () {
		var entries = SA.exports.filter( function ( e ) {
			return document.body.contains( e.el );
		} );
		var summary = [
			[ { v: ( boot.siteName || '' ) + ' - ' + SA.screenName( state.screen ), s: 'title' } ],
			[],
			[ { v: __( 'Site', D ), s: 'head' }, boot.siteUrl || '' ],
			[ { v: __( 'Report', D ), s: 'head' }, SA.screenName( state.screen ) ],
			[ { v: __( 'Period', D ), s: 'head' }, SA.periodText() ],
			[ { v: __( 'Filters', D ), s: 'head' }, SA.filterText() || __( 'None', D ) ],
			[ { v: __( 'Exported', D ), s: 'head' }, new Date().toLocaleString( SA.locale ) ]
		];
		var kpis = SA.els.content.querySelectorAll( '.sa-kpi' );
		if ( kpis.length ) {
			summary.push( [], [ { v: __( 'Totals', D ), s: 'head' } ] );
			Array.prototype.forEach.call( kpis, function ( k ) {
				var label = k.querySelector( '.sa-kpi-label' );
				var value = k.querySelector( '.sa-kpi-value' );
				var delta = k.querySelector( '.sa-delta' );
				summary.push( [ label ? label.textContent : '', value ? value.textContent : '', delta ? delta.textContent : '' ] );
			} );
		}
		return Promise.all( entries.map( function ( e ) {
			return Promise.resolve( e.rows() ).then( function ( rows ) {
				return SA.tableSheet( exportName( e ), e.dim, rows || [], e.cols(), e.labelHeader );
			} );
		} ) ).then( function ( sheets ) {
			SA.xlsx.download( 'smarto-analytics-' + fileStamp() + '.xlsx', [ { name: __( 'Summary', D ), rows: summary } ].concat( sheets ) );
		} );
	};

	/** Print layout with a report header; the browser saves it as PDF. */
	SA.printReport = function () {
		var head = h( 'div', { class: 'sa-print-head' },
			h( 'p', { class: 'sa-print-site' }, boot.siteName || boot.siteUrl || '' ),
			h( 'h2', {}, SA.screenName( state.screen ) ),
			h( 'p', {}, SA.periodText() ),
			SA.filterText() ? h( 'p', {}, SA.sprintf( __( 'Filters: %s', D ), SA.filterText() ) ) : null
		);
		var main = SA.root.querySelector( '.sa-main' );
		main.insertBefore( head, main.firstChild );
		// Always print on white, whatever the screen theme.
		var theme = SA.root.getAttribute( 'data-theme' );
		SA.root.setAttribute( 'data-theme', 'light' );
		SA.charts.forEach( function ( c ) {
			if ( c && c.update ) {
				c.update();
			}
		} );
		var done = function () {
			window.removeEventListener( 'afterprint', done );
			head.remove();
			SA.root.setAttribute( 'data-theme', theme );
			SA.charts.forEach( function ( c ) {
				if ( c && c.update ) {
					c.update();
				}
			} );
		};
		window.addEventListener( 'afterprint', done );
		window.print();
	};

	SA.exportMenu = function () {
		return SA.popover( __( 'Export', D ), function ( panel, close ) {
			var msg = h( 'p', { class: 'sa-pop-help', role: 'status' } );
			panel.appendChild( h( 'button', { type: 'button', class: 'sa-pop-item', onclick: function () {
				msg.textContent = __( 'Preparing the file...', D );
				SA.exportScreen().then( close ).catch( function () {
					msg.textContent = __( 'The file could not be made. Try again.', D );
				} );
			} }, h( 'strong', {}, __( 'Excel file (.xlsx)', D ) ), h( 'span', {}, __( 'A summary sheet and one sheet per table on this screen.', D ) ) ) );
			panel.appendChild( h( 'button', { type: 'button', class: 'sa-pop-item', onclick: function () {
				close();
				SA.printReport();
			} }, h( 'strong', {}, __( 'Save as PDF', D ) ), h( 'span', {}, __( 'Opens the print window. Choose "Save as PDF" as the printer.', D ) ) ) );
			panel.appendChild( msg );
		}, { title: __( 'Export this screen', D ) } );
	};

	/* ---------- Saved reports ---------- */

	function newId() {
		return ( Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 ) ).slice( 0, 20 );
	}

	function currentReport( name ) {
		return {
			id: newId(),
			name: name,
			screen: state.screen,
			tab: state.tabs[ state.screen ] || '',
			range: state.range,
			from: 'custom' === state.range ? state.from : '',
			to: 'custom' === state.range ? state.to : '',
			interval: state.interval,
			compare: state.compare ? 1 : 0,
			filters: JSON.parse( JSON.stringify( state.filters ) ),
			favorite: 0
		};
	}

	function reportDetail( r ) {
		var parts = [ SA.screenName( r.screen ), 'custom' === r.range && r.from ? SA.shortDate( r.from ) + ' - ' + SA.shortDate( r.to ) : SA.rangeName( r.range ) ];
		var count = Object.keys( r.filters || {} ).length;
		if ( count ) {
			parts.push( SA.sprintf( SA._n( '%d filter', '%d filters', count, D ), count ) );
		}
		return parts.join( ', ' );
	}

	SA.openReport = function ( r ) {
		if ( -1 === SA.navScreens().indexOf( r.screen ) ) {
			return;
		}
		state.screen = r.screen;
		if ( r.tab ) {
			state.tabs[ r.screen ] = r.tab;
		} else {
			delete state.tabs[ r.screen ];
		}
		state.range = r.range || '7d';
		state.from = r.from || state.from;
		state.to = r.to || state.to;
		state.interval = r.interval || 'auto';
		state.compare = !! +r.compare;
		state.filters = r.filters && ! Array.isArray( r.filters ) ? JSON.parse( JSON.stringify( r.filters ) ) : {};
		state.offset = 0;
		state.search = '';
		state.sort = '';
		SA.store( 'range', state.range );
		SA.store( 'from', state.from );
		SA.store( 'to', state.to );
		SA.store( 'interval', state.interval );
		SA.store( 'compare', state.compare ? '1' : '0' );
		SA.writeHash();
		SA.rebuild();
	};

	function saveList( list ) {
		return SA.savePref( 'saved', list ).then( function () {
			SA.drawFavorites();
		} );
	}

	SA.savedMenu = function () {
		return SA.popover( __( 'Saved reports', D ), function ( panel, close ) {
			var msg = h( 'p', { class: 'sa-pop-help', role: 'status' } );
			var input = h( 'input', { type: 'text', class: 'sa-input', maxlength: 80, placeholder: SA.screenName( state.screen ), 'aria-label': __( 'Name of the report', D ) } );
			var listEl = h( 'ul', { class: 'sa-saved-list' } );

			function draw() {
				listEl.innerHTML = '';
				if ( ! SA.prefs.saved.length ) {
					listEl.appendChild( h( 'li', { class: 'sa-pop-help' }, __( 'Save the screen, tab, dates and filters you look at often, and open them again in one click.', D ) ) );
					return;
				}
				SA.prefs.saved.forEach( function ( r ) {
					listEl.appendChild( h( 'li', {},
						h( 'button', {
							type: 'button',
							class: 'sa-star',
							'aria-pressed': +r.favorite ? 'true' : 'false',
							title: +r.favorite ? __( 'Remove from the menu', D ) : __( 'Show in the menu', D ),
							'aria-label': SA.sprintf( __( 'Favorite: %s', D ), r.name ),
							onclick: function () {
								r.favorite = +r.favorite ? 0 : 1;
								saveList( SA.prefs.saved.slice() ).then( draw ).catch( function () {
									msg.textContent = __( 'Could not save. Try again.', D );
								} );
								draw();
							}
						}, h( 'span', { class: 'dashicons dashicons-star-' + ( +r.favorite ? 'filled' : 'empty' ), 'aria-hidden': 'true' } ) ),
						h( 'button', { type: 'button', class: 'sa-saved-open', onclick: function () {
							close();
							SA.openReport( r );
						} }, h( 'strong', {}, r.name ), h( 'span', {}, reportDetail( r ) ) ),
						h( 'button', {
							type: 'button',
							class: 'sa-saved-delete',
							'aria-label': SA.sprintf( __( 'Delete %s', D ), r.name ),
							title: __( 'Delete', D ),
							onclick: function () {
								saveList( SA.prefs.saved.filter( function ( x ) {
									return x.id !== r.id;
								} ) ).then( draw ).catch( function () {
									msg.textContent = __( 'Could not save. Try again.', D );
								} );
							}
						}, '×' )
					) );
				} );
			}

			panel.appendChild( h( 'form', { class: 'sa-saved-form', onsubmit: function ( e ) {
				e.preventDefault();
				var name = input.value.trim() || SA.screenName( state.screen );
				if ( SA.prefs.saved.length >= 50 ) {
					msg.textContent = __( 'You can keep up to 50 saved reports. Delete one first.', D );
					return;
				}
				input.value = '';
				saveList( [ currentReport( name ) ].concat( SA.prefs.saved ) ).then( function () {
					msg.textContent = __( 'Saved.', D );
					draw();
				} ).catch( function () {
					msg.textContent = __( 'Could not save. Try again.', D );
				} );
			} }, input, h( 'button', { type: 'submit', class: 'sa-button is-primary is-small' }, __( 'Save this view', D ) ) ) );
			panel.appendChild( msg );
			panel.appendChild( listEl );
			draw();
		}, { title: __( 'Saved reports', D ) } );
	};

	/** Starred reports at the top of the menu. */
	SA.drawFavorites = function () {
		var slot = SA.els.favorites;
		if ( ! slot ) {
			return;
		}
		slot.innerHTML = '';
		var favs = SA.prefs.saved.filter( function ( r ) {
			return +r.favorite && -1 !== SA.navScreens().indexOf( r.screen );
		} );
		slot.hidden = ! favs.length;
		if ( ! favs.length ) {
			return;
		}
		slot.appendChild( h( 'p', { class: 'sa-nav-title' }, __( 'Favorites', D ) ) );
		slot.appendChild( h( 'ul', {}, favs.map( function ( r ) {
			return h( 'li', {}, h( 'button', { type: 'button', title: reportDetail( r ), onclick: function () {
				SA.openReport( r );
			} }, h( 'span', { class: 'dashicons dashicons-star-filled', 'aria-hidden': 'true' } ), r.name ) );
		} ) ) );
	};

	/* ---------- Setup checklist ---------- */

	SA.checklistCard = function () {
		var list = boot.checklist;
		if ( ! list || ! list.items || +SA.prefs.checklist.hidden ) {
			return null;
		}
		var manual = SA.prefs.checklist.done || [];
		var items = list.items.map( function ( item ) {
			return Object.assign( {}, item, { done: +item.done || ( +item.manual && -1 !== manual.indexOf( item.id ) ) } );
		} );
		var needed = items.filter( function ( i ) {
			return ! +i.optional;
		} );
		var done = needed.filter( function ( i ) {
			return i.done;
		} ).length;
		if ( done === needed.length ) {
			return null;
		}

		function saveChecklist( change ) {
			var next = Object.assign( {}, SA.prefs.checklist, change );
			return SA.savePref( 'checklist', next );
		}

		var card;
		var hide = h( 'button', { type: 'button', class: 'sa-button is-small', onclick: function () {
			saveChecklist( { hidden: 1 } ).catch( function () {} );
			card.remove();
		} }, __( 'Hide', D ) );

		card = SA.card( __( 'Get started', D ), [
			h( 'p', { class: 'sa-setup-progress' }, SA.sprintf( __( '%1$d of %2$d steps done', D ), done, needed.length ) ),
			h( 'div', { class: 'sa-setup-bar', role: 'presentation' }, h( 'span', { style: { width: Math.round( ( 100 * done ) / needed.length ) + '%' } } ) ),
			h( 'ul', { class: 'sa-setup' }, items.map( function ( item ) {
				var action = null;
				if ( ! item.done && item.link ) {
					action = 0 === item.link.indexOf( '#/' ) ? h( 'button', { type: 'button', class: 'sa-button is-small', onclick: function () {
						SA.go( item.link.slice( 2 ) );
					} }, __( 'Open', D ) ) : h( 'a', { class: 'sa-button is-small', href: item.link }, __( 'Open', D ) );
				}
				var mark = ! item.done && +item.manual ? h( 'button', { type: 'button', class: 'sa-button is-small', onclick: function () {
					saveChecklist( { done: manual.concat( [ item.id ] ) } ).then( function () {
						var next = SA.checklistCard();
						if ( next ) {
							card.replaceWith( next );
						} else {
							card.remove();
						}
					} ).catch( function () {} );
				} }, __( 'Mark as done', D ) ) : null;
				return h( 'li', { class: item.done ? 'is-done' : '' },
					h( 'span', { class: 'sa-setup-icon dashicons dashicons-' + ( item.done ? 'yes-alt' : 'marker' ), 'aria-hidden': 'true' } ),
					h( 'div', {},
						h( 'strong', {}, item.label ),
						h( 'span', { class: 'screen-reader-text' }, item.done ? __( '(done)', D ) : __( '(to do)', D ) ),
						item.done ? null : h( 'p', {}, item.help ),
						action || mark ? h( 'div', { class: 'sa-setup-actions' }, action, mark ) : null
					)
				);
			} ) )
		], { span: true, tools: hide } );
		card.classList.add( 'sa-setup-card' );
		return card;
	};
}() );
