/* Glinzy: "Add to cart" in the Glinzy window adds the product to the WooCommerce cart (the loader sends this event
   on sites outside Shopify) and answers the loader once WooCommerce said whether it is in the cart (owner,
   2026-11-22): the window says "added" only then. A variation already chosen in the page's own form is the one added
   (BAS-307); a variable product without one is not added, and the answer sends the shopper to its page to choose. Several products in a row ("Add all") go one at a time. */
( function () {
	'use strict';
	// One request at a time, so WooCommerce's cart session keeps every one; one that never answers is given up after
	// 15 seconds, so it does not hold the ones after it (review, 2026-11-23).
	var queue = Promise.resolve();
	var WAIT = 15000;
	// WordPress's own addresses can be on www. or http while the shopper's page is not, and the loader opens only the
	// page's own origin: an address on this same site becomes its path (review, 2026-11-23).
	var host = function ( h ) { return String( h ).replace( /^www\./, '' ); };
	var here = function ( u ) {
		try {
			var a = new URL( u, window.location.href ), b = new URL( window.location.href );
			return host( a.hostname ) === host( b.hostname ) ? a.pathname + a.search + a.hash : a.href;
		} catch ( x ) {
			return u;
		}
	};
	// The variation the shopper already chose in the store's own form on this product's page (BAS-307): WooCommerce
	// writes it into the form's variation_id once every option is chosen, and empties it when one is cleared. The
	// options go with it, for a variation with an "Any" option, which names its value only in the form.
	var chosen = function ( product ) {
		try {
			var form = document.querySelector( 'form.variations_form[data-product_id="' + product + '"]' );
			var v = form && form.querySelector( 'input[name="variation_id"]' );
			if ( ! v || ! /^[1-9][0-9]*$/.test( v.value ) ) {
				return null;
			}
			var out = { product_id: v.value };
			[].forEach.call( form.querySelectorAll( '[name^="attribute_"]' ), function ( el ) {
				if ( el.value && ( ( el.type !== 'radio' && el.type !== 'checkbox' ) || el.checked ) ) {
					out[ el.name ] = String( el.value );
				}
			} );
			return out;
		} catch ( x ) {
			return null;
		}
	};
	window.addEventListener( 'glinzy:add-to-cart', function ( e ) {
		var d = ( e && e.detail ) || {};
		var cart = window.glinzyCart;
		// The product page's button names no variation (a simple product): the product itself is what goes in the cart.
		// A "variant" that is the product itself names no variation (the window's card on a WooCommerce product names
		// its own id there; #261's Staging run).
		var variant = d.variant && String( d.variant ) !== String( d.product ) ? String( d.variant ) : '';
		var id = String( variant || d.product || '' );
		if ( ! /^[0-9]+$/.test( id ) || ! cart || ! cart.ajaxUrl || ! window.fetch ) {
			return;
		}
		// This script answers: the loader waits for `reply`. An older loader has none: then the page itself goes on,
		// to the cart once the product is in it, or to the product page when it is not.
		if ( e.preventDefault ) {
			e.preventDefault();
		}
		var reply = typeof d.reply === 'function' ? d.reply : function ( r ) {
			if ( ! d.stay && ( r.ok || r.url ) ) {
				window.location.href = r.url;
			}
		};
		var qty = Math.max( 1, Math.min( 99, parseInt( d.quantity, 10 ) || 1 ) );
		// A variant the window named wins; otherwise the one chosen in this product's form, if any.
		var own = chosen( String( d.product || '' ) );
		var form = variant ? null : own;
		var fields = { product_id: form ? form.product_id : id, quantity: String( qty ) };
		// The image it was added from (BAS-144): the plugin keeps it on the cart line, and the order that line ends in
		// is counted on the store's Analytics once paid.
		if ( typeof d.jobId === 'string' && /^[0-9a-f-]{36}$/i.test( d.jobId ) ) {
			fields.glinzy_job = d.jobId;
		}
		// A variant the window named keeps its id, and takes the options chosen in this product's form: a variation with
		// an "Any" option names its value only there; WooCommerce ignores them for a variation that fixes every option.
		var extra = form || own;
		for ( var k in extra ) {
			if ( 'product_id' !== k ) {
				fields[ k ] = extra[ k ];
			}
		}
		var body = new URLSearchParams( fields );
		queue = queue.then( function () {
			var timer;
			var late = new Promise( function ( resolve, reject ) { timer = setTimeout( function () { reject( new Error( 'timeout' ) ); }, WAIT ); } );
			var signal = window.AbortSignal && window.AbortSignal.timeout ? { signal: window.AbortSignal.timeout( WAIT ) } : {};
			return Promise.race( [ window.fetch( cart.ajaxUrl, Object.assign( { method: 'POST', credentials: 'same-origin', body: body }, signal ) ), late ] )
				.then( function ( r ) { clearTimeout( timer ); return r.json(); } )
				.then( function ( j ) {
					if ( ! j || j.error ) {
						var page = j && typeof j.product_url === 'string' ? { url: here( j.product_url ) } : {};
						reply( Object.assign( { ok: false, reason: j && j.choose ? 'variant' : 'failed' }, page ) );
						return;
					}
					reply( { ok: true, url: here( cart.cartUrl ) } );
					// The theme's mini cart updates itself on WooCommerce's own signal.
					try {
						if ( window.jQuery ) {
							window.jQuery( document.body ).trigger( 'wc_fragment_refresh' );
						}
					} catch ( x ) {}
				} )
				.catch( function () { clearTimeout( timer ); reply( { ok: false, reason: 'failed' } ); } );
		} );
	} );
} )();
