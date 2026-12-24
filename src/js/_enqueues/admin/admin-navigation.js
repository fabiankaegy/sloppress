/**
 * The navigation of the admin: the row with the pages of the current section, the pages of
 * the other sections next to the menu, and the favorite pages of the user.
 *
 * Everything comes from the menu that WordPress prints, and follows it when it changes, because
 * the admin app and some plugins mark another item without a page load. A click in the row is a
 * click on the link in the menu, so scripts that listen to that link keep working.
 *
 * It starts right after the menu, before the first paint. See wp_print_admin_section(). Until then,
 * it only writes. What it has to read from the layout comes in measure(), once, when the browser
 * has calculated the page and nobody has seen it yet. Reading earlier makes the browser do that
 * for a page that is not complete.
 *
 * @output wp-admin/js/admin-navigation.js
 */

/* global ajaxurl, ResizeObserver */

window.wpAdminNavigation = ( function() {
	const PHONE = window.matchMedia( '(max-width: 782px)' );
	const SCROLL_KEY = 'wp-admin-menu-scroll';
	const OWN_KEY = 'wp-admin-own-sections';
	const HIDDEN_KEY = 'wp-admin-hidden-pages';
	const OPEN_DELAY = 80;
	const CLOSE_DELAY = 200;
	/** How long the pointer can rest on its way to the open pages. */
	const REST_DELAY = 500;

	// The header of a list has a button for these.
	const ADD_PAGES = /\/(?:post|user|media|site)-new\.php|\/link-add\.php|\/(?:plugin|theme)-install\.php/;
	// It has the whole space. The styles of the site are a screen, although they use the editor, too.
	const EDITOR = '.block-editor-page:is(.post-php, .post-new-php)';
	const COUNTS = '.awaiting-mod, .update-plugins, .menu-counter, .screen-reader-text';
	// Their first page is the list, which is called "All Posts" in the menu.
	const LISTS = /\/(?:edit|users|sites|link-manager)\.php/;

	let menu, wrap, section, list, favoriteButton, observer;

	/* ── The current section ── */

	const getCurrentItem = () =>
		menu.querySelector( ':scope > li:is(.wp-has-current-submenu, .current):not(.menu-favorite)' );

	const getAllLinks = ( item ) =>
		Array.from( item.querySelectorAll( ':scope > .wp-submenu > li:not(.wp-submenu-head) > a[href]' ) ).filter( ( link ) => link.textContent.trim() );

	/** The addresses of the links that CSS hides, for example that of a plugin. Remembered for the next page. */
	const hiddenUrls = new Set( JSON.parse( window.sessionStorage.getItem( HIDDEN_KEY ) || '[]' ) );

	const getLinks = ( item ) => getAllLinks( item ).filter( ( link ) => ! hiddenUrls.has( link.href ) );

	/** Finds the links that CSS hides, and returns whether something changed. */
	function findHiddenLinks( item ) {
		let hasChanged = false;
		getAllLinks( item ).forEach( ( link ) => {
			const isHidden = [ link, link.parentElement ].some( ( element ) => 'none' === getComputedStyle( element ).display );
			if ( isHidden !== hiddenUrls.has( link.href ) ) {
				hiddenUrls[ isHidden ? 'add' : 'delete' ]( link.href );
				hasChanged = true;
			}
		} );
		if ( hasChanged ) {
			window.sessionStorage.setItem( HIDDEN_KEY, JSON.stringify( Array.from( hiddenUrls ) ) );
		}
		return hasChanged;
	}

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
		const name = getName( link, item );
		const counts = Array.from( name.children );
		counts.forEach( ( count ) => count.remove() );
		const text = document.createElement( 'span' );
		text.className = 'wp-admin-section__name';
		text.textContent = text.dataset.name = name.textContent.trim();
		copy.append( text, ...counts.flatMap( ( count ) => [ ' ', count ] ) );
		element.append( copy );
		return { element, copy, link };
	}

	/**
	 * Shows the current section.
	 *
	 * @param {boolean} canMove  Whether the content can move down or up, to make room for the row.
	 * @param {boolean} isUnseen Whether nobody has seen the page yet. Then the row can also change.
	 */
	function showSection( canMove, isUnseen ) {
		const item = getCurrentItem();
		const all = item ? getLinks( item ) : [];
		const links = all.filter( ( link ) => ! ADD_PAGES.test( link.pathname ) );
		const isShown = links.length > 1 && ! ownSections.has( item.id ) && ! document.body.matches( EDITOR );

		if ( isShown === section.hidden && ! canMove && ! isUnseen && document.getElementById( 'wp-admin-app' ) ) {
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

		showFavorites( current );
		if ( section.hidden === isShown ) {
			section.hidden = ! isShown;
			// For the styles, because `:has()` on the body makes every change of the page slow.
			document.documentElement.classList.toggle( 'has-admin-section', isShown );
			shownPage = null;
			if ( canMove ) {
				moveContent( isShown ? -1 : 1 );
			}
		}
		if ( isShown ) {
			// Without this, every open item of the menu would measure the row again.
			if ( currentPage !== shownPage ) {
				isFitted = false;
				shownPage = currentPage;
			}
			showFavoriteButton( currentPage );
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
		moreItem.hidden = true;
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

	/* ── Favorites ── */

	/** What the user changed since the page loaded, by the address of the page. */
	const favorites = new Map();

	const getFavorites = () => Array.from( menu.querySelectorAll( ':scope > .menu-favorite' ) );
	const getUrl = ( link ) => link.getAttribute( 'href' );
	const findFavorite = ( url ) => getFavorites().find( ( favorite ) => ! favorite.hidden && getUrl( favorite.firstElementChild ) === url );

	function showFavoriteButton( { link } ) {
		const item = link.closest( 'li.menu-top' );
		const isFavorite = !! findFavorite( getUrl( link ) );
		const label = isFavorite ? favoriteButton.dataset.remove : favoriteButton.dataset.add;
		// The menu already has the first page of a section.
		favoriteButton.hidden = link.href === item.querySelector( ':scope > a' ).href && ! isFavorite;
		favoriteButton.classList.toggle( 'is-favorite', isFavorite );
		favoriteButton.setAttribute( 'aria-label', label );
		favoriteButton.title = label;
		favoriteButton.link = link;
	}

	function createFavorite( url ) {
		const link = Array.from( menu.querySelectorAll( '.wp-submenu a[href]' ) ).find( ( element ) => getUrl( element ) === url );
		if ( ! link ) {
			return;
		}
		const item = link.closest( 'li.menu-top' );
		const favorite = document.createElement( 'li' );
		favorite.className = 'menu-top menu-favorite wp-not-current-submenu';
		const favoriteLink = document.createElement( 'a' );
		favoriteLink.className = 'menu-top';
		favoriteLink.href = url;
		const name = document.createElement( 'div' );
		name.className = 'wp-menu-name';
		name.append( ...link.cloneNode( true ).childNodes );
		favoriteLink.append( item.querySelector( '.wp-menu-image' ).cloneNode( true ), name );
		favorite.append( favoriteLink );
		( getFavorites().pop() || menu.querySelector( ':scope > #menu-dashboard' ) || menu.querySelector( ':scope > #menu-search' ) )?.after( favorite );
	}

	/** Shows the favorites, also after the app replaced the menu with an older one. */
	function showFavorites( current ) {
		favorites.forEach( ( isFavorite, url ) => {
			const [ first, ...others ] = getFavorites().filter( ( favorite ) => getUrl( favorite.firstElementChild ) === url );
			others.forEach( ( favorite ) => favorite.remove() );
			if ( first && first.hidden === isFavorite ) {
				first.hidden = ! isFavorite;
			} else if ( ! first && isFavorite ) {
				createFavorite( url );
			}
		} );
		getFavorites().forEach( ( favorite ) => {
			const link = favorite.firstElementChild;
			const isCurrent = !! current && ! favorite.hidden && link.href === current.href;
			[ favorite, link ].forEach( ( element ) => element.classList.toggle( 'current', isCurrent ) );
			if ( isCurrent ) {
				link.setAttribute( 'aria-current', 'page' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );
	}

	function toggleFavorite() {
		const { link } = favoriteButton;
		const url = getUrl( link );
		const isFavorite = ! findFavorite( url );
		const change = ( value ) => {
			favorites.set( url, value );
			update();
		};
		change( isFavorite );
		window.fetch( ajaxurl, {
			method: 'POST',
			body: new URLSearchParams( { action: 'admin-menu-favorite', _ajax_nonce: section.dataset.nonce, url, favorite: isFavorite ? 1 : '' } )
		} ).then( ( response ) => {
			if ( ! response.ok ) {
				throw new Error( response.statusText );
			}
		} ).catch( () => change( ! isFavorite ) );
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

	function onKeyDown( event ) {
		const item = event.target.closest( `${ ITEMS }, #collapse-menu` );
		if ( ! item || PHONE.matches || event.metaKey || event.ctrlKey || event.altKey ) {
			return;
		}
		const isInside = !! event.target.closest( '.wp-submenu' );
		const isRtl = document.body.classList.contains( 'rtl' );
		findHiddenLinks( item );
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
	let isFitted = false;
	let isWaiting = false;

	/** Reads from the layout, after the browser calculated it and before anyone sees it. */
	function measure() {
		isWaiting = false;
		const item = getCurrentItem();
		if ( item && findHiddenLinks( item ) ) {
			showSection( false, true );
		}
		if ( ! section.hidden && ! isFitted ) {
			fitSection();
			isFitted = true;
		}
		if ( item !== lastItem ) {
			lastItem = item;
			showCurrentItem();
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

	/**
	 * Shows what the menu says now.
	 *
	 * @param {boolean} canMove Whether the content can move, see showSection().
	 */
	function update( canMove ) {
		showSection( canMove );
		menu.querySelectorAll( ':scope > .wp-has-submenu:not(.opensub) > a:not([aria-expanded])' ).forEach( ( link ) => link.setAttribute( 'aria-expanded', 'false' ) );
		const item = getCurrentItem();
		// WordPress only says which page is the current one, and that is not visible in the menu.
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
		section = document.getElementById( 'wp-admin-section' );
		if ( ! menu || ! section || list ) {
			return;
		}
		list = section.querySelector( 'ul' );
		favoriteButton = section.querySelector( '.wp-admin-section__favorite' );
		createMore();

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

		observer = new MutationObserver( () => update() );
		update( true );
		observer.observe( menu, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: [ 'class', 'href' ] } );
		document.addEventListener( 'wp-admin-screen-shown', () => update( true ) );
		new ResizeObserver( () => section.hidden || fitSection() ).observe( section );

		document.addEventListener( 'DOMContentLoaded', () => {
			findOwnSection();
			// The screens of `@wordpress/boot` have a sheet of their own.
			if ( document.querySelector( '.boot-layout-container' ) ) {
				document.body.classList.remove( 'has-admin-sheet' );
			}
		} );

		section.addEventListener( 'click', onSectionClick );
		favoriteButton.addEventListener( 'click', toggleFavorite );
		menu.addEventListener( 'pointermove', onPointerMove );
		menu.addEventListener( 'pointerleave', onPointerLeave );
		menu.addEventListener( 'keydown', onKeyDown );
		menu.addEventListener( 'click', ( event ) => {
			clickedItem = event.target.closest( ITEMS );
			close();
			if ( PHONE.matches && clickedItem ) {
				// A section low in the drawer opens its pages below the edge of the screen.
				const item = clickedItem;
				window.requestAnimationFrame( () => item.scrollIntoView( { block: item.offsetHeight > window.innerHeight / 2 ? 'start' : 'nearest' } ) );
			}
		} );
		menu.addEventListener( 'focusout', ( event ) => {
			if ( openItem?.contains( event.target ) && ! openItem.contains( event.relatedTarget ) && ! openItem.matches( ':hover' ) ) {
				close();
			}
		} );
		wrap.addEventListener( 'scroll', close, { passive: true } );

		const search = menu.querySelector( '#menu-search' );
		if ( search ) {
			search.querySelector( 'button' ).addEventListener( 'click', () => window.wp.data.dispatch( 'core/commands' ).open() );
		}
	}

	return { start };
}() );
