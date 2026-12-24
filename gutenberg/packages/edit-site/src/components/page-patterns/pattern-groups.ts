import { PATTERN_SYNC_TYPES, PATTERN_TYPES } from '../../utils/constants';
import type { PatternItem } from './types';

/*
 * The groups of the pattern library that are not a category, as in
 * `block-editor/src/components/pattern-library/groups.ts`. The server lists them in
 * `_wp_get_entity_view_config_posttype_wp_block()`.
 */
export const COMPONENTS_GROUP = 'components';
export const PAGES_GROUP = 'core/starter-content';
export const FAVORITES_GROUP = 'core/favorites';

type Item = Pick<
	PatternItem,
	'type' | 'synced' | 'wp_pattern_sync_status' | 'blockTypes'
>;

/**
 * Returns the name that a pattern has in the inserter.
 *
 * @param item The item.
 */
export const getPatternName = (
	item: Pick< PatternItem, 'type' | 'id' | 'name' >
) =>
	item.type === PATTERN_TYPES.user ? `core/block/${ item.id }` : item.name!;

export const isComponent = ( item: Item ) =>
	item.type === PATTERN_TYPES.user
		? item.wp_pattern_sync_status !== PATTERN_SYNC_TYPES.unsynced
		: !! item.synced;

export const isPage = ( item: Item ) =>
	! isComponent( item ) &&
	!! item.blockTypes?.includes( 'core/post-content' );

export const isSitePart = ( item: Item ) =>
	!! item.blockTypes?.some( ( name ) =>
		name.startsWith( 'core/template-part' )
	);
