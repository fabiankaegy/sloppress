import { getSlots, placeWidgets } from './board-element';
import {
	getPlace,
	getVisibleWidgets,
	moveWidget,
	type BoardState,
} from './layout';
import type { Columns } from './types';

/** How far the pointer moves before a click is a drag. */
const THRESHOLD = 5;

/** How close to the edge of the screen the pointer scrolls. */
const EDGE = 64;

const DROP_TIME = 180;

/**
 * Finds the place in a column for something at a height. The heights are the ones that the
 * others have without the widget that moves, so that it does not jump back and forth.
 *
 * @param heights The heights of the other widgets.
 * @param gap     The space between them.
 * @param y       The distance from the top of the column.
 */
export function getIndexAt( heights: number[], gap: number, y: number ) {
	let top = 0;
	const index = heights.findIndex( ( height ) => {
		const isBefore = y < top + height / 2;
		top += height + gap;
		return isBefore;
	} );
	return index < 0 ? heights.length : index;
}

/**
 * Lets someone drag a widget.
 *
 * The widget follows the pointer, and its slot stays in the board as the placeholder. The
 * others make room right away, so what someone sees is what they get.
 *
 * @param event  The event of the pointer that is down on the widget.
 * @param board  The element of the board.
 * @param id     The ID of the widget.
 * @param state  What is on the board.
 * @param onDrop Gets the new places, unless someone cancels.
 */
export function startDrag(
	event: PointerEvent,
	board: HTMLElement,
	id: string,
	state: BoardState,
	onDrop: ( columns: Columns ) => void
) {
	const slot = getSlots( board ).find(
		( { dataset } ) => dataset.widget === id
	)!;
	const card = slot.firstElementChild as HTMLElement;
	// A panel next to the screen has another one.
	const getScroller = () =>
		slot.closest( '.admin-app__panel-content, .admin-app__page' );
	const { pointerId } = event;
	const start = { x: event.clientX, y: event.clientY };
	const cardRect = card.getBoundingClientRect();
	// How far the pointer is from the corner of the widget.
	const offset = { x: start.x - cardRect.left, y: start.y - cardRect.top };
	let pointer = start;
	let isDragging = false;
	let columns = state.columns;
	let frame = 0;

	const showCard = () => {
		const rect = slot.getBoundingClientRect();
		card.style.transform = `translate(${
			pointer.x - offset.x - rect.left
		}px, ${ pointer.y - offset.y - rect.top }px)`;
	};

	const showPlace = () => {
		const heights = new Map(
			getSlots( board ).map( ( { dataset, offsetHeight } ) => [
				dataset.widget!,
				offsetHeight,
			] )
		);
		const visible = getVisibleWidgets( { ...state, columns }, id );
		// The first contexts are the ones at the top of each column.
		const tops = state.names
			.slice( 0, state.count )
			.map( ( name ) =>
				board
					.querySelector( `[data-context="${ name }"]` )!
					.getBoundingClientRect()
			);
		const getDistance = ( { left, right }: DOMRect ) =>
			Math.max( left - pointer.x, pointer.x - right, 0 );
		const column = tops.reduce(
			( nearest, rect, index ) =>
				getDistance( rect ) < getDistance( tops[ nearest ] )
					? index
					: nearest,
			0
		);
		const gap = parseFloat( window.getComputedStyle( board ).columnGap );
		const index = getIndexAt(
			visible[ column ].map( ( other ) => heights.get( other )! ),
			gap || 0,
			pointer.y - tops[ column ].top
		);
		const place = getPlace( { ...state, columns }, id, column, index );
		columns = moveWidget( columns, id, place );
		placeWidgets( board, state.names, columns, id );
		showCard();
	};

	const scrollAtEdge = () => {
		frame = window.requestAnimationFrame( scrollAtEdge );
		const scroller = getScroller();
		if ( ! scroller ) {
			return;
		}
		const { top, bottom } = scroller.getBoundingClientRect();
		const distance =
			Math.min( pointer.y - top - EDGE, 0 ) ||
			Math.max( pointer.y - bottom + EDGE, 0 );
		const before = scroller.scrollTop;
		scroller.scrollTop += Math.round( distance / 4 );
		if ( scroller.scrollTop !== before ) {
			showPlace();
		}
	};

	const begin = () => {
		isDragging = true;
		slot.style.height = `${ slot.offsetHeight }px`;
		slot.dataset.dragging = '';
		board.dataset.dragging = '';
		document.body.classList.add( 'is-dragging-metaboxes' );
		frame = window.requestAnimationFrame( scrollAtEdge );
	};

	const end = ( isDropped: boolean ) => {
		window.removeEventListener( 'pointermove', onMove );
		window.removeEventListener( 'pointerup', onUp );
		window.removeEventListener( 'pointercancel', onCancel );
		window.removeEventListener( 'keydown', onKeyDown, true );
		if ( ! isDragging ) {
			return;
		}
		window.cancelAnimationFrame( frame );
		if ( ! isDropped ) {
			placeWidgets( board, state.names, state.columns, id );
			showCard();
		}
		const { transform } = card.style;
		card.style.transform = '';
		slot.style.height = '';
		delete slot.dataset.dragging;
		delete board.dataset.dragging;
		document.body.classList.remove( 'is-dragging-metaboxes' );
		if (
			! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
		) {
			card.animate( [ { transform, zIndex: 1 }, { zIndex: 1 } ], {
				duration: DROP_TIME,
				easing: 'cubic-bezier(0.2, 0, 0, 1)',
			} );
		}
		if (
			isDropped &&
			JSON.stringify( columns ) !== JSON.stringify( state.columns )
		) {
			onDrop( columns );
		}
	};

	const onMove = ( moved: PointerEvent ) => {
		if ( moved.pointerId !== pointerId ) {
			return;
		}
		pointer = { x: moved.clientX, y: moved.clientY };
		if (
			! isDragging &&
			Math.hypot( pointer.x - start.x, pointer.y - start.y ) > THRESHOLD
		) {
			begin();
		}
		if ( isDragging ) {
			showPlace();
		}
	};
	const onUp = ( { pointerId: other }: PointerEvent ) =>
		other === pointerId && end( true );
	const onCancel = () => end( false );
	const onKeyDown = ( key: KeyboardEvent ) => {
		if ( key.key === 'Escape' && isDragging ) {
			key.preventDefault();
			key.stopPropagation();
			end( false );
		}
	};

	window.addEventListener( 'pointermove', onMove );
	window.addEventListener( 'pointerup', onUp );
	window.addEventListener( 'pointercancel', onCancel );
	window.addEventListener( 'keydown', onKeyDown, true );
}
