/** The text that has no room, and the ones that already have a tooltip because of that. */
const LIMITED =
	'.dataviews-title-field, .admin-post-list__title-text, .admin-app__title-text, .admin-app__title-detail, .admin-post-list__author, .dataviews-view-table__cell-content-wrapper, .admin-app__plugin-html, .admin-app__clamped, .plugin-description, .theme-description, .admin-app__action-label';
const HAS_TOOLTIP = 'data-has-full-text';

/** Longer tooltips cover too much, and the text is on the screen of the item. */
const MAX_LENGTH = 600;

function isCut( element: Element ) {
	const { overflowX } = window.getComputedStyle( element );
	return (
		/hidden|clip/.test( overflowX ) &&
		( element.scrollWidth > element.clientWidth + 1 ||
			// The lines can be a bit higher than the box.
			element.scrollHeight > element.clientHeight + 4 )
	);
}

/**
 * Gives a text that is cut a tooltip with all of it, once the pointer is there.
 *
 * @param event The event.
 */
function showFullText( event: Event ) {
	let element: Element | null | undefined = (
		event.target as Element
	 ).closest?.( LIMITED );
	while ( element ) {
		if (
			! element.hasAttribute( 'title' ) ||
			element.hasAttribute( HAS_TOOLTIP )
		) {
			if ( isCut( element ) ) {
				const text = ( element.textContent ?? '' )
					.replace( /\s+/g, ' ' )
					.trim();
				element.setAttribute(
					'title',
					text.length > MAX_LENGTH
						? `${ text.slice( 0, MAX_LENGTH ) }…`
						: text
				);
				element.setAttribute( HAS_TOOLTIP, '' );
				return;
			}
			if ( element.hasAttribute( HAS_TOOLTIP ) ) {
				element.removeAttribute( 'title' );
				element.removeAttribute( HAS_TOOLTIP );
			}
		}
		element = element.parentElement?.closest( LIMITED );
	}
}

const MISSING = 'data-is-missing';

function markMissing( { target }: Event ) {
	if ( target instanceof HTMLImageElement ) {
		target.setAttribute( MISSING, '' );
	}
}

function markLoaded( { target }: Event ) {
	if ( target instanceof HTMLImageElement ) {
		target.removeAttribute( MISSING );
	}
}

/**
 * Watches a root element for pointer hover over truncated text and attaches
 * a `title` tooltip with the full text.
 *
 * @param root The element around the toolbar and the app.
 */
export function watchFullText( root: Element ) {
	root.addEventListener( 'pointerover', showFullText );
}

/**
 * Takes care of texts without enough room and of images that are gone, for all screens.
 *
 * @param root The element around the toolbar and the app.
 */
export function watchContent( root: Element ) {
	watchFullText( root );
	// These events do not bubble.
	root.addEventListener( 'error', markMissing, true );
	root.addEventListener( 'load', markLoaded, true );
	// The ones that failed before this script ran.
	root.querySelectorAll( 'img' ).forEach( ( image ) => {
		if ( image.complete && ! image.naturalWidth && image.currentSrc ) {
			image.setAttribute( MISSING, '' );
		}
	} );
}
