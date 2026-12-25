import type { BoardState } from './layout';
import type { Columns } from './types';

/*
 * The widgets move in the page without React. A widget that moves to another column in React
 * starts again: a plugin would lose its markup, with what someone typed and what its scripts
 * listen to. So React only knows where the widgets were first.
 */

const MOVE_TIME = 180;

type Movable = Element & {
	moveBefore?: ( element: Element, before: Element | null ) => void;
};

/**
 * Lets scripts know that something has another size or place. A chart that was drawn while its
 * widget was hidden has no size, for example.
 */
export const announceResize = () =>
	window.requestAnimationFrame( () =>
		window.dispatchEvent( new Event( 'resize' ) )
	);

export const getSlots = ( board: Element ) =>
	Array.from( board.querySelectorAll< HTMLElement >( '[data-widget]' ) );

/**
 * Returns the number of columns that show. The styles decide that.
 *
 * @param board The element.
 */
export const getColumnCount = ( board: Element ): BoardState[ 'count' ] =>
	Number(
		window.getComputedStyle( board ).getPropertyValue( '--columns' )
	) || 1;

function move( parent: Movable, slot: HTMLElement, before: Element | null ) {
	if ( parent.moveBefore && slot.isConnected ) {
		// It keeps the focus, and the documents of frames.
		parent.moveBefore( slot, before );
		return;
	}
	const { activeElement } = document;
	parent.insertBefore( slot, before );
	if (
		activeElement instanceof HTMLElement &&
		slot.contains( activeElement )
	) {
		activeElement.focus( { preventScroll: true } );
	}
}

/**
 * Moves the widgets to their places.
 *
 * @param board   The element of the board.
 * @param names   The names of the contexts.
 * @param columns The IDs of the widgets in each context.
 * @param movedId The widget that someone moves. The others only make room for it.
 * @return Whether one of them moved.
 */
export function placeWidgets(
	board: Element,
	names: string[],
	columns: Columns,
	movedId?: string
): boolean {
	const slots = getSlots( board );
	const byId = new Map(
		slots.map( ( slot ) => [ slot.dataset.widget!, slot ] )
	);
	const parents = names.map( ( name ) =>
		board.querySelector( `[data-context="${ name }"]` )!
	);
	const isPlaced = columns.every( ( ids, index ) => {
		const { children } = parents[ index ];
		return ids.every( ( id, i ) => children[ i ] === byId.get( id ) );
	} );
	if ( isPlaced ) {
		return false;
	}

	const getRects = () =>
		slots.map( ( slot ) => slot.getBoundingClientRect() );
	const before = getRects();

	columns.forEach( ( ids, index ) => {
		const position = movedId ? ids.indexOf( movedId ) : -1;
		if ( position >= 0 ) {
			// First, so that the others stay where they are.
			const next = byId.get( ids[ position + 1 ] );
			move(
				parents[ index ],
				byId.get( movedId! )!,
				next?.parentElement === parents[ index ] ? next : null
			);
		}
	} );
	columns.forEach( ( ids, index ) => {
		let next = parents[ index ].firstElementChild;
		for ( const id of ids ) {
			const slot = byId.get( id )!;
			if ( slot === next ) {
				next = next.nextElementSibling;
			} else {
				move( parents[ index ], slot, next );
			}
		}
	} );

	if ( ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		getRects().forEach( ( { left, top }, index ) => {
			const slot = slots[ index ];
			const x = before[ index ].left - left;
			const y = before[ index ].top - top;
			if ( ( x || y ) && ! ( 'dragging' in slot.dataset ) ) {
				slot.animate(
					[ { transform: `translate(${ x }px, ${ y }px)` }, {} ],
					{
						duration: MOVE_TIME,
						easing: 'cubic-bezier(0.2, 0, 0, 1)',
					}
				);
			}
		} );
	}
	return true;
}
