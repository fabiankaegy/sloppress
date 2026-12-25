import { privateApis } from '@wordpress/components';
import { _x } from '@wordpress/i18n';
import LayoutControl from '../block-editing-mode/layout-control';
import BlockAlignmentUI from './ui';
import { BLOCK_ALIGNMENTS_CONTROLS, DEFAULT_CONTROL } from './constants';
import { unlock } from '../../lock-unlock';
import type { BlockAlignmentControlProps } from './types';

const { MenuEntry } = unlock( privateApis );

const BlockAlignmentControl = ( props: BlockAlignmentControlProps ) => {
	return (
		<LayoutControl>
			<MenuEntry
				section="align-block"
				label={ _x( 'Block', 'what to align' ) }
				value={
					BLOCK_ALIGNMENTS_CONTROLS[ props.value ?? DEFAULT_CONTROL ]
						?.title
				}
			>
				<BlockAlignmentUI { ...props } isToolbar={ false } />
			</MenuEntry>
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
