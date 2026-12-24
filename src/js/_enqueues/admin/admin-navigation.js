/**
 * The navigation of the admin: the row with the pages of the current section, the pages of
 * the other sections next to the menu, and the pages that the user pinned.
 *
 * Everything comes from the menu that WordPress prints, and follows it when it changes, because
 * the admin app and some plugins mark another item without a page load. A click in the row is a
 * click on the link in the menu, so scripts that listen to that link keep working.
 *
 * It starts right after the menu, before the first paint. See wp_print_admin_section().
 *
 * @output wp-admin/js/admin-navigation.js
 */

/* global ajaxurl, ResizeObserver */

window.wpAdminNavigation = ( function() {
	const PHONE = window.matchMedia( '(max-width: 782px)' );
	const SCROLL_KEY = 'wp-admin-menu-scroll';
	const OWN_KEY = 'wp-admin-own-sections';
	const OPEN_DELAY = 80;
	const CLOSE_DELAY = 200;

	// The header of a list has a button for these.
	const ADD_PAGES = /\/(?:post|user|media|site)-new\.php|\/link-add\.php|\/(?:plugin|theme)-install\.php/;
	// It has the whole space. The styles of the site are a screen, although they use the editor, too.
	const EDITOR = '.block-editor-page:is(.post-php, .post-new-php)';
	const COUNTS = '.awaiting-mod, .update-plugins, .menu-counter, .screen-reader-text';
	// Their first page is the list, which is called "All Posts" in the menu.
	const LISTS = /\/(?:edit|users|sites|link-manager)\.php/;

	let menu, wrap, section, list, pinButton, observer;

	/* ── The current section ── */

	const getCurrentItem = () =>
		menu.querySelector( ':scope > li:is(.wp-has-current-submenu, .current):not(.menu-pinned)' );

	const getLinks = ( item ) =>
		Array.from( item.querySelectorAll( ':scope > .wp-submenu > li:not(.wp-submenu-head) > a[href]' ) ).filter(
			( link ) => link.textContent.trim() && 'none' !== getComputedStyle( link.parentElement ).display && 'none' !== getComputedStyle( link ).display
		);

	const isPressed = ( event ) => event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;

	/**
	 * Returns the name of a page, with its count. Plugins also have badges and colors there, for
	 * the menu. The row is quiet, so only the text of these is in it.
	 */
	function getName( link, item ) {
		const topLink = item.querySelector( ':scope > a' );
		const isList = link.href === topLink.href && LISTS.test( link.pathname );
		const name = ( isList ? topLink.querySelector( '.wp-menu-name' ) : link ).cloneNode( true );
		name.querySelectorAll( '.count-0, svg, img' ).forEach( ( element ) => element.remove() );
		Array.from( name.children ).forEach( ( element ) => {
			if ( isList ) {
				element.remove();
			} else if ( ! element.matches( COUNTS ) ) {
				element.replaceWith( element.textContent );
			}
		} );
		return name;
	}

	/** The pages in the row: an element, and the link in the menu that it is for. */
	let pages = [];
	let shown = '';
	let shownPage;

	function createPage( link, item ) {
		const element = document.createElement( 'li' );
		const copy = document.createElement( 'a' );
		copy.href = link.getAttribute( 'href' );
		if ( link.target ) {
			copy.target = link.target;
		}
		copy.append( ...getName( link, item ).childNodes );
		element.append( copy );
		return { element, copy, link };
	}

	/**
	 * Shows the current section.
	 *
	 * @param {boolean} canMove Whether the content can move down or up, to make room for the row.
	 */
	function showSection( canMove ) {
		const item = getCurrentItem();
		const all = item ? getLinks( item ) : [];
		const links = all.filter( ( link ) => ! ADD_PAGES.test( link.pathname ) );
		const isShown = links.length > 1 && ! ownSections.has( item.id ) && ! document.body.matches( EDITOR );

		if ( isShown === section.hidden && ! canMove && document.getElementById( 'wp-admin-app' ) ) {
			// The content of the next screen comes in a moment, and both change together then.
			return;
		}

		if ( isShown ) {
			const id = item.id + links.map( ( link ) => link.href + link.innerHTML ).join();
			if ( id !== shown ) {
				closeMore();
				pages = links.map( ( link ) => createPage( link, item ) );
				section.setAttribute( 'aria-label', item.querySelector( '.wp-menu-name' ).firstChild.textContent.trim() );
				list.replaceChildren( ...pages.map( ( { element } ) => element ), moreItem );
				shown = id;
			}
		}

		const current = all.find( ( link ) => link.matches( '.current, .current > a' ) );
		const currentPage = pages.find( ( { link } ) => link === current ) || pages[ 0 ];
		pages.forEach( ( page ) => {
			page.isCurrent = page === currentPage;
			if ( page.isCurrent ) {
				page.copy.setAttribute( 'aria-current', 'page' );
			} else {
				page.copy.removeAttribute( 'aria-current' );
			}
		} );

		showPins( current );
		if ( section.hidden === isShown ) {
			section.hidden = ! isShown;
			shownPage = null;
			if ( canMove ) {
				moveContent( isShown ? -1 : 1 );
			}
		}
		if ( isShown ) {
			// Without this, every open item of the menu would measure the row again.
			if ( currentPage !== shownPage ) {
				fitSection();
				shownPage = currentPage;
			}
			showPinButton( currentPage );
		}
	}

	/**
	 * The sections of plugins that have a navigation of their own above the screen. They are known
	 * after the page loaded, and remembered for the next one.
	 */
	const ownSections = new Set( JSON.parse( window.sessionStorage.getItem( OWN_KEY ) || '[]' ) );

	function findOwnSection() {
		const item = getCurrentItem();
		if ( ! item ) {
			return;
		}
		const urls = getLinks( item ).map( ( link ) => link.href );
		const isOwn = Array.from( document.querySelectorAll( '#wpcontent > :not(#wpadminbar, #wpbody)' ) ).some(
			( element ) => Array.from( element.querySelectorAll( 'a[href]' ) ).filter( ( link ) => urls.includes( link.href ) ).length > 2
		);
		if ( isOwn !== ownSections.has( item.id ) ) {
			ownSections[ isOwn ? 'add' : 'delete' ]( item.id );
			window.sessionStorage.setItem( OWN_KEY, JSON.stringify( Array.from( ownSections ) ) );
			update( true );
		}
	}

	/** Lets the content slide to its place when the row appears or goes away. */
	function moveContent( direction ) {
		const content = document.querySelector( '.admin-app__surface' );
		if ( content && ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			const height = getComputedStyle( section ).getPropertyValue( '--wp-admin-section-size' );
			// The page does not get higher for that time.
			content.parentElement.style.overflow = 'clip';
			content.animate(
				{ transform: [ `translateY( calc( ${ direction } * ${ height } ) )`, 'none' ] },
				{ duration: 150, easing: 'cubic-bezier( 0.2, 0, 0, 1 )' }
			).onfinish = () => content.parentElement.style.removeProperty( 'overflow' );
		}
	}

	/* ── What does not fit into the row ── */

	const moreItem = document.createElement( 'li' );
	const moreButton = document.createElement( 'button' );
	const moreList = document.createElement( 'ul' );

	function createMore() {
		moreItem.className = 'wp-admin-section__more';
		moreButton.type = 'button';
		moreButton.textContent = section.dataset.more;
		moreList.id = 'wp-admin-section-more';
		moreList.popover = 'auto';
		moreButton.setAttribute( 'popovertarget', moreList.id );
		moreItem.append( moreButton, moreList );
		moreList.addEventListener( 'beforetoggle', () => {
			const { left, right, bottom } = moreButton.getBoundingClientRect();
			const { style } = moreList;
			style.top = `${ bottom + 4 }px`;
			style.insetInlineEnd = `${ document.body.classList.contains( 'rtl' ) ? left : document.documentElement.clientWidth - right }px`;
		} );
	}

	function closeMore() {
		if ( moreList.matches( ':popover-open' ) ) {
			moreList.hidePopover();
		}
	}

	function fitSection() {
		pages.forEach( ( { element } ) => {
			element.hidden = false;
		} );
		moreItem.hidden = true;
		if ( PHONE.matches ) {
			// The row scrolls there.
			const current = pages.find( ( { isCurrent } ) => isCurrent );
			const { left, right } = list.getBoundingClientRect();
			const place = current.element.getBoundingClientRect();
			if ( place.left < left || place.right > right ) {
				list.scrollLeft += ( place.left + place.right - left - right ) / 2;
			}
			return;
		}

		const gap = parseFloat( getComputedStyle( list ).columnGap ) || 0;
		const widths = pages.map( ( { element } ) => element.getBoundingClientRect().width + gap );
		const sum = ( numbers ) => numbers.reduce( ( total, number ) => total + number, 0 );
		let room = list.getBoundingClientRect().width + gap;
		if ( sum( widths ) <= room ) {
			return;
		}

		moreItem.hidden = false;
		room -= moreItem.getBoundingClientRect().width + gap;
		// The current page is always in the row.
		room -= sum( widths.filter( ( width, index ) => pages[ index ].isCurrent ) );
		let isFull = false;
		const rest = pages.filter( ( { isCurrent, element }, index ) => {
			if ( isCurrent ) {
				return false;
			}
			room -= widths[ index ];
			isFull = isFull || room < 0;
			element.hidden = isFull;
			return isFull;
		} );
		moreList.replaceChildren(
			...rest.map( ( { element, link } ) => {
				const copy = element.cloneNode( true );
				copy.hidden = false;
				copy.firstChild.linkInMenu = link;
				return copy;
			} )
		);
	}

	function onSectionClick( event ) {
		const copy = event.target.closest( 'a' );
		const link = copy && ( copy.linkInMenu || pages.find( ( page ) => page.copy === copy )?.link );
		if ( link && ! isPressed( event ) && ! copy.target ) {
			event.preventDefault();
			closeMore();
			link.click();
		}
	}

	/* ── Pinned pages ── */

	/** What the user changed since the page loaded, by the address of the page. */
	const pins = new Map();

	const getPins = () => Array.from( menu.querySelectorAll( ':scope > .menu-pinned' ) );
	const getUrl = ( link ) => link.getAttribute( 'href' );
	const findPin = ( url ) => getPins().find( ( pin ) => ! pin.hidden && getUrl( pin.firstElementChild ) === url );

	function showPinButton( { link, copy } ) {
		const item = link.closest( 'li.menu-top' );
		const isPinned = !! findPin( getUrl( link ) );
		const label = ( isPinned ? pinButton.dataset.unpin : pinButton.dataset.pin ).replace( '%s', copy.textContent.trim() );
		// The menu already has the first page of a section.
		pinButton.hidden = link.href === item.querySelector( ':scope > a' ).href && ! isPinned;
		pinButton.setAttribute( 'aria-pressed', String( isPinned ) );
		pinButton.setAttribute( 'aria-label', label );
		pinButton.title = label;
		pinButton.page = { link, copy };
	}

	function createPin( url ) {
		const link = Array.from( menu.querySelectorAll( '.wp-submenu a[href]' ) ).find( ( element ) => getUrl( element ) === url );
		if ( ! link ) {
			return;
		}
		const item = link.closest( 'li.menu-top' );
		const pin = document.createElement( 'li' );
		pin.className = 'menu-top menu-pinned wp-not-current-submenu';
		const pinLink = document.createElement( 'a' );
		pinLink.className = 'menu-top';
		pinLink.href = url;
		const name = document.createElement( 'div' );
		name.className = 'wp-menu-name';
		name.append( ...link.cloneNode( true ).childNodes );
		pinLink.append( item.querySelector( '.wp-menu-image' ).cloneNode( true ), name );
		pin.append( pinLink );
		( getPins().pop() || menu.querySelector( ':scope > #menu-dashboard' ) || menu.querySelector( ':scope > #menu-search' ) )?.after( pin );
	}

	/** Shows the pins, also after the app replaced the menu with an older one. */
	function showPins( current ) {
		pins.forEach( ( isPinned, url ) => {
			const [ first, ...others ] = getPins().filter( ( pin ) => getUrl( pin.firstElementChild ) === url );
			others.forEach( ( pin ) => pin.remove() );
			if ( first && first.hidden === isPinned ) {
				first.hidden = ! isPinned;
			} else if ( ! first && isPinned ) {
				createPin( url );
			}
		} );
		getPins().forEach( ( pin ) => {
			const link = pin.firstElementChild;
			const isCurrent = !! current && ! pin.hidden && link.href === current.href;
			[ pin, link ].forEach( ( element ) => element.classList.toggle( 'current', isCurrent ) );
			if ( isCurrent ) {
				link.setAttribute( 'aria-current', 'page' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );
	}

	function togglePin() {
		const { link } = pinButton.page;
		const url = getUrl( link );
		const isPinned = ! findPin( url );
		const change = ( value ) => {
			pins.set( url, value );
			update();
		};
		change( isPinned );
		window.fetch( ajaxurl, {
			method: 'POST',
			body: new URLSearchParams( { action: 'admin-menu-pin', _ajax_nonce: section.dataset.nonce, url, pin: isPinned ? 1 : '' } )
		} ).then( ( response ) => {
			if ( ! response.ok ) {
				throw new Error( response.statusText );
			}
		} ).catch( () => change( ! isPinned ) );
	}

	/* ── The pages of the other sections, next to the menu ── */

	const ITEMS = 'li.menu-top, #menu-search';
	let openItem = null;
	let nextItem = null;
	let clickedItem = null;
	let timeout;
	/** Where the pointer was last on the item that is open. */
	let from = { x: 0, y: 0 };

	const isFolded = () => wrap.offsetWidth < 100;
	const getPopover = ( item ) => item.querySelector( ':scope > .wp-submenu' ) || ( isFolded() ? item.querySelector( '.wp-menu-name' ) : null );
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
		} else if ( item !== nextItem ) {
			clearTimeout( timeout );
			nextItem = item;
			timeout = setTimeout( () => {
				open( item );
				from = { x: event.clientX, y: event.clientY };
			}, openItem ? CLOSE_DELAY : OPEN_DELAY );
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
			moveFocus(
				isInside ? links : Array.from( menu.querySelectorAll( ':scope > li:not([hidden]) > :is(a, button)' ) ),
				step
			);
		} else if ( ! isInside && links.length && ( isRtl ? 'ArrowLeft' : 'ArrowRight' ) === event.key ) {
			open( item );
			( links.find( ( link ) => link.classList.contains( 'current' ) ) || links[ 0 ] ).focus();
		} else if ( openItem && ( 'Escape' === event.key || ( isInside && ( isRtl ? 'ArrowRight' : 'ArrowLeft' ) === event.key ) ) ) {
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

	/* ── The menu ── */

	function showCurrentItem() {
		const link = getCurrentItem()?.querySelector( ':scope > a' );
		if ( link && ! PHONE.matches ) {
			const { top, bottom } = link.getBoundingClientRect();
			const start = wrap.getBoundingClientRect().top;
			// The button to collapse the menu stays in view.
			const end = menu.querySelector( ':scope > #collapse-menu' ).getBoundingClientRect().top;
			if ( top < start || bottom > end ) {
				wrap.scrollTop += ( top + bottom - start - end ) / 2;
			}
		}
	}

	let lastItem;

	/**
	 * Shows what the menu says now.
	 *
	 * @param {boolean} canMove Whether the content can move, see showSection().
	 */
	function update( canMove ) {
		showSection( canMove );
		menu.querySelectorAll( ':scope > .wp-has-submenu:not(.opensub) > a:not([aria-expanded])' ).forEach( ( link ) => link.setAttribute( 'aria-expanded', 'false' ) );
		const item = getCurrentItem();
		if ( item !== lastItem ) {
			lastItem = item;
			showCurrentItem();
		}
		// These are its own changes.
		observer.takeRecords();
	}

	function start() {
		menu = document.getElementById( 'adminmenu' );
		wrap = document.getElementById( 'adminmenuwrap' );
		section = document.getElementById( 'wp-admin-section' );
		if ( ! menu || ! section || list ) {
			return;
		}
		list = section.querySelector( 'ul' );
		pinButton = section.querySelector( '.wp-admin-section__pin' );
		createMore();

		wrap.scrollTop = Number( window.sessionStorage.getItem( SCROLL_KEY ) );
		window.addEventListener( 'pagehide', () => window.sessionStorage.setItem( SCROLL_KEY, wrap.scrollTop ) );

		observer = new MutationObserver( () => update() );
		update( true );
		observer.observe( menu, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: [ 'class', 'href' ] } );
		document.addEventListener( 'wp-admin-screen-shown', () => update( true ) );
		new ResizeObserver( () => section.hidden || fitSection() ).observe( section );

		document.addEventListener( 'DOMContentLoaded', findOwnSection );

		section.addEventListener( 'click', onSectionClick );
		pinButton.addEventListener( 'click', togglePin );
		menu.addEventListener( 'pointermove', onPointerMove );
		menu.addEventListener( 'pointerleave', onPointerLeave );
		menu.addEventListener( 'keydown', onKeyDown );
		menu.addEventListener( 'click', ( event ) => {
			clickedItem = event.target.closest( ITEMS );
			close();
		} );
		menu.addEventListener( 'focusout', ( event ) => {
			if ( openItem?.contains( event.target ) && ! openItem.contains( event.relatedTarget ) && ! openItem.matches( ':hover' ) ) {
				close();
			}
		} );
		wrap.addEventListener( 'scroll', close, { passive: true } );

		const search = menu.querySelector( '#menu-search' );
		if ( search ) {
			const key = search.querySelector( 'kbd' );
			if ( /Mac|iP/.test( navigator.platform ) ) {
				key.textContent = key.dataset.apple;
			}
			search.querySelector( 'button' ).addEventListener( 'click', () => window.wp.data.dispatch( 'core/commands' ).open() );
		}
	}

	return { start };
}() );
