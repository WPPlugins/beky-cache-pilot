/**
 * Loads Beky CachePilot delayed third-party scripts after the first user interaction.
 */
( function ( w, d ) {
	'use strict';

	var done = false;
	var EVENTS = [ 'mousemove', 'scroll', 'click', 'touchstart', 'keydown' ];

	function applyAttributes( script, attrs ) {
		if ( ! attrs || typeof attrs !== 'object' ) {
			return;
		}
		Object.keys( attrs ).forEach( function ( key ) {
			if ( key === 'src' || key === 'type' ) {
				return;
			}
			script.setAttribute( key, attrs[ key ] );
		} );
	}

	function injectInline( code, attrs ) {
		return new Promise( function ( resolve ) {
			var script = d.createElement( 'script' );
			script.text = code;
			applyAttributes( script, attrs );
			d.body.appendChild( script );
			resolve();
		} );
	}

	function injectExternal( src, attrs ) {
		return new Promise( function ( resolve ) {
			var script = d.createElement( 'script' );
			script.src = src;
			applyAttributes( script, attrs );
			script.onload = script.onerror = resolve;
			d.body.appendChild( script );
		} );
	}

	function runItem( item ) {
		var chain = Promise.resolve();
		var attrs = item.attributes || {};

		( item.before || [] ).forEach( function ( code ) {
			chain = chain.then( function () {
				return injectInline( code, attrs );
			} );
		} );

		chain = chain.then( function () {
			if ( item.src ) {
				return injectExternal( item.src, attrs );
			}
			return Promise.resolve();
		} );

		( item.after || [] ).forEach( function ( code ) {
			chain = chain.then( function () {
				return injectInline( code, attrs );
			} );
		} );

		return chain;
	}

	function run() {
		if ( done ) {
			return;
		}
		done = true;

		EVENTS.forEach( function ( eventName ) {
			w.removeEventListener( eventName, run, true );
		} );

		var payload = d.getElementById( 'beky-cachepilot-delayed-scripts' );
		if ( ! payload ) {
			return;
		}

		var list;
		try {
			list = JSON.parse( payload.textContent || '[]' );
		} catch ( e ) {
			return;
		}

		if ( ! Array.isArray( list ) || ! list.length ) {
			return;
		}

		var index = 0;
		function next() {
			if ( index >= list.length ) {
				return;
			}
			runItem( list[ index++ ] ).then( next );
		}

		next();
	}

	EVENTS.forEach( function ( eventName ) {
		w.addEventListener( eventName, run, { passive: true, capture: true } );
	} );
}( window, document ) );
