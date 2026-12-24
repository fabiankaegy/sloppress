/**
 * The navigation of the admin: shows the pages of another section in the column, for the pointer on its
 * icon and for the keyboard. The current section is there without this script.
 *
 * It follows the menu when it changes, because the admin app and some plugins mark another item
 * without a page load. It starts right after the menu, before the first paint. What it has to read from
 * the layout comes in measure(), when the browser has calculated the page and nobody has seen it yet.
 *
 * @output wp-admin/js/admin-navigation.js
 */

/* global ResizeObserver */

window.wpAdminNavigation = ( function() {
	const PHONE = window.matchMedia( '(max-width: 782px)' );
	const SCROLL_KEY = 'wp-admin-menu-scroll';
	/** The width of the rail. */
	const RAIL = 40;
	const OPEN_DELAY = 90;
	const CLOSE_DELAY = 120;
	/** How long the column waits for the page that someone clicked. */
	const CLICK_TIMEOUT = 4000;

	let menu, wrap, observer;

	/** The item that the column shows in place of the current one. */
	let openItem = null;
	/** The one that opens in a moment. */
	let nextItem = null;
	/** The one that someone clicked, until its page is there. */
	let clickedItem = null;
	let openTimeout, clickTimeout;
	let last = { clientX: 0, clientY: 0 };

	const isRtl = () => document.body.classList.contains( 'rtl' );
	const getCurrentItem = () => menu.querySelector( ':scope > li:is(.wp-has-current-submenu, .current)' );
	const getItem = ( element ) => element.closest( '#adminmenu > li.menu-top' );
	const getTopLink = ( item ) => item.querySelector( ':scope > a' );
	const hasPages = ( item ) => item.classList.contains( 'has-pages' );
	const getPageLinks = ( item ) => Array.from( item.querySelectorAll( ':scope > .wp-submenu > li:not(.wp-submenu-head) > a[href]' ) );

	/** The links that show. Plugins hide some with CSS. */
	const getVisibleLinks = ( item ) =>
		hasPages( item ) ? getPageLinks( item ).filter( ( link ) => [ link, link.parentElement ].every( ( element ) => 'none' !== getComputedStyle( element ).display ) ) : [];

	/** Says which section the column shows. */
	function describe() {
		const item = openItem || getCurrentItem();
		menu.querySelectorAll( ':scope > .has-pages > a' ).forEach( ( link ) => link.setAttribute( 'aria-expanded', String( link.parentElement === item ) ) );
	}

	/* ── The column ── */

	function cancel() {
		clearTimeout( openTimeout );
		nextItem = null;
	}

	/**
	 * Shows a section in the column.
	 *
	 * @param {Element|null} item     Its item, or null for the current section.
	 * @param {boolean}      isCalm   Whether it shows at once.
	 */
	function show( item, isCalm ) {
		cancel();
		if ( item === getCurrentItem() ) {
			item = null;
		}
		if ( item === openItem ) {
			return;
		}
		openItem?.classList.remove( 'opensub' );
		openItem = item;
		item?.classList.add( 'opensub' );
		menu.classList.toggle( 'is-peeking', !! item );
		menu.classList.toggle( 'can-fade', ! isCalm );
		describe();
		observer.takeRecords();
	}

	function showSoon( item, delay ) {
		cancel();
		nextItem = item;
		openTimeout = setTimeout( () => show( item ), delay );
	}

	function onPointerMove( event ) {
		if ( 'touch' === event.pointerType || PHONE.matches || clickedItem ) {
			return;
		}
		const { clientX, clientY } = event;
		const isAtRail = ( isRtl() ? document.documentElement.clientWidth - clientX : clientX ) < RAIL;
		const item = isAtRail && getItem( event.target );
		// On its way to the column, the pointer can cross other icons.
		const isOnItsWay = ( isRtl() ? last.clientX - clientX : clientX - last.clientX ) > Math.abs( clientY - last.clientY ) / 2;
		last = { clientX, clientY };
		if ( ! item || item === ( openItem || getCurrentItem() ) ) {
			// Between two groups, it stays as it is.
			cancel();
		} else if ( item !== nextItem || isOnItsWay ) {
			showSoon( item, OPEN_DELAY );
		}
	}

	function onPointerLeave() {
		cancel();
		if ( openItem && ! clickedItem && ! wrap.contains( document.querySelector( ':focus-visible' ) ) ) {
			showSoon( null, CLOSE_DELAY );
		}
	}

	function onClick( event ) {
		const item = getItem( event.target );
		const link = event.target.closest( 'a[href]' );
		if ( ! item || ! link || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target ) {
			return;
		}
		if ( PHONE.matches ) {
			// A section low in the drawer opens its pages below the edge of the screen.
			window.requestAnimationFrame( () => item.scrollIntoView( { block: item.offsetHeight > window.innerHeight / 2 ? 'start' : 'nearest' } ) );
			return;
		}
		// The section shows at once, and stays until its page is there.
		show( item, true );
		clickedItem = item;
		clearTimeout( clickTimeout );
		clickTimeout = setTimeout( () => {
			clickedItem = null;
			if ( ! wrap.matches( ':hover' ) ) {
				show( null );
			}
		}, CLICK_TIMEOUT );
	}

	/* ── The keyboard ── */

	function onFocusIn( event ) {
		if ( ! PHONE.matches && event.target.matches( '#adminmenu > li > a:focus-visible' ) ) {
			show( event.target.parentElement );
		}
	}

	function onFocusOut( event ) {
		if ( ! PHONE.matches && openItem && ! clickedItem && ! wrap.contains( event.relatedTarget ) && ! wrap.matches( ':hover' ) ) {
			show( null );
		}
	}

	function onKeyDown( event ) {
		const item = getItem( event.target );
		if ( ! item || PHONE.matches || event.metaKey || event.ctrlKey || event.altKey ) {
			return;
		}
		const isInside = !! event.target.closest( '.wp-submenu' );
		const isBack = ( isRtl() ? 'ArrowRight' : 'ArrowLeft' ) === event.key;
		const step = { ArrowDown: 1, ArrowUp: -1 }[ event.key ];
		if ( step ) {
			const links = isInside ? getVisibleLinks( item ) : Array.from( menu.querySelectorAll( ':scope > li.menu-top > a' ) ).filter( ( link ) => link.offsetWidth );
			links[ ( links.indexOf( document.activeElement ) + step + links.length ) % links.length ]?.focus();
		} else if ( ! isInside && hasPages( item ) && ( isRtl() ? 'ArrowLeft' : 'ArrowRight' ) === event.key ) {
			show( item );
			const links = getVisibleLinks( item );
			( links.find( ( link ) => link.classList.contains( 'current' ) ) || links[ 0 ] )?.focus();
		} else if ( isInside && ( isBack || 'Escape' === event.key ) ) {
			getTopLink( item ).focus();
		} else if ( openItem && 'Escape' === event.key ) {
			show( null );
		} else {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
	}

	/* ── The menu ── */

	let lastItem;
	let isWaiting = false;

	/** Reads from the layout, after the browser calculated it and before anyone sees it. */
	function measure() {
		isWaiting = false;
		const item = getCurrentItem();
		if ( item !== lastItem && ! PHONE.matches ) {
			lastItem = item;
			const link = item && getTopLink( item );
			if ( link ) {
				const { top, bottom } = link.getBoundingClientRect();
				const place = wrap.getBoundingClientRect();
				if ( top < place.top || bottom > place.bottom - RAIL ) {
					wrap.scrollTop += ( top + bottom - place.top - place.bottom ) / 2;
				}
			}
		}
		observer.takeRecords();
	}

	function measureBeforePaint() {
		if ( ! isWaiting ) {
			isWaiting = true;
			// An observer always starts with a call, right between the layout and the paint. Nothing is
			// above this element, so all other observers can still answer to what changes here.
			const frame = new ResizeObserver( () => {
				frame.disconnect();
				measure();
			} );
			frame.observe( document.documentElement );
		}
	}

	/** Follows what the menu says now. */
	function update() {
		const item = getCurrentItem();
		if ( clickedItem && item === clickedItem ) {
			clearTimeout( clickTimeout );
			clickedItem = null;
		}
		if ( openItem && openItem === item ) {
			// It is the current one now, and shows the same.
			openItem.classList.remove( 'opensub' );
			openItem = null;
			menu.classList.remove( 'is-peeking', 'can-fade' );
		} else if ( openItem ) {
			// The app removes the class.
			openItem.classList.add( 'opensub' );
		}
		// The Tab key goes through the sections, and the pages of the current one. The arrow keys open the others.
		menu.querySelectorAll( ':scope > .has-pages' ).forEach( ( section ) =>
			getPageLinks( section ).forEach( ( link ) => {
				if ( section === item ) {
					link.removeAttribute( 'tabindex' );
				} else {
					link.tabIndex = -1;
				}
			} )
		);
		// WordPress only says which page is the current one, and not which section.
		const link = item?.querySelector( ':scope > .wp-has-current-submenu' );
		menu.querySelectorAll( ':scope > li > [aria-current="true"]' ).forEach( ( element ) => element !== link && element.removeAttribute( 'aria-current' ) );
		link?.setAttribute( 'aria-current', 'true' );
		describe();
		measureBeforePaint();
		// These are its own changes.
		observer.takeRecords();
	}

	function start() {
		menu = document.getElementById( 'adminmenu' );
		wrap = document.getElementById( 'adminmenuwrap' );
		if ( ! menu || observer ) {
			return;
		}

		// Only a rail that is higher than the window scrolls. The position is known before someone
		// leaves, because reading it then keeps the next page waiting.
		let scrolled = Number( window.sessionStorage.getItem( SCROLL_KEY ) );
		const markScrolled = () => wrap.classList.toggle( 'is-scrolled', scrolled > 0 );
		if ( scrolled ) {
			wrap.scrollTop = scrolled;
			markScrolled();
		}
		wrap.addEventListener( 'scroll', () => {
			scrolled = wrap.scrollTop;
			markScrolled();
		}, { passive: true } );
		window.addEventListener( 'pagehide', () => window.sessionStorage.setItem( SCROLL_KEY, scrolled ) );

		observer = new MutationObserver( update );
		update();
		observer.observe( menu, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: [ 'class', 'href' ] } );

		// The screens of `@wordpress/boot` have a sheet of their own.
		document.addEventListener( 'DOMContentLoaded', () => {
			if ( document.querySelector( '.boot-layout-container' ) ) {
				document.body.classList.remove( 'has-admin-sheet' );
			}
		} );

		wrap.addEventListener( 'pointermove', onPointerMove );
		wrap.addEventListener( 'pointerleave', onPointerLeave );
		menu.addEventListener( 'click', onClick );
		menu.addEventListener( 'focusin', onFocusIn );
		menu.addEventListener( 'focusout', onFocusOut );
		menu.addEventListener( 'keydown', onKeyDown );
	}

	return { start };
}() );
