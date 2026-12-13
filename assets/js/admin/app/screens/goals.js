/**
 * Smarto Analytics dashboard: Goals screen and the goal editor.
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

	function describeGoal( g ) {
		if ( 'event' === g.type ) {
			return ( SA.EVENT_LABELS[ g.value ] || SA.SHOP_LABELS[ g.value ] || g.value ) + ( g.label ? ': ' + g.label : '' );
		}
		var how = { equals: __( 'Page is %s', D ), starts: __( 'Page starts with %s', D ), contains: __( 'Page contains %s', D ) }[ g.match ];
		return SA.sprintf( how, g.value );
	}

	function field( type, attrs, options ) {
		if ( 'select' === type ) {
			return h( 'select', Object.assign( { class: 'sa-select' }, attrs ), options.map( function ( o ) {
				return h( 'option', { value: o[ 0 ], selected: o[ 0 ] === attrs.value }, o[ 1 ] );
			} ) );
		}
		return h( 'input', Object.assign( { class: 'sa-input', type: 'text' }, attrs ) );
	}

	function goalEditor( goals ) {
		var list = goals.map( function ( g ) {
			return Object.assign( {}, g );
		} );
		var rowsEl = h( 'div', {} );
		var msg = h( 'p', { class: 'sa-help', role: 'status' } );

		function draw() {
			rowsEl.innerHTML = '';
			list.forEach( function ( g, index ) {
				var valueField;
				if ( 'event' === g.type ) {
					valueField = field( 'select', { value: g.value, 'aria-label': __( 'Event', D ), onchange: function ( e ) {
						g.value = e.target.value;
					} }, ( SA.boot.goalEvents || [] ).map( function ( key ) {
						return [ key, SA.EVENT_LABELS[ key ] || SA.SHOP_LABELS[ key ] || key ];
					} ) );
				} else {
					valueField = field( 'input', { value: g.value || '', placeholder: '/thank-you', 'aria-label': __( 'Page path', D ), oninput: function ( e ) {
						g.value = e.target.value;
					} } );
				}
				rowsEl.appendChild( h( 'div', { class: 'sa-goal-row' },
					field( 'input', { value: g.name || '', placeholder: __( 'Goal name', D ), 'aria-label': __( 'Goal name', D ), oninput: function ( e ) {
						g.name = e.target.value;
					} } ),
					field( 'select', { value: g.type || 'page', 'aria-label': __( 'Goal type', D ), onchange: function ( e ) {
						g.type = e.target.value;
						g.value = 'event' === g.type ? 'form' : '';
						draw();
					} }, [ [ 'page', __( 'Reached a page', D ) ], [ 'event', __( 'Did something', D ) ] ] ),
					'event' === g.type ? field( 'input', { value: g.label || '', placeholder: __( 'Name contains (optional)', D ), 'aria-label': __( 'Name contains', D ), oninput: function ( e ) {
						g.label = e.target.value;
					} } ) : field( 'select', { value: g.match || 'equals', 'aria-label': __( 'Match', D ), onchange: function ( e ) {
						g.match = e.target.value;
					} }, [ [ 'equals', __( 'is', D ) ], [ 'starts', __( 'starts with', D ) ], [ 'contains', __( 'contains', D ) ] ] ),
					valueField,
					h( 'button', { type: 'button', class: 'sa-button is-small', 'aria-label': SA.sprintf( __( 'Remove goal %s', D ), g.name || '' ), onclick: function () {
						list.splice( index, 1 );
						draw();
					} }, __( 'Remove', D ) )
				) );
			} );
		}
		draw();

		return SA.card( __( 'Edit goals', D ), [
			h( 'div', { class: 'sa-goal-editor' }, rowsEl ),
			h( 'div', { class: 'sa-tool-row' },
				h( 'button', { type: 'button', class: 'sa-button', disabled: list.length >= 20, onclick: function () {
					list.push( { name: '', type: 'page', match: 'equals', value: '' } );
					draw();
				} }, __( 'Add goal', D ) ),
				h( 'button', { type: 'button', class: 'sa-button is-primary', onclick: function () {
					msg.textContent = __( 'Saving...', D );
					SA.apiFetch( { path: '/smarto-analytics/v1/goals', method: 'POST', data: { goals: list } } ).then( function () {
						SA.forgetAll();
						msg.textContent = __( 'Goals saved. Past days are recounted within the hour, as far back as detailed data is kept.', D );
						SA.load();
					} ).catch( function ( err ) {
						msg.textContent = ( err && err.message ) || __( 'The goals could not be saved.', D );
					} );
				} }, __( 'Save goals', D ) )
			),
			msg
		] );
	}

	SA.screens.goals = function ( d ) {
		var content = SA.els.content;
		var names = {};
		d.goals.forEach( function ( g ) {
			names[ g.id ] = g.name;
		} );
		if ( ! d.goals.length ) {
			content.appendChild( SA.card( __( 'Goals', D ), [
				h( 'p', {}, __( 'A goal counts visits that reached a page (like a thank-you page) or did something (sent a form, clicked a phone number, downloaded a file).', D ) ),
				d.canEdit ? null : h( 'p', { class: 'sa-help' }, __( 'Ask an administrator to add goals.', D ) )
			] ) );
		} else {
			content.appendChild( SA.card( __( 'Goals', D ), SA.table( 'goal', d.goals.map( function ( g ) {
				return { label: g.name, goal: g, conversions: g.conversions, rate: g.rate };
			} ), [
				{ key: 'conversions', label: __( 'Conversions', D ), value: function ( r ) {
					return r.conversions;
				} },
				{ key: 'rate', label: __( 'Conversion rate', D ), value: function ( r ) {
					return r.rate;
				}, format: function ( r ) {
					return r.rate + '%';
				} }
			], {
				labelHeader: __( 'Goal', D ),
				csvName: 'goals',
				labelCell: function ( r ) {
					return [ h( 'span', { class: 'sa-cell-main' }, r.label ), h( 'span', { class: 'sa-cell-sub' }, describeGoal( r.goal ) ) ];
				}
			} ) ) );
			content.appendChild( SA.trendChart( __( 'Conversions over time', D ), d.trend, {
				nameFor: function ( id ) {
					return names[ id ] || id;
				}
			} ) );
		}
		if ( d.canEdit ) {
			content.appendChild( goalEditor( d.goals ) );
		}
	};
}() );
