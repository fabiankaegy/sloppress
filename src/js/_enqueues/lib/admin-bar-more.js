/**
 * Keeps the toolbar in one line: the items of plugins that do not fit are in a menu "More".
 *
 * WordPress prints this right after the toolbar, so everything is in its place at the first paint.
 * The items stay the same elements, with their IDs and listeners, so scripts and styles of plugins
 * still find them.
 *
 * @output wp-includes/js/admin-bar-more.js
 */

/* global ResizeObserver */

/**
 * Starts the menu.
 *
 * @param {Object}   settings
 * @param {string[]} settings.core  The IDs of the items that always stay.
 * @param {string}   settings.label The name of the menu.
 * @param {string}   settings.icon  Its icon, as HTML.
 */
window.wpAdminBarMore = function( settings ) {
	const PREFIX = 'wp-admin-bar-';
	const NAME = 'wp-admin-bar-more-name';
	const PHONE = window.matchMedia( '(max-width: 782px)' );
	const adminBar = document.getElementById( 'wpadminbar' );
	const toolbar = document.getElementById( 'wp-toolbar' );
	const main = document.getElementById( PREFIX + 'root-default' );
	const secondary = document.getElementById( PREFIX + 'top-secondary' );
	if ( ! toolbar || ! main ) {
		return;
	}
	const isRtl = 'rtl' === window.getComputedStyle( toolbar ).direction;

	// The same markup as the other menus, so that the script and the styles of the toolbar work for it.
	const more = document.createElement( 'li' );
	more.id = PREFIX + 'more';
	more.className = 'menupop';
	more.setAttribute( 'role', 'group' );
	const button = document.createElement( 'a' );
	button.className = 'ab-item';
	button.href = '#' + more.id;
	button.setAttribute( 'role', 'menuitem' );
	button.setAttribute( 'aria-expanded', 'false' );
	button.setAttribute( 'aria-label', settings.label );
	button.title = settings.label;
	button.innerHTML = settings.icon;
	const wrapper = document.createElement( 'div' );
	wrapper.className = 'ab-sub-wrapper';
	const list = document.createElement( 'ul' );
	list.id = PREFIX + 'more-default';
	list.className = 'ab-submenu';
	list.setAttribute( 'role', 'menu' );
	list.setAttribute( 'aria-label', settings.label );
	wrapper.append( list );
	more.append( button, wrapper );

	/** The places of the items that are in the menu. */
	const places = new Map();
	/** How wide an item is in the toolbar. */
	const widths = new Map();
	let plugins = [];

	const isPlugin = ( item ) =>
		'LI' === item.nodeName &&
		item !== more &&
		! settings.core.includes( item.id.replace( PREFIX, '' ) ) &&
		! item.hidden &&
		'none' !== item.style.display;

	const hasLetters = ( text ) => /\p{L}/u.test( text );

	/**
	 * Returns what an item is called, and its count. Plugins draw their items for the toolbar, with icons, colors
	 * and hidden texts, so in the menu each one only has its name.
	 *
	 * @param {Element} link The item.
	 * @return {string[]} The name and the count.
	 */
	function getName( link ) {
		const walker = document.createTreeWalker( link, window.NodeFilter.SHOW_TEXT );
		const texts = [];
		while ( walker.nextNode() ) {
			const text = walker.currentNode.nodeValue.trim();
			if ( text && ! walker.currentNode.parentElement.closest( 'style, script, svg, .' + NAME ) ) {
				texts.push( text );
			}
		}
		const name =
			// Such as "3 notifications", which is only for screen readers.
			texts.find( ( text ) => hasLetters( text ) && ! /^\d/.test( text ) ) ||
			[ link, ...link.querySelectorAll( '[title], [aria-label], [alt]' ) ]
				.flatMap( ( element ) => [ element.getAttribute( 'aria-label' ), element.title, element.getAttribute( 'alt' ) ] )
				.find( ( text ) => text && hasLetters( text ) ) ||
			texts.find( hasLetters ) ||
			link.parentElement.id.replace( PREFIX, '' ).replace( /[-_]+/g, ' ' );
		const count = texts.find( ( text ) => /^[\d.,]+\+?$/.test( text ) && /[1-9]/.test( text ) );
		return [ name, count || '' ];
	}

	/** Shows the name of an item in the menu. */
	function showName( item ) {
		const link = item.querySelector( ':scope > .ab-item' );
		if ( ! link ) {
			return;
		}
		const [ name, count ] = getName( link );
		let element = link.querySelector( ':scope > .' + NAME );
		if ( ! element ) {
			element = document.createElement( 'span' );
			element.className = NAME;
			link.append( element );
		}
		if ( element.textContent !== name + count ) {
			const badge = document.createElement( 'span' );
			badge.textContent = count;
			element.replaceChildren( name, ...( count ? [ badge ] : [] ) );
		}
	}

	function move( item ) {
		if ( ! places.has( item ) ) {
			const place = document.createComment( '' );
			item.replaceWith( place );
			places.set( item, place );
			item.classList.remove( 'hover' );
			showName( item );
		}
	}

	function restore( item ) {
		if ( places.has( item ) ) {
			item.querySelector( ':scope > .ab-item > .' + NAME )?.remove();
			places.get( item ).replaceWith( item );
			places.delete( item );
		}
	}

	/** Puts the items into the menu that have no space in the toolbar. */
	function fit() {
		const getWidth = ( item ) => {
			if ( ! places.has( item ) ) {
				widths.set( item, item.getBoundingClientRect().width );
			}
			return widths.get( item ) || 0;
		};
		const sum = ( items ) => items.reduce( ( total, item ) => total + getWidth( item ), 0 );
		const others = [ ...main.children, ...( secondary ? secondary.children : [] ) ].filter( ( item ) => item !== more && ! plugins.includes( item ) );
		// Without any plugin in the toolbar, the items of WordPress get narrower.
		adminBar.classList.remove( 'is-tight' );
		const { paddingLeft, paddingRight } = window.getComputedStyle( toolbar );
		let room = toolbar.clientWidth - parseFloat( paddingLeft ) - parseFloat( paddingRight ) - sum( others );
		let count = 0;
		if ( ! PHONE.matches ) {
			count = plugins.length;
			if ( sum( plugins ) > room ) {
				more.hidden = false;
				room -= more.getBoundingClientRect().width;
				while ( count && sum( plugins.slice( 0, count ) ) > room ) {
					--count;
				}
			}
		}

		plugins.forEach( ( item, index ) => {
			// One without a width is hidden on purpose. On a phone, WordPress hides those of all plugins.
			if ( index < count || ( ! PHONE.matches && ! getWidth( item ) ) ) {
				restore( item );
			} else {
				move( item );
			}
		} );
		const moved = plugins.filter( ( item ) => places.has( item ) );
		if ( moved.some( ( item, index ) => list.children[ index ] !== item ) || list.children.length !== moved.length ) {
			list.replaceChildren( ...moved );
		}
		more.hidden = ! moved.length;

		if ( ! count && ( PHONE.matches ? room < more.getBoundingClientRect().width : room < 0 ) ) {
			adminBar.classList.add( 'is-tight' );
		}
		// It opens to the side that has space, for itself and for the menus of its items.
		const { left, right } = more.getBoundingClientRect();
		more.classList.toggle( 'is-reversed', isRtl ? left < 480 : window.innerWidth - right < 480 );
	}

	const observer = new ResizeObserver( fit );

	function start() {
		plugins = [ ...main.children, ...( secondary ? secondary.children : [] ) ].filter( isPlugin );
		main.append( more );
		fit();
		observer.disconnect();
		[ toolbar, ...main.children, ...( secondary ? secondary.children : [] ) ].forEach( ( element ) => element !== more && observer.observe( element ) );
	}

	/** Makes the toolbar what the server printed, because the app compares it with the one of the next screen. */
	function stop() {
		observer.disconnect();
		plugins.forEach( restore );
		more.remove();
	}

	adminBar.classList.add( 'has-more-menu' );
	start();
	document.addEventListener( 'wp-admin-screen-change', stop );
	document.addEventListener( 'wp-admin-screen-shown', start );

	/** Opens or closes a menu, like `admin-bar.js` does. */
	function setOpen( item, isOpen ) {
		item.classList.toggle( 'hover', isOpen );
		item.querySelector( ':scope > .ab-item[aria-expanded]' )?.setAttribute( 'aria-expanded', String( isOpen ) );
	}

	button.addEventListener( 'click', ( event ) => event.preventDefault() );
	// A script can have changed a count.
	[ 'pointerenter', 'focusin' ].forEach( ( type ) => more.addEventListener( type, () => places.forEach( ( place, item ) => showName( item ) ) ) );

	// On a touch screen, the first tap on an item with a menu opens that menu.
	list.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( '.ab-item' );
		const item = link?.parentElement;
		if ( item?.parentElement === list && item.classList.contains( 'menupop' ) && window.matchMedia( '(hover: none)' ).matches && ! item.classList.contains( 'hover' ) ) {
			event.preventDefault();
			Array.from( list.children ).forEach( ( other ) => setOpen( other, other === item ) );
			item.scrollIntoView( { block: 'nearest' } );
		}
	} );

	// Before the listener of `admin-bar.js`, which does not know menus in a menu.
	more.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key ) {
			const open = event.target.closest( '#' + list.id + ' .menupop.hover' ) || more;
			setOpen( open, false );
			open.querySelector( ':scope > .ab-item' ).focus();
			event.stopPropagation();
		}
	}, true );

	more.addEventListener( 'keydown', ( event ) => {
		const link = event.target.closest( '.ab-item' );
		const item = link?.closest( 'li' );
		if ( ! item || event.metaKey || event.ctrlKey || event.altKey ) {
			return;
		}
		const getLinks = ( parent ) => Array.from( parent.querySelectorAll( ':scope > li > .ab-item' ) ).filter( ( element ) => element.offsetParent );
		const step = { ArrowDown: 1, ArrowUp: -1 }[ event.key ];
		const submenu = item.querySelector( ':scope > .ab-sub-wrapper > .ab-submenu' );
		if ( step && item !== more ) {
			const links = getLinks( item.parentElement );
			links[ ( links.indexOf( link ) + step + links.length ) % links.length ].focus();
		} else if ( submenu && ( item === more ? 1 === step : ( isRtl ? 'ArrowLeft' : 'ArrowRight' ) === event.key ) ) {
			setOpen( item, true );
			const first = submenu.querySelector( 'a, button, input, [tabindex="0"]' );
			first?.focus();
		} else if ( ( isRtl ? 'ArrowRight' : 'ArrowLeft' ) === event.key && item.parentElement !== list && item !== more ) {
			const parent = item.parentElement.closest( 'li' );
			setOpen( parent, false );
			parent.querySelector( ':scope > .ab-item' ).focus();
		} else {
			return;
		}
		event.preventDefault();
	} );
};
