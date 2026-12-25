/** How far the pointer moves before a click is a drag. */
const THRESHOLD = 4;

/** How close to the edge of the screen the pointer scrolls. */
const EDGE = 60;

/** A place for a widget, with the line that shows it. */
interface Spot {
	areaId: string;
	index: number;
	list: HTMLElement;
	/** From the top of the list. */
	top: number;
	/** On the screen, when the drag started. */
	y: number;
}

/**
 * Finds the places between the widgets of all areas.
 *
 * @param board  The element with the areas.
 * @param moving The element of the widget that moves.
 */
function getSpots( board: HTMLElement, moving: Element ): Spot[] {
	return Array.from(
		board.querySelectorAll< HTMLElement >( '.widgets-sortables' )
	)
		.filter( ( { dataset } ) => ! ( 'closed' in dataset ) )
		.flatMap( ( list ) => {
			const { top: start } = list.getBoundingClientRect();
			const rows = Array.from(
				list.querySelectorAll( ':scope > [data-widget]' )
			).filter( ( row ) => row !== moving );
			const lines = rows.map( ( row ) => row.getBoundingClientRect() );
			const ys = [
				lines[ 0 ]?.top ?? start,
				...lines.map( ( { bottom } ) => bottom ),
			];
			return ys.map( ( y, index ) => ( {
				areaId: list.id,
				index,
				list,
				top: y - start,
				y,
			} ) );
		} );
}

/**
 * Lets someone drag a widget to another place, also in another area. A line shows where it
 * goes, so nothing else moves.
 *
 * @param event  The event of the pointer that is down on the widget.
 * @param board  The element with the areas.
 * @param onDrop Gets the new place.
 */
export function dragWidget(
	event: PointerEvent,
	board: HTMLElement,
	onDrop: ( areaId: string, index: number ) => void
) {
	const row = ( event.target as Element ).closest< HTMLElement >(
		'[data-widget]'
	)!;
	const scroller = board.closest( '.admin-app__page' );
	const { pointerId, clientX, clientY } = event;
	const startScroll = scroller?.scrollTop ?? 0;
	const line = document.createElement( 'div' );
	line.className = 'admin-app__widget-line';
	let spots: Spot[] = [];
	let spot: Spot | undefined;
	let x = clientX;
	let y = clientY;
	let frame = 0;

	const show = () => {
		const scrolled = ( scroller?.scrollTop ?? 0 ) - startScroll;
		row.style.transform = `translate(${ x - clientX }px, ${
			y - clientY + scrolled
		}px)`;
		const place = y + scrolled;
		spot = spots.reduce( ( best, other ) =>
			Math.abs( other.y - place ) < Math.abs( best.y - place )
				? other
				: best
		);
		line.style.top = `${ spot.top }px`;
		if ( line.parentElement !== spot.list ) {
			spot.list.append( line );
		}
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
	const end = ( isDropped: boolean ) => {
		window.removeEventListener( 'pointermove', onMove );
		window.removeEventListener( 'pointerup', onUp );
		window.removeEventListener( 'pointercancel', onCancel );
		window.removeEventListener( 'keydown', onKeyDown, true );
		window.cancelAnimationFrame( frame );
		if ( ! spots.length ) {
			return;
		}
		line.remove();
		row.style.transform = '';
		delete row.dataset.dragging;
		// The click at the end would open it. Without one, this must not catch the next.
		const stop = ( click: Event ) => click.stopPropagation();
		window.addEventListener( 'click', stop, true );
		setTimeout( () => window.removeEventListener( 'click', stop, true ) );
		if ( isDropped && spot ) {
			onDrop( spot.areaId, spot.index );
		}
	};
	const onMove = ( moved: PointerEvent ) => {
		if ( moved.pointerId !== pointerId ) {
			return;
		}
		( { clientX: x, clientY: y } = moved );
		if (
			! spots.length &&
			Math.hypot( x - clientX, y - clientY ) > THRESHOLD
		) {
			spots = getSpots( board, row );
			row.dataset.dragging = '';
			frame = window.requestAnimationFrame( scrollAtEdge );
		}
		if ( spots.length ) {
			show();
		}
	};
	const onUp = ( { pointerId: other }: PointerEvent ) =>
		other === pointerId && end( true );
	const onCancel = () => end( false );
	const onKeyDown = ( key: KeyboardEvent ) => {
		if ( key.key === 'Escape' && spots.length ) {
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
