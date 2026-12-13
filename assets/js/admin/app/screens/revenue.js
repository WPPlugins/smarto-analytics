/**
 * Smarto Analytics dashboard: Revenue screen (orders, products, funnel,
 * abandoned carts, coupons, refunds, and where and when people buy).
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

	var GROUPS = [
		[ 'rev_channel', __( 'Channel', D ), 'channel' ],
		[ 'rev_referrer', __( 'Referrer', D ), 'referrer' ],
		[ 'rev_ai', __( 'AI assistant', D ), 'ai' ],
		[ 'rev_campaign', __( 'UTM campaign', D ), 'utm_campaign' ],
		[ 'rev_source', __( 'UTM source', D ), 'utm_source' ],
		[ 'rev_page', __( 'Landing page', D ), 'entry' ],
		[ 'rev_country', __( 'Country', D ), 'country' ],
		[ 'rev_device', __( 'Device', D ), 'device' ]
	];

	var VIEWS = [
		[ 'overview', __( 'Overview', D ) ],
		[ 'products', __( 'Products', D ) ],
		[ 'funnel', __( 'Funnel and abandoned carts', D ) ],
		[ 'coupons', __( 'Coupons', D ) ],
		[ 'refunds', __( 'Refunds', D ) ],
		[ 'when', __( 'When and where', D ) ]
	];

	var SOURCES = {
		woocommerce: 'WooCommerce',
		edd: 'Easy Digital Downloads',
		give: 'GiveWP',
		lifterlms: 'LifterLMS',
		memberpress: 'MemberPress',
		rcp: 'Restrict Content'
	};

	function moneyCol( label, cur, key ) {
		return { key: key || 'value', label: label, value: function ( r ) {
			return +r[ key || 'value' ] || 0;
		}, format: function ( r ) {
			return SA.money( r[ key || 'value' ], cur );
		} };
	}

	function countCol( key, label ) {
		return { key: key, label: label, value: function ( r ) {
			return +r[ key ] || 0;
		} };
	}

	function rawNote( d ) {
		return h( 'p', { class: 'sa-help' }, SA.sprintf( __( 'Product views, carts and checkouts are visit details, kept for %d days. Orders are kept for good.', D ), SA.boot.rawDays ) );
	}

	function overview( d, content, cur ) {
		var s = d.shop.summary || {};
		var customers = ( s.new_customers || 0 ) + ( s.returning_customers || 0 );
		content.appendChild( h( 'div', { class: 'sa-kpis' },
			SA.kpi( __( 'Revenue', D ), SA.money( d.revenue, cur ) ),
			SA.kpi( __( 'Orders', D ), num( d.orders ) ),
			SA.kpi( __( 'Average order', D ), SA.money( d.orders ? d.revenue / d.orders : 0, cur ) ),
			SA.kpi( __( 'Orders per visit', D ), SA.pct( d.orders, d.visits, 2 ) ),
			SA.kpi( __( 'Refunded', D ), SA.money( s.refunded || 0, cur ) ),
			SA.kpi( __( 'New customers', D ), SA.pct( s.new_customers || 0, customers, 0 ), null, { title: SA.sprintf( __( '%1$s new, %2$s returning', D ), num( s.new_customers || 0 ), num( s.returning_customers || 0 ) ) } )
		) );
		if ( d.unattributed ) {
			content.appendChild( h( 'p', { class: 'sa-help' }, SA.sprintf( SA._n( '%d order could not be linked to a visit (for example orders added by hand or by someone who was not counted).', '%d orders could not be linked to a visit (for example orders added by hand or by someone who was not counted).', d.unattributed, D ), d.unattributed ) ) );
		}
		content.appendChild( SA.trendChart( __( 'Revenue over time', D ), {
			labels: d.trend.labels,
			unit: d.trend.unit,
			series: d.trend.series.map( function ( s2 ) {
				return { name: __( 'Revenue', D ), values: s2.values };
			} )
		}, { chart: {
			yFormat: function ( v ) {
				return SA.money( v, cur );
			},
			valueFormat: function ( v ) {
				return SA.money( v, cur );
			}
		} } ) );

		var tab = SA.state.tabs.revenue || 'rev_channel';
		var group = GROUPS.filter( function ( g ) {
			return g[ 0 ] === tab;
		} )[ 0 ] || GROUPS[ 0 ];
		content.appendChild( SA.card( __( 'Where revenue comes from', D ), [
			SA.tabs( GROUPS.map( function ( g ) {
				return [ g[ 0 ], g[ 1 ] ];
			} ), group[ 0 ], function ( next ) {
				SA.state.tabs.revenue = next;
				redraw( d );
			} ),
			SA.table( group[ 2 ], ( d[ group[ 0 ] ] || { rows: [] } ).rows, [ SA.COL.revenue( cur ), SA.COL.orders ], { csvName: 'revenue-' + group[ 2 ] } )
		] ) );

		var multi = d.recent.some( function ( o ) {
			return o.source && 'woocommerce' !== o.source;
		} );
		content.appendChild( SA.card( __( 'Latest orders', D ), d.recent.length ? h( 'div', { class: 'sa-table-wrap' }, h( 'table', { class: 'sa-table' },
			h( 'thead', {}, h( 'tr', {},
				h( 'th', { scope: 'col' }, __( 'Order', D ) ),
				h( 'th', { scope: 'col' }, __( 'Came from', D ) ),
				h( 'th', { scope: 'col' }, __( 'Landing page', D ) ),
				h( 'th', { scope: 'col' }, __( 'Amount', D ) )
			) ),
			h( 'tbody', {}, d.recent.map( function ( o ) {
				var badge = null;
				if ( 'void' === o.status ) {
					badge = h( 'span', { class: 'sa-badge is-bad', style: { 'margin-left': '6px' } }, __( 'Not paid', D ) );
				} else if ( 'refunded' === o.status ) {
					badge = h( 'span', { class: 'sa-badge is-warn', style: { 'margin-left': '6px' } }, __( 'Refunded', D ) );
				}
				return h( 'tr', {},
					h( 'td', {}, h( 'span', { class: 'sa-cell-main' }, '#' + o.order_ref, badge ), multi ? h( 'span', { class: 'sa-cell-sub' }, SOURCES[ o.source ] || o.source ) : null ),
					h( 'td', {}, o.channel ? ( o.ai || o.referrer_host || SA.labelFor( 'channel', o.channel ) ) : __( 'Unknown', D ) ),
					h( 'td', {}, o.entry_path || '-' ),
					h( 'td', {}, SA.money( o.total, { code: o.currency, decimals: cur.decimals } ) )
				);
			} ) )
		) ) : SA.emptyState( __( 'No orders yet.', D ) ) ) );
	}

	function products( d, content, cur ) {
		content.appendChild( SA.card( __( 'Products', D ), SA.table( 'product', d.shop.products, [
			moneyCol( __( 'Revenue', D ), cur ),
			countCol( 'units', __( 'Sold', D ) ),
			countCol( 'orders', __( 'Orders', D ) ),
			countCol( 'views', __( 'Views', D ) ),
			countCol( 'carts', __( 'Added to cart', D ) ),
			{ key: 'rate', label: __( 'Cart to order', D ), value: function ( r ) {
				return r.carts ? r.orders / r.carts : 0;
			}, format: function ( r ) {
				return r.carts ? SA.pct( r.orders, r.carts, 0 ) : '-';
			} },
			moneyCol( __( 'Refunded', D ), cur, 'refunded' )
		], {
			labelHeader: __( 'Product', D ),
			csvName: 'products',
			labelCell: function ( r ) {
				return [ h( 'span', { class: 'sa-cell-main' }, r.title || r.label ), h( 'span', { class: 'sa-cell-sub' }, '#' + r.label ) ];
			},
			empty: __( 'No products sold or viewed in this period.', D )
		} ) ) );
		content.appendChild( rawNote( d ) );
	}

	function funnel( d, content, cur ) {
		var f = d.shop.funnel || {};
		var steps = [
			[ 'visits', __( 'Visits', D ) ],
			[ 'view_item', __( 'Viewed a product', D ) ],
			[ 'add_to_cart', __( 'Added to cart', D ) ],
			[ 'checkout', __( 'Started checkout', D ) ],
			[ 'purchase', __( 'Bought', D ) ]
		];
		var first = f.visits || 0;
		var list = h( 'ol', { class: 'sa-funnel' }, steps.map( function ( step, i ) {
			var value = f[ step[ 0 ] ] || 0;
			var before = i ? f[ steps[ i - 1 ][ 0 ] ] || 0 : 0;
			return h( 'li', { class: 'sa-funnel-step', style: { '--sa-bar': ( first ? Math.max( 2, Math.round( ( 100 * value ) / first ) ) : 0 ) + '%' } },
				h( 'span', { class: 'sa-funnel-label' }, step[ 1 ] ),
				h( 'strong', {}, num( value ) ),
				h( 'span', { class: 'sa-muted' }, i ? SA.sprintf( __( '%1$s of the step before, %2$s of all visits', D ), SA.pct( value, before, 0 ), SA.pct( value, first, 1 ) ) : '' )
			);
		} ) );
		content.appendChild( SA.card( __( 'Shop funnel', D ), [ list, h( 'p', { class: 'sa-help' }, __( 'Visits that reached each step in this period.', D ) ) ] ) );

		var a = d.shop.abandonment || {};
		content.appendChild( h( 'div', { class: 'sa-kpis' },
			SA.kpi( __( 'Carts', D ), num( a.carts ) ),
			SA.kpi( __( 'Abandoned carts', D ), num( a.abandoned ), null, { title: SA.pct( a.abandoned, a.carts, 0 ) } ),
			SA.kpi( __( 'Left in abandoned carts', D ), SA.money( a.lost || 0, cur ) ),
			SA.kpi( __( 'Checkouts not finished', D ), num( a.checkouts_abandoned ), null, { title: SA.pct( a.checkouts_abandoned, a.checkouts, 0 ) } )
		) );
		content.appendChild( SA.card( __( 'Products left in carts', D ), SA.table( 'product', a.products || [], [
			countCol( 'carts', __( 'Carts', D ) ),
			moneyCol( __( 'Value', D ), cur )
		], {
			labelHeader: __( 'Product', D ),
			csvName: 'abandoned-products',
			labelCell: function ( r ) {
				return [ h( 'span', { class: 'sa-cell-main' }, r.title || r.label ), h( 'span', { class: 'sa-cell-sub' }, '#' + r.label ) ];
			},
			empty: __( 'No abandoned carts in this period.', D )
		} ) ) );
		content.appendChild( rawNote( d ) );
	}

	function coupons( d, content, cur ) {
		content.appendChild( SA.card( __( 'Coupons', D ), SA.table( 'coupon', d.shop.coupons, [
			countCol( 'orders', __( 'Orders', D ) ),
			moneyCol( __( 'Revenue', D ), cur ),
			countCol( 'applied', __( 'Visits that applied it', D ) )
		], {
			labelHeader: __( 'Coupon', D ),
			csvName: 'coupons',
			empty: __( 'No coupons used in this period.', D )
		} ) ) );
	}

	function refunds( d, content, cur ) {
		var s = d.shop.summary || {};
		var r = d.shop.refunds || {};
		content.appendChild( h( 'div', { class: 'sa-kpis' },
			SA.kpi( __( 'Refunded', D ), SA.money( s.refunded || 0, cur ) ),
			SA.kpi( __( 'Orders with a refund', D ), num( s.refund_orders ) ),
			SA.kpi( __( 'Refund rate', D ), SA.pct( s.refund_orders || 0, ( s.orders || 0 ) + ( s.refund_orders || 0 ), 1 ) )
		) );
		content.appendChild( h( 'div', { class: 'sa-grid' },
			SA.card( __( 'Most refunded products', D ), SA.table( 'product', r.products || [], [ moneyCol( __( 'Refunded', D ), cur ), countCol( 'orders', __( 'Orders', D ) ) ], {
				labelHeader: __( 'Product', D ),
				csvName: 'refunds-products',
				labelCell: function ( row ) {
					return [ h( 'span', { class: 'sa-cell-main' }, row.title || row.label ) ];
				},
				empty: __( 'No refunds in this period.', D )
			} ) ),
			SA.card( __( 'Refunds by country', D ), SA.table( 'country', r.countries || [], [ moneyCol( __( 'Refunded', D ), cur ), countCol( 'orders', __( 'Orders', D ) ) ], {
				csvName: 'refunds-countries',
				empty: __( 'No refunds in this period.', D )
			} ) )
		) );
	}

	function when( d, content, cur ) {
		content.appendChild( SA.card( __( 'Orders by country', D ), SA.table( 'country', d.shop.countries || [], [ moneyCol( __( 'Revenue', D ), cur ), countCol( 'orders', __( 'Orders', D ) ) ], {
			csvName: 'orders-countries',
			empty: __( 'No orders in this period.', D )
		} ) ) );

		var heat = h( 'div', {} );
		content.appendChild( SA.card( __( 'When people buy', D ), heat ) );
		var hours = [];
		for ( var i = 0; i < 24; i++ ) {
			hours.push( ( i < 10 ? '0' : '' ) + i );
		}
		SA.chart( 'heatmap', heat, {
			rows: [ __( 'Mon', D ), __( 'Tue', D ), __( 'Wed', D ), __( 'Thu', D ), __( 'Fri', D ), __( 'Sat', D ), __( 'Sun', D ) ],
			cols: hours,
			values: d.shop.heatmap
		}, { label: __( 'Orders by weekday and hour', D ), seriesName: __( 'Orders', D ) } );

		var t = d.shop.timing || { buckets: {} };
		var order = [ [ 'lt5', __( 'Under 5 min', D ) ], [ '5-15', __( '5 to 15 min', D ) ], [ '15-30', __( '15 to 30 min', D ) ], [ '30-60', __( '30 to 60 min', D ) ], [ '60+', __( 'Over an hour', D ) ] ];
		var bars = h( 'div', {} );
		content.appendChild( SA.card( __( 'Time from arriving to buying', D ), [ bars, h( 'p', { class: 'sa-help' }, SA.sprintf( __( 'Buyers saw %s pages on average before buying, in the same visit.', D ), String( t.avg_pages || 0 ) ) ) ] ) );
		SA.chart( 'bars', bars, {
			labels: order.map( function ( o ) {
				return o[ 1 ];
			} ),
			series: [ { name: __( 'Orders', D ), values: order.map( function ( o ) {
				return +( t.buckets[ o[ 0 ] ] || 0 );
			} ) } ]
		}, { label: __( 'Time from arriving to buying', D ), height: 220 } );
	}

	var DRAW = { overview: overview, products: products, funnel: funnel, coupons: coupons, refunds: refunds, when: when };

	function redraw( d ) {
		SA.clearCharts();
		SA.els.content.innerHTML = '';
		SA.screens.revenue( d );
	}

	SA.screens.revenue = function ( d ) {
		var content = SA.els.content;
		var view = SA.state.tabs.revenueView || 'overview';
		content.appendChild( SA.tabs( VIEWS, view, function ( next ) {
			SA.state.tabs.revenueView = next;
			redraw( d );
		} ) );
		if ( 'overview' !== view && d.filtered ) {
			content.appendChild( h( 'p', { class: 'sa-help' }, __( 'Filters apply to the overview only; these shop reports show every order.', D ) ) );
		}
		( DRAW[ view ] || overview )( d, content, d.currency );
	};
}() );
