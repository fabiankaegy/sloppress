import { speak } from '@wordpress/a11y';
import {
	useLayoutEffect,
	useRef,
	useState,
	type RefObject,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { announceResize, getColumnCount, placeWidgets } from './board-element';
import { Card } from './card';
import { startDrag } from './drag';
import { getStep, moveWidget, type Direction } from './layout';
import type { Columns, Widget } from './types';

const DIRECTIONS: Direction[] = [ 'up', 'down', 'previous', 'next' ];

/** What the user can change about the board. */
export interface Layout {
	columns: Columns;
	closed: string[];
	hidden: string[];
}

/**
 * Cards that the user can move, close and hide, such as the widgets of the dashboard or the
 * meta boxes of a form.
 *
 * @param options
 * @param options.ref         The element that all lists are in. Its styles set `--columns`.
 * @param options.names       The names of the lists, which have them in `data-context`.
 * @param options.widgets     The widgets, by ID.
 * @param options.layout      Where they are.
 * @param options.onChange    Changes that.
 * @param options.onConfigure Opens the settings of a widget.
 * @param options.hideLabel   What it is called to hide a widget.
 * @param options.dragLabel   What a list without widgets says.
 * @param options.renderBody  Returns the content of a widget.
 * @return A function that renders the list of a context.
 */
export function useBoard( {
	ref,
	names,
	widgets,
	layout,
	onChange,
	onConfigure = () => {},
	hideLabel,
	dragLabel,
	renderBody,
}: {
	ref: RefObject< HTMLElement | null >;
	names: string[];
	widgets: Record< string, Widget >;
	layout: Layout;
	onChange: ( change: Partial< Layout > ) => void;
	onConfigure?: ( id: string ) => void;
	hideLabel: string;
	dragLabel: string;
	renderBody: ( id: string ) => ReactNode;
} ) {
	const movedIdRef = useRef< string >( undefined );
	const { columns, closed, hidden } = layout;
	// React can not add or remove one, because it does not know where they are.
	const key = columns.flat().toSorted().join();
	// `placeWidgets()` moves them from here on.
	const [ first, setFirst ] = useState( { key, columns } );
	if ( first.key !== key ) {
		setFirst( { key, columns } );
	}

	useLayoutEffect( () => {
		const board = ref.current!;
		if (
			! ( 'dragging' in board.dataset ) &&
			placeWidgets( board, names, columns, movedIdRef.current )
		) {
			announceResize();
		}
		movedIdRef.current = undefined;
	}, [ ref, names, columns ] );

	const getState = () => ( {
		names,
		columns,
		hidden,
		count: getColumnCount( ref.current! ),
	} );

	const move = ( id: string, direction: Direction ) => {
		const step = getStep( getState(), id, direction );
		if ( ! step ) {
			return;
		}
		movedIdRef.current = id;
		onChange( { columns: moveWidget( columns, id, step ) } );
		speak(
			sprintf(
				/* translators: 1: The name of a widget. 2: The number of a column. 3: The place in the column. */
				__( '%1$s is in column %2$d now, at place %3$d.' ),
				widgets[ id ].title,
				step.column + 1,
				step.position + 1
			)
		);
		window.requestAnimationFrame( () =>
			document.getElementById( id )?.scrollIntoView( {
				block: 'nearest',
				behavior: window.matchMedia(
					'(prefers-reduced-motion: reduce)'
				).matches
					? 'auto'
					: 'smooth',
			} )
		);
	};

	const toggle = ( id: string ) => {
		const isClosed = closed.includes( id );
		onChange( {
			closed: isClosed
				? closed.filter( ( other ) => other !== id )
				: [ ...closed, id ],
		} );
		if ( isClosed ) {
			announceResize();
		}
	};

	const renderSlot = ( id: string ) => (
		<div
			key={ id }
			className="admin-app__board-slot"
			data-widget={ id }
			hidden={ hidden.includes( id ) }
		>
			<Card
				widget={ widgets[ id ] }
				isClosed={ closed.includes( id ) }
				getMoves={ () =>
					DIRECTIONS.filter( ( direction ) =>
						getStep( getState(), id, direction )
					)
				}
				onMove={ ( direction ) => move( id, direction ) }
				onToggle={ () => toggle( id ) }
				hideLabel={ hideLabel }
				onHide={ () => onChange( { hidden: [ ...hidden, id ] } ) }
				onConfigure={ () => onConfigure( id ) }
				onDragStart={ ( event ) => {
					const target = event.target as Element;
					if (
						event.button === 0 &&
						! target.closest( '.admin-app__card-actions' ) &&
						// A finger on the title scrolls.
						( event.pointerType === 'mouse' ||
							target.closest( '.admin-app__card-handle' ) )
					) {
						startDrag(
							event.nativeEvent,
							ref.current!,
							id,
							getState(),
							( newColumns ) =>
								onChange( { columns: newColumns } )
						);
					}
				} }
			>
				{ renderBody( id ) }
			</Card>
		</div>
	);

	return ( context: number ) => (
		<div
			key={ `${ context } ${ key }` }
			id={ `${ names[ context ] }-sortables` }
			className="admin-app__board-list"
			data-context={ names[ context ] }
			data-label={ dragLabel }
		>
			{ first.columns[ context ].map( renderSlot ) }
		</div>
	);
}
