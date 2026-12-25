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
 *   The script of the block opens it. That one sets `data-display-as-ready` on the block. When it never comes,
 *   everything opens again.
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

	function update() {
		const previous = block.dataset.displayAs;
		const next = getComputedStyle( block ).getPropertyValue( '--wp--display-as' ).trim();
		if ( ! next || next === previous ) {
			return;
		}
		// The page can lose its scroll bar with a shorter form, and then the longer one has enough
		// space again. Without this, the two would take turns.
		if ( next === last.previous && innerWidth === last.width && performance.now() - last.time < 100 ) {
			return;
		}
		last = { previous, width: innerWidth, time: performance.now() };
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
		if ( ! previous ) {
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
	addEventListener( 'resize', update );
	new ResizeObserver( update ).observe( block.parentElement );
	// The script of the block starts a moment after the page has loaded.
	addEventListener( 'load', () => setTimeout( () => {
		if ( ! ( 'displayAsReady' in block.dataset ) ) {
			find( 'closed' ).forEach( ( element ) => {
				element.hidden = false;
			} );
		}
	}, 3000 ) );
}() );
