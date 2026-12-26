/**
 * Applies the form of the block in front of this script, such as an accordion in place of tabs.
 *
 * The CSS decides, in `--wp--display-as`, so the form changes at exactly the same width as the styles.
 * The script is in the page right after the block, so that the browser never paints another form. See
 * `wp-includes/block-supports/display-as.php`. The HTML of the block says what is different:
 *
 * - `data-display-as-only="tabs"`: The element only shows in these forms.
 * - `data-display-as-place="tabs"`: The element is in the one with `data-display-as-place-for="tabs"` in that
 *   form, and otherwise where the server has it. Only for small things such as buttons: a frame that moves
 *   loads again.
 * - `data-display-as-class="tabs is-one is-two"`: The element has these classes only in the form that is first.
 * - `data-display-as-closed="tabs"`: The element starts closed in these forms, but the browser finds text in it.
 *   With a `data-display-as-toggle`, that button opens it. Otherwise the script of the block does. That one sets
 *   `data-display-as-ready` on the block. When it never comes, everything opens again. What the browser opens before
 *   that, for text that someone looks for, has its ID in `data-display-as-found`.
 * - `data-display-as-toggle`: The button for the closed element. With `data-display-as-toggle="menu"`, the element
 *   also closes with the Escape key, and when someone picks a link in it.
 * - `data-display-as-open`: On the block. The element starts open, for example because a filter in it is active.
 *
 * @output wp-includes/js/display-as.js
 */
( function () {
	// By its ID, because HTML in the block that does not end can have this script in it.
	const block = document.querySelector( `[data-wp-display-as="${ document.currentScript.dataset.block }"]` );
	const homes = new Map();
	let last = {};

	// A block of the same kind can be in this one.
	const find = ( name ) =>
		[ ...block.querySelectorAll( `[data-display-as-${ name }]` ) ].filter(
			( element ) => element.parentElement.closest( '[data-wp-display-as]' ) === block
		);
	const isFor = ( element, name, value ) => element.getAttribute( `data-display-as-${ name }` ).split( ' ' ).includes( value );

	const [ toggle ] = find( 'toggle' );
	const [ closed ] = toggle ? find( 'closed' ) : [];

	function setOpen( isOpen ) {
		closed.hidden = isOpen ? false : 'until-found';
		toggle.setAttribute( 'aria-expanded', isOpen );
	}

	function update() {
		const previous = block.dataset.displayAs;
		const next = window.getComputedStyle( block ).getPropertyValue( '--wp--display-as' ).trim();
		if ( ! next || next === previous ) {
			return;
		}
		// The page can lose its scroll bar with a shorter form, and then the longer one has enough
		// space again. Without this, the two would take turns.
		if ( next === last.previous && window.innerWidth === last.width && window.performance.now() - last.time < 100 ) {
			return;
		}
		last = { previous, width: window.innerWidth, time: window.performance.now() };
		block.dataset.displayAs = next;

		const focused = document.activeElement;
		find( 'only' ).forEach( ( element ) => {
			element.hidden = ! isFor( element, 'only', next );
		} );
		find( 'class' ).forEach( ( element ) => {
			const [ name, ...classes ] = element.getAttribute( 'data-display-as-class' ).split( ' ' );
			classes.forEach( ( className ) => element.classList.toggle( className, name === next ) );
		} );
		const places = find( 'place-for' );
		find( 'place' ).forEach( ( element ) => {
			if ( ! homes.has( element ) ) {
				homes.set( element, element.parentElement );
			}
			const place = ( isFor( element, 'place', next ) && places.find( ( other ) => isFor( other, 'place-for', next ) ) ) || homes.get( element );
			if ( element.parentElement === place ) {
				return;
			}
			// `moveBefore()` keeps the focus, but not every browser has it.
			if ( place.moveBefore ) {
				place.moveBefore( element, null );
			} else {
				place.append( element );
			}
		} );
		if ( toggle ) {
			// Whoever is in it stays there, and without a button to open it, it is always open.
			setOpen( ! isFor( closed, 'closed', next ) || 'displayAsOpen' in block.dataset || closed.contains( focused ) );
		} else if ( ! previous ) {
			find( 'closed' ).forEach( ( element ) => {
				if ( isFor( element, 'closed', next ) ) {
					element.hidden = 'until-found';
				}
			} );
		}
		block.dispatchEvent( new CustomEvent( 'wp-display-as', { detail: next } ) );
		if ( focused !== document.activeElement && block.contains( focused ) ) {
			focused.focus( { preventScroll: true } );
		}
	}

	update();
	// The block around it has the width for container queries, and the window the one for media queries.
	window.addEventListener( 'resize', update );
	new window.ResizeObserver( update ).observe( block.parentElement );
	if ( toggle ) {
		const isMenu = toggle.dataset.displayAsToggle === 'menu';
		const isOpen = () => toggle.getAttribute( 'aria-expanded' ) === 'true';
		toggle.addEventListener( 'click', () => {
			setOpen( ! isOpen() );
			// Safari does not focus a button after a click, and then Escape would do nothing.
			toggle.focus( { preventScroll: true } );
		} );
		closed.addEventListener( 'beforematch', () => setOpen( true ) );
		block.addEventListener( 'click', ( { target } ) => {
			// Before the browser goes to the heading, so that it knows where that is.
			if ( isMenu && ! toggle.hidden && target.closest( 'a' ) ) {
				setOpen( false );
			}
		} );
		block.addEventListener( 'keydown', ( event ) => {
			if ( isMenu && ! toggle.hidden && event.key === 'Escape' && isOpen() ) {
				event.preventDefault();
				setOpen( false );
				toggle.focus();
			}
		} );
		return;
	}
	block.addEventListener( 'beforematch', ( { target } ) => {
		block.dataset.displayAsFound = target.id;
	} );
	// The script of the block starts a moment after the page has loaded.
	window.addEventListener( 'load', () => setTimeout( () => {
		if ( ! ( 'displayAsReady' in block.dataset ) ) {
			find( 'closed' ).forEach( ( element ) => {
				element.hidden = false;
			} );
		}
	}, 3000 ) );
}() );
