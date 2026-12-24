import LayoutControl from '../block-editing-mode/layout-control';
import BlockVerticalAlignmentUI from './ui';
import type { BlockVerticalAlignmentControlProps } from './types';

const BlockVerticalAlignmentControl = (
	props: BlockVerticalAlignmentControlProps
) => {
	return (
		<LayoutControl>
			<BlockVerticalAlignmentUI { ...props } isToolbar={ false } />
		</LayoutControl>
	);
};

const BlockVerticalAlignmentToolbar = (
	props: BlockVerticalAlignmentControlProps
) => {
	return (
		<LayoutControl>
			<BlockVerticalAlignmentUI { ...props } isToolbar />
		</LayoutControl>
	);
};

/**
 * @see https://github.com/WordPress/gutenberg/blob/HEAD/packages/block-editor/src/components/block-vertical-alignment-control/README.md
 */
export { BlockVerticalAlignmentControl, BlockVerticalAlignmentToolbar };
