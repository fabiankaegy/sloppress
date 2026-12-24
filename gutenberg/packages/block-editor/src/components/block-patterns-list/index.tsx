import { __ } from '@wordpress/i18n';
import { PatternGrid } from '../pattern-library/grid';
import type { ParsedBlockPattern } from '../../store/types';
import type { BlockPatternsListPattern, BlockPatternsListProps } from './types';

const NO_OPTIONS = {};
const NO_FAVORITES: string[] = [];

/**
 * A list of patterns, or of anything else that has blocks to preview.
 *
 * @param props
 * @param props.blockPatterns  The patterns, with their blocks.
 * @param props.onClickPattern Called with the pattern that was clicked.
 * @param props.onHover        Called with the pattern under the mouse, or `null`.
 * @param props.isDraggable    Whether patterns can be dragged to the canvas.
 * @param props.label          Accessible name of the list.
 * @param props.minColumnWidth The narrowest that a column gets.
 */
export default function BlockPatternsList<
	P extends BlockPatternsListPattern,
>( {
	blockPatterns,
	onClickPattern,
	onHover,
	isDraggable,
	label = __( 'Patterns' ),
	minColumnWidth = 200,
}: BlockPatternsListProps< P > ) {
	return (
		<PatternGrid
			// The callbacks receive the patterns that the list was given.
			patterns={ blockPatterns as unknown as ParsedBlockPattern[] }
			label={ label }
			minColumnWidth={ minColumnWidth }
			options={ NO_OPTIONS }
			favorites={ NO_FAVORITES }
			onSelect={ ( pattern ) =>
				onClickPattern( pattern as unknown as P, pattern.blocks )
			}
			onHover={
				onHover &&
				( ( pattern ) => onHover( pattern as unknown as P | null ) )
			}
			isDraggable={ isDraggable }
		/>
	);
}
