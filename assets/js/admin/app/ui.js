/**
 * Smarto Analytics dashboard: building blocks shared by the screens
 * (cards, KPIs, tabs, sortable tables, CSV, pager, charts).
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

	SA.card = function ( title, body, extra ) {
		return h( 'section', { class: 'sa-card' + ( extra && extra.span ? ' sa-span-2' : '' ) },
			title || ( extra && extra.tools ) ? h( 'div', { class: 'sa-card-head' }, title ? h( 'h3', {}, title ) : null, extra && extra.tools ) : null,
			body
		);
	};

	SA.emptyState = function ( text ) {
		return h( 'div', { class: 'sa-empty' }, text || __( 'No data for this period yet.', D ) );
	};

	SA.delta = function ( now, before, invert ) {
		if ( ! state.compare || undefined === before || null === before ) {
			return null;
		}
		if ( ! before ) {
			return now ? h( 'span', { class: 'sa-delta is-up' }, __( 'new', D ) ) : null;
		}
		var change = ( ( now - before ) / before ) * 100;
		var rounded = Math.round( change );
		var good = invert ? change < 0 : change > 0;
		var cls = 0 === rounded ? 'is-flat' : good ? 'is-up' : 'is-down';
		return h( 'span', { class: 'sa-delta ' + cls, title: __( 'Compared with the previous period', D ) }, ( rounded > 0 ? '+' : '' ) + rounded + '%' );
	};

	SA.kpi = function ( label, value, deltaEl, opts ) {
		var tag = opts && opts.onclick ? 'button' : 'div';
		return h( tag, {
			class: 'sa-kpi',
			type: 'button' === tag ? 'button' : null,
			title: opts && opts.title,
			'aria-pressed': opts && opts.onclick ? ( opts.pressed ? 'true' : 'false' ) : null,
			onclick: opts && opts.onclick
		}, h( 'span', { class: 'sa-kpi-label' }, label ), h( 'span', { class: 'sa-kpi-value' }, value ), deltaEl );
	};

	SA.tabs = function ( items, current, onPick, counts ) {
		return h( 'div', { class: 'sa-tabs', role: 'tablist' }, items.map( function ( item ) {
			return h( 'button', {
				type: 'button',
				role: 'tab',
				'aria-selected': item[ 0 ] === current ? 'true' : 'false',
				onclick: function () {
					onPick( item[ 0 ] );
				}
			}, item[ 1 ], counts && undefined !== counts[ item[ 0 ] ] ? h( 'span', { class: 'sa-tab-count' }, num( counts[ item[ 0 ] ] ) ) : null );
		} ) );
	};

	/** Name cell: the title (or label) as a filter button, with the path or a detail below. */
	SA.cellLabel = function ( dim, row ) {
		var main = [ SA.labelFor( dim, row.label ) ];
		var sub = row.detail || null;
		if ( row.title && row.title !== row.label ) {
			main = [ row.title ];
			sub = row.label;
		}
		var filterKey = SA.FILTER_DIMS[ dim ];
		var content = filterKey ? h( 'button', {
			type: 'button',
			class: 'sa-link',
			title: __( 'Filter by this', D ),
			onclick: function () {
				SA.addFilter( filterKey, row.label );
			}
		}, main ) : h( 'span', {}, main );
		return [ h( 'span', { class: 'sa-cell-main' }, content ), sub ? h( 'span', { class: 'sa-cell-sub' }, sub ) : null ];
	};

	/* ---------- Columns ---------- */

	function ratio( a, b ) {
		return b ? a / b : 0;
	}

	function count( key, label ) {
		return { key: key, sortKey: key, label: label, value: function ( r ) {
			return +r[ key ] || 0;
		} };
	}

	SA.COL = {
		visitors: count( 'visitors', __( 'Visitors', D ) ),
		visits: count( 'visits', __( 'Visits', D ) ),
		pageviews: count( 'pageviews', __( 'Pageviews', D ) ),
		entrances: count( 'entrances', __( 'Entrances', D ) ),
		exits: count( 'exits', __( 'Exits', D ) ),
		events: { key: 'events', sortKey: 'pageviews', label: __( 'Times', D ), value: function ( r ) {
			return +r.pageviews;
		} },
		bounce: { key: 'bounce', sortKey: 'bounce', xlsx: 'pct', label: __( 'Bounce rate', D ), value: function ( r ) {
			return ratio( r.bounces, r.visits );
		}, format: function ( r ) {
			return SA.pct( r.bounces, r.visits, 0 );
		} },
		avgVisit: { key: 'avgVisit', sortKey: 'avg_visit', xlsx: 'time', label: __( 'Avg. visit', D ), value: function ( r ) {
			return ratio( r.duration, r.visits );
		}, format: function ( r ) {
			return SA.duration( ratio( r.duration, r.visits ) );
		} },
		avgTime: { key: 'avgTime', sortKey: 'avg_time', xlsx: 'time', label: __( 'Avg. time', D ), value: function ( r ) {
			return ratio( r.duration, r.bounces );
		}, format: function ( r ) {
			return r.bounces ? SA.duration( r.duration / r.bounces ) : '-';
		} },
		scroll: { key: 'scroll', sortKey: 'scroll', xlsx: 'pct100', label: __( 'Scroll', D ), value: function ( r ) {
			return ratio( r.value, r.bounces );
		}, format: function ( r ) {
			return r.bounces ? Math.round( r.value / r.bounces ) + '%' : '-';
		} },
		exitRate: { key: 'exitRate', sortKey: 'exit_rate', xlsx: 'pct', label: __( 'Exit rate', D ), value: function ( r ) {
			return ratio( r.exits, r.pageviews );
		}, format: function ( r ) {
			return SA.pct( r.exits || 0, r.pageviews, 0 );
		} },
		orders: { key: 'orders', sortKey: 'visits', label: __( 'Orders', D ), value: function ( r ) {
			return +r.visits;
		} },
		revenue: function ( currency ) {
			return { key: 'revenue', sortKey: 'value', xlsx: 'money', xlsxScale: Math.pow( 10, currency && currency.decimals !== undefined ? currency.decimals : 2 ), label: __( 'Revenue', D ), value: function ( r ) {
				return +r.value;
			}, format: function ( r ) {
				return SA.money( r.value, currency );
			} };
		},
		/** Change of the main count against the previous period (rows carry "prev"). */
		growth: function ( metric ) {
			return { key: 'growth', sortKey: 'growth', xlsx: 'pct', label: __( 'Change', D ), value: function ( r ) {
				var before = +r.prev || 0;
				var now = +r[ metric ] || 0;
				return before ? ( now - before ) / before : ( now ? Infinity : 0 );
			}, format: function ( r ) {
				var before = +r.prev || 0;
				var now = +r[ metric ] || 0;
				if ( ! before ) {
					return now ? h( 'span', { class: 'sa-delta is-up' }, __( 'new', D ) ) : '-';
				}
				var change = Math.round( ( ( now - before ) / before ) * 100 );
				return h( 'span', { class: 'sa-delta ' + ( 0 === change ? 'is-flat' : change > 0 ? 'is-up' : 'is-down' ) }, ( change > 0 ? '+' : '' ) + change + '%' );
			} };
		}
	};

	/* ---------- CSV ---------- */

	function cellText( value ) {
		return value && 'object' === typeof value && value.textContent !== undefined ? value.textContent : String( value );
	}

	SA.downloadCsv = function ( name, dim, rows, columns ) {
		var lines = [ [ __( 'Name', D ) ].concat( columns.map( function ( c ) {
			return c.label;
		} ) ) ];
		rows.forEach( function ( r ) {
			lines.push( [ SA.rowName( dim, r ) ].concat( columns.map( function ( c ) {
				return c.format ? cellText( c.format( r ) ) : c.value( r );
			} ) ) );
		} );
		var csv = lines.map( function ( line ) {
			return line.map( function ( cell ) {
				var s = String( cell );
				// Stops spreadsheet apps from running a cell as a formula.
				if ( /^[=+\-@]/.test( s ) && isNaN( Number( s ) ) ) {
					s = "'" + s;
				}
				return '"' + s.replace( /"/g, '""' ) + '"';
			} ).join( ',' );
		} ).join( '\n' );
		var blob = new Blob( [ '﻿' + csv ], { type: 'text/csv;charset=utf-8' } );
		var a = h( 'a', { href: URL.createObjectURL( blob ), download: 'smarto-analytics-' + name + '.csv' } );
		document.body.appendChild( a );
		a.click();
		setTimeout( function () {
			URL.revokeObjectURL( a.href );
			a.remove();
		}, 500 );
	};

	/** CSV of a paged table: asks the server for up to 500 rows in the current sort. */
	SA.csvButton = function ( screen, dim, columns ) {
		return h( 'button', {
			type: 'button',
			class: 'sa-button is-small',
			title: __( 'Download as a CSV file', D ),
			onclick: function () {
				SA.fetchScreen( screen, { limit: 500, offset: 0 } ).then( function ( data ) {
					SA.downloadCsv( screen + '-' + dim, dim, ( data.table && data.table.rows ) || [], columns );
				} );
			}
		}, __( 'CSV', D ) );
	};

	/** Excel file of a paged table, like the CSV button. */
	SA.xlsxButton = function ( screen, dim, columns ) {
		return h( 'button', {
			type: 'button',
			class: 'sa-button is-small',
			title: __( 'Download as an Excel file', D ),
			onclick: function () {
				SA.fetchScreen( screen, { limit: 500, offset: 0 } ).then( function ( data ) {
					SA.downloadXlsx( screen + '-' + dim, dim, ( data.table && data.table.rows ) || [], columns );
				} );
			}
		}, __( 'Excel', D ) );
	};

	/* ---------- Tables ---------- */

	/**
	 * A table whose headers sort it. With opts.server the server sorts (paged
	 * tables); otherwise the rows are sorted here. Every table without server
	 * buttons gets its own column chooser, CSV and Excel buttons.
	 */
	SA.table = function ( dim, rows, columns, opts ) {
		opts = opts || {};
		if ( ! rows || ! rows.length ) {
			return SA.emptyState( opts.empty );
		}
		var allColumns = columns;
		var colKey = opts.columnsKey || state.screen + '.' + dim;
		columns = SA.visibleColumns( colKey, allColumns );
		var wrap = h( 'div', { class: 'sa-table-wrap' } );
		var local = { key: '', order: 'desc' };
		var list = rows.slice();

		function sortedBy( column ) {
			return opts.server ? opts.server.sort === column.sortKey : local.key === column.key;
		}

		function currentOrder() {
			return opts.server ? opts.server.order : local.order;
		}

		function header( column ) {
			var active = sortedBy( column );
			var order = currentOrder();
			return h( 'th', { scope: 'col', 'aria-sort': active ? ( 'asc' === order ? 'ascending' : 'descending' ) : null },
				false === opts.sortable ? column.label : h( 'button', {
					type: 'button',
					class: 'sa-sort' + ( active ? ' is-' + order : '' ),
					onclick: function () {
						var next = active && 'desc' === order ? 'asc' : 'desc';
						if ( opts.server ) {
							opts.server.onSort( column.sortKey, next );
							return;
						}
						local.key = column.key;
						local.order = next;
						list.sort( function ( a, b ) {
							var x = column.value( a );
							var y = column.value( b );
							var diff = x === y ? 0 : ( x > y ? 1 : -1 );
							return 'asc' === next ? diff : -diff;
						} );
						draw();
					}
				}, column.label )
			);
		}

		function draw() {
			var max = 0;
			list.forEach( function ( r ) {
				max = Math.max( max, columns[ 0 ].value( r ) );
			} );
			wrap.innerHTML = '';
			wrap.appendChild( h( 'table', { class: 'sa-table' },
				opts.caption ? h( 'caption', { class: 'screen-reader-text' }, opts.caption ) : null,
				h( 'thead', {}, h( 'tr', {}, h( 'th', { scope: 'col' }, opts.labelHeader || __( 'Name', D ) ), columns.map( header ) ) ),
				h( 'tbody', {}, list.map( function ( r ) {
					var share = max ? Math.round( ( 100 * columns[ 0 ].value( r ) ) / max ) : 0;
					return h( 'tr', {},
						h( 'td', { class: 'sa-cell-bar', style: { '--sa-bar': share + '%' } }, opts.labelCell ? opts.labelCell( r ) : SA.cellLabel( dim, r ) ),
						columns.map( function ( c ) {
							return h( 'td', {}, c.format ? c.format( r ) : num( c.value( r ) ) );
						} )
					);
				} ) )
			) );
		}
		draw();

		SA.exports.push( {
			el: wrap,
			dim: dim,
			name: opts.csvName || dim,
			labelHeader: opts.labelHeader,
			cols: function () {
				return columns;
			},
			rows: opts.exportRows || function () {
				return list;
			}
		} );

		if ( opts.server || false === opts.csv ) {
			return wrap;
		}
		return h( 'div', {}, wrap, h( 'div', { class: 'sa-table-tools is-end' },
			SA.columnPicker( colKey, allColumns, function () {
				columns = SA.visibleColumns( colKey, allColumns );
				draw();
			} ),
			h( 'button', {
				type: 'button',
				class: 'sa-button is-small',
				title: __( 'Download as a CSV file', D ),
				onclick: function () {
					SA.downloadCsv( opts.csvName || dim, dim, list, columns );
				}
			}, __( 'CSV', D ) ),
			h( 'button', {
				type: 'button',
				class: 'sa-button is-small',
				title: __( 'Download as an Excel file', D ),
				onclick: function () {
					SA.downloadXlsx( opts.csvName || dim, dim, list, columns, opts.labelHeader );
				}
			}, __( 'Excel', D ) )
		) );
	};

	SA.pager = function ( total, onPage ) {
		var limit = 25;
		if ( total <= limit && ! state.search ) {
			return null;
		}
		var page = Math.floor( state.offset / limit ) + 1;
		var pages = Math.max( 1, Math.ceil( total / limit ) );
		return h( 'div', { class: 'sa-table-tools' },
			h( 'span', { class: 'sa-muted' }, SA.sprintf( __( 'Page %1$d of %2$d', D ), page, pages ) ),
			h( 'span', {},
				h( 'button', { type: 'button', class: 'sa-button is-small', disabled: page <= 1, onclick: function () {
					state.offset = Math.max( 0, state.offset - limit );
					onPage();
				} }, __( 'Previous', D ) ),
				' ',
				h( 'button', { type: 'button', class: 'sa-button is-small', disabled: page >= pages, onclick: function () {
					state.offset += limit;
					onPage();
				} }, __( 'Next', D ) )
			)
		);
	};

	SA.searchBox = function () {
		var input = h( 'input', {
			type: 'search',
			class: 'sa-input',
			placeholder: __( 'Search', D ),
			'aria-label': __( 'Search this table', D ),
			value: state.search
		} );
		var timer = null;
		input.addEventListener( 'input', function () {
			clearTimeout( timer );
			timer = setTimeout( function () {
				state.search = input.value.trim();
				state.offset = 0;
				SA.load();
			}, 350 );
		} );
		return input;
	};

	/**
	 * A paged report table with tabs, search, server sorting, CSV and, with
	 * compare on, a change column.
	 */
	SA.tableScreen = function ( d, conf ) {
		var tab = d.tab;
		var dim = conf.dimFor( tab );
		var columns = conf.columns( tab ).slice();
		var hasPrev = d.table.rows.some( function ( r ) {
			return undefined !== r.prev;
		} );
		if ( hasPrev ) {
			columns.push( SA.COL.growth( d.table.metric ) );
		}
		var colKey = state.screen + '.' + dim;
		var visible = SA.visibleColumns( colKey, columns );
		var screen = state.screen;
		var tools = h( 'span', { class: 'sa-controls' }, false === conf.search ? null : SA.searchBox(), SA.columnPicker( colKey, columns, SA.load ), SA.csvButton( screen, dim, visible ), SA.xlsxButton( screen, dim, visible ) );
		SA.els.content.appendChild( SA.card( conf.title, [
			SA.tabs( conf.tabs, tab, function ( next ) {
				state.tabs[ state.screen ] = next;
				state.offset = 0;
				state.search = '';
				state.sort = '';
				SA.load();
			}, conf.counts ),
			SA.table( dim, d.table.rows, columns, {
				empty: conf.empty,
				labelHeader: conf.labelHeader && conf.labelHeader( tab ),
				labelCell: conf.labelCell,
				columnsKey: colKey,
				exportRows: function () {
					return SA.fetchScreen( screen, { limit: 500, offset: 0 } ).then( function ( data ) {
						return ( data.table && data.table.rows ) || [];
					} );
				},
				server: {
					sort: d.table.sort,
					order: d.table.order,
					onSort: function ( key, order ) {
						state.sort = key;
						state.order = order;
						state.offset = 0;
						SA.load();
					}
				}
			} ),
			SA.pager( d.table.total, SA.load )
		], { tools: tools } ) );
	};

	/* ---------- Charts ---------- */

	SA.topList = function ( dim, result, metric, maxRows ) {
		var el = h( 'div', {} );
		var rows = ( result && result.rows ) || [];
		if ( ! rows.length ) {
			el.appendChild( SA.emptyState() );
			return el;
		}
		var filterKey = SA.FILTER_DIMS[ dim ];
		SA.chart( 'hbars', el, {
			rows: rows.map( function ( r ) {
				return { label: r.title || SA.labelFor( dim, r.label ), value: +r[ metric ], secondary: r.title && r.title !== r.label ? r.label : '' };
			} )
		}, { label: '', maxRows: maxRows || 8, valueHeader: SA.COL[ metric ] ? SA.COL[ metric ].label : metric } );
		if ( filterKey ) {
			el.addEventListener( 'click', function ( e ) {
				var item = e.target.closest( 'li' );
				if ( ! item || ! item.parentNode ) {
					return;
				}
				var index = Array.prototype.indexOf.call( item.parentNode.children, item );
				if ( rows[ index ] ) {
					SA.addFilter( filterKey, rows[ index ].label );
				}
			} );
		}
		return el;
	};

	SA.trendChart = function ( title, trend, options ) {
		var el = h( 'div', {} );
		var c = SA.card( title, el, options );
		if ( ! trend || ! trend.series || ! trend.series.length ) {
			el.appendChild( SA.emptyState() );
			return c;
		}
		SA.chart( 'line', el, {
			labels: trend.labels.map( function ( label ) {
				return SA.bucketLabel( label, trend.unit || 'day' );
			} ),
			series: trend.series.map( function ( s ) {
				return { name: options && options.nameFor ? options.nameFor( s.name ) : s.name, values: s.values, area: options && options.stacked };
			} )
		}, Object.assign( { label: title, height: 240, stacked: !! ( options && options.stacked ) }, options && options.chart ) );
		return c;
	};

	SA.donut = function ( title, dim, result, metric ) {
		var el = h( 'div', {} );
		var rows = ( result && result.rows ) || [];
		if ( ! rows.length ) {
			el.appendChild( SA.emptyState() );
		} else {
			SA.chart( 'donut', el, { rows: rows.map( function ( r ) {
				return { label: SA.labelFor( dim, r.label ), value: +r[ metric || 'visits' ] };
			} ) }, { label: title } );
		}
		return SA.card( title, el );
	};
}() );
