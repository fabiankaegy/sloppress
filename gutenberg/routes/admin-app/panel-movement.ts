import { isRTL } from '@wordpress/i18n';

/*
 * When a panel comes, goes, or has another width on the next screen, the edge between the panels moves to
 * its new place. The panels have their last size at once and can be used. What moves is a strip on top of
 * them that ignores clicks: the gap, and a piece of an empty sheet that covers what the edge has not
 * reached yet. The styles fade the content in.
 */

/** Which panels a screen shows, and where. */
interface Panels {
	surface: HTMLElement;
	width: number;
	/** Where the gaps between them start, in pixels. */
	gaps: number[];
}

/** On the element of the app from the second screen on, because the first one shows at once. */
const READY_CLASS = 'has-movement';

let last: Panels | undefined;
/** What moves now, by the place of the gap in the row. */
let strips: HTMLElement[] = [];

function readPanels( surface: HTMLElement ): Panels & { gap: number } {
	const panels = Array.from(
		surface.querySelectorAll< HTMLElement >( ':scope > .admin-app__panel' )
	).filter( ( { offsetWidth } ) => offsetWidth );
	const gap = parseFloat( window.getComputedStyle( surface ).columnGap ) || 0;
	return {
		surface,
		width: surface.offsetWidth,
		gap,
		gaps: panels
			.slice( 1 )
			.map( ( { offsetLeft, offsetWidth } ) =>
				isRTL() ? offsetLeft + offsetWidth : offsetLeft - gap
			),
	};
}

/**
 * Moves an edge.
 *
 * @param surface The element with the panels.
 * @param from    Where the gap was.
 * @param to      Where it is now.
 * @param gap     Its width.
 * @return The element that moves.
 */
function moveEdge(
	surface: HTMLElement,
	from: number,
	to: number,
	gap: number
) {
	const strip = document.createElement( 'div' );
	const edge = document.createElement( 'div' );
	strip.className = 'admin-app__moving-edge';
	strip.ariaHidden = 'true';
	strip.dataset.to = to < from !== isRTL() ? 'start' : 'end';
	strip.append( edge );
	// The sheet covers the round corners at the new gap, too.
	const left = Math.max( 0, Math.min( from, to ) - 2 * gap );
	const right = Math.min(
		surface.offsetWidth,
		Math.max( from, to ) + 3 * gap
	);
	Object.assign( strip.style, {
		left: `${ left }px`,
		width: `${ right - left }px`,
	} );
	Object.assign( edge.style, {
		left: `${ to - left }px`,
		width: `${ gap }px`,
	} );
	edge.style.setProperty( '--from', `${ from - to }px` );
	edge.addEventListener( 'animationend', () => strip.remove() );
	surface.append( strip );
	return strip;
}

/** Runs after the layout and before the browser paints, so reading costs nothing. */
const observer = new window.ResizeObserver( () => {
	const surface = document.querySelector< HTMLElement >(
		'#wp-admin-app .admin-app__surface'
	);
	if ( ! surface ) {
		return;
	}
	const { gap, ...next } = readPanels( surface );
	const previous = last;
	last = next;
	surface.closest( '#wp-admin-app-root' )?.classList.add( READY_CLASS );
	if (
		! previous ||
		// Someone changes the size of the window, folds the menu, or drags an edge.
		previous.width !== next.width ||
		( previous.surface === surface &&
			previous.gaps.length === next.gaps.length ) ||
		window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
	) {
		return;
	}
	// One that still moves goes on from where it is.
	const places = strips.map( ( strip ) =>
		strip.isConnected
			? strip.firstElementChild!.getBoundingClientRect().left -
				surface.getBoundingClientRect().left
			: undefined
	);
	strips.forEach( ( strip ) => strip.remove() );
	strips = [];
	const outside = isRTL() ? -gap : next.width;
	const count = Math.max( previous.gaps.length, next.gaps.length );
	for ( let index = 0; index < count; index++ ) {
		const from = places[ index ] ?? previous.gaps[ index ] ?? outside;
		const to = next.gaps[ index ] ?? outside;
		if ( from !== to ) {
			strips[ index ] = moveEdge( surface, from, to, gap );
		}
	}
} );

/**
 * Watches the panels of a screen. Call it after each render, because panels can come and go.
 *
 * @param surface The element with the panels.
 */
export function watchPanels( surface: HTMLElement ) {
	observer.observe( surface );
	surface
		.querySelectorAll( ':scope > .admin-app__panel' )
		.forEach( ( panel ) => observer.observe( panel ) );
}
