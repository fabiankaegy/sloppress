import {
	InnerBlocks,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { symbol as icon } from '@wordpress/icons';
import initBlock from '../utils/init-block';
import type { BlockModule } from '../utils/types';
import blockJson from './block.json';

type SlotAttributes = { name?: string };

const metadata: BlockModule< SlotAttributes >[ 'metadata' ] = blockJson;
const { name } = blockJson;

export { metadata, name };

export const settings: BlockModule< SlotAttributes >[ 'settings' ] = {
	icon,
	// The pattern block shows the blocks in its slots where the pattern has them, so the
	// editor only renders this when the block is somewhere that it does not belong.
	edit: function SlotEdit() {
		return <div { ...useInnerBlocksProps( useBlockProps() ) } />;
	},
	save: () => <InnerBlocks.Content />,
};

export const init = () => initBlock( { name, metadata, settings } );
