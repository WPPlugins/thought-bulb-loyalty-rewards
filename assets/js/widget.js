/**
 * Thought Bulb Loyalty & Rewards: storefront rewards launcher and panel.
 * No dependencies, no build step, loaded with `defer`.
 *
 * The markup is the same for every visitor, so pages can be cached. When the
 * panel opens (or on load for the inline [tblr_rewards_panel]) this asks
 * ?wc-ajax=tblr_widget_session whether the visitor is signed in, then loads
 * their balance from the REST API with the nonce it got back.
 */
( function () {
	'use strict';

	var cfg = window.tblrWidget || { i18n: {} };
	var i18n = cfg.i18n || {};
	var state = null; // { member: bool, nonce: string, data: object|null }
	var loading = null;

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text || '' ).replace( /%(\d+\$)?s/g, function ( m, pos ) {
			var v = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return v === undefined ? '' : String( v );
		} );
	}

	function all( root, selector ) {
		return Array.prototype.slice.call( root.querySelectorAll( selector ) );
	}

	function getJson( url, options ) {
		return window.fetch( url, options ).then( function ( res ) {
			return res.json().then( function ( body ) {
				if ( ! res.ok ) {
					var err = new Error( ( body && body.message ) || i18n.error );
					err.body = body;
					throw err;
				}
				return body;
			} );
		} );
	}

	function load() {
		if ( loading ) {
			return loading;
		}
		if ( ! window.fetch || ! cfg.sessionUrl ) {
			loading = Promise.resolve( { member: false, nonce: '', data: null } );
			return loading;
		}
		loading = getJson( cfg.sessionUrl, { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( session ) {
				if ( ! session || ! session.member ) {
					return { member: false, nonce: '', data: null };
				}
				return getJson( cfg.restUrl + 'me', {
					credentials: 'same-origin',
					cache: 'no-store',
					headers: { 'X-WP-Nonce': session.nonce },
				} ).then( function ( data ) {
					return { member: true, nonce: session.nonce, data: data };
				} );
			} )
			.catch( function () {
				return { member: false, nonce: '', data: null };
			} )
			.then( function ( s ) {
				state = s;
				all( document, '[data-tblr-widget]' ).forEach( apply );
				return s;
			} );
		return loading;
	}

	function setField( root, name, value ) {
		all( root, '[data-tblr-field="' + name + '"]' ).forEach( function ( el ) {
			if ( el.tagName === 'INPUT' ) {
				el.value = value || '';
			} else {
				el.textContent = value || '';
			}
		} );
	}

	function setProgress( wrap, percent, text, root, field ) {
		if ( ! wrap ) {
			return;
		}
		if ( percent === null || percent === undefined ) {
			wrap.hidden = true;
			return;
		}
		wrap.hidden = false;
		var bar = wrap.querySelector( '[role="progressbar"]' );
		bar.setAttribute( 'aria-valuenow', String( percent ) );
		bar.querySelector( 'span' ).style.width = Math.max( 0, Math.min( 100, percent ) ) + '%';
		setField( root, field, text );
	}

	function countText( el, used ) {
		var key = { day: 'countDay', week: 'countWeek', month: 'countMonth' }[ el.getAttribute( 'data-period' ) ] || 'countEver';
		return format( i18n[ key ], used, el.getAttribute( 'data-limit' ) );
	}

	function doneText( period ) {
		return i18n[ { day: 'doneDay', week: 'doneWeek', month: 'doneMonth' }[ period ] || 'done' ] || i18n.done;
	}

	// A claimed follow or a share at its limit: disabled, labelled "Done…".
	function setDone( a, done, text ) {
		var label = a.querySelector( '[data-tblr-action-label]' );
		if ( ! a.hasAttribute( 'data-label' ) ) {
			a.setAttribute( 'data-label', label.textContent );
		}
		a.classList.toggle( 'is-done', done );
		label.textContent = done ? text : a.getAttribute( 'data-label' );
		if ( done ) {
			a.setAttribute( 'aria-disabled', 'true' );
		} else {
			a.removeAttribute( 'aria-disabled' );
		}
	}

	function apply( root ) {
		var member = !! ( state && state.member && state.data );
		var d = member ? state.data : {};
		all( root, '[data-tblr-when]' ).forEach( function ( el ) {
			var when = el.getAttribute( 'data-tblr-when' );
			if ( when === 'loading' ) {
				el.hidden = !! state;
			} else if ( when === 'guest' ) {
				el.hidden = ! state || member;
			} else if ( when === 'member' ) {
				el.hidden = ! member;
			} else if ( when === 'no-birthday' ) {
				el.hidden = ! member || !! d.birthday_set;
			}
		} );
		if ( ! member ) {
			return;
		}
		setField( root, 'points_label', d.points_label );
		setField( root, 'worth', d.worth );
		setField( root, 'credit', d.credit );
		setField( root, 'referral_link', d.referral_link );
		setProgress( root.querySelector( '[data-tblr-progress]' ), d.progress, d.progress_text, root, 'progress_text' );

		var social = d.social || { follow: {}, share: {} };
		all( root, '[data-tblr-social="follow"]' ).forEach( function ( a ) {
			setDone( a, !! social.follow[ a.getAttribute( 'data-network' ) ], i18n.done );
		} );
		all( root, '[data-tblr-share-count]' ).forEach( function ( el ) {
			var network = el.getAttribute( 'data-tblr-share-count' );
			var used = social.share[ network ];
			var limit = parseInt( el.getAttribute( 'data-limit' ), 10 ) || 1;
			el.hidden = used === undefined;
			el.textContent = countText( el, used || 0 );
			var a = el.closest( '.tblr-w__item' ).querySelector( '[data-tblr-social="share"]' );
			if ( a ) {
				setDone( a, ( used || 0 ) >= limit, doneText( el.getAttribute( 'data-period' ) ) );
			}
		} );

		if ( d.vip ) {
			setField( root, 'vip_current', d.vip.current || '—' );
			setProgress( root.querySelector( '[data-tblr-vip-progress]' ), d.vip.progress, d.vip.progress_text, root, 'vip_progress_text' );
			all( root, '[data-tblr-tier]' ).forEach( function ( li ) {
				var current = !! d.vip.current && li.getAttribute( 'data-tblr-tier' ) === d.vip.current;
				li.classList.toggle( 'is-current', current );
				var badge = li.querySelector( '.tblr-w__badge' );
				if ( badge ) {
					badge.hidden = ! current;
				}
			} );
		}
	}

	function status( root, text, withLinks ) {
		var box = root.querySelector( '[data-tblr-status]' );
		if ( ! box ) {
			return;
		}
		box.textContent = '';
		box.appendChild( document.createTextNode( text ) );
		if ( withLinks ) {
			var join = root.querySelector( '[data-tblr-join]' );
			if ( join ) {
				join.focus();
			}
		}
	}

	// Social actions.

	function shareUrl( a ) {
		var url = a.getAttribute( 'data-store-url' );
		if ( a.getAttribute( 'data-target' ) === 'product' && document.body.classList.contains( 'single-product' ) ) {
			var canonical = document.querySelector( 'link[rel="canonical"]' );
			url = canonical && canonical.href ? canonical.href : window.location.href.split( '#' )[ 0 ];
		}
		return a
			.getAttribute( 'data-template' )
			.replace( '{url}', encodeURIComponent( url ) )
			.replace( '{text}', encodeURIComponent( a.getAttribute( 'data-text' ) || document.title ) );
	}

	function onSocial( root, a, event ) {
		if ( ! state || ! state.member ) {
			event.preventDefault();
			if ( ! state ) {
				load();
			}
			status( root, i18n.joinToEarn, true );
			return;
		}
		var type = a.getAttribute( 'data-tblr-social' );
		if ( a.classList.contains( 'is-done' ) || a.classList.contains( 'is-busy' ) ) {
			event.preventDefault(); // Disabled: already claimed, or the share limit is reached.
			return;
		}
		if ( type === 'share' ) {
			a.href = shareUrl( a ); // The browser opens it in a new tab after this handler.
		}
		a.classList.add( 'is-busy' );
		getJson( cfg.restUrl + 'social', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': state.nonce },
			body: JSON.stringify( { type: type, network: a.getAttribute( 'data-network' ) } ),
		} )
			.then( function ( res ) {
				if ( res.member ) {
					state.data = res.member;
					all( document, '[data-tblr-widget]' ).forEach( apply );
				}
				if ( res.status === 'earned' ) {
					status( root, format( i18n.earned, res.points_label ) );
				} else if ( res.status === 'limit' ) {
					status( root, i18n.limit );
				} else {
					status( root, i18n.already );
				}
			} )
			.catch( function ( e ) {
				status( root, ( e && e.message ) || i18n.error );
			} )
			.then( function () {
				a.classList.remove( 'is-busy' );
			} );
	}

	function copy( root, button ) {
		var input = document.getElementById( button.getAttribute( 'data-tblr-copy' ) );
		if ( ! input || ! input.value ) {
			return;
		}
		var done = function () {
			var label = button.querySelector( '[data-tblr-copy-label]' );
			label.textContent = i18n.copied;
			status( root, i18n.copied );
			window.setTimeout( function () {
				label.textContent = i18n.copy;
			}, 2000 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( input.value ).then( done, function () {
				input.select();
			} );
		} else {
			input.select();
			try {
				document.execCommand( 'copy' );
				done();
			} catch ( e ) {}
		}
	}

	// Tabs.

	function selectTab( tab, focus ) {
		var list = tab.parentNode;
		all( list, '[role="tab"]' ).forEach( function ( t ) {
			var on = t === tab;
			t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			t.tabIndex = on ? 0 : -1;
			var panel = document.getElementById( t.getAttribute( 'aria-controls' ) );
			if ( panel ) {
				panel.hidden = ! on;
			}
		} );
		if ( focus ) {
			tab.focus();
		}
	}

	function tabKeys( event ) {
		var tab = event.target;
		var tabs = all( tab.parentNode, '[role="tab"]' );
		var i = tabs.indexOf( tab );
		var next = null;
		if ( event.key === 'ArrowRight' || event.key === 'ArrowDown' ) {
			next = tabs[ ( i + 1 ) % tabs.length ];
		} else if ( event.key === 'ArrowLeft' || event.key === 'ArrowUp' ) {
			next = tabs[ ( i - 1 + tabs.length ) % tabs.length ];
		} else if ( event.key === 'Home' ) {
			next = tabs[ 0 ];
		} else if ( event.key === 'End' ) {
			next = tabs[ tabs.length - 1 ];
		}
		if ( next ) {
			event.preventDefault();
			selectTab( next, true );
		}
	}

	// Dialog.

	function focusables( panel ) {
		return all( panel, 'a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])' ).filter( function ( el ) {
			return el.getClientRects().length > 0;
		} );
	}

	function setupFloat( root ) {
		var launcher = root.querySelector( '.tblr-w__launcher' );
		var panel = root.querySelector( '.tblr-w__panel' );
		if ( ! launcher || ! panel ) {
			return;
		}
		function isOpen() {
			return ! panel.hidden;
		}
		function close( returnFocus ) {
			if ( ! isOpen() ) {
				return;
			}
			panel.hidden = true;
			root.classList.remove( 'is-open' );
			launcher.setAttribute( 'aria-expanded', 'false' );
			document.removeEventListener( 'keydown', onKey, true );
			document.removeEventListener( 'mousedown', onOutside, true );
			if ( returnFocus !== false ) {
				launcher.focus();
			}
		}
		function onKey( event ) {
			if ( event.key === 'Escape' || event.key === 'Esc' ) {
				event.preventDefault();
				close();
			} else if ( event.key === 'Tab' ) {
				var items = focusables( panel );
				if ( ! items.length ) {
					return;
				}
				var first = items[ 0 ];
				var last = items[ items.length - 1 ];
				if ( ! panel.contains( document.activeElement ) ) {
					event.preventDefault();
					first.focus();
				} else if ( event.shiftKey && document.activeElement === first ) {
					event.preventDefault();
					last.focus();
				} else if ( ! event.shiftKey && document.activeElement === last ) {
					event.preventDefault();
					first.focus();
				}
			}
		}
		function onOutside( event ) {
			if ( ! root.contains( event.target ) ) {
				close( false );
			}
		}
		function open() {
			panel.hidden = false;
			root.classList.add( 'is-open' );
			launcher.setAttribute( 'aria-expanded', 'true' );
			document.addEventListener( 'keydown', onKey, true );
			document.addEventListener( 'mousedown', onOutside, true );
			var closer = panel.querySelector( '[data-tblr-close]' );
			( closer || panel ).focus();
			load();
		}
		launcher.addEventListener( 'click', function () {
			if ( isOpen() ) {
				close();
			} else {
				open();
			}
		} );
		panel.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-tblr-close]' ) ) {
				close();
			}
		} );
	}

	function setup( root ) {
		root.addEventListener( 'click', function ( event ) {
			var social = event.target.closest( '[data-tblr-social]' );
			if ( social ) {
				onSocial( root, social, event );
				return;
			}
			var tab = event.target.closest( '[role="tab"]' );
			if ( tab ) {
				selectTab( tab, false );
				return;
			}
			var copyBtn = event.target.closest( '[data-tblr-copy]' );
			if ( copyBtn ) {
				copy( root, copyBtn );
			}
		} );
		root.addEventListener( 'keydown', function ( event ) {
			if ( event.target.getAttribute && event.target.getAttribute( 'role' ) === 'tab' ) {
				tabKeys( event );
			}
		} );
		if ( root.hasAttribute( 'data-tblr-inline' ) ) {
			load();
		} else {
			setupFloat( root );
		}
		if ( state ) {
			apply( root );
		}
	}

	function init() {
		all( document, '[data-tblr-widget]' ).forEach( setup );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
