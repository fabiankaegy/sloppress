/*
 * When a panel comes, goes, or has another width on the next screen, the edge between the panels moves to
 * its new place. The panels have their last size at once and can be used. What moves is a strip on top of
 * them that ignores clicks: the gap, and a piece of an empty sheet that covers what the edge has not
 * reached yet. The styles fade the content in.
 */

import { useMemo } from '@wordpress/element';

/** Which panels a screen shows, and where. */
interface Panels {
	surface: HTMLElement;
	width: number;
	/** The width of a gap. */
	gap: number;
	/** Where the gaps between them start, in pixels from the left. */
	gaps: number[];
	/** Where a gap is that is not there: after the last panel. */
	outside: number;
	isRTL: boolean;
}

let last: Panels | undefined;

/**
 * Returns the class of a page whose content fades in. The first screen shows at once.
 *
 * @param isShown Whether the page shows. One that comes later can fade in, also on the first screen.
 * @return The class, or an empty text.
 */
export function useMovementClass( isShown = true ) {
	// eslint-disable-next-line react-hooks/exhaustive-deps -- The class must not come while the page shows.
	return useMemo( () => ( last ? 'has-movement' : '' ), [ isShown ] );
}

/** What moves now, by the place of the gap in the row. */
let strips: HTMLElement[] = [];

function readPanels( surface: HTMLElement ): Panels {
	const panels = Array.from(
		surface.querySelectorAll< HTMLElement >( ':scope > .admin-app__panel' )
	).filter( ( { offsetWidth } ) => offsetWidth );
	const { columnGap, direction } = window.getComputedStyle( surface );
	const gap = parseFloat( columnGap ) || 0;
	const width = surface.offsetWidth;
	const isRTL = direction === 'rtl';
	return {
		surface,
		width,
		gap,
		gaps: panels
			.slice( 1 )
			.map( ( { offsetLeft, offsetWidth } ) =>
				isRTL ? offsetLeft + offsetWidth : offsetLeft - gap
			),
		outside: isRTL ? -gap : width,
		isRTL,
	};
}

/**
 * Moves an edge.
 *
 * @param panels         The panels.
 * @param panels.surface
 * @param panels.width
 * @param panels.gap
 * @param panels.isRTL
 * @param from           Where the gap was.
 * @param to             Where it is now.
 * @return The element that moves.
 */
function moveEdge(
	{ surface, width, gap, isRTL }: Panels,
	from: number,
	to: number
) {
	const strip = document.createElement( 'div' );
	const edge = document.createElement( 'div' );
	strip.className = 'admin-app__moving-edge';
	strip.dataset.to = to < from !== isRTL ? 'start' : 'end';
	strip.append( edge );
	// The sheet covers the round corners at the new gap, too.
	const left = Math.max( 0, Math.min( from, to ) - 2 * gap );
	const right = Math.min( width, Math.max( from, to ) + 3 * gap );
	strip.style.cssText = `left:${ left }px;width:${ right - left }px`;
	edge.style.cssText = `left:${ to - left }px;width:${ gap }px;--from:${ from - to }px`;
	edge.onanimationend = () => strip.remove();
	surface.append( strip );
	return strip;
}

/** Compares the panels with the ones from before, and moves the edges that are at another place now. */
function onResize() {
	const surface = document.querySelector< HTMLElement >(
		'#wp-admin-app .admin-app__surface'
	);
	if ( ! surface ) {
		return;
	}
	const next = readPanels( surface );
	const previous = last;
	last = next;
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
	const { gaps, outside } = next;
	for ( const index of [ ...gaps, ...previous.gaps ].keys() ) {
		const from = places[ index ] ?? previous.gaps[ index ] ?? outside;
		const to = gaps[ index ] ?? outside;
		if ( from !== to ) {
			strips[ index ] = moveEdge( next, from, to );
		}
	}
}

/** It runs after the layout and before the browser paints, so reading costs nothing. */
let observer: ResizeObserver | undefined;

/**
 * Watches the panels of a screen. Call it after each render, because panels can come and go.
 *
 * @param surface The element with the panels.
 */
export function watchPanels( surface: HTMLElement ) {
	observer ??= new window.ResizeObserver( onResize );
	observer.observe( surface );
	surface
		.querySelectorAll( ':scope > .admin-app__panel' )
		.forEach( ( panel ) => observer!.observe( panel ) );
}
