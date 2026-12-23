/**
 * Decides which containers of an unsynced pattern stay open in Write mode.
 *
 * Only containers that hold content open up. The structure around them stays
 * closed, as does everything that has an explicit `contentOnly` lock, and
 * everything that is synced, because a change there affects other pages.
 */
import {
	getBlockSupport,
	getBlockType,
	privateApis as blocksPrivateApis,
} from '@wordpress/blocks';
import { unlock } from '../lock-unlock';
import type { State } from './types';

const { isContentBlock } = unlock( blocksPrivateApis );

const SYNCED_BLOCKS = [ 'core/block', 'core/template-part' ];

// Separates content, but has none itself. It can be used in content areas, and
// stays closed everywhere else.
const DIVIDER_BLOCK = 'core/separator';

const getName = ( state: State, clientId: string ) =>
	state.blocks.byClientId.get( clientId )?.name ?? '';

const getChildren = ( state: State, clientId: string ) =>
	state.blocks.order.get( clientId ) ?? [];

/**
 * Whether a block is an unsynced pattern, or inside of one, and nothing around
 * it is locked or synced.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block belongs to an open pattern.
 */
export function isWithinOpenPattern( state: State, clientId: string ) {
	let isWithinPattern = false;
	let current: string | undefined = clientId;
	while ( current ) {
		if (
			state.blockListSettings.get( current )?.templateLock ===
				'contentOnly' ||
			SYNCED_BLOCKS.includes( getName( state, current ) )
		) {
			return false;
		}
		if ( state.blocks.attributes.get( current )?.metadata?.patternName ) {
			isWithinPattern = true;
		}
		current = state.blocks.parents.get( current );
	}
	return isWithinPattern;
}

/**
 * Whether a block shows that its container is meant for content. Media alone
 * does not: a Cover or an Image can be all there is in a decorative column.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block marks a content area.
 */
function marksContentArea( state: State, clientId: string ) {
	const name = getName( state, clientId );
	return isContentBlock( name ) && getBlockType( name )?.category !== 'media';
}

/**
 * Whether a block is a container for layout that has something in it, such as a
 * Group or a Column.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block is a filled layout container.
 */
function isFilledContainer( state: State, clientId: string ) {
	const name = getName( state, clientId );
	return (
		! isContentBlock( name ) &&
		! SYNCED_BLOCKS.includes( name ) &&
		getChildren( state, clientId ).length > 0
	);
}

/**
 * Whether a layout container accepts any content block, because there already
 * is text, a list, or buttons directly in it.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the container.
 * @return Whether the container is a content area.
 */
export function isContentArea( state: State, clientId: string ) {
	return (
		! isContentBlock( getName( state, clientId ) ) &&
		getChildren( state, clientId ).some( ( id ) =>
			marksContentArea( state, id )
		) &&
		isWithinOpenPattern( state, clientId )
	);
}

/**
 * Whether a content block that can hold any other block, such as a Cover, only
 * has decoration in it, such as a Spacer.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block is decorative.
 */
export function isDecorativeMedia( state: State, clientId: string ) {
	const blockType = getBlockType( getName( state, clientId ) );
	const children = getChildren( state, clientId );
	return (
		blockType?.category === 'media' &&
		! blockType.allowedBlocks?.length &&
		children.length > 0 &&
		! children.some( ( id ) => marksContentArea( state, id ) )
	);
}

/**
 * Returns the repeated items of a container: two or more filled containers of
 * the same type that a row, a stack, or a grid lays out, such as cards.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the container.
 * @return Client IDs of the items.
 */
export function getContentItems( state: State, clientId: string ): string[] {
	const layout = state.blocks.attributes.get( clientId )?.layout as
		{ type?: string } | undefined;
	const layoutType =
		layout?.type ??
		getBlockSupport( getName( state, clientId ), [
			'layout',
			'default',
			'type',
		] );
	if ( layoutType !== 'flex' && layoutType !== 'grid' ) {
		return [];
	}

	const containers = getChildren( state, clientId ).filter( ( id ) =>
		isFilledContainer( state, id )
	);
	const items = containers.filter(
		( id ) => getName( state, id ) === getName( state, containers[ 0 ] )
	);
	return items.length > 1 && isWithinOpenPattern( state, clientId )
		? items
		: [];
}

/**
 * Whether a container has repeated items.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the container.
 * @return Whether there are items.
 */
export function hasContentItems( state: State, clientId: string ) {
	return getContentItems( state, clientId ).length > 0;
}

/**
 * Whether a block is one of the repeated items of its container.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block is an item.
 */
export function isContentItem( state: State, clientId: string ) {
	const parent = state.blocks.parents.get( clientId );
	return !! parent && getContentItems( state, parent ).includes( clientId );
}

/**
 * Whether a block can be put into a container as another one of its items.
 *
 * @param state        Block editor state.
 * @param blockName    Name of the block.
 * @param rootClientId Client ID of the container.
 * @return Whether the container has items of that type.
 */
export function acceptsContentItem(
	state: State,
	blockName: string,
	rootClientId?: string | null
) {
	const [ item ] = rootClientId ? getContentItems( state, rootClientId ) : [];
	return !! item && getName( state, item ) === blockName;
}

/**
 * Whether a block that has no content itself can be put into a container: a
 * separator into a content area, or another item next to the others.
 *
 * @param state        Block editor state.
 * @param blockName    Name of the block.
 * @param rootClientId Client ID of the container.
 * @return Whether the container accepts the block.
 */
export function acceptsLayoutBlock(
	state: State,
	blockName: string,
	rootClientId?: string | null
) {
	return (
		acceptsContentItem( state, blockName, rootClientId ) ||
		( blockName === DIVIDER_BLOCK &&
			!! rootClientId &&
			isContentArea( state, rootClientId ) )
	);
}

/**
 * Whether people can move and remove a block that has no content itself.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block is an item, or a separator in a content area.
 */
export function isMovableLayoutBlock( state: State, clientId: string ) {
	const parent = state.blocks.parents.get( clientId );
	return (
		isContentItem( state, clientId ) ||
		( getName( state, clientId ) === DIVIDER_BLOCK &&
			!! parent &&
			isContentArea( state, parent ) )
	);
}

/**
 * Whether a block that has no content itself can be selected in Write mode.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block is open.
 */
export function isOpenLayoutBlock( state: State, clientId: string ) {
	return (
		isContentArea( state, clientId ) ||
		hasContentItems( state, clientId ) ||
		isMovableLayoutBlock( state, clientId )
	);
}

/**
 * Whether a content area would close if a block was removed from it. The last
 * text stays, so that nobody ends up with a container they cannot fill again.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block keeps its container open.
 */
export function isLastOfContentArea( state: State, clientId: string ) {
	const parent = state.blocks.parents.get( clientId );
	if ( ! parent || ! isContentArea( state, parent ) ) {
		return false;
	}
	const markers = getChildren( state, parent ).filter( ( id ) =>
		marksContentArea( state, id )
	);
	return markers.length === 1 && markers[ 0 ] === clientId;
}

/**
 * Returns the block from which on the editing modes can be different, after the
 * children of a container changed. That can open or close the container, and
 * the containers next to it, because they are items together.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the container.
 * @return Client ID of the block, or undefined outside of patterns.
 */
export function getContentAreaScope( state: State, clientId?: string ) {
	if ( ! clientId || ! isWithinOpenPattern( state, clientId ) ) {
		return undefined;
	}
	const parent = state.blocks.parents.get( clientId );
	return parent && isWithinOpenPattern( state, parent ) ? parent : clientId;
}
