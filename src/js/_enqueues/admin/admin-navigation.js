/**
 * The menu of the admin: the pages of the current section are below it, and those of the other sections
 * open next to the menu.
 *
 * Everything comes from the menu that WordPress prints, and follows it when it changes, because
 * the admin app and some plugins mark another item without a page load. Without this script, the
 * current section is still open.
 *
 * It starts right after the menu, before the first paint. See wp_print_admin_navigation_script(). Until then,
 * it only writes. What it has to read from the layout comes in measure(), once, when the browser
 * has calculated the page and nobody has seen it yet. Reading earlier makes the browser do that
 * for a page that is not complete.
 *
 * @output wp-admin/js/admin-navigation.js
 */

/* global ResizeObserver */

window.wpAdminNavigation = ( function() {
	const PHONE = window.matchMedia( '(max-width: 782px)' );
	const SMALL = window.matchMedia( '(max-width: 960px)' );
	const CALM = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	const SCROLL_KEY = 'wp-admin-menu-scroll';
	const OPEN_DELAY = 100;
	const CLOSE_DELAY = 200;
	/** How long the pointer can rest on its way to the open pages. */
	const REST_DELAY = 500;
	const MOVE = { duration: 180, easing: 'cubic-bezier( 0.23, 1, 0.32, 1 )' };

	let menu, wrap, page, observer;

	const isFolded = () => {
		const { classList } = document.body;
		return ! PHONE.matches && ( classList.contains( 'folded' ) || ( classList.contains( 'auto-fold' ) && SMALL.matches ) );
	};

	const getCurrentItem = () =>
		menu.querySelector( ':scope > li:is(.wp-has-current-submenu, .current):not(.is-closing)' );

	/** Checks whether the pages of an item are below it, and not next to the menu. */
	const isSection = ( item ) => item.classList.contains( 'wp-has-current-submenu' ) && ! isFolded();

	/** The links of an item that CSS does not hide, for example that of a plugin. */
	const getLinks = ( item ) =>
		Array.from( item.querySelectorAll( ':scope > .wp-submenu > li:not(.wp-submenu-head) > a[href]' ) ).filter(
			( link ) => link.textContent.trim() && [ link, link.parentElement ].every( ( element ) => 'none' !== getComputedStyle( element ).display )
		);

	/* ── The current section ── */

	/** The item whose pages are below it. */
	let section = null;
	/** Whether the last change came from the keyboard. Nothing moves then. */
	let isKeyboard = false;

	function getSection() {
		const item = getCurrentItem();
		return item && isSection( item ) ? item : null;
	}

	/** Slides the pages of a section open, or closed. */
	function slide( pages, isOpening ) {
		const height = pages.offsetHeight;
		const closed = { boxSizing: 'border-box', height: 0, opacity: 0, overflow: 'clip', paddingBlock: 0 };
		const opened = { boxSizing: 'border-box', height: `${ height }px`, opacity: 1, overflow: 'clip' };
		return pages.animate( isOpening ? [ closed, opened ] : [ opened, closed ], MOVE );
	}

	/** Closes the last section while the current one opens, when the app changed the screen. */
	function moveSection() {
		const next = getSection();
		if ( next === section ) {
			return;
		}
		const last = section;
		section = next;
		menu.querySelectorAll( ':scope > .is-closing' ).forEach( ( copy ) => copy.remove() );
		if ( isKeyboard || CALM.matches || PHONE.matches || isFolded() ) {
			return;
		}
		if ( last ) {
			// The menu already has its pages next to it. So a copy closes in their place.
			const copy = document.createElement( 'li' );
			copy.className = 'wp-has-current-submenu is-closing';
			copy.inert = true;
			copy.append( last.querySelector( ':scope > .wp-submenu' ).cloneNode( true ) );
			last.after( copy );
			slide( copy.firstChild, false ).onfinish = () => copy.remove();
		}
		if ( next ) {
			slide( next.querySelector( ':scope > .wp-submenu' ), true ).onfinish = () => showItem( getCurrentItem(), true );
		}
	}

	/* ── The pages of the other sections, next to the menu ── */

	const ITEMS = 'li.menu-top';
	let openItem = null;
	let nextItem = null;
	let clickedItem = null;
	let timeout;
	/** Where the pointer was last on the item that is open. */
	let from = { x: 0, y: 0 };

	const getPopover = ( item ) => {
		const pages = item.querySelector( ':scope > .wp-submenu' );
		if ( pages ) {
			return isSection( item ) ? null : pages;
		}
		return isFolded() ? item.querySelector( '.wp-menu-name' ) : null;
	};
	const getTopLink = ( item ) => item.querySelector( ':scope > :is(a, button)' );

	function setExpanded( item, isExpanded ) {
		if ( item.classList.contains( 'wp-has-submenu' ) ) {
			getTopLink( item ).setAttribute( 'aria-expanded', String( isExpanded ) );
		}
	}

	function close() {
		clearTimeout( timeout );
		nextItem = null;
		if ( openItem ) {
			openItem.classList.remove( 'opensub' );
			setExpanded( openItem, false );
			openItem = null;
		}
	}

	function open( item ) {
		if ( item === openItem && item.classList.contains( 'opensub' ) ) {
			return;
		}
		close();
		const popover = getPopover( item );
		if ( ! popover ) {
			return;
		}
		const { top } = getTopLink( item ).getBoundingClientRect();
		const start = wrap.getBoundingClientRect().top;
		openItem = item;
		item.classList.add( 'opensub' );
		setExpanded( item, true );
		// The first page is next to the item, if there is room below it.
		popover.style.setProperty(
			'--wp-admin-popover-top',
			`${ Math.max( start + 4, Math.min( top - 4, window.innerHeight - popover.offsetHeight - 8 ) ) }px`
		);
	}

	/** Checks whether the pointer is on its way to the pages of the open item. */
	function isOnItsWay( { clientX: x, clientY: y } ) {
		const { left, right, top, bottom } = getPopover( openItem ).getBoundingClientRect();
		const edge = Math.abs( left - from.x ) < Math.abs( right - from.x ) ? left : right;
		const part = ( x - from.x ) / ( edge - from.x );
		return part > 0 && y >= from.y + ( top - from.y ) * part - 4 && y <= from.y + ( bottom - from.y ) * part + 4;
	}

	function onPointerMove( event ) {
		if ( 'touch' === event.pointerType || PHONE.matches ) {
			return;
		}
		const item = event.target.closest( ITEMS );
		if ( item !== clickedItem ) {
			clickedItem = null;
		}
		if ( ! item ) {
			// Between two groups.
			if ( openItem && ! isOnItsWay( event ) ) {
				close();
			}
			return;
		}
		if ( clickedItem ) {
			return;
		}
		if ( item === openItem ) {
			clearTimeout( timeout );
			nextItem = null;
			from = { x: event.clientX, y: event.clientY };
			return;
		}
		if ( openItem && ! isOnItsWay( event ) ) {
			open( item );
			from = { x: event.clientX, y: event.clientY };
		} else if ( openItem || item !== nextItem ) {
			// Each movement in the direction of the open pages starts the time again, also a slow one.
			clearTimeout( timeout );
			nextItem = item;
			timeout = setTimeout( () => {
				open( item );
				from = { x: event.clientX, y: event.clientY };
			}, openItem ? REST_DELAY : OPEN_DELAY );
		}
	}

	function onPointerLeave() {
		clearTimeout( timeout );
		nextItem = clickedItem = null;
		timeout = setTimeout( close, CLOSE_DELAY );
	}

	function moveFocus( elements, step ) {
		const index = elements.indexOf( document.activeElement );
		elements[ ( index + step + elements.length ) % elements.length ]?.focus();
	}

	/** The items of the menu, with the pages of the current section. */
	const getVisibleLinks = () =>
		Array.from( menu.querySelectorAll( ':scope > li:not(.is-closing)' ) ).flatMap( ( item ) => [
			getTopLink( item ) ?? [],
			isSection( item ) ? getLinks( item ) : [],
		].flat() );

	function onKeyDown( event ) {
		const item = event.target.closest( `${ ITEMS }, #collapse-menu` );
		if ( ! item || PHONE.matches || event.metaKey || event.ctrlKey || event.altKey ) {
			return;
		}
		const isInside = !! event.target.closest( '.wp-submenu' );
		const isRtl = document.body.classList.contains( 'rtl' );
		const links = item.classList.contains( 'wp-has-submenu' ) ? getLinks( item ) : [];
		const step = { ArrowDown: 1, ArrowUp: -1 }[ event.key ];

		if ( step ) {
			moveFocus( isInside && ! isSection( item ) ? links : getVisibleLinks(), step );
		} else if ( ! isInside && links.length && ( isRtl ? 'ArrowLeft' : 'ArrowRight' ) === event.key ) {
			open( item );
			( links.find( ( link ) => link.classList.contains( 'current' ) ) || links[ 0 ] ).focus();
		} else if ( ( openItem || isInside ) && ( 'Escape' === event.key || ( isInside && ( isRtl ? 'ArrowRight' : 'ArrowLeft' ) === event.key ) ) ) {
			if ( isInside ) {
				getTopLink( item ).focus();
			}
			close();
		} else {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
	}

	/* ── The drawer on a phone ── */

	const DRAWER = 'wp-responsive-open';

	/** `common.js` opens and closes it, with the button in the toolbar. This does the rest. */
	function onDrawerChange() {
		const isOpen = page.classList.contains( DRAWER );
		if ( isOpen === document.documentElement.classList.contains( 'has-open-admin-menu' ) ) {
			return;
		}
		// The page behind it does not scroll, and nothing in it can have the focus.
		document.documentElement.classList.toggle( 'has-open-admin-menu', isOpen );
		document.querySelectorAll( '#wpbody, #wpfooter' ).forEach( ( element ) => element.toggleAttribute( 'inert', isOpen ) );
		if ( isOpen ) {
			const item = getCurrentItem();
			showItem( item );
			( item && getTopLink( item ) )?.focus( { preventScroll: true } );
		}
	}

	function closeDrawer() {
		page.classList.remove( DRAWER );
		const button = document.querySelector( '#wp-admin-bar-menu-toggle > a' );
		button?.setAttribute( 'aria-expanded', 'false' );
		button?.focus( { preventScroll: true } );
	}

	/* ── The menu ── */

	/** Scrolls to an item, with the pages below it when they fit. */
	function showItem( item, isSmooth ) {
		const link = item && getTopLink( item );
		if ( ! link ) {
			return;
		}
		const { top } = link.getBoundingClientRect();
		const { top: start, bottom: edge } = wrap.getBoundingClientRect();
		// The button to collapse the menu stays in view. A phone has none.
		const end = PHONE.matches ? edge : menu.querySelector( ':scope > #collapse-menu' ).getBoundingClientRect().top;
		const { bottom } = ( isSection( item ) || PHONE.matches ? item : link ).getBoundingClientRect();
		if ( top < start || bottom > end ) {
			// The item itself stays in view.
			wrap.scrollBy( { top: top < start ? top - start : Math.min( top - start, bottom - end ), behavior: isSmooth && ! CALM.matches ? 'smooth' : 'instant' } );
		}
	}

	let lastItem;
	let isWaiting = false;

	/** Reads from the layout, after the browser calculated it and before anyone sees it. */
	function measure() {
		isWaiting = false;
		const item = getCurrentItem();
		if ( item !== lastItem ) {
			lastItem = item;
			if ( ! PHONE.matches ) {
				showItem( item );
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
		moveSection();
		menu.querySelectorAll( ':scope > .wp-has-submenu:not(.opensub)' ).forEach( ( element ) => setExpanded( element, isSection( element ) ) );
		// WordPress only says which page is the current one, and not which section.
		const link = item?.querySelector( ':scope > .wp-has-current-submenu' );
		menu.querySelectorAll( ':scope > li > [aria-current="true"]' ).forEach( ( element ) => element !== link && element.removeAttribute( 'aria-current' ) );
		link?.setAttribute( 'aria-current', 'true' );
		measureBeforePaint();
		// These are its own changes.
		observer.takeRecords();
	}

	function start() {
		menu = document.getElementById( 'adminmenu' );
		wrap = document.getElementById( 'adminmenuwrap' );
		page = document.getElementById( 'wpwrap' );
		if ( ! menu || observer ) {
			return;
		}

		// Only a menu that is higher than the window scrolls. The position is known before someone
		// leaves, because reading it then keeps the next page waiting.
		let scrolled = Number( window.sessionStorage.getItem( SCROLL_KEY ) );
		if ( scrolled ) {
			wrap.scrollTop = scrolled;
		}
		wrap.addEventListener( 'scroll', () => {
			scrolled = wrap.scrollTop;
		}, { passive: true } );
		window.addEventListener( 'pagehide', () => window.sessionStorage.setItem( SCROLL_KEY, scrolled ) );

		observer = new MutationObserver( update );
		// It is open already.
		section = getSection();
		update();
		observer.observe( menu, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: [ 'class', 'href' ] } );

		// The screens of `@wordpress/boot` have a sheet of their own.
		document.addEventListener( 'DOMContentLoaded', () => {
			if ( document.querySelector( '.boot-layout-container' ) ) {
				document.body.classList.remove( 'has-admin-sheet' );
			}
		} );

		new MutationObserver( onDrawerChange ).observe( page, { attributes: true, attributeFilter: [ 'class' ] } );
		// The dark layer over the page is a part of this element.
		document.getElementById( 'adminmenumain' ).addEventListener( 'click', ( event ) => event.target === event.currentTarget && closeDrawer() );
		PHONE.addEventListener( 'change', () => page.classList.remove( DRAWER ) );

		menu.addEventListener( 'pointermove', onPointerMove );
		menu.addEventListener( 'pointerleave', onPointerLeave );
		menu.addEventListener( 'keydown', onKeyDown );
		menu.addEventListener( 'click', ( event ) => {
			isKeyboard = ! event.detail;
			clickedItem = event.target.closest( ITEMS );
			close();
			if ( event.target.closest( '#collapse-menu' ) ) {
				// After `common.js` changed the width of the menu.
				window.requestAnimationFrame( () => {
					isKeyboard = true;
					update();
				} );
			}
			if ( PHONE.matches && clickedItem ) {
				// A section low in the drawer opens its pages below the edge of the screen.
				window.requestAnimationFrame( showItem.bind( null, clickedItem, true ) );
			}
		} );
		menu.addEventListener( 'focusout', ( event ) => {
			if ( openItem?.contains( event.target ) && ! openItem.contains( event.relatedTarget ) && ! openItem.matches( ':hover' ) ) {
				close();
			}
		} );
		wrap.addEventListener( 'scroll', close, { passive: true } );
	}

	return { start };
}() );
