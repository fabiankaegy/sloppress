/**
 * Moves the items of the toolbar that have no room into the menu "More".
 *
 * The items of plugins go first, the last one of them at the start. The elements stay the
 * same, so what plugins do with them keeps working. All of this is only for the toolbar of
 * large screens, because the one for phones hides most items.
 *
 * It also marks the picture of the user when it does not load, so that the styles can replace it.
 *
 * It runs before `admin-bar.js`, which then opens the menu like any other one.
 *
 * @output wp-includes/js/admin-bar-more.js
 */
( function () {
	const PREFIX = 'wp-admin-bar-';

	/** What always stays. */
	const FIXED = [ 'menu-toggle', 'site-name', 'my-sites', 'new-content', 'command-palette', 'search', 'notifications', 'my-account', 'more' ];

	/** The others of WordPress, which only go when all items of plugins did. The last one goes first. */
	const CORE = [ 'updates', 'comments', 'edit', 'view', 'preview', 'archive', 'view-site', 'site-editor', 'customize', 'get-shortlink', 'appearance', 'recovery-mode', 'wp-logo' ];

	const bar = document.getElementById( 'wpadminbar' );
	const toolbar = document.getElementById( 'wp-toolbar' );
	const start = document.getElementById( PREFIX + 'root-default' );
	if ( ! bar || ! toolbar || ! start ) {
		return;
	}

	const markMissing = ( image ) => image.setAttribute( 'data-is-missing', '' );
	bar.querySelectorAll( 'img' ).forEach( ( image ) => {
		if ( image.complete && ! image.naturalWidth && image.currentSrc ) {
			markMissing( image );
		}
	} );
	// This event does not bubble.
	bar.addEventListener( 'error', ( event ) => 'IMG' === event.target.tagName && markMissing( event.target ), true );

	const template = document.createElement( 'template' );
	template.innerHTML =
		'<li role="group" id="wp-admin-bar-more" class="menupop" hidden>' +
		'<a class="ab-item" role="menuitem" aria-expanded="false" href="#"></a>' +
		'<div class="ab-sub-wrapper"><ul role="menu" id="wp-admin-bar-more-default" class="ab-submenu"></ul></div></li>';
	const more = template.content.firstElementChild;
	const link = more.querySelector( 'a' );
	const menu = more.querySelector( 'ul' );
	link.textContent = window.adminBarMore.label;
	menu.setAttribute( 'aria-label', window.adminBarMore.label );
	link.addEventListener( 'click', ( event ) => event.preventDefault() );

	const isLarge = window.matchMedia( '(min-width: 783px)' );

	/** The items in the menu, with a comment in their old place. */
	let moved = [];

	/**
	 * Moves all items back to where the server printed them.
	 */
	function restore() {
		moved.forEach( ( [ item, place ] ) => {
			if ( place.isConnected ) {
				place.replaceWith( item );
			} else {
				item.remove();
			}
		} );
		moved = [];
		more.hidden = true;
	}

	/**
	 * Returns when an item goes. The one with the highest number is first.
	 *
	 * @param {Element} item  The item.
	 * @param {number}  index Its place in the toolbar.
	 * @return {number} The number.
	 */
	function getRank( item, index ) {
		const core = CORE.indexOf( item.id.replace( PREFIX, '' ) );
		return core < 0 ? CORE.length + index : core;
	}

	/**
	 * Moves as many items as needed.
	 */
	function fit() {
		restore();
		if ( start.lastElementChild !== more ) {
			start.append( more );
		}
		bar.classList.add( 'has-more-menu' );
		if ( ! isLarge.matches ) {
			return;
		}

		// First all sizes, and then all changes.
		const style = window.getComputedStyle( toolbar );
		let room = toolbar.clientWidth - parseFloat( style.paddingLeft ) - parseFloat( style.paddingRight );
		const items = Array.from( toolbar.querySelectorAll( ':scope > .ab-top-menu > li' ) )
			.filter( ( item ) => item !== more )
			.map( ( item, index ) => ( { item, index, rank: getRank( item, index ), width: item.getBoundingClientRect().width } ) );
		items.forEach( ( { width } ) => ( room -= width ) );
		if ( room >= 0 ) {
			return;
		}

		more.hidden = false;
		room -= more.getBoundingClientRect().width;
		const candidates = items
			.filter( ( { item, width } ) => width && ! FIXED.includes( item.id.replace( PREFIX, '' ) ) )
			.sort( ( a, b ) => b.rank - a.rank );
		const leaving = [];
		while ( room < 0 && candidates.length ) {
			const next = candidates.shift();
			leaving.push( next );
			room += next.width;
		}

		// The menu has them in the order of the toolbar.
		leaving
			.sort( ( a, b ) => a.index - b.index )
			.forEach( ( { item } ) => {
				const place = document.createComment( '' );
				item.replaceWith( place );
				menu.append( item );
				moved.push( [ item, place ] );
			} );
		more.hidden = ! moved.length;
	}

	fit();

	let width = window.innerWidth;
	window.addEventListener( 'resize', () => {
		if ( width !== window.innerWidth ) {
			width = window.innerWidth;
			fit();
		}
	} );
	// Images and fonts can change the size of an item.
	window.addEventListener( 'load', fit );

	// The admin app compares the toolbar with the one of another screen in between these two.
	bar.addEventListener( 'wp-admin-bar-before-update', restore );
	bar.addEventListener( 'wp-admin-bar-after-update', fit );
} )();
