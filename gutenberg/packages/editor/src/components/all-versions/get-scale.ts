/** Less is too small to read. */
const SMALLEST = 0.4;
/** A section alone in its row would look like another design next to the small ones. */
const LARGEST = 0.6;
/** A card is small already, so it stays close to its real size. */
const SMALLEST_CARD = 0.7;

/**
 * Returns the scale that shows the versions in as few rows as possible, and as large as they can
 * be then.
 *
 * @param widths  The widths of the versions at their real size, and of what is around each of them
 *                at any size.
 * @param space   The width that there is.
 * @param gap     The space between two versions.
 * @param isSmall Whether the component is not as wide as the screen.
 * @return The scale. 1 is the real size.
 */
export function getScale(
	widths: { width: number; around: number }[],
	space: number,
	gap: number,
	isSmall: boolean
) {
	const countRows = ( scale: number ) => {
		let rows = 1;
		let used = 0;
		for ( const { width, around } of widths ) {
			const outer = width * scale + around;
			if ( used && used + gap + outer > space ) {
				rows++;
				used = 0;
			}
			used += ( used ? gap : 0 ) + outer;
		}
		return rows;
	};
	// In percent, because numbers with a fraction are not exact.
	let best = Math.max(
		10,
		Math.floor(
			100 *
				Math.min(
					isSmall ? 1 : LARGEST,
					...widths.map(
						( { width, around } ) => ( space - around ) / width
					)
				)
		)
	);
	let rows = countRows( best / 100 );
	const smallest = 100 * ( isSmall ? SMALLEST_CARD : SMALLEST );
	for ( let percent = best - 1; percent >= smallest; percent-- ) {
		if ( countRows( percent / 100 ) < rows ) {
			best = percent;
			rows = countRows( percent / 100 );
		}
	}
	return best / 100;
}
