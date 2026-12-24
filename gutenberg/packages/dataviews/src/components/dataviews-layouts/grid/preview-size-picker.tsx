import {
	useContext,
	useLayoutEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import DataViewsContext from '../../dataviews-context';
import type { ViewGrid } from '../../../types';

// Default preview size if no preview size is set. It matches the third
// smallest size in the preview size picker.
export const DEFAULT_PREVIEW_SIZE = 230;

/**
 * Calculate the number of grid columns based on container width and preview size.
 * This matches how CSS grid auto-fill works: repeat(auto-fill, minmax(previewSize, 1fr)).
 *
 * @param grid The grid, for its gap and padding, which depend on the density.
 */
export function useGridColumns( grid?: HTMLElement | null ) {
	const context = useContext( DataViewsContext );
	const view = context.view as ViewGrid;
	const density = view.layout?.density;
	// The gap of another density is only known once the grid has its class.
	const [ appliedDensity, setAppliedDensity ] = useState( density );
	useLayoutEffect( () => setAppliedDensity( density ), [ density ] );
	return useMemo( () => {
		let containerWidth = context.containerWidth;
		let gap = 32; // This is the value of the grid gap in CSS.
		if ( grid ) {
			const style = window.getComputedStyle( grid );
			gap = parseFloat( style.columnGap ) || 0;
			containerWidth -=
				( parseFloat( style.paddingLeft ) || 0 ) +
				( parseFloat( style.paddingRight ) || 0 );
		}
		const previewSize = view.layout?.previewSize ?? DEFAULT_PREVIEW_SIZE;
		const columns = Math.floor(
			( containerWidth + gap ) / ( previewSize + gap )
		);
		return Math.max( 1, columns ); // Ensure at least 1 column.
		// eslint-disable-next-line react-hooks/exhaustive-deps -- The density changes the style.
	}, [
		context.containerWidth,
		view.layout?.previewSize,
		appliedDensity,
		grid,
	] );
}
