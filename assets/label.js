/**
 * Open-now label (SPEC F4): compares the visitor's clock with the absolute intervals the page carries,
 * so a cached page stays right (P5). No time zone logic: the intervals are Unix times. Runs once per load.
 */
( function () {
	'use strict';

	function each( selector, callback ) {
		var nodes = document.querySelectorAll( selector );
		for ( var i = 0; i < nodes.length; i++ ) {
			callback( nodes[ i ] );
		}
	}

	function isOpen( intervals, now ) {
		for ( var i = 0; i < intervals.length; i++ ) {
			if ( intervals[ i ][ 0 ] <= now && now < intervals[ i ][ 1 ] ) {
				return true;
			}
		}
		return false;
	}

	function label( el, now ) {
		var intervals;
		var until = parseInt( el.getAttribute( 'data-perfhours-until' ), 10 );
		try {
			intervals = JSON.parse( el.getAttribute( 'data-perfhours-intervals' ) );
		} catch ( e ) {
			return;
		}
		// Unparseable or stale data keeps the neutral text (Must never 4).
		if ( ! ( intervals instanceof Array ) || isNaN( until ) || now >= until ) {
			return;
		}
		var state = isOpen( intervals, now ) ? 'open' : 'closed';
		var text = el.getAttribute( 'data-perfhours-text-' + state );
		if ( text ) {
			el.textContent = text;
			el.setAttribute( 'data-perfhours-state', state );
		}
	}

	function run() {
		var now = Math.floor( Date.now() / 1000 );
		each( '[data-perfhours-intervals]', function ( el ) {
			label( el, now );
		} );
		each( '[data-perfhours-expires]', function ( el ) {
			if ( parseInt( el.getAttribute( 'data-perfhours-expires' ), 10 ) <= now ) {
				el.hidden = true;
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', run );
	} else {
		run();
	}
} )();
