import { useContext, useMemo } from '@wordpress/element';
import DataViewsContext from '../../dataviews-context';
import type { ViewGrid } from '../../../types';

// Default preview size if no preview size is set. It matches the third
// smallest size in the preview size picker.
const DEFAULT_PREVIEW_SIZE = 230;

// The gap that the number of columns is calculated with.
const GAP = 32;

/** The gaps in style.scss. */
const DENSITY_GAPS: Record< string, string > = {
	compact: 'var(--wpds-dimension-gap-lg)',
	balanced: 'var(--wpds-dimension-gap-xl)',
	comfortable: 'var(--wpds-dimension-gap-2xl)',
};

/**
 * The columns for HTML from the server, where the width is not known. CSS calculates
 * the same number as `useGridColumns()`, so nothing moves when React takes over.
 *
 * @param layout The layout of the view.
 */
export function getServerColumns( layout: ViewGrid[ 'layout' ] ) {
	const size = ( layout?.previewSize ?? DEFAULT_PREVIEW_SIZE ) + GAP;
	const gap = DENSITY_GAPS[ layout?.density ?? 'balanced' ];
	// The measured width includes the padding of the grid, and `100%` does not.
	const width = `( 100% + 2 * var(--wpds-dimension-padding-2xl) + ${ GAP }px )`;
	const columns = `max( 1, round( down, ${ width } / ${ size }px ) )`;
	// A bit less than the space for each, so that rounding does not cost a column.
	return `repeat( auto-fill, minmax( calc( ( 100% + ${ gap } ) / ${ columns } - ${ gap } - 0.1px ), 1fr ) )`;
}

/**
 * Calculate the number of grid columns based on container width and preview size.
 * This matches how CSS grid auto-fill works: repeat(auto-fill, minmax(previewSize, 1fr)).
 */
export function useGridColumns() {
	const context = useContext( DataViewsContext );
	const view = context.view as ViewGrid;
	return useMemo( () => {
		const containerWidth = context.containerWidth;
		const previewSize = view.layout?.previewSize ?? DEFAULT_PREVIEW_SIZE;
		const columns = Math.floor(
			( containerWidth + GAP ) / ( previewSize + GAP )
		);
		return Math.max( 1, columns ); // Ensure at least 1 column.
	}, [ context.containerWidth, view.layout?.previewSize ] );
}
