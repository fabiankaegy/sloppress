import { postList as icon } from '@wordpress/icons';
import initBlock from '../utils/init-block';
import blockJson from './block.json';
import edit from './edit';
import save from './save';
import type { BlockModule } from '../utils/types';
import type { RepeatAttributes } from './types';

const metadata = blockJson as BlockModule< RepeatAttributes >[ 'metadata' ];
const { name } = blockJson;
export { metadata, name };

export const settings: BlockModule< RepeatAttributes >[ 'settings' ] = {
	icon,
	edit,
	save,
};

export const init = () =>
	initBlock( {
		name,
		metadata,
		settings,
	} );
