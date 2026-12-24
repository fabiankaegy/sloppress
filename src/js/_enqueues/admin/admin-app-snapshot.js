/**
 * Shows what a screen of the admin app looked like before, while it loads.
 *
 * The HTML of a screen is empty until the scripts of the app have run. So the
 * browser keeps a copy of the screen, and the next visit begins with that copy.
 * It goes away when the screen has drawn its content. When a page loads, it also
 * does at the first click or key press. Nobody can use the copy: it is only a
 * picture.
 *
 * The copy is in a shadow root, with only the styles that it needs. Otherwise the
 * browser would compute its styles again for each stylesheet that the app adds
 * while it starts, which makes the app itself wait. Scripts also do not find
 * anything in there by accident.
 *
 * The copies are for one user, one session and one version of WordPress. The
 * login page deletes them, because they have content that others may not see.
 *
 * WordPress prints this script inside of the element that shows the copy. See
 * wp_admin_app_print_snapshot().
 *
 * @output wp-admin/js/admin-app-snapshot.js
 */

/* global requestIdleCallback, CSSKeyframesRule, CSSLayerStatementRule */

( function() {
	const PREFIX = 'wpAdminAppSnapshot:';
	const CONTENT = '.dataviews-view-table tbody tr, .dataviews-view-grid__card, .dataviews-no-results, .admin-screen-content';
	const CAPTURE_DELAY = 1000;
	const FADE_TIME = 150;
	const MAX_TIME = 5000;

	const host = document.currentScript.parentNode;
	const scope = PREFIX + host.dataset.scope + ':';
	const root = host.attachShadow( { mode: 'open' } );
	let isShown = false;
	let isFirst = true;
	let removal;
	let observer;

	function getApp() {
		return document.querySelector( '.boot-layout-container:not(#' + host.id + ')' );
	}

	/**
	 * Shows the copy of a screen, if there is one.
	 *
	 * @param {string} screen The screen, such as `/edit.php?post_type=page`.
	 */
	function show( screen ) {
		root.innerHTML = localStorage.getItem( scope + screen ) || '';
		isShown = !! root.firstChild;
		clearTimeout( removal );
		host.classList.remove( 'is-leaving' );
	}

	/**
	 * Takes the copy away.
	 *
	 * @param {boolean} fades Whether the copy fades out over the screen.
	 */
	function hide( fades ) {
		if ( ! isShown ) {
			return;
		}
		isShown = false;
		const remove = function() {
			host.remove();
		};
		if ( fades && ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			host.classList.add( 'is-leaving' );
			removal = setTimeout( remove, FADE_TIME );
		} else {
			remove();
		}
	}

	/**
	 * Shows the copy of a screen that the app opens, over the current screen, which
	 * nobody can use until then.
	 *
	 * @param {string|undefined} screen The screen, or undefined when the app does
	 *                                  not need the copy.
	 */
	function open( screen ) {
		const app = getApp();
		if ( screen ) {
			isFirst = false;
			show( screen );
			if ( isShown ) {
				app.before( host );
				app.inert = true;
			}
		} else if ( app.inert ) {
			app.inert = false;
			hide( false );
		}
	}

	/**
	 * Calls a function once the app has drawn the content of the screen.
	 *
	 * @param {Function} callback The function.
	 */
	function onceDrawn( callback ) {
		let isQueued = false;
		const check = function() {
			const app = getApp();
			isQueued = false;
			if ( app && app.querySelector( CONTENT ) ) {
				observer.disconnect();
				callback();
			}
		};
		if ( observer ) {
			observer.disconnect();
		}
		observer = new MutationObserver( function() {
			// Once for each frame, however much changes.
			if ( ! isQueued ) {
				isQueued = true;
				requestAnimationFrame( check );
			}
		} );
		observer.observe( document.documentElement, { childList: true, subtree: true } );
		check();
	}

	/**
	 * Returns the rules that apply to an element or what is in it. Most rules are
	 * for parts of the app that are not open, and for the rest of the admin.
	 *
	 * @param {CSSRuleList} rules   The rules.
	 * @param {Element}     element The element.
	 * @return {string} The rules that apply.
	 */
	function getUsedRules( rules, element ) {
		return Array.from( rules, function( rule ) {
			if ( rule.selectorText ) {
				// A pseudo-element can not be found, but its element can.
				return element.querySelector( rule.selectorText.replace( /::[\w-]+(\([^)]*\))?/g, ':is(*)' ) ) ? rule.cssText : '';
			}
			if ( rule.cssRules && ! ( rule instanceof CSSKeyframesRule ) ) {
				// Such as `@media` and `@layer`.
				const used = getUsedRules( rule.cssRules, element );
				return used && rule.cssText.slice( 0, rule.cssText.indexOf( '{' ) + 1 ) + used + '}';
			}
			// The order of the layers.
			return rule instanceof CSSLayerStatementRule ? rule.cssText : '';
		} ).join( '' );
	}

	function getStyles( app ) {
		return Array.from( document.styleSheets, function( sheet ) {
			let rules;
			try {
				rules = sheet.disabled ? [] : sheet.cssRules;
			} catch ( error ) {
				// A stylesheet from another site.
				rules = [];
			}
			const used = getUsedRules( rules, app );
			return used && sheet.media.length ? '@media ' + sheet.media.mediaText + '{' + used + '}' : used;
		} ).join( '' ) + '* { view-transition-name: none !important; }';
	}

	function getHtml( app ) {
		const copy = app.cloneNode( true );
		copy.querySelectorAll( 'script, template, iframe' ).forEach( function( element ) {
			element.remove();
		} );
		copy.removeAttribute( 'id' );
		// Styles can depend on the classes of the page.
		copy.className = document.body.className + ' ' + app.className;
		copy.style.display = 'contents';
		return copy.outerHTML;
	}

	/**
	 * Keeps a copy of a screen when it has its content, unless the user did
	 * something by then: the copy shows the screen as it opens.
	 *
	 * @param {string} screen The screen, such as `/edit.php?post_type=page`.
	 */
	function capture( screen ) {
		const events = [ 'pointerdown', 'keydown', 'wheel' ];
		const url = location.href;
		let isUsed = false;
		const onUse = function() {
			isUsed = true;
			hide( false );
		};
		if ( getApp() ) {
			getApp().inert = false;
		}
		events.forEach( function( type ) {
			window.addEventListener( type, onUse, { capture: true, once: true, passive: true } );
		} );

		onceDrawn( function() {
			requestAnimationFrame( function() {
				hide( true );
			} );
			setTimeout( function() {
				( window.requestIdleCallback ? requestIdleCallback : setTimeout )( function() {
					const args = new URLSearchParams( location.search );
					args.delete( 'post_type' );
					args.delete( 'taxonomy' );
					events.forEach( function( type ) {
						window.removeEventListener( type, onUse, { capture: true } );
					} );
					// A message about an action only shows once, and so do filters.
					if ( isUsed || document.hidden || location.href !== url || args.size || getApp().querySelector( '#message' ) ) {
						return;
					}
					try {
						localStorage.setItem(
							scope + screen,
							'<style>' + getStyles( getApp() ) + '</style>' + getHtml( getApp() )
						);
					} catch ( error ) {
						// The storage is full, so the screen opens without a copy.
						localStorage.removeItem( scope + screen );
					}
				} );
			}, CAPTURE_DELAY );
		} );
	}

	try {
		Object.keys( localStorage ).forEach( function( key ) {
			if ( key.startsWith( PREFIX ) && ! key.startsWith( scope ) ) {
				localStorage.removeItem( key );
			}
		} );
		show( host.dataset.screen );
		if ( ! isShown ) {
			host.remove();
		}
	} catch ( error ) {
		// The browser does not allow storage.
		host.remove();
		return;
	}

	capture( host.dataset.screen );
	setTimeout( function() {
		// Not a copy that `open()` shows by now.
		if ( isFirst ) {
			hide( false );
		}
	}, MAX_TIME );

	// For the screens that the app opens without a page load.
	window.wpAdminAppSnapshot = { open: open, capture: capture };
}() );
