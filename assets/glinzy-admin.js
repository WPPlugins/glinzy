/* Glinzy in WordPress admin: "Open Glinzy" opens the Glinzy admin (app.glinzy.com) in its own tab, keeping this tab as
   its opener. That tab asks its opener for a token; we get one from our REST route (the shop manager's cookie + REST
   nonce) and post it back to app.glinzy.com only, and only to a window this tab opened. No token is ever put in an
   address. Loaded on every WordPress admin page, so Glinzy stays signed in while the shop manager moves around. */
( function () {
	'use strict';
	var cfg = window.glinzyAdmin;
	if ( ! cfg ) {
		return;
	}
	var open = document.getElementById( 'glinzy-open' );
	if ( open ) {
		open.addEventListener( 'click', function ( e ) {
			var tab = window.open( open.href, 'glinzy-admin' );
			if ( tab ) {
				e.preventDefault();
				tab.focus();
			}
		} );
	}
	/* Whether the window that asked is one this tab opened. A window's opener can be read across origins. */
	function openedHere( source ) {
		try {
			return !! source && source.opener === window;
		} catch ( err ) {
			return false;
		}
	}
	window.addEventListener( 'message', function ( e ) {
		var d = e.data || {};
		if ( e.origin !== cfg.app || d.type !== 'glinzy:admin-token-request' || ! openedHere( e.source ) ) {
			return;
		}
		var tab = e.source;
		fetch( cfg.tokenUrl, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } )
			.then( function ( r ) { return r.ok ? r.json() : {}; } )
			.catch( function () { return {}; } )
			.then( function ( j ) {
				tab.postMessage( { type: 'glinzy:admin-token', id: d.id, token: j.token || null }, cfg.app );
			} );
	} );
} )();
