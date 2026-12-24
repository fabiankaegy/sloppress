import type { Columns } from './types';

/** The names of the contexts of the dashboard, in the order of `Columns`. */
export const CONTEXTS = [ 'normal', 'side', 'column3', 'column4' ];

/**
 * The contexts in each column that shows, for every number of columns that can fit. The
 * styles of the board do the same with container queries, so that the first HTML is right.
 */
const VISIBLE_COLUMNS: Record< number, number[][] > = {
	1: [ [ 0, 2, 1, 3 ] ],
	2: [
		[ 0, 2 ],
		[ 1, 3 ],
	],
	3: [ [ 0, 3 ], [ 1 ], [ 2 ] ],
	4: [ [ 0 ], [ 1 ], [ 2 ], [ 3 ] ],
};

export type Direction = 'up' | 'down' | 'previous' | 'next';

/** How many columns and places each direction goes. */
const STEPS: Record< Direction, [ column: number, index: number ] > = {
	up: [ 0, -1 ],
	down: [ 0, 1 ],
	previous: [ -1, 0 ],
	next: [ 1, 0 ],
};

/** A place on the board. */
export interface Place {
	context: number;
	index: number;
}

/** What is on the board now. */
export interface BoardState {
	/** The names of the contexts, in the order of the columns. */
	names: string[];
	columns: Columns;
	/** The IDs of the widgets that do not show. */
	hidden: string[];
	/** The number of columns that show. */
	count: number;
}

/**
 * Returns the widgets that show in each column that shows, without one of them.
 *
 * @param board         The board.
 * @param board.columns
 * @param board.hidden
 * @param board.count
 * @param without       The ID of the widget to leave out.
 */
export const getVisibleWidgets = (
	{
		columns,
		hidden,
		count,
	}: Pick< BoardState, 'columns' | 'hidden' | 'count' >,
	without?: string
): string[][] =>
	VISIBLE_COLUMNS[ count ].map( ( contexts ) =>
		contexts
			.flatMap( ( context ) => columns[ context ] ?? [] )
			.filter( ( id ) => id !== without && ! hidden.includes( id ) )
	);

/**
 * Finds the place for a widget in a column that shows.
 *
 * @param board  The board.
 * @param id     The ID of the widget that moves.
 * @param column The column that shows.
 * @param index  The place among the other widgets that show in it.
 * @return The place among all widgets, without the one that moves.
 */
export function getPlace(
	board: Pick< BoardState, 'columns' | 'hidden' | 'count' >,
	id: string,
	column: number,
	index: number
): Place {
	const columns = board.columns.map( ( ids ) =>
		ids.filter( ( other ) => other !== id )
	);
	const widgets = getVisibleWidgets( board, id )[ column ];
	const find = ( other: string, offset: number ) => {
		const context = columns.findIndex( ( ids ) => ids.includes( other ) );
		return { context, index: columns[ context ].indexOf( other ) + offset };
	};
	if ( widgets[ index ] ) {
		return find( widgets[ index ], 0 );
	}
	if ( widgets.length ) {
		return find( widgets[ widgets.length - 1 ], 1 );
	}
	const [ context ] = VISIBLE_COLUMNS[ board.count ][ column ];
	return { context, index: columns[ context ].length };
}

/**
 * Moves a widget.
 *
 * @param columns       The widgets.
 * @param id            The ID of the widget.
 * @param place         Its new place, among the others.
 * @param place.context
 * @param place.index
 */
export const moveWidget = (
	columns: Columns,
	id: string,
	{ context, index }: Place
): Columns =>
	columns.map( ( ids, i ) => {
		const others = ids.filter( ( other ) => other !== id );
		return i === context ? others.toSpliced( index, 0, id ) : others;
	} );

/**
 * Finds where a widget goes that moves one step.
 *
 * @param board     The board.
 * @param id        The ID of the widget.
 * @param direction The direction.
 * @return The place, or undefined when it is at the end. Also the column and the position that show, from 0 on.
 */
export function getStep(
	board: Pick< BoardState, 'columns' | 'hidden' | 'count' >,
	id: string,
	direction: Direction
): ( Place & { column: number; position: number } ) | undefined {
	const visible = getVisibleWidgets( board );
	const from = visible.findIndex( ( ids ) => ids.includes( id ) );
	if ( from < 0 ) {
		return undefined;
	}
	const [ columnStep, indexStep ] = STEPS[ direction ];
	const column = from + columnStep;
	const index = visible[ from ].indexOf( id ) + indexStep;
	const others = getVisibleWidgets( board, id )[ column ];
	if ( ! others || index < 0 || ( indexStep && index > others.length ) ) {
		return undefined;
	}
	const position = Math.min( index, others.length );
	return { ...getPlace( board, id, column, position ), column, position };
}
