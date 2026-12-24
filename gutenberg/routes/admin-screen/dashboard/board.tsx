import { speak } from '@wordpress/a11y';
import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { announceResize, getColumnCount, placeWidgets } from './board-element';
import { Card } from './card';
import { startDrag } from './drag';
import { CONTEXTS, getStep, moveWidget, type Direction } from './layout';
import type { Columns, Dashboard } from './types';

const DIRECTIONS: Direction[] = [ 'up', 'down', 'previous', 'next' ];

/** The contexts on each side of a board with two columns. */
const SIDES = [
	[ 0, 2 ],
	[ 1, 3 ],
];

/** What the user can change about the board. */
export interface Layout {
	columns: Columns;
	closed: string[];
	hidden: string[];
}

/**
 * The widgets, in as many columns as fit.
 *
 * @param props
 * @param props.widgets     The widgets, by ID. With others, this needs another `key`.
 * @param props.layout      Where they are.
 * @param props.onChange    Changes that.
 * @param props.onConfigure Opens the settings of a widget.
 * @param props.renderBody  Returns the content of a widget.
 */
export function Board( {
	widgets,
	layout,
	onChange,
	onConfigure,
	renderBody,
}: {
	widgets: Dashboard[ 'widgets' ];
	layout: Layout;
	onChange: ( change: Partial< Layout > ) => void;
	onConfigure: ( id: string ) => void;
	renderBody: ( id: string ) => ReactNode;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	const movedIdRef = useRef< string >( undefined );
	const { columns, closed, hidden } = layout;
	// `placeWidgets()` moves them from here on.
	const [ firstColumns ] = useState( columns );

	useLayoutEffect( () => {
		const board = ref.current!;
		if (
			! ( 'dragging' in board.dataset ) &&
			placeWidgets( board, columns, movedIdRef.current )
		) {
			announceResize();
		}
		movedIdRef.current = undefined;
	}, [ columns ] );

	const getState = () => ( {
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
			document
				.getElementById( id )
				?.scrollIntoView( { block: 'nearest', behavior: 'smooth' } )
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

	return (
		<div
			ref={ ref }
			// eslint-disable-next-line no-restricted-syntax -- Plugins have styles for it.
			id="dashboard-widgets"
			className="metabox-holder admin-app__board"
		>
			{ SIDES.map( ( contexts ) => (
				<div key={ contexts[ 0 ] } className="admin-app__board-side">
					{ contexts.map( ( context ) => (
						<div
							key={ context }
							id={ `${ CONTEXTS[ context ] }-sortables` }
							className="admin-app__board-list"
							data-context={ CONTEXTS[ context ] }
							data-label={ __( 'Drag widgets here' ) }
						>
							{ firstColumns[ context ].map( renderSlot ) }
						</div>
					) ) }
				</div>
			) ) }
		</div>
	);
}
