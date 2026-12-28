/**
 * Keeps the toolbar in one line: the items of plugins that do not fit are in a menu "More". So are the links of
 * WordPress without an icon, such as "View Post". Here they count as items of plugins.
 *
 * WordPress prints this right after the toolbar, so everything is in its place at the first paint.
 * The items stay the same elements, with their IDs and listeners, so scripts and styles of plugins
 * still find them.
 *
 * @output wp-includes/js/admin-bar-more.js
 */

/* global MutationObserver, ResizeObserver */

/**
 * Starts the menu. Its icon is in the template `wp-admin-bar-more-icon`.
 *
 * @param {Object}   settings
 * @param {string[]} settings.core  The IDs of the items that always stay.
 * @param {string}   settings.label The name of the menu.
 */
window.wpAdminBarMore = function( settings ) {
	const PREFIX = 'wp-admin-bar-';
	const NAME = 'wp-admin-bar-more-name';
	const PICTURE = 'wp-admin-bar-more-picture';
	const FIELD = 'input:not([type="hidden"]), select, textarea';
	const PHONE = window.matchMedia( '(max-width: 782px)' );
	const GAP = 4;
	const adminBar = document.getElementById( 'wpadminbar' );
	const toolbar = document.getElementById( 'wp-toolbar' );
	const main = document.getElementById( PREFIX + 'root-default' );
	const secondary = document.getElementById( PREFIX + 'top-secondary' );
	if ( ! toolbar || ! main ) {
		return;
	}
	const isRtl = 'rtl' === document.dir || document.body.classList.contains( 'rtl' );

	// The same markup as the other menus, so that the script and the styles of the toolbar work for it.
	const more = document.createElement( 'li' );
	more.id = PREFIX + 'more';
	more.className = 'menupop';
	more.hidden = true;
	more.setAttribute( 'role', 'group' );
	const button = document.createElement( 'a' );
	button.className = 'ab-item';
	button.href = '#' + more.id;
	button.setAttribute( 'role', 'menuitem' );
	button.setAttribute( 'aria-expanded', 'false' );
	button.setAttribute( 'aria-label', settings.label );
	button.title = settings.label;
	// Not with `innerHTML`, which a site can forbid with its Content Security Policy.
	button.append( document.getElementById( 'wp-admin-bar-more-icon' ).content.cloneNode( true ) );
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
	/** The items that got a label for screen readers here. */
	const labelled = new Set();
	let plugins = [];

	const isPlugin = ( item ) =>
		'LI' === item.nodeName &&
		item !== more &&
		! settings.core.includes( item.id.replace( PREFIX, '' ) ) &&
		( PHONE.matches || ! settings.wide.includes( item.id.replace( PREFIX, '' ) ) ) &&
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
				.flatMap( ( element ) => [ labelled.has( element ) ? '' : element.getAttribute( 'aria-label' ), element.title, element.getAttribute( 'alt' ) ] )
				.find( ( text ) => text && hasLetters( text ) ) ||
			texts.find( hasLetters ) ||
			link.parentElement.id.replace( PREFIX, '' ).replace( /[-_]+/g, ' ' );
		const count = texts.find( ( text ) => /^[\d.,]+\+?$/.test( text ) && /[1-9]/.test( text ) );
		return [ name, count || '' ];
	}

	/**
	 * Returns a copy of the picture of an item. Plugins make it in different ways.
	 *
	 * @param {Element} link The item.
	 * @return {Element|undefined} The copy, or nothing when it has none.
	 */
	function getPicture( link ) {
		const picture = document.createElement( 'span' );
		picture.className = PICTURE;
		picture.setAttribute( 'aria-hidden', 'true' );
		for ( const element of [ link, ...link.querySelectorAll( '*' ) ] ) {
			if ( element.closest( '.' + NAME ) ) {
				continue;
			}
			if ( element.matches( 'svg, img' ) ) {
				const copy = element.cloneNode( true );
				copy.removeAttribute( 'id' );
				picture.append( copy );
				return picture;
			}
			const { backgroundImage, maskImage } = window.getComputedStyle( element );
			if ( maskImage && 'none' !== maskImage ) {
				picture.style.maskImage = maskImage;
				return picture;
			}
			if ( 'none' !== backgroundImage ) {
				picture.style.backgroundImage = backgroundImage;
				return picture;
			}
			// A letter of an icon font.
			const { content, fontFamily } = window.getComputedStyle( element, '::before' );
			const letter = /^"(\P{L})"$/u.exec( content )?.[ 1 ];
			if ( letter?.trim() ) {
				picture.style.fontFamily = fontFamily;
				picture.append( letter );
				return picture;
			}
		}
	}

	/** Shows the names of the items in the menu. Those that share a name have their picture too, to tell them apart. */
	function showNames() {
		const links = new Map( plugins.map( ( item ) => [ item, item.querySelector( ':scope > .ab-item' ) ] ).filter( ( [ , link ] ) => link ) );
		const names = new Map( Array.from( links, ( [ item, link ] ) => [ item, getName( link ) ] ) );
		const all = Array.from( names.values(), ( [ name ] ) => name.toLowerCase() );
		for ( const item of places.keys() ) {
			const link = links.get( item );
			// One with a field, such as a search, keeps it.
			if ( ! link || link.querySelector( FIELD ) ) {
				continue;
			}
			item.dataset.hasName = '';
			const [ name, count ] = names.get( item );
			const element = document.createElement( 'span' );
			element.className = NAME;
			const picture = all.filter( ( other ) => other === name.toLowerCase() ).length > 1 && getPicture( link );
			if ( picture ) {
				element.append( picture );
			}
			element.append( name );
			if ( count ) {
				const badge = document.createElement( 'span' );
				badge.className = NAME + '-count';
				badge.textContent = count;
				element.append( badge );
			}
			// The text of the item is still in it, so its name would be there twice.
			if ( labelled.has( link ) || ! link.hasAttribute( 'aria-label' ) ) {
				labelled.add( link );
				link.setAttribute( 'aria-label', ( name + ' ' + count ).trim() );
			}
			const before = link.querySelector( ':scope > .' + NAME );
			if ( ! before ) {
				link.append( element );
			} else if ( ! before.isEqualNode( element ) ) {
				before.replaceWith( element );
			}
		}
	}

	function move( item ) {
		if ( ! places.has( item ) ) {
			const place = document.createComment( '' );
			item.replaceWith( place );
			places.set( item, place );
			item.classList.remove( 'hover' );
		}
	}

	function restore( item ) {
		if ( places.has( item ) ) {
			const link = item.querySelector( ':scope > .ab-item' );
			link?.querySelector( ':scope > .' + NAME )?.remove();
			delete item.dataset.hasName;
			if ( labelled.delete( link ) ) {
				link.removeAttribute( 'aria-label' );
			}
			places.get( item ).replaceWith( item );
			places.delete( item );
		}
	}

	const setHidden = ( element, isHidden ) => {
		if ( element.hidden !== isHidden ) {
			element.hidden = isHidden;
		}
	};
	const setClass = ( element, name, isOn ) => {
		if ( element.classList.contains( name ) !== isOn ) {
			element.classList.toggle( name, isOn );
		}
	};

	/**
	 * Puts the items into the menu that have no space in the toolbar.
	 *
	 * It first reads all sizes and then writes, and writes nothing when everything fits, because
	 * each change makes the browser calculate the page again.
	 */
	function fit() {
		// The items of WordPress are narrower with this one.
		setClass( adminBar, 'is-tight', false );

		plugins.forEach( ( item ) => places.has( item ) || widths.set( item, item.getBoundingClientRect().width ) );
		const sum = ( items ) => items.reduce( ( total, item ) => total + ( widths.get( item ) || 0 ), 0 );
		const { paddingLeft, paddingRight } = window.getComputedStyle( toolbar );
		const room = [ ...main.children, ...( secondary ? secondary.children : [] ) ]
			.filter( ( item ) => item !== more && ! plugins.includes( item ) )
			.reduce( ( rest, item ) => rest - item.getBoundingClientRect().width, toolbar.clientWidth - parseFloat( paddingLeft ) - parseFloat( paddingRight ) );

		let count = PHONE.matches ? 0 : plugins.length;
		let size = 0;
		if ( plugins.length && ( PHONE.matches || sum( plugins ) > room ) ) {
			setHidden( more, false );
			size = more.getBoundingClientRect().width;
			while ( count && sum( plugins.slice( 0, count ) ) > room - size ) {
				--count;
			}
		}

		plugins.forEach( ( item, index ) => {
			// One without a width is hidden on purpose. On a phone, WordPress hides those of all plugins.
			if ( index < count || ( ! PHONE.matches && ! widths.get( item ) ) ) {
				restore( item );
			} else {
				move( item );
			}
		} );
		const moved = plugins.filter( ( item ) => places.has( item ) );
		if ( moved.some( ( item, index ) => list.children[ index ] !== item ) || list.children.length !== moved.length ) {
			list.replaceChildren( ...moved );
		}
		setHidden( more, ! moved.length );

		// Without any plugin in the toolbar, the items of WordPress get narrower.
		if ( ! count && room < size ) {
			setClass( adminBar, 'is-tight', true );
		}
		if ( moved.length ) {
			showNames();
			// It opens to the side that has space, for itself and for the menus of its items.
			const { left, right } = more.getBoundingClientRect();
			setClass( more, 'is-reversed', isRtl ? left < 480 : window.innerWidth - right < 480 );
		}
	}

	/**
	 * Puts the menus of the items next to them, inside of the window. They are fixed, because the lists can scroll.
	 * On a phone, they are below their item.
	 */
	function placeMenus() {
		const opensLeft = more.classList.contains( 'is-reversed' ) !== isRtl;
		const edge = adminBar.getBoundingClientRect().bottom + GAP;
		list.querySelectorAll( '.menupop' ).forEach( ( item ) => {
			const menu = item.querySelector( ':scope > .ab-sub-wrapper' );
			if ( ! menu || PHONE.matches ) {
				menu?.removeAttribute( 'style' );
				return;
			}
			const { width, height } = menu.getBoundingClientRect();
			if ( ! width ) {
				return;
			}
			const parent = item.closest( '.ab-sub-wrapper' ).getBoundingClientRect();
			const sides = [ parent.left - GAP - width, parent.right + GAP ];
			const fits = ( left ) => left >= GAP && left + width <= window.innerWidth - GAP;
			const [ first, second ] = opensLeft ? sides : sides.reverse();
			const left = ! fits( first ) && fits( second ) ? second : first;
			menu.style.left = Math.max( GAP, Math.min( left, window.innerWidth - GAP - width ) ) + 'px';
			menu.style.right = 'auto';
			menu.style.top = Math.max( edge, Math.min( item.getBoundingClientRect().top - GAP, window.innerHeight - GAP - height ) ) + 'px';
		} );
	}

	const observer = new ResizeObserver( fit );

	function start() {
		plugins = [ ...main.children, ...( secondary ? secondary.children : [] ) ].filter( isPlugin );
		main.append( more );
		// It calls `fit()` in the next frame, after the layout and before the paint. So the browser calculates the page only once.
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
	[ 'pointerenter', 'focusin' ].forEach( ( type ) => more.addEventListener( type, showNames ) );

	// A menu opens with a class, or as soon as the pointer is on its item.
	new MutationObserver( placeMenus ).observe( list, { attributeFilter: [ 'class' ], subtree: true } );
	list.addEventListener( 'pointerover', placeMenus );
	list.addEventListener( 'scroll', placeMenus, { capture: true, passive: true } );
	window.addEventListener( 'resize', placeMenus );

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
		if ( ! item || event.metaKey || event.ctrlKey || event.altKey || event.target.matches( FIELD ) ) {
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
