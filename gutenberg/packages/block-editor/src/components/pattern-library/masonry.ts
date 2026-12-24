// The same as `--wpds-dimension-gap-lg`.
export const GAP = 16;
// The same as `grid-auto-rows` in the stylesheet.
const ROW_HEIGHT = 4;

/**
 * Chooses columns for items of different heights. Each one goes where there is
 * the most room, so the order still reads from left to right.
 *
 * @param heights Heights of the items, in any unit.
 * @param count   Number of columns.
 *
 * @return The index of the column of each item.
 */
export function getColumns( heights: number[], count: number ) {
	const bottoms: number[] = new Array( count ).fill( 0 );
	return heights.map( ( height ) => {
		const column = bottoms.indexOf( Math.min( ...bottoms ) );
		bottoms[ column ] += height;
		return column;
	} );
}

/**
 * Returns how many of the thin rows of the grid a card spans, with the gap
 * below it. That closes the space between cards of different heights.
 *
 * @param heights Heights of the parts of the card.
 */
export function getRowSpan( ...heights: number[] ) {
	const height = heights.reduce( ( sum, current ) => sum + current, GAP );
	return Math.ceil( height / ROW_HEIGHT );
}

/**
 * Returns how many columns fit.
 *
 * @param width    Available width.
 * @param minWidth The narrowest that a column gets.
 */
export function getColumnCount( width: number, minWidth: number ) {
	return Math.max( 1, Math.floor( ( width + GAP ) / ( minWidth + GAP ) ) );
}
