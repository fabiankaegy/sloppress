import { useRefEffect } from '@wordpress/compose';

// Same as `grid-auto-rows` in the stylesheet.
const ROW_HEIGHT = 4;

/**
 * Closes the gaps between cards of different heights. Every card spans as many
 * thin rows as it is tall.
 *
 * Cards stay in the column that they have as a cell of the `grid`, so that the
 * arrow keys and screen readers agree with what is on the screen.
 *
 * @param isEnabled Whether the cards have different heights.
 * @param columns   Number of columns.
 * @param data      The items, to notice when cards are added.
 *
 * @return Ref for the grid.
 */
export function useMasonry(
	isEnabled: boolean,
	columns: number,
	data: unknown[]
) {
	return useRefEffect< HTMLDivElement >(
		( grid ) => {
			if ( ! isEnabled ) {
				return;
			}
			const cards = Array.from(
				grid.querySelectorAll< HTMLElement >(
					'.dataviews-view-grid__card'
				)
			);
			// The rows are the unit for the gap too, so there is none between
			// them.
			const getGap = () =>
				parseFloat( window.getComputedStyle( grid ).columnGap ) || 0;
			const setSpan = (
				card: HTMLElement,
				height: number,
				gap: number
			) => {
				card.style.gridRowEnd = `span ${ Math.ceil(
					( height + gap ) / ROW_HEIGHT
				) }`;
			};
			cards.forEach( ( card, index ) => {
				card.style.gridColumn = `${ ( index % columns ) + 1 }`;
			} );
			// The observer can report the first heights a frame too late, and
			// the cards would be on top of each other until then.
			const initialGap = getGap();
			cards
				.map( ( card ) => card.getBoundingClientRect().height )
				.forEach( ( height, index ) =>
					setSpan( cards[ index ], height, initialGap )
				);
			const observer = new ResizeObserver( ( entries ) => {
				const gap = getGap();
				entries.forEach( ( { target, borderBoxSize } ) =>
					setSpan(
						target as HTMLElement,
						borderBoxSize[ 0 ].blockSize,
						gap
					)
				);
			} );
			cards.forEach( ( card ) => observer.observe( card ) );
			return () => {
				observer.disconnect();
				cards.forEach( ( card ) => {
					card.style.gridColumn = '';
					card.style.gridRowEnd = '';
				} );
			};
		},
		[ isEnabled, columns, data ]
	);
}
