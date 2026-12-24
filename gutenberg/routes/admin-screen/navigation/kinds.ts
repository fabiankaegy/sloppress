import {
	archive,
	blockDefault,
	buttons,
	category,
	folder,
	home,
	link,
	login,
	page,
	pages,
	post,
	postList,
	resizeCornerNE,
	search,
	share,
	siteLogo,
	mapMarker,
	tag,
} from '@wordpress/icons';
import type { ItemInfo, MenuItem } from './types';

const ICONS: Record< ItemInfo[ 'kind' ], typeof page > = {
	homepage: home,
	page,
	'posts-page': postList,
	post,
	archive,
	category,
	tag,
	link,
	folder,
	block: blockDefault,
};

/** The icons that these blocks have in the editor. */
const BLOCK_ICONS: Record< string, typeof page > = {
	'core/buttons': buttons,
	'core/loginout': login,
	'core/page-list': pages,
	'core/search': search,
	'core/site-logo': siteLogo,
	'core/site-title': mapMarker,
	'core/social-links': share,
	'core/spacer': resizeCornerNE,
};

export const getIcon = ( { name, info }: MenuItem ) =>
	( info.kind === 'block' && BLOCK_ICONS[ name ] ) || ICONS[ info.kind ];
