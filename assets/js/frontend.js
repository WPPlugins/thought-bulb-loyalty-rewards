/**
 * Thought Bulb Loyalty & Rewards: storefront script (no build step, no dependencies).
 *
 * - Cart/Checkout blocks: sends the rewards box forms through the Store API
 *   (wc.blocksCheckout.extensionCartUpdate, namespace "tblr") so totals update
 *   without a reload, and re-renders the box from the cart response
 *   (cart.extensions.tblr.box_html). Without the blocks API the forms post
 *   normally and the page reloads.
 * - Classic cart/checkout: sends the same forms to ?wc-ajax=tblr_redeem,
 *   swaps in the returned box and asks WooCommerce to refresh its totals
 *   (wc_update_cart / update_checkout). The box is fetched again
 *   (?wc-ajax=tblr_box) after WooCommerce's own AJAX updates. Without jQuery
 *   or fetch the forms post normally and the page reloads.
 * - "Copy" buttons (referral link, gift card codes).
 */
( function () {
	'use strict';

	var cfg = window.tblrFrontend || { i18n: {} };
	var lastHtml = null;

	function updateApi() {
		var bc = window.wc && window.wc.blocksCheckout;
		return bc && typeof bc.extensionCartUpdate === 'function' ? bc.extensionCartUpdate : null;
	}

	function cartStore() {
		if ( ! window.wp || ! window.wp.data || typeof window.wp.data.select !== 'function' ) {
			return null;
		}
		try {
			return window.wp.data.select( 'wc/store/cart' ) || null;
		} catch ( e ) {
			return null;
		}
	}

	function renderFromStore( force ) {
		var slot = document.querySelector( '[data-tblr-slot]' );
		var store = cartStore();
		if ( ! slot || ! store || typeof store.getCartData !== 'function' ) {
			return;
		}
		var cart = store.getCartData();
		var html = cart && cart.extensions && cart.extensions.tblr ? cart.extensions.tblr.box_html : null;
		if ( typeof html !== 'string' || ( ! force && html === lastHtml ) ) {
			return;
		}
		lastHtml = html;
		slot.innerHTML = html;
	}

	function showError( box, message ) {
		var list = box.querySelector( '.tblr-box__notices' );
		if ( ! list ) {
			return;
		}
		var p = document.createElement( 'p' );
		p.className = 'tblr-notice tblr-notice--error';
		p.textContent = message;
		list.innerHTML = '';
		list.appendChild( p );
	}

	function setBusy( box, busy ) {
		box.classList.toggle( 'is-loading', busy );
		box.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
		Array.prototype.forEach.call( box.querySelectorAll( 'button, input' ), function ( el ) {
			el.disabled = busy;
		} );
	}

	// Classic pages.
	var classicNoticeUntil = 0;
	var classicSeq = 0;

	function classicSlot() {
		return document.querySelector( '[data-tblr-classic-slot]' );
	}

	function classicNonce( slot ) {
		var input = slot.querySelector( 'input[name="tblr_nonce"]' );
		return input ? input.value : slot.getAttribute( 'data-tblr-nonce' ) || '';
	}

	function classicPost( url, body ) {
		return window.fetch( url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body
		} ).then( function ( response ) {
			return response.json();
		} ).then( function ( json ) {
			if ( ! json || ! json.success ) {
				throw new Error( json && json.data && json.data.message ? json.data.message : cfg.i18n.error );
			}
			return json.data;
		} );
	}

	function classicRender( slot, html, keepNotices ) {
		var old = slot.querySelector( '.tblr-box__notices' );
		var oldNotices = old ? old.innerHTML : '';
		slot.innerHTML = html || '';
		var fresh = slot.querySelector( '.tblr-box__notices' );
		if ( keepNotices && fresh && ! fresh.textContent.trim() && oldNotices ) {
			fresh.innerHTML = oldNotices;
		}
	}

	function classicTotalsRefresh() {
		var $ = window.jQuery;
		if ( ! $ ) {
			return;
		}
		if ( document.querySelector( 'form.checkout' ) ) {
			$( document.body ).trigger( 'update_checkout' );
		} else if ( document.querySelector( '.woocommerce-cart-form' ) ) {
			$( document.body ).trigger( 'wc_update_cart' );
		}
	}

	function classicRefresh() {
		var slot = classicSlot();
		if ( ! slot || ! cfg.boxUrl || ! window.fetch ) {
			return;
		}
		var seq = ++classicSeq;
		classicPost( cfg.boxUrl, 'tblr_nonce=' + encodeURIComponent( classicNonce( slot ) ) ).then( function ( data ) {
			if ( seq === classicSeq ) {
				classicRender( slot, data.html, Date.now() < classicNoticeUntil );
			}
		} ).catch( function () {} );
	}

	function classicSubmit( event, form, box ) {
		var slot = classicSlot();
		if ( ! slot || ! slot.contains( box ) || ! cfg.redeemUrl || ! window.fetch || ! window.URLSearchParams || ! window.FormData ) {
			return; // Normal post + reload.
		}
		event.preventDefault();
		var body = new window.URLSearchParams( new window.FormData( form ) ).toString();
		setBusy( box, true );
		++classicSeq; // Drop refreshes started before this change.
		classicPost( cfg.redeemUrl, body ).then( function ( data ) {
			classicNoticeUntil = Date.now() + 6000;
			classicRender( slot, data.html, false );
			classicTotalsRefresh();
		} ).catch( function ( error ) {
			setBusy( box, false );
			showError( box, error && error.message ? error.message : cfg.i18n.error );
		} );
	}

	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'updated_cart_totals updated_checkout applied_coupon applied_coupon_in_checkout removed_coupon removed_coupon_in_checkout updated_wc_div', function () {
			classicRefresh();
		} );
	}

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || typeof form.closest !== 'function' ) {
			return;
		}
		var box = form.closest( '[data-tblr-box]' );
		if ( box && box.getAttribute( 'data-tblr-context' ) === 'classic' ) {
			classicSubmit( event, form, box );
			return;
		}
		var update = updateApi();
		if ( ! box || box.getAttribute( 'data-tblr-context' ) !== 'blocks' || ! update || ! window.FormData ) {
			return; // Normal post + reload.
		}
		event.preventDefault();
		var fd = new window.FormData( form );
		var data = {
			action: String( fd.get( 'tblr_action' ) || '' ),
			code: String( fd.get( 'tblr_code' ) || '' ),
			points: parseInt( fd.get( 'tblr_points' ) || '0', 10 ) || 0
		};
		setBusy( box, true );
		Promise.resolve( update( { namespace: 'tblr', data: data } ) )
			.then( function () {
				renderFromStore( true );
			} )
			.catch( function ( error ) {
				setBusy( box, false );
				showError( box, error && error.message ? error.message : cfg.i18n.error );
			} );
	} );

	document.addEventListener( 'click', function ( event ) {
		var button = event.target && typeof event.target.closest === 'function' ? event.target.closest( '[data-tblr-copy]' ) : null;
		if ( ! button ) {
			return;
		}
		var target = document.getElementById( button.getAttribute( 'data-tblr-copy' ) );
		if ( ! target ) {
			return;
		}
		var text = target.value || target.textContent || '';
		var done = function () {
			var label = button.textContent;
			button.textContent = cfg.i18n.copied || label;
			window.setTimeout( function () {
				button.textContent = label;
			}, 2000 );
		};
		if ( window.navigator.clipboard && window.navigator.clipboard.writeText ) {
			window.navigator.clipboard.writeText( text ).then( done, function () {} );
		} else if ( target.select ) {
			target.select();
			try {
				document.execCommand( 'copy' );
				done();
			} catch ( e ) {}
		}
	} );

	function init() {
		if ( ! document.querySelector( '[data-tblr-slot]' ) || ! window.wp || ! window.wp.data || typeof window.wp.data.subscribe !== 'function' ) {
			return;
		}
		renderFromStore( false );
		window.wp.data.subscribe( function () {
			renderFromStore( false );
		} );
	}

	if ( document.readyState === 'complete' ) {
		init();
	} else {
		window.addEventListener( 'load', init );
	}
}() );
