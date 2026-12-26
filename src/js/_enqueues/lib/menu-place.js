/**
 * Moves blocks of the header into the menu, where the menu is behind a button.
 *
 * It is in the page right after the header. CSS next to it hides the blocks in the header at the same
 * width, so nothing moves on the screen. The block only moves when someone opens the menu. By then, its
 * scripts have started where the server has it, so it keeps what it shares with the blocks around it, such
 * as the number of things in a cart. See `wp-includes/block-supports/menu-place.php`.
 *
 * @output wp-includes/js/menu-place.js
 */
( function () {
	const part = document.querySelector( `[data-menu-part="${ document.currentScript.dataset.part }"]` );
	const button = part && part.querySelector( '.wp-block-navigation__responsive-container-open' );
	if ( ! button ) {
		return;
	}

	const nav = button.closest( '.wp-block-navigation' );
	const container = nav.querySelector( '.wp-block-navigation__responsive-container' );
	const place = document.createElement( 'div' );
	place.className = 'wp-block-navigation__place';
	( nav.querySelector( '.wp-block-navigation__overlay-container' ) || nav.querySelector( '.wp-block-navigation__responsive-container-content' ) ).append( place );

	const blocks = [ ...part.querySelectorAll( '[data-in-menu]' ) ].filter( ( block ) => ! nav.contains( block ) );
	let homes = [];
	let isMoved = false;

	const isBehindButton = () => window.getComputedStyle( button ).display !== 'none';
	let wasBehindButton = isBehindButton();

	function moveTo( block, parent, before ) {
		// `moveBefore()` keeps the focus, but not every browser has it.
		if ( parent.moveBefore ) {
			parent.moveBefore( block, before );
		} else {
			parent.insertBefore( block, before );
		}
	}

	function move( isInMenu ) {
		if ( isInMenu === isMoved ) {
			return;
		}
		isMoved = isInMenu;
		const focused = document.activeElement;
		if ( isInMenu ) {
			homes = blocks.map( ( block ) => [ block, block.parentNode, block.nextSibling ] );
			blocks.forEach( ( block ) => moveTo( block, place, null ) );
		} else {
			// From the end, so that the block after each one is there again.
			homes.reverse().forEach( ( [ block, parent, next ] ) => moveTo( block, parent, next ) );
		}
		if ( focused !== document.activeElement && part.contains( focused ) ) {
			focused.focus( { preventScroll: true } );
		}
	}

	// The browser can take the focus from a block that CSS hides before this script knows the new size.
	let used = null;
	part.addEventListener( 'focusin', ( { target } ) => {
		used = blocks.some( ( block ) => block.contains( target ) ) ? target : null;
	} );
	part.addEventListener( 'focusout', ( { target } ) => {
		if ( target.getClientRects().length ) {
			used = null;
		}
	} );

	// Before the menu opens, so that it knows what can get the focus.
	button.addEventListener( 'click', () => move( true ), true );

	// A menu that is open stays open on a larger screen, and covers the header. So the blocks wait until it closes.
	function moveHome() {
		if ( ! isBehindButton() && ! container.classList.contains( 'is-menu-open' ) ) {
			move( false );
		}
	}
	new window.MutationObserver( moveHome ).observe( container, { attributeFilter: [ 'class' ] } );

	window.addEventListener( 'resize', () => {
		const isNow = isBehindButton();
		if ( isNow === wasBehindButton ) {
			return;
		}
		wasBehindButton = isNow;
		const focused = used;
		if ( ! isNow ) {
			moveHome();
		} else if ( focused ) {
			// The block would be gone while someone uses it, such as the search.
			button.click();
			// The menu gives the focus to its first link when it shows. Take it back once.
			const takeBack = ( { target } ) => {
				if ( target !== focused ) {
					stop();
					focused.focus();
				}
			};
			const stop = () => nav.removeEventListener( 'focusin', takeBack );
			nav.addEventListener( 'focusin', takeBack );
			setTimeout( stop, 1000 );
		}
	} );
}() );
