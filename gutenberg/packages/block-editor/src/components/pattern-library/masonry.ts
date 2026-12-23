/**
 * Places items of different heights in columns. Each one goes where there is
 * the most room, so the order still reads from left to right.
 *
 * @param heights Heights of the items.
 * @param columns Number of columns.
 * @param gap     Space between items.
 *
 * @return The column and the top of each item, and the height of it all.
 */
export function getMasonryLayout(
	heights: number[],
	columns: number,
	gap: number
) {
	const bottoms: number[] = new Array( columns ).fill( 0 );
	const items = heights.map( ( height ) => {
		const top = Math.min( ...bottoms );
		const column = bottoms.indexOf( top );
		bottoms[ column ] = top + height + gap;
		return { column, top };
	} );
	return { items, height: Math.max( ...bottoms, gap ) - gap };
}

/**
 * Returns how many columns fit.
 *
 * @param width    Available width.
 * @param minWidth The narrowest that a column gets.
 * @param gap      Space between columns.
 */
export function getColumnCount( width: number, minWidth: number, gap: number ) {
	return Math.max( 1, Math.floor( ( width + gap ) / ( minWidth + gap ) ) );
}
