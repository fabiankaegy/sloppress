/** A row that can be in a tree. */
export interface TreeRow {
	id: string;
	/** The depth in the tree. */
	level: number;
}

/** A row with everything that is below it in the tree. */
export interface Block {
	id: string;
	start: number;
	/** The index after the last row. */
	end: number;
}

/**
 * Returns the row and the others with the same parent, because a row only moves among these.
 *
 * @param rows The rows, in their order.
 * @param id   The ID of the row.
 */
export function getSiblings( rows: TreeRow[], id: string ): Block[] {
	const index = rows.findIndex( ( row ) => row.id === id );
	if ( index < 0 ) {
		return [];
	}
	const { level } = rows[ index ];
	let first = index;
	while ( first > 0 && rows[ first - 1 ].level >= level ) {
		first--;
	}
	const blocks: Block[] = [];
	for ( let i = first; i < rows.length && rows[ i ].level >= level; i++ ) {
		if ( rows[ i ].level === level ) {
			blocks.push( { id: rows[ i ].id, start: i, end: i + 1 } );
		} else if ( blocks.length ) {
			// A page can start with deeper rows, whose parent is on the page before.
			blocks[ blocks.length - 1 ].end = i + 1;
		}
	}
	return blocks;
}

/**
 * Moves a row, with everything below it in the tree.
 *
 * @param rows  The rows, in their order.
 * @param id    The ID of the row.
 * @param place Its new place among its siblings. The first one is 0.
 * @return The IDs of all rows in the new order, and of the siblings.
 */
export function moveRow( rows: TreeRow[], id: string, place: number ) {
	const siblings = getSiblings( rows, id );
	const moved = siblings.find( ( block ) => block.id === id )!;
	const others = siblings.filter( ( block ) => block !== moved );
	const order = [
		...others.slice( 0, place ),
		moved,
		...others.slice( place ),
	];
	const getIds = ( start: number, end?: number ) =>
		rows.slice( start, end ).map( ( row ) => row.id );
	return {
		rows: [
			...getIds( 0, siblings[ 0 ].start ),
			...order.flatMap( ( { start, end } ) => getIds( start, end ) ),
			...getIds( siblings.at( -1 )!.end ),
		],
		siblings: order.map( ( block ) => block.id ),
	};
}
