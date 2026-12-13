/**
 * Smarto Analytics chart kit.
 *
 * Small dependency-free SVG charts for the admin dashboard.
 * Colors come from CSS custom properties on the chart container.
 * Exposes window.SmartoCharts.
 */
( function ( window, document ) {
	'use strict';

	const SVG_NS = 'http://www.w3.org/2000/svg';

	const FALLBACK = {
		series: [ '#0c4ee8', '#2d8967', '#e0a526', '#d9482b', '#0f1f9e', '#4fb0d9', '#7a8a2e', '#9a6a3a' ],
		grid: '#e9eef1',
		text: '#5f676e',
		compare: '#a3adb5',
		surface: '#ffffff',
	};

	const I18N = {
		viewTable: 'View as table',
		viewChart: 'View as chart',
		other: 'Other',
		total: 'Total',
		empty: 'No data for this period',
		label: 'Label',
		value: 'Value',
		share: 'Share',
		details: 'Details',
		less: 'Less',
		more: 'More',
	};

	/* Formatting */

	const formatterCache = {};

	function getLocale() {
		return document.documentElement.lang || undefined;
	}

	function getFormatter( key, settings ) {
		const id = key + '|' + ( getLocale() || '' );
		if ( ! ( id in formatterCache ) ) {
			let formatter = null;
			try {
				formatter = new Intl.NumberFormat( getLocale(), settings );
			} catch ( e ) {
				try {
					formatter = new Intl.NumberFormat( undefined, settings );
				} catch ( e2 ) {
					formatter = null;
				}
			}
			formatterCache[ id ] = formatter;
		}
		return formatterCache[ id ];
	}

	function compactFallback( n ) {
		const units = [ [ 1e9, 'B' ], [ 1e6, 'M' ], [ 1e3, 'K' ] ];
		for ( const [ size, suffix ] of units ) {
			if ( Math.abs( n ) >= size ) {
				const v = n / size;
				return ( Math.abs( v ) < 10 ? Math.round( v * 10 ) / 10 : Math.round( v ) ) + suffix;
			}
		}
		return String( Math.round( n * 100 ) / 100 );
	}

	function formatNumber( n ) {
		const value = Number( n );
		if ( ! isFinite( value ) ) {
			return '0';
		}
		const formatter = getFormatter( 'compact', { notation: 'compact' } );
		if ( formatter && formatter.resolvedOptions().notation === 'compact' ) {
			return formatter.format( value );
		}
		return compactFallback( value );
	}

	function formatFull( n ) {
		const value = Number( n ) || 0;
		const formatter = getFormatter( 'full', { maximumFractionDigits: 2 } );
		return formatter ? formatter.format( value ) : String( value );
	}

	function formatPercent( ratio ) {
		const formatter = getFormatter( 'pct', { style: 'percent', maximumFractionDigits: 1 } );
		return formatter ? formatter.format( ratio ) : Math.round( ratio * 1000 ) / 10 + '%';
	}

	function formatDuration( seconds ) {
		const total = Math.max( 0, Math.round( Number( seconds ) || 0 ) );
		const pad = ( v ) => ( v < 10 ? '0' : '' ) + v;
		if ( total < 60 ) {
			return total + 's';
		}
		const minutes = Math.floor( total / 60 );
		if ( total < 3600 ) {
			return minutes + 'm ' + pad( total % 60 ) + 's';
		}
		return Math.floor( total / 3600 ) + 'h ' + pad( minutes % 60 ) + 'm';
	}

	/* Helpers */

	function num( v ) {
		const n = Number( v );
		return isFinite( n ) ? n : 0;
	}

	function round( n ) {
		return Math.round( n * 100 ) / 100;
	}

	function maxOf( list ) {
		return list.reduce( ( m, v ) => ( v > m ? v : m ), -Infinity );
	}

	function svgEl( tag, attrs, parent ) {
		const node = document.createElementNS( SVG_NS, tag );
		Object.keys( attrs || {} ).forEach( ( key ) => {
			if ( attrs[ key ] !== undefined && attrs[ key ] !== null ) {
				node.setAttribute( key, attrs[ key ] );
			}
		} );
		if ( parent ) {
			parent.appendChild( node );
		}
		return node;
	}

	function svgText( attrs, text, parent ) {
		const node = svgEl( 'text', attrs, parent );
		node.textContent = text;
		return node;
	}

	function htmlEl( tag, className, parent, text ) {
		const node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text !== undefined ) {
			node.textContent = text;
		}
		if ( parent ) {
			parent.appendChild( node );
		}
		return node;
	}

	function prefersReducedMotion() {
		return !! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
	}

	function safeHref( href ) {
		if ( ! href ) {
			return '';
		}
		try {
			const url = new URL( href, window.location.href );
			return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : '';
		} catch ( e ) {
			return '';
		}
	}

	function readColors( el ) {
		const style = window.getComputedStyle( el );
		const pick = ( name, fallback ) => style.getPropertyValue( name ).trim() || fallback;
		return {
			series: FALLBACK.series.map( ( color, i ) => pick( '--sa-chart-' + ( i + 1 ), color ) ),
			grid: pick( '--sa-grid', FALLBACK.grid ),
			text: pick( '--sa-axis-text', FALLBACK.text ),
			compare: pick( '--sa-compare', FALLBACK.compare ),
			surface: pick( '--sa-surface', FALLBACK.surface ),
		};
	}

	function palette( el ) {
		return readColors( el || document.documentElement ).series;
	}

	function niceScale( maxValue, integers ) {
		const max = maxValue > 0 ? maxValue : ( integers ? 4 : 1 );
		const raw = max / 4;
		const magnitude = Math.pow( 10, Math.floor( Math.log10( raw ) ) );
		const norm = raw / magnitude;
		let step = norm <= 1 ? 1 : norm <= 2 ? 2 : norm <= 2.5 ? 2.5 : norm <= 5 ? 5 : 10;
		step *= magnitude;
		if ( integers && step % 1 !== 0 ) {
			step = Math.ceil( step );
		}
		const count = Math.ceil( max / step - 1e-9 );
		const ticks = [];
		for ( let k = 0; k <= count; k++ ) {
			ticks.push( Math.round( k * step * 1e6 ) / 1e6 );
		}
		return { max: ticks[ ticks.length - 1 ], ticks };
	}

	function watchResize( el, callback ) {
		let timer = null;
		let lastWidth = el.clientWidth;
		const onResize = () => {
			clearTimeout( timer );
			timer = setTimeout( () => {
				const width = el.clientWidth;
				if ( width !== lastWidth ) {
					lastWidth = width;
					callback();
				}
			}, 120 );
		};
		if ( 'ResizeObserver' in window ) {
			const observer = new window.ResizeObserver( onResize );
			observer.observe( el );
			return () => {
				clearTimeout( timer );
				observer.disconnect();
			};
		}
		window.addEventListener( 'resize', onResize );
		return () => {
			clearTimeout( timer );
			window.removeEventListener( 'resize', onResize );
		};
	}

	function createTooltip( host ) {
		const tip = htmlEl( 'div', 'sa-chart-tooltip', host );
		tip.setAttribute( 'aria-hidden', 'true' );
		tip.hidden = true;

		return {
			// x and y are in the ref element's viewBox units.
			show( title, rows, x, y, ref, viewWidth ) {
				tip.textContent = '';
				if ( title ) {
					htmlEl( 'div', 'sa-chart-tooltip-title', tip, title );
				}
				rows.forEach( ( row ) => {
					if ( row.note ) {
						htmlEl( 'div', 'sa-chart-tooltip-row is-note', tip, row.name );
						return;
					}
					const line = htmlEl( 'div', 'sa-chart-tooltip-row', tip );
					const swatch = htmlEl( 'span', 'sa-chart-swatch' + ( row.dashed ? ' is-dashed' : '' ), line );
					swatch.style.setProperty( '--sa-swatch', row.color );
					if ( row.name ) {
						htmlEl( 'span', 'sa-chart-tooltip-name', line, row.name );
					}
					htmlEl( 'span', 'sa-chart-tooltip-value', line, row.value );
				} );
				tip.hidden = false;

				const hostRect = host.getBoundingClientRect();
				const refRect = ref.getBoundingClientRect();
				const scale = viewWidth ? refRect.width / viewWidth : 1;
				const ax = refRect.left - hostRect.left + x * scale;
				const ay = refRect.top - hostRect.top + y * scale;
				const width = tip.offsetWidth;
				let left = ax + 14;
				if ( left + width > host.clientWidth ) {
					left = ax - 14 - width;
				}
				left = Math.max( 0, Math.min( left, host.clientWidth - width ) );
				const top = Math.max( 0, ay - tip.offsetHeight / 2 );
				tip.style.transform = 'translate(' + round( left ) + 'px, ' + round( top ) + 'px)';
			},
			hide() {
				tip.hidden = true;
			},
		};
	}

	// Roving tabindex: one tab stop per chart, arrow keys move between points.
	function rove( root, hits, activate, clear, columns ) {
		let current = 0;

		const go = ( i, focus ) => {
			hits[ current ].setAttribute( 'tabindex', '-1' );
			current = i;
			hits[ i ].setAttribute( 'tabindex', '0' );
			if ( focus ) {
				hits[ i ].focus();
			}
			activate( i );
		};

		hits.forEach( ( hit, i ) => {
			hit.setAttribute( 'tabindex', i === 0 ? '0' : '-1' );
			hit.addEventListener( 'mouseenter', () => activate( i ) );
			hit.addEventListener( 'focus', () => go( i, false ) );
			hit.addEventListener( 'keydown', ( event ) => {
				let next = null;
				switch ( event.key ) {
					case 'ArrowRight':
						next = i + 1;
						break;
					case 'ArrowLeft':
						next = i - 1;
						break;
					case 'ArrowDown':
						next = i + ( columns || 1 );
						break;
					case 'ArrowUp':
						next = i - ( columns || 1 );
						break;
					case 'Home':
						next = 0;
						break;
					case 'End':
						next = hits.length - 1;
						break;
					case 'Escape':
						clear();
						return;
					default:
						return;
				}
				event.preventDefault();
				if ( next >= 0 && next < hits.length ) {
					go( next, true );
				}
			} );
		} );

		root.addEventListener( 'mouseleave', () => {
			if ( root.contains( document.activeElement ) ) {
				activate( current );
			} else {
				clear();
			}
		} );
		root.addEventListener( 'focusout', ( event ) => {
			if ( ! root.contains( event.relatedTarget ) ) {
				clear();
			}
		} );
	}

	function renderLegend( parent, items ) {
		const list = htmlEl( 'ul', 'sa-chart-legend', parent );
		items.forEach( ( item ) => {
			const li = htmlEl( 'li', 'sa-chart-legend-item', list );
			const swatch = htmlEl( 'span', 'sa-chart-swatch' + ( item.dashed ? ' is-dashed' : '' ), li );
			swatch.style.setProperty( '--sa-swatch', item.color );
			htmlEl( 'span', 'sa-chart-legend-label', li, item.name );
		} );
		return list;
	}

	function buildTable( caption, head, rows ) {
		const table = htmlEl( 'table', 'sa-sr-table' );
		if ( caption ) {
			htmlEl( 'caption', '', table, caption );
		}
		const headRow = htmlEl( 'tr', '', htmlEl( 'thead', '', table ) );
		head.forEach( ( cell ) => {
			htmlEl( 'th', '', headRow, cell ).setAttribute( 'scope', 'col' );
		} );
		const tbody = htmlEl( 'tbody', '', table );
		rows.forEach( ( row ) => {
			const tr = htmlEl( 'tr', '', tbody );
			row.forEach( ( cell, i ) => {
				const node = htmlEl( i === 0 ? 'th' : 'td', '', tr, cell );
				if ( i === 0 ) {
					node.setAttribute( 'scope', 'row' );
				}
			} );
		} );
		return table;
	}

	/* Chart shell: toolbar, body, table, resize and lifecycle. */

	function createChart( container, data, options, renderer ) {
		let opts = Object.assign( { label: '', tableToggle: true }, renderer.defaults, options || {} );
		let current = data;
		let showTable = false;
		let firstRender = true;
		const reduced = prefersReducedMotion();
		const classes = [ 'sa-chart', 'sa-chart-' + renderer.name ];
		if ( reduced ) {
			classes.push( 'sa-chart-reduced-motion' );
		}

		container.textContent = '';
		classes.forEach( ( name ) => container.classList.add( name ) );

		let toggle = null;
		if ( opts.tableToggle !== false ) {
			toggle = htmlEl( 'button', 'sa-chart-toggle', htmlEl( 'div', 'sa-chart-toolbar', container ) );
			toggle.type = 'button';
			toggle.addEventListener( 'click', () => {
				showTable = ! showTable;
				applyView();
			} );
		}
		const body = htmlEl( 'div', 'sa-chart-body', container );
		const tableWrap = htmlEl( 'div', 'sa-chart-table', container );

		const i18n = () => Object.assign( {}, I18N, opts.i18n || {} );

		function applyView() {
			container.classList.toggle( 'is-table-view', showTable );
			body.hidden = showTable;
			if ( toggle ) {
				const strings = i18n();
				toggle.textContent = showTable ? strings.viewChart : strings.viewTable;
			}
			// HTML charts are already readable, so their copy of the table stays out of the reading order.
			const table = tableWrap.firstChild;
			if ( renderer.htmlBody && table ) {
				if ( showTable ) {
					table.removeAttribute( 'aria-hidden' );
				} else {
					table.setAttribute( 'aria-hidden', 'true' );
				}
			}
		}

		function render() {
			const style = window.getComputedStyle( container );
			const inner = container.clientWidth - num( parseFloat( style.paddingLeft ) ) - num( parseFloat( style.paddingRight ) );
			const ctx = {
				body,
				width: Math.max( 120, Math.floor( container.clientWidth ? inner : 600 ) ),
				colors: readColors( container ),
				opts,
				i18n: i18n(),
			};

			body.textContent = '';
			tableWrap.textContent = '';

			if ( renderer.isEmpty( current ) ) {
				showTable = false;
				htmlEl( 'p', 'sa-chart-empty', body, ctx.i18n.empty );
			} else {
				renderer.draw( ctx, current );
				if ( ! renderer.htmlBody ) {
					ctx.tooltip = createTooltip( body );
				}
				tableWrap.appendChild( renderer.table( ctx, current ) );
			}
			if ( toggle ) {
				toggle.hidden = renderer.isEmpty( current );
			}

			if ( firstRender && ! reduced ) {
				container.classList.add( 'is-entering' );
				setTimeout( () => container.classList.remove( 'is-entering' ), 400 );
			}
			firstRender = false;
			applyView();
		}

		const stopWatching = watchResize( container, render );
		render();

		return {
			update( next, nextOptions ) {
				if ( next !== undefined ) {
					current = next;
				}
				if ( nextOptions ) {
					opts = Object.assign( {}, opts, nextOptions );
				}
				render();
			},
			destroy() {
				stopWatching();
				container.textContent = '';
				classes.concat( [ 'is-table-view', 'is-entering' ] ).forEach( ( name ) => container.classList.remove( name ) );
			},
		};
	}

	/* Line and bar charts */

	function barPath( x, y, w, h, r ) {
		r = Math.max( 0, Math.min( r, w / 2, h ) );
		return 'M' + round( x ) + ' ' + round( y + h ) +
			'V' + round( y + r ) +
			'Q' + round( x ) + ' ' + round( y ) + ' ' + round( x + r ) + ' ' + round( y ) +
			'H' + round( x + w - r ) +
			'Q' + round( x + w ) + ' ' + round( y ) + ' ' + round( x + w ) + ' ' + round( y + r ) +
			'V' + round( y + h ) + 'Z';
	}

	function drawCartesian( ctx, data, kind ) {
		const { opts, colors, width, body, i18n } = ctx;
		const labels = data.labels.map( String );
		const n = labels.length;
		const height = opts.height || 260;
		const columns = kind === 'line' && !! opts.bars;
		const banded = kind === 'bars' || columns;
		const stacked = !! opts.stacked && ! columns;
		const yFormat = opts.yFormat || formatNumber;
		const valueFormat = opts.valueFormat || opts.yFormat || formatFull;

		const totals = new Array( n ).fill( 0 );
		let colorIndex = 0;
		let integers = true;
		let maxY = 0;

		const series = data.series.map( ( source, index ) => {
			const item = { name: source.name || '', compare: !! source.compare, area: !! source.area, values: [], lo: [], hi: [] };
			item.color = item.compare ? colors.compare : colors.series[ colorIndex++ % colors.series.length ];
			item.dashed = item.compare && kind === 'line' && ! ( columns && index === 0 );
			const stacks = stacked && ! ( item.compare && kind === 'line' );
			for ( let i = 0; i < n; i++ ) {
				const v = num( source.values && source.values[ i ] );
				const lo = stacks ? totals[ i ] : 0;
				if ( v % 1 !== 0 ) {
					integers = false;
				}
				if ( stacks ) {
					totals[ i ] += v;
				}
				item.values.push( v );
				item.lo.push( lo );
				item.hi.push( lo + v );
				maxY = Math.max( maxY, lo + v );
			}
			return item;
		} );

		if ( series.length > 1 ) {
			renderLegend( body, series );
		}

		const scale = niceScale( maxY, integers );
		const tickLabels = scale.ticks.map( ( t ) => String( yFormat( t ) ) );
		const pad = {
			top: 10,
			right: 12,
			bottom: 26,
			left: Math.ceil( maxOf( tickLabels.map( ( t ) => t.length ) ) * 6.5 ) + 14,
		};
		const plotW = Math.max( 10, width - pad.left - pad.right );
		const plotH = Math.max( 10, height - pad.top - pad.bottom );
		const band = plotW / n;
		const step = n > 1 ? plotW / ( n - 1 ) : plotW;
		const yAt = ( v ) => pad.top + plotH - ( v / scale.max ) * plotH;
		const xAt = ( i ) => {
			if ( banded ) {
				return pad.left + band * ( i + 0.5 );
			}
			return n > 1 ? pad.left + step * i : pad.left + plotW / 2;
		};

		const svg = svgEl( 'svg', {
			class: 'sa-chart-svg',
			viewBox: '0 0 ' + width + ' ' + height,
			width: '100%',
			height,
			role: 'img',
			'aria-label': opts.label || null,
		}, body );

		const grid = svgEl( 'g', { class: 'sa-chart-grid' }, svg );
		scale.ticks.forEach( ( t, k ) => {
			const y = Math.round( yAt( t ) ) + 0.5;
			svgEl( 'line', { x1: pad.left, x2: width - pad.right, y1: y, y2: y, stroke: colors.grid, 'shape-rendering': 'crispEdges' }, grid );
			svgText( { class: 'sa-chart-tick', x: pad.left - 8, y: y + 4, 'text-anchor': 'end', fill: colors.text }, tickLabels[ k ], grid );
		} );

		const slot = banded ? band : step;
		const every = Math.max( 1, Math.ceil( ( maxOf( labels.map( ( l ) => l.length ) ) * 6.2 + 12 ) / slot ) );
		labels.forEach( ( label, i ) => {
			if ( i % every !== 0 ) {
				return;
			}
			let anchor = 'middle';
			if ( ! banded && n > 1 && i === 0 ) {
				anchor = 'start';
			} else if ( ! banded && n > 1 && i === n - 1 ) {
				anchor = 'end';
			}
			svgText( { class: 'sa-chart-tick', x: round( xAt( i ) ), y: height - 8, 'text-anchor': anchor, fill: colors.text }, label, grid );
		} );

		const hoverBand = banded ? svgEl( 'rect', { class: 'sa-chart-hover-band', y: pad.top, width: round( band ), height: plotH, fill: colors.grid, visibility: 'hidden' }, svg ) : null;

		const barSeries = kind === 'bars' ? series : ( columns ? [ series[ 0 ] ] : [] );
		const lineSeries = kind === 'line' ? ( columns ? series.slice( 1 ) : series ) : [];

		if ( barSeries.length ) {
			const group = svgEl( 'g', { class: 'sa-chart-bars' }, svg );
			if ( stacked ) {
				const w = Math.min( band * 0.62, 48 );
				for ( let i = 0; i < n; i++ ) {
					let topIndex = -1;
					barSeries.forEach( ( s, j ) => {
						if ( s.values[ i ] > 0 ) {
							topIndex = j;
						}
					} );
					barSeries.forEach( ( s, j ) => {
						if ( s.values[ i ] <= 0 ) {
							return;
						}
						const y1 = yAt( s.hi[ i ] );
						const h = Math.max( 1, yAt( s.lo[ i ] ) - y1 );
						svgEl( 'path', { d: barPath( xAt( i ) - w / 2, y1, w, h, j === topIndex ? 3 : 0 ), fill: s.color }, group );
					} );
				}
			} else {
				const count = barSeries.length;
				const groupW = Math.min( band * ( count > 1 ? 0.8 : 0.62 ), count * ( count > 1 ? 24 : 48 ) );
				const barW = groupW / count;
				const gap = count > 1 && barW > 6 ? 2 : 0;
				for ( let i = 0; i < n; i++ ) {
					barSeries.forEach( ( s, j ) => {
						if ( s.values[ i ] <= 0 ) {
							return;
						}
						const y1 = yAt( s.hi[ i ] );
						const h = Math.max( 1, yAt( 0 ) - y1 );
						const x = xAt( i ) - groupW / 2 + j * barW + gap / 2;
						svgEl( 'path', { d: barPath( x, y1, barW - gap, h, 3 ), fill: s.color }, group );
					} );
				}
			}
		}

		const crosshair = lineSeries.length && ! banded ? svgEl( 'line', {
			class: 'sa-chart-crosshair',
			y1: pad.top,
			y2: pad.top + plotH,
			stroke: colors.text,
			'stroke-opacity': 0.4,
			'stroke-dasharray': '3 3',
			visibility: 'hidden',
		}, svg ) : null;

		if ( lineSeries.length ) {
			const group = svgEl( 'g', { class: 'sa-chart-lines' }, svg );
			const ordered = lineSeries.filter( ( s ) => s.compare ).concat( lineSeries.filter( ( s ) => ! s.compare ) );
			const points = ( list ) => list.map( ( v, i ) => round( xAt( i ) ) + ' ' + round( yAt( v ) ) );

			ordered.forEach( ( s ) => {
				const filled = s.area || ( stacked && ! s.compare );
				if ( filled && n > 1 ) {
					svgEl( 'path', {
						d: 'M' + points( s.hi ).join( 'L' ) + 'L' + points( s.lo ).reverse().join( 'L' ) + 'Z',
						fill: s.color,
						'fill-opacity': stacked ? 0.22 : 0.12,
					}, group );
				}
			} );
			ordered.forEach( ( s ) => {
				if ( n === 1 ) {
					svgEl( 'circle', { cx: round( xAt( 0 ) ), cy: round( yAt( s.hi[ 0 ] ) ), r: 3, fill: s.color }, group );
					return;
				}
				svgEl( 'path', {
					d: 'M' + points( s.hi ).join( 'L' ),
					fill: 'none',
					stroke: s.color,
					'stroke-width': s.compare ? 1.75 : 2,
					'stroke-dasharray': s.compare ? '5 4' : null,
					'stroke-linejoin': 'round',
					'stroke-linecap': 'round',
				}, group );
			} );
		}

		// Notes: a thin line and a marker on the x axis; the texts show in the tooltip.
		const notesAt = {};
		( data.notes || [] ).forEach( ( note ) => {
			if ( note && note.index >= 0 && note.index < n ) {
				notesAt[ note.index ] = ( notesAt[ note.index ] || [] ).concat( note.items || [] );
			}
		} );
		const noteIndexes = Object.keys( notesAt ).map( Number );
		if ( noteIndexes.length ) {
			const group = svgEl( 'g', { class: 'sa-chart-notes', 'aria-hidden': 'true' }, svg );
			noteIndexes.forEach( ( i ) => {
				const x = round( xAt( i ) );
				const alert = notesAt[ i ].some( ( item ) => item.alert );
				svgEl( 'line', { x1: x, x2: x, y1: pad.top, y2: pad.top + plotH, stroke: colors.text, 'stroke-opacity': 0.25, 'stroke-dasharray': '2 3' }, group );
				svgEl( 'circle', { class: 'sa-chart-note' + ( alert ? ' is-alert' : '' ), cx: x, cy: pad.top + plotH, r: 4.5, fill: alert ? colors.series[ 0 ] : colors.surface, stroke: alert ? colors.surface : colors.text, 'stroke-width': 1.5 }, group );
			} );
		}

		const dots = lineSeries.map( ( s ) => svgEl( 'circle', { r: 4, fill: s.color, stroke: colors.surface, 'stroke-width': 2, visibility: 'hidden' }, svg ) );

		const hitW = banded ? band : step;
		const describe = ( i ) => series.map( ( s ) => ( s.name ? s.name + ' ' : '' ) + valueFormat( s.values[ i ] ) ).join( ', ' ) + ( notesAt[ i ] ? '. ' + notesAt[ i ].map( ( item ) => item.text ).join( '. ' ) : '' );
		const hits = labels.map( ( label, i ) => svgEl( 'rect', {
			class: 'sa-chart-hit',
			x: round( xAt( i ) - hitW / 2 ),
			y: pad.top,
			width: round( hitW ),
			height: plotH,
			fill: 'transparent',
			'aria-label': label + ': ' + describe( i ),
		}, svg ) );

		const activate = ( i ) => {
			const x = round( xAt( i ) );
			if ( hoverBand ) {
				hoverBand.setAttribute( 'x', round( x - band / 2 ) );
				hoverBand.setAttribute( 'visibility', 'visible' );
			}
			if ( crosshair ) {
				crosshair.setAttribute( 'x1', x );
				crosshair.setAttribute( 'x2', x );
				crosshair.setAttribute( 'visibility', 'visible' );
			}
			lineSeries.forEach( ( s, k ) => {
				dots[ k ].setAttribute( 'cx', x );
				dots[ k ].setAttribute( 'cy', round( yAt( s.hi[ i ] ) ) );
				dots[ k ].setAttribute( 'visibility', 'visible' );
			} );
			const rows = series.map( ( s ) => ( { name: s.name, color: s.color, dashed: s.dashed, value: valueFormat( s.values[ i ] ) } ) );
			if ( stacked && series.length > 1 ) {
				rows.push( { name: i18n.total, color: 'transparent', value: valueFormat( totals[ i ] ) } );
			}
			( notesAt[ i ] || [] ).slice( 0, 6 ).forEach( ( item ) => rows.push( { name: item.text, note: true } ) );
			if ( notesAt[ i ] && notesAt[ i ].length > 6 ) {
				rows.push( { name: '+' + ( notesAt[ i ].length - 6 ), note: true } );
			}
			ctx.tooltip.show( labels[ i ], rows, x, pad.top + plotH / 2, svg, width );
		};

		const clear = () => {
			[ hoverBand, crosshair ].concat( dots ).forEach( ( node ) => node && node.setAttribute( 'visibility', 'hidden' ) );
			ctx.tooltip.hide();
		};

		rove( svg, hits, activate, clear );
	}

	function cartesianRenderer( kind ) {
		return {
			name: kind,
			defaults: { height: 260, stacked: false, bars: false },
			isEmpty: ( data ) => ! data || ! data.labels || ! data.labels.length || ! data.series || ! data.series.length,
			draw: ( ctx, data ) => drawCartesian( ctx, data, kind ),
			table( ctx, data ) {
				const format = ctx.opts.valueFormat || ctx.opts.yFormat || formatFull;
				const notes = {};
				( data.notes || [] ).forEach( ( note ) => {
					notes[ note.index ] = ( notes[ note.index ] || [] ).concat( ( note.items || [] ).map( ( item ) => item.text ) );
				} );
				const hasNotes = Object.keys( notes ).length > 0;
				const head = [ ctx.opts.xLabel || ctx.i18n.label ].concat( data.series.map( ( s ) => s.name || '' ) ).concat( hasNotes ? [ ctx.i18n.notes || 'Notes' ] : [] );
				const rows = data.labels.map( ( label, i ) => [ String( label ) ].concat( data.series.map( ( s ) => format( num( s.values && s.values[ i ] ) ) ) ).concat( hasNotes ? [ ( notes[ i ] || [] ).join( '; ' ) ] : [] ) );
				return buildTable( ctx.opts.label, head, rows );
			},
		};
	}

	/* Horizontal ranked bars (HTML) */

	const hbarsRenderer = {
		name: 'hbars',
		htmlBody: true,
		defaults: { maxRows: 10 },
		isEmpty: ( data ) => ! data || ! data.rows || ! data.rows.length,
		rows: ( ctx, data ) => data.rows.slice( 0, ctx.opts.maxRows || 10 ),
		draw( ctx, data ) {
			const { opts, colors, body } = ctx;
			const format = opts.valueFormat || formatNumber;
			const rows = hbarsRenderer.rows( ctx, data );
			const max = maxOf( rows.map( ( r ) => num( r.value ) ) ) || 1;
			const list = htmlEl( 'ol', 'sa-chart-hbars', body );
			if ( opts.label ) {
				list.setAttribute( 'aria-label', opts.label );
			}
			rows.forEach( ( row ) => {
				const item = htmlEl( 'li', 'sa-chart-hrow', list );
				const fill = htmlEl( 'span', 'sa-chart-hrow-fill', item );
				fill.setAttribute( 'aria-hidden', 'true' );
				fill.style.width = round( ( Math.max( 0, num( row.value ) ) / max ) * 100 ) + '%';
				fill.style.backgroundColor = colors.series[ 0 ];

				const label = htmlEl( 'span', 'sa-chart-hrow-label', item );
				const href = safeHref( row.href );
				const name = htmlEl( href ? 'a' : 'span', 'sa-chart-hrow-name', label, String( row.label ) );
				if ( href ) {
					name.href = href;
					if ( opts.linkTarget ) {
						name.target = opts.linkTarget;
						name.rel = 'noopener noreferrer';
					}
				}
				if ( row.secondary ) {
					htmlEl( 'span', 'sa-chart-hrow-secondary', label, String( row.secondary ) );
				}
				htmlEl( 'span', 'sa-chart-hrow-value', item, format( num( row.value ) ) );
			} );
		},
		table( ctx, data ) {
			const format = ctx.opts.valueFormat || formatNumber;
			const rows = hbarsRenderer.rows( ctx, data );
			const details = rows.some( ( r ) => r.secondary );
			const head = [ ctx.opts.labelHeader || ctx.i18n.label ]
				.concat( details ? [ ctx.i18n.details ] : [] )
				.concat( [ ctx.opts.valueHeader || ctx.i18n.value ] );
			return buildTable( ctx.opts.label, head, rows.map( ( r ) => [ String( r.label ) ]
				.concat( details ? [ r.secondary ? String( r.secondary ) : '' ] : [] )
				.concat( [ format( num( r.value ) ) ] ) ) );
		},
	};

	/* Donut */

	function donutSlices( rows, otherLabel, limit ) {
		const clean = rows
			.map( ( r ) => ( { label: String( r.label ), value: Math.max( 0, num( r.value ) ) } ) )
			.filter( ( r ) => r.value > 0 )
			.sort( ( a, b ) => b.value - a.value );
		if ( clean.length <= limit ) {
			return clean;
		}
		const slices = clean.slice( 0, limit );
		slices.push( { label: otherLabel, value: clean.slice( limit ).reduce( ( t, r ) => t + r.value, 0 ), other: true } );
		return slices;
	}

	function arcPath( c, r0, r1, a0, a1 ) {
		const large = a1 - a0 > Math.PI ? 1 : 0;
		const at = ( r, a ) => round( c + r * Math.sin( a ) ) + ' ' + round( c - r * Math.cos( a ) );
		return 'M' + at( r1, a0 ) +
			'A' + r1 + ' ' + r1 + ' 0 ' + large + ' 1 ' + at( r1, a1 ) +
			'L' + at( r0, a1 ) +
			'A' + r0 + ' ' + r0 + ' 0 ' + large + ' 0 ' + at( r0, a0 ) + 'Z';
	}

	const donutRenderer = {
		name: 'donut',
		defaults: { size: 180, maxSlices: 7 },
		isEmpty: ( data ) => ! data || ! data.rows || ! data.rows.some( ( r ) => num( r.value ) > 0 ),
		slices: ( ctx, data ) => donutSlices( data.rows, ctx.i18n.other, ctx.opts.maxSlices || 7 ),
		draw( ctx, data ) {
			const { opts, colors, body } = ctx;
			const format = opts.valueFormat || formatFull;
			const slices = donutRenderer.slices( ctx, data );
			const total = slices.reduce( ( t, s ) => t + s.value, 0 );
			const size = opts.size || 180;
			const c = size / 2;
			const outer = c - 2;
			const inner = round( outer - Math.max( 12, size * 0.15 ) );
			const gap = slices.length > 1 ? 0.012 : 0;

			const wrap = htmlEl( 'div', 'sa-chart-donut', body );
			const figure = htmlEl( 'div', 'sa-chart-donut-figure', wrap );
			figure.style.maxWidth = size + 'px';
			const svg = svgEl( 'svg', {
				class: 'sa-chart-svg',
				viewBox: '0 0 ' + size + ' ' + size,
				width: '100%',
				role: 'img',
				'aria-label': opts.label || null,
			}, figure );

			let angle = 0;
			const paths = slices.map( ( s, i ) => {
				s.color = s.other ? colors.compare : colors.series[ i % colors.series.length ];
				s.share = s.value / total;
				const a0 = angle;
				angle += s.share * Math.PI * 2;
				s.mid = ( a0 + angle ) / 2;
				const start = a0 + gap / 2;
				let end = Math.max( start + 0.0001, angle - gap / 2 );
				if ( end - start > Math.PI * 2 - 0.0002 ) {
					end = start + Math.PI * 2 - 0.0002;
				}
				return svgEl( 'path', {
					class: 'sa-chart-slice',
					d: arcPath( c, inner, outer, start, end ),
					fill: s.color,
					'aria-label': s.label + ': ' + format( s.value ) + ' (' + formatPercent( s.share ) + ')',
				}, svg );
			} );

			const centerValue = opts.centerValue !== undefined ? String( opts.centerValue ) : formatNumber( total );
			const hasLabel = !! opts.centerLabel;
			svgText( {
				class: 'sa-chart-donut-center-value',
				x: c,
				y: round( hasLabel ? c + size * 0.02 : c + size * 0.05 ),
				'text-anchor': 'middle',
				'font-size': round( size * 0.14 ),
			}, centerValue, svg );
			if ( hasLabel ) {
				svgText( {
					class: 'sa-chart-donut-center-label',
					x: c,
					y: round( c + size * 0.13 ),
					'text-anchor': 'middle',
					'font-size': 11,
					fill: colors.text,
				}, String( opts.centerLabel ), svg );
			}

			const legend = htmlEl( 'ul', 'sa-chart-donut-legend', wrap );
			const items = slices.map( ( s, i ) => {
				const li = htmlEl( 'li', 'sa-chart-donut-item', legend );
				htmlEl( 'span', 'sa-chart-swatch', li ).style.setProperty( '--sa-swatch', s.color );
				htmlEl( 'span', 'sa-chart-donut-label', li, s.label );
				htmlEl( 'span', 'sa-chart-donut-value', li, format( s.value ) );
				htmlEl( 'span', 'sa-chart-donut-pct', li, formatPercent( s.share ) );
				li.addEventListener( 'mouseenter', () => highlight( i ) );
				li.addEventListener( 'mouseleave', () => highlight( -1 ) );
				return li;
			} );

			function highlight( index ) {
				paths.forEach( ( p, k ) => p.classList.toggle( 'is-dim', index >= 0 && k !== index ) );
				items.forEach( ( li, k ) => li.classList.toggle( 'is-active', k === index ) );
			}

			const activate = ( i ) => {
				const s = slices[ i ];
				highlight( i );
				ctx.tooltip.show( s.label, [ {
					color: s.color,
					value: format( s.value ) + ' (' + formatPercent( s.share ) + ')',
				} ], c + outer * Math.sin( s.mid ), c - outer * Math.cos( s.mid ), svg, size );
			};

			rove( svg, paths, activate, () => {
				highlight( -1 );
				ctx.tooltip.hide();
			} );
		},
		table( ctx, data ) {
			const format = ctx.opts.valueFormat || formatFull;
			const slices = donutRenderer.slices( ctx, data );
			const total = slices.reduce( ( t, s ) => t + s.value, 0 );
			return buildTable(
				ctx.opts.label,
				[ ctx.i18n.label, ctx.i18n.value, ctx.i18n.share ],
				slices.map( ( s ) => [ s.label, format( s.value ), formatPercent( s.value / total ) ] )
			);
		},
	};

	/* Heatmap */

	const heatmapRenderer = {
		name: 'heatmap',
		defaults: {},
		isEmpty: ( data ) => ! data || ! data.rows || ! data.rows.length || ! data.cols || ! data.cols.length || ! data.values,
		draw( ctx, data ) {
			const { opts, colors, width, body, i18n } = ctx;
			const format = opts.valueFormat || formatFull;
			const rows = data.rows.map( String );
			const cols = data.cols.map( String );
			const valueAt = ( r, c ) => num( data.values[ r ] && data.values[ r ][ c ] );

			let max = 0;
			rows.forEach( ( row, r ) => cols.forEach( ( col, c ) => {
				max = Math.max( max, valueAt( r, c ) );
			} ) );

			const pad = { top: 2, right: 2, bottom: 22, left: Math.ceil( maxOf( rows.map( ( l ) => l.length ) ) * 6.5 ) + 10 };
			const cellW = Math.max( 4, ( width - pad.left - pad.right ) / cols.length );
			const cellH = Math.max( 14, Math.min( 28, Math.round( cellW * 0.8 ) ) );
			const height = pad.top + rows.length * cellH + pad.bottom;
			const gap = cellW > 8 ? 2 : 1;

			const svg = svgEl( 'svg', {
				class: 'sa-chart-svg',
				viewBox: '0 0 ' + width + ' ' + height,
				width: '100%',
				height,
				role: 'img',
				'aria-label': opts.label || null,
			}, body );

			rows.forEach( ( label, r ) => {
				svgText( { class: 'sa-chart-tick', x: pad.left - 8, y: round( pad.top + r * cellH + cellH / 2 + 4 ), 'text-anchor': 'end', fill: colors.text }, label, svg );
			} );
			const every = Math.max( 1, Math.ceil( ( maxOf( cols.map( ( l ) => l.length ) ) * 6.2 + 6 ) / cellW ) );
			cols.forEach( ( label, c ) => {
				if ( c % every === 0 ) {
					svgText( { class: 'sa-chart-tick', x: round( pad.left + c * cellW + cellW / 2 ), y: height - 6, 'text-anchor': 'middle', fill: colors.text }, label, svg );
				}
			} );

			const cells = [];
			rows.forEach( ( rowLabel, r ) => cols.forEach( ( colLabel, c ) => {
				const v = valueAt( r, c );
				cells.push( svgEl( 'rect', {
					class: 'sa-chart-cell',
					x: round( pad.left + c * cellW + gap / 2 ),
					y: round( pad.top + r * cellH + gap / 2 ),
					width: round( cellW - gap ),
					height: cellH - gap,
					rx: 2,
					fill: v > 0 ? colors.series[ 0 ] : colors.grid,
					'fill-opacity': v > 0 ? round( 0.15 + 0.85 * ( v / max ) ) : 1,
					'aria-label': rowLabel + ' ' + colLabel + ': ' + format( v ),
				}, svg ) );
			} ) );

			const activate = ( i ) => {
				const r = Math.floor( i / cols.length );
				const c = i % cols.length;
				cells.forEach( ( cell, k ) => cell.classList.toggle( 'is-active', k === i ) );
				ctx.tooltip.show( rows[ r ] + ' ' + cols[ c ], [ {
					color: colors.series[ 0 ],
					name: opts.seriesName || i18n.value,
					value: format( valueAt( r, c ) ),
				} ], pad.left + c * cellW + cellW / 2, pad.top + r * cellH + cellH / 2, svg, width );
			};
			const clear = () => {
				cells.forEach( ( cell ) => cell.classList.remove( 'is-active' ) );
				ctx.tooltip.hide();
			};
			rove( svg, cells, activate, clear, cols.length );

			const legend = htmlEl( 'div', 'sa-chart-heat-legend', body );
			legend.setAttribute( 'aria-hidden', 'true' );
			htmlEl( 'span', '', legend, i18n.less );
			[ 0.15, 0.36, 0.58, 0.79, 1 ].forEach( ( opacity ) => {
				const swatch = htmlEl( 'span', 'sa-chart-heat-swatch', legend );
				swatch.style.backgroundColor = colors.series[ 0 ];
				swatch.style.opacity = opacity;
			} );
			htmlEl( 'span', '', legend, i18n.more );
		},
		table( ctx, data ) {
			const format = ctx.opts.valueFormat || formatFull;
			return buildTable(
				ctx.opts.label,
				[ ctx.i18n.label ].concat( data.cols.map( String ) ),
				data.rows.map( ( label, r ) => [ String( label ) ].concat( data.cols.map( ( col, c ) => format( num( data.values[ r ] && data.values[ r ][ c ] ) ) ) ) )
			);
		},
	};

	/* Sparkline */

	function sparkline( container, values, options ) {
		let opts = Object.assign( { height: 32, label: '', compare: null }, options || {} );
		let current = values || [];
		container.classList.add( 'sa-chart-spark' );

		function render() {
			const width = Math.max( 20, container.clientWidth || 120 );
			const height = opts.height || 32;
			const colors = readColors( container );
			const main = ( current || [] ).map( num );
			const prev = ( opts.compare || [] ).map( num );
			container.textContent = '';

			const svg = svgEl( 'svg', {
				class: 'sa-chart-spark-svg',
				viewBox: '0 0 ' + width + ' ' + height,
				width: '100%',
				height,
				role: opts.label ? 'img' : null,
				'aria-label': opts.label || null,
				'aria-hidden': opts.label ? null : 'true',
				focusable: 'false',
			}, container );

			const all = main.concat( prev );
			if ( all.length < 2 ) {
				return;
			}
			let min = Math.min.apply( null, all );
			let max = Math.max.apply( null, all );
			if ( max === min ) {
				max += 1;
				min -= 1;
			}
			const span = Math.max( main.length, prev.length ) - 1 || 1;
			const padY = 3;
			const toPoints = ( list ) => list.map( ( v, i ) => [
				round( 1 + ( i * ( width - 2 ) ) / span ),
				round( padY + ( height - padY * 2 ) * ( 1 - ( v - min ) / ( max - min ) ) ),
			] );
			const path = ( pts ) => 'M' + pts.map( ( p ) => p.join( ' ' ) ).join( 'L' );

			if ( prev.length > 1 ) {
				svgEl( 'path', { d: path( toPoints( prev ) ), fill: 'none', stroke: colors.compare, 'stroke-width': 1.5, 'stroke-dasharray': '3 3', 'stroke-linejoin': 'round' }, svg );
			}
			if ( main.length > 1 ) {
				const pts = toPoints( main );
				const last = pts[ pts.length - 1 ];
				svgEl( 'path', { d: path( pts ) + 'L' + last[ 0 ] + ' ' + height + 'L' + pts[ 0 ][ 0 ] + ' ' + height + 'Z', fill: colors.series[ 0 ], 'fill-opacity': 0.12 }, svg );
				svgEl( 'path', { d: path( pts ), fill: 'none', stroke: colors.series[ 0 ], 'stroke-width': 1.75, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, svg );
				svgEl( 'circle', { cx: last[ 0 ], cy: last[ 1 ], r: 2.5, fill: colors.series[ 0 ] }, svg );
			}
		}

		const stopWatching = watchResize( container, render );
		render();

		return {
			update( next, nextOptions ) {
				if ( next !== undefined ) {
					current = next || [];
				}
				if ( nextOptions ) {
					opts = Object.assign( {}, opts, nextOptions );
				}
				render();
			},
			destroy() {
				stopWatching();
				container.textContent = '';
				container.classList.remove( 'sa-chart-spark' );
			},
		};
	}

	/* Public API */

	window.SmartoCharts = {
		line: ( container, data, options ) => createChart( container, data, options, cartesianRenderer( 'line' ) ),
		bars: ( container, data, options ) => createChart( container, data, options, cartesianRenderer( 'bars' ) ),
		hbars: ( container, data, options ) => createChart( container, data, options, hbarsRenderer ),
		donut: ( container, data, options ) => createChart( container, data, options, donutRenderer ),
		heatmap: ( container, data, options ) => createChart( container, data, options, heatmapRenderer ),
		sparkline,
		formatNumber,
		formatDuration,
		palette,
	};
}( window, document ) );
