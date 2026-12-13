/**
 * Smarto Analytics settings: fields that depend on another setting, unsaved
 * changes, search, the section menu, confirmations and the color theme.
 * Plain DOM, no build step. Everything works without it too.
 */
( function () {
	'use strict';

	var app = document.querySelector( '.sa-settings' );
	var i18n = window.wp && window.wp.i18n;
	var __ = i18n ? i18n.__ : function ( s ) {
		return s;
	};
	var D = 'smarto-analytics';

	/* ---------- Confirm before destructive actions ---------- */

	document.querySelectorAll( 'form[data-sa-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.getAttribute( 'data-sa-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	if ( ! app ) {
		return;
	}

	/* ---------- Color theme (chosen on the stats screen) ---------- */

	var choice = 'light';
	try {
		choice = window.localStorage.getItem( 'smartoAnalytics.theme' ) || 'light';
	} catch ( e ) {}
	var dark = 'dark' === choice || ( 'auto' === choice && window.matchMedia && window.matchMedia( '(prefers-color-scheme: dark)' ).matches );
	app.setAttribute( 'data-theme', dark ? 'dark' : 'light' );

	var form = app.querySelector( 'form[data-sa-settings]' );
	if ( ! form ) {
		return;
	}

	/* ---------- Fields shown only while another setting is on ---------- */

	/**
	 * "key" is on while its checkbox is ticked; "key!=value" while its select
	 * is not that value. Hidden fields keep their values and are saved as they are.
	 */
	function ruleMet( rule ) {
		var parts = rule.split( '!=' );
		var field = form.querySelector( '[name="sa[' + parts[ 0 ] + ']"]:not([type="hidden"])' );
		if ( ! field ) {
			return true;
		}
		if ( 'checkbox' === field.type ) {
			return field.checked;
		}
		return 2 === parts.length ? field.value !== parts[ 1 ] : '' !== field.value;
	}

	var deps = Array.prototype.slice.call( form.querySelectorAll( '[data-sa-when]' ) );

	function applyDeps() {
		deps.forEach( function ( el ) {
			// A nested group also needs its parent to be shown.
			var parent = el.parentElement && el.parentElement.closest( '[data-sa-when]' );
			var show = ruleMet( el.getAttribute( 'data-sa-when' ) ) && ( ! parent || ! parent.hidden );
			el.hidden = ! show;
		} );
	}

	/* ---------- Unsaved changes ---------- */

	var savebar = form.querySelector( '[data-sa-savebar]' );
	var status = savebar && savebar.querySelector( '.sa-savebar-status' );
	var discard = savebar && savebar.querySelector( '[data-sa-discard]' );
	var saving = false;

	function snapshot() {
		var out = [];
		Array.prototype.forEach.call( form.elements, function ( el ) {
			if ( ! el.name || 0 !== el.name.indexOf( 'sa[' ) ) {
				return;
			}
			if ( 'checkbox' === el.type || 'radio' === el.type ) {
				out.push( el.name + '=' + ( el.checked ? el.value : '' ) );
			} else {
				out.push( el.name + '=' + el.value );
			}
		} );
		return out.join( '&' );
	}

	var initial = snapshot();

	function isDirty() {
		return snapshot() !== initial;
	}

	function updateDirty() {
		var dirty = isDirty();
		if ( savebar ) {
			savebar.classList.toggle( 'is-dirty', dirty );
		}
		if ( status ) {
			status.textContent = dirty ? __( 'You have unsaved changes.', D ) : '';
		}
		if ( discard ) {
			discard.hidden = ! dirty;
		}
	}

	form.addEventListener( 'change', function () {
		applyDeps();
		updateDirty();
	} );
	form.addEventListener( 'input', updateDirty );
	form.addEventListener( 'submit', function () {
		saving = true;
		if ( status ) {
			status.textContent = __( 'Saving...', D );
		}
	} );
	if ( discard ) {
		discard.addEventListener( 'click', function () {
			form.reset();
			applyDeps();
			updateDirty();
		} );
	}
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( ! saving && isDirty() ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* ---------- Section menu ---------- */

	var links = Array.prototype.slice.call( app.querySelectorAll( '[data-sa-nav]' ) );
	var sections = links.map( function ( link ) {
		return document.getElementById( 'sa-' + link.getAttribute( 'data-sa-nav' ) );
	} );

	function setCurrent( id ) {
		links.forEach( function ( link ) {
			if ( link.getAttribute( 'data-sa-nav' ) === id ) {
				link.setAttribute( 'aria-current', 'true' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );
	}

	if ( 'IntersectionObserver' in window ) {
		var visible = {};
		var observer = new window.IntersectionObserver( function ( entries ) {
			entries.forEach( function ( entry ) {
				visible[ entry.target.id ] = entry.isIntersecting;
			} );
			// The first section on screen is the current one.
			for ( var i = 0; i < sections.length; i++ ) {
				if ( sections[ i ] && visible[ sections[ i ].id ] ) {
					setCurrent( sections[ i ].id.replace( /^sa-/, '' ) );
					return;
				}
			}
		}, { rootMargin: '-60px 0px -55% 0px' } );
		sections.forEach( function ( section ) {
			if ( section ) {
				observer.observe( section );
			}
		} );
	}

	/* ---------- Search ---------- */

	var search = app.querySelector( '#sa-settings-search' );
	var empty = app.querySelector( '.sa-settings-empty' );
	var timer = null;

	function textOf( el ) {
		return ( el.textContent || '' ).toLowerCase();
	}

	function runSearch() {
		var q = search.value.trim().toLowerCase();
		var any = false;
		app.classList.toggle( 'sa-searching', '' !== q );
		sections.forEach( function ( section, i ) {
			if ( ! section ) {
				return;
			}
			var title = section.querySelector( 'h2' );
			var titleHit = '' === q || -1 !== textOf( title ).indexOf( q );
			var fields = section.querySelectorAll( '.sa-field, .sa-tool-row, .sa-inline-form, .sa-health, .sa-steps, .sa-danger' );
			var hits = 0;
			Array.prototype.forEach.call( fields, function ( field ) {
				var hit = titleHit || -1 !== textOf( field ).indexOf( q );
				field.classList.toggle( 'is-filtered-out', ! hit );
				if ( hit ) {
					hits++;
				}
			} );
			var show = titleHit || hits > 0;
			section.classList.toggle( 'is-filtered-out', ! show );
			links[ i ].parentElement.classList.toggle( 'is-filtered-out', ! show );
			if ( show ) {
				any = true;
			}
		} );
		if ( empty ) {
			empty.hidden = any;
		}
	}

	if ( search ) {
		search.addEventListener( 'input', function () {
			clearTimeout( timer );
			timer = setTimeout( runSearch, 120 );
		} );
		search.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				search.value = '';
				runSearch();
			}
		} );
	}

	applyDeps();
	updateDirty();

	// Exposed for tests.
	window.smartoAnalyticsSettings = { ruleMet: ruleMet, applyDeps: applyDeps, isDirty: isDirty, runSearch: runSearch };
}() );
