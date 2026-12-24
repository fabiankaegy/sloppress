import type { Block } from './order';

/** How far the pointer moves before a click is a drag. */
const THRESHOLD = 4;

/** How close to the edge of the list the pointer scrolls. */
const EDGE = 48;

/**
 * Returns the new place of a block of rows.
 *
 * @param blocks  The top and the height of each block.
 * @param current The block that moves.
 * @param offset  How far it has moved.
 */
export function getPlaceAt(
	blocks: { top: number; height: number }[],
	current: number,
	offset: number
) {
	const { top, height } = blocks[ current ];
	const middle = ( index: number ) =>
		blocks[ index ].top + blocks[ index ].height / 2;
	let place = current;
	while ( place > 0 && top + offset < middle( place - 1 ) ) {
		place--;
	}
	while (
		place < blocks.length - 1 &&
		top + height + offset > middle( place + 1 )
	) {
		place++;
	}
	return place;
}

/**
 * Lets someone drag a row. It follows the pointer, and the others make room right away.
 *
 * @param event  The event of the pointer that is down on the handle.
 * @param id     The ID of the row.
 * @param blocks The row and its siblings.
 * @param onDrop Gets the new place among the siblings.
 */
export function dragRow(
	event: PointerEvent,
	id: string,
	blocks: Block[],
	onDrop: ( place: number ) => void
) {
	const row = ( event.target as Element ).closest( 'tr' )!;
	const rows = Array.from( row.parentElement!.children ) as HTMLElement[];
	const scroller = row.closest( '.dataviews-layout__container' );
	const { pointerId, clientY } = event;
	const startScroll = scroller?.scrollTop ?? 0;
	const current = blocks.findIndex( ( block ) => block.id === id );
	const boxes = blocks.map( ( { start, end } ) => {
		const { top } = rows[ start ].getBoundingClientRect();
		return {
			top,
			height: rows[ end - 1 ].getBoundingClientRect().bottom - top,
		};
	} );
	const { top, height } = boxes[ current ];
	const last = boxes.at( -1 )!;
	const min = boxes[ 0 ].top - top;
	const max = last.top + last.height - top - height;
	let y = clientY;
	let place = current;
	let isDragging = false;
	let frame = 0;

	const show = () => {
		const scrolled = ( scroller?.scrollTop ?? 0 ) - startScroll;
		const offset = Math.min( Math.max( y - clientY + scrolled, min ), max );
		place = getPlaceAt( boxes, current, offset );
		blocks.forEach( ( { start, end }, index ) => {
			let shift = 0;
			if ( index === current ) {
				shift = offset;
			} else if ( index < current && index >= place ) {
				shift = height;
			} else if ( index > current && index <= place ) {
				shift = -height;
			}
			rows.slice( start, end ).forEach( ( element ) => {
				element.style.transform = shift
					? `translateY(${ shift }px)`
					: '';
			} );
		} );
	};
	const scrollAtEdge = () => {
		frame = window.requestAnimationFrame( scrollAtEdge );
		if ( ! scroller ) {
			return;
		}
		const box = scroller.getBoundingClientRect();
		const distance =
			Math.min( y - box.top - EDGE, 0 ) ||
			Math.max( y - box.bottom + EDGE, 0 );
		if ( distance ) {
			scroller.scrollTop += Math.round( distance / 4 );
			show();
		}
	};
	const moving = rows.slice( blocks[ current ].start, blocks[ current ].end );
	const begin = () => {
		isDragging = true;
		row.parentElement!.classList.add( 'admin-app__sorting' );
		moving.forEach( ( { classList } ) =>
			classList.add( 'admin-app__moving-row' )
		);
		frame = window.requestAnimationFrame( scrollAtEdge );
	};
	const end = ( isDropped: boolean ) => {
		window.removeEventListener( 'pointermove', onMove );
		window.removeEventListener( 'pointerup', onUp );
		window.removeEventListener( 'pointercancel', onCancel );
		window.removeEventListener( 'keydown', onKeyDown, true );
		window.cancelAnimationFrame( frame );
		if ( ! isDragging ) {
			return;
		}
		row.parentElement!.classList.remove( 'admin-app__sorting' );
		moving.forEach( ( { classList } ) =>
			classList.remove( 'admin-app__moving-row' )
		);
		rows.forEach( ( { style } ) => ( style.transform = '' ) );
		if ( isDropped && place !== current ) {
			onDrop( place );
		}
	};
	const onMove = ( moved: PointerEvent ) => {
		if ( moved.pointerId !== pointerId ) {
			return;
		}
		y = moved.clientY;
		if ( ! isDragging && Math.abs( y - clientY ) > THRESHOLD ) {
			begin();
		}
		if ( isDragging ) {
			show();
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
