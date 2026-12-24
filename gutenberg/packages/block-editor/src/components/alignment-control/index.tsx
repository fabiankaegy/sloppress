import LayoutControl from '../block-editing-mode/layout-control';
import AlignmentUI from './ui';
import type { AlignmentControlProps } from './types';

const AlignmentControl = ( props: AlignmentControlProps ) => {
	return (
		<LayoutControl>
			<AlignmentUI { ...props } isToolbar={ false } />
		</LayoutControl>
	);
};

const AlignmentToolbar = ( props: AlignmentControlProps ) => {
	return (
		<LayoutControl>
			<AlignmentUI { ...props } isToolbar />
		</LayoutControl>
	);
};

/**
 * @see https://github.com/WordPress/gutenberg/blob/HEAD/packages/block-editor/src/components/alignment-control/README.md
 */
export { AlignmentControl, AlignmentToolbar };
