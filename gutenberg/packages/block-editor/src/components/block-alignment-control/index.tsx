import LayoutControl from '../block-editing-mode/layout-control';
import BlockAlignmentUI from './ui';
import type { BlockAlignmentControlProps } from './types';

const BlockAlignmentControl = ( props: BlockAlignmentControlProps ) => {
	return (
		<LayoutControl>
			<BlockAlignmentUI { ...props } isToolbar={ false } />
		</LayoutControl>
	);
};

const BlockAlignmentToolbar = ( props: BlockAlignmentControlProps ) => {
	return (
		<LayoutControl>
			<BlockAlignmentUI { ...props } isToolbar />
		</LayoutControl>
	);
};

/**
 * @see https://github.com/WordPress/gutenberg/blob/HEAD/packages/block-editor/src/components/block-alignment-control/README.md
 */
export { BlockAlignmentControl, BlockAlignmentToolbar };
