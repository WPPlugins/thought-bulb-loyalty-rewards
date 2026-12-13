/**
 * Gift cards: delivery choice on the product page (shows the email fields only
 * for email delivery), and Copy / Print on the gift card share page.
 * Plain script, no dependencies; everything works without it too.
 */
( function () {
	'use strict';

	function ready( fn ) {
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	// Product page: email-only fields follow the delivery choice.
	function deliveryFields() {
		var sets = document.querySelectorAll( '.tblr-gift-card-fields' );
		Array.prototype.forEach.call( sets, function ( set ) {
			var radios = set.querySelectorAll( 'input[name="tblr_gc_delivery"]' );
			if ( ! radios.length ) {
				return;
			}
			function sync() {
				var checked = set.querySelector( 'input[name="tblr_gc_delivery"]:checked' );
				var email = ! checked || checked.value === 'email';
				Array.prototype.forEach.call( set.querySelectorAll( '[data-tblr-email-only]' ), function ( el ) {
					el.hidden = ! email;
				} );
				Array.prototype.forEach.call( set.querySelectorAll( '[data-tblr-not-email]' ), function ( el ) {
					el.hidden = email;
				} );
			}
			Array.prototype.forEach.call( radios, function ( r ) {
				r.addEventListener( 'change', sync );
			} );
			sync();
		} );
	}

	// Share page: copy the code, print the card.
	function sharePage() {
		var status = document.querySelector( '.tblr-gc__status' );
		function say( text ) {
			if ( status ) {
				status.textContent = text;
			}
		}
		Array.prototype.forEach.call( document.querySelectorAll( '[data-tblr-copy]' ), function ( btn ) {
			btn.addEventListener( 'click', function () {
				var code = btn.getAttribute( 'data-tblr-copy' );
				var done = function () {
					say( btn.getAttribute( 'data-tblr-copied' ) || '' );
				};
				// Older browsers, or the clipboard API refused: copy from a
				// hidden field, and say so only if that worked.
				var fallback = function () {
					var input = document.createElement( 'textarea' );
					input.value = code;
					input.setAttribute( 'readonly', '' );
					input.style.position = 'absolute';
					input.style.left = '-9999px';
					document.body.appendChild( input );
					input.select();
					var ok = false;
					try {
						ok = document.execCommand( 'copy' );
					} catch ( e ) {}
					document.body.removeChild( input );
					if ( ok ) {
						done();
					}
				};
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( code ).then( done, fallback );
					return;
				}
				fallback();
			} );
		} );
		Array.prototype.forEach.call( document.querySelectorAll( '[data-tblr-print]' ), function ( btn ) {
			btn.addEventListener( 'click', function () {
				window.print();
			} );
		} );
		if ( document.body.getAttribute( 'data-tblr-autoprint' ) ) {
			window.addEventListener( 'load', function () {
				window.setTimeout( function () {
					window.print();
				}, 300 );
			} );
		}
	}

	ready( function () {
		deliveryFields();
		sharePage();
	} );
} )();
