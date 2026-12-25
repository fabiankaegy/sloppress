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
	hasBlockSupport,
	privateApis as blocksPrivateApis,
} from '@wordpress/blocks';
import { unlock } from '../lock-unlock';
import { getPatternSlot } from './pattern-slots';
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
 * Whether Write mode treats a block as an unsynced pattern. Everything that
 * depends on patterns asks this, so a new kind of pattern only belongs here.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block is the root of an unsynced pattern.
 */
export function isPatternRoot( state: State, clientId: string ) {
	return !! state.blocks.attributes.get( clientId )?.metadata?.patternName;
}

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
	// Blocks in a slot do not belong to the synced pattern around it.
	while ( current && ! getPatternSlot( state, current ) ) {
		if (
			state.blockListSettings.get( current )?.templateLock ===
				'contentOnly' ||
			SYNCED_BLOCKS.includes( getName( state, current ) )
		) {
			return false;
		}
		if ( isPatternRoot( state, current ) ) {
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
 * Whether a block is a container for layout that has nothing in it.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block is an empty layout container.
 */
function isEmptyContainer( state: State, clientId: string ) {
	const name = getName( state, clientId );
	return (
		! isContentBlock( name ) &&
		! SYNCED_BLOCKS.includes( name ) &&
		! getChildren( state, clientId ).length &&
		hasBlockSupport( name, 'layout' )
	);
}

/**
 * Whether a layout container accepts any content block: there already is text,
 * a list, or buttons directly in it, or somebody removed everything from it.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the container.
 * @return Whether the container is a content area.
 */
export function isContentArea( state: State, clientId: string ) {
	return (
		( isEmptyContainer( state, clientId ) ||
			( isFilledContainer( state, clientId ) &&
				getChildren( state, clientId ).some( ( id ) =>
					marksContentArea( state, id )
				) ) ) &&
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
 * Whether a container lays its blocks out in a row, a stack, or a grid.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the container.
 * @return The type of the layout, or undefined if the blocks just follow each other.
 */
export function getArrangement( state: State, clientId: string ) {
	const layout = state.blocks.attributes.get( clientId )?.layout as
		{ type?: string } | undefined;
	const type =
		layout?.type ??
		getBlockSupport( getName( state, clientId ), [
			'layout',
			'default',
			'type',
		] );
	return type === 'flex' || type === 'grid' ? type : undefined;
}

const getFilledContainers = ( state: State, clientId: string ) =>
	getChildren( state, clientId ).filter( ( id ) =>
		isFilledContainer( state, id )
	);

/**
 * Returns the type of the first content in a container.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the container.
 * @return Name of the block.
 */
function getFirstContent( state: State, clientId: string ): string | undefined {
	for ( const id of getChildren( state, clientId ) ) {
		const name = getName( state, id );
		const content = isContentBlock( name )
			? name
			: getFirstContent( state, id );
		if ( content ) {
			return content;
		}
	}
	return undefined;
}

/**
 * Whether two containers have the same containers in them, all the way down.
 * What people wrote into them does not matter.
 *
 * @param state Block editor state.
 * @param a     Client ID of a container.
 * @param b     Client ID of the other container.
 * @return Whether the layout is the same.
 */
function hasSameLayout( state: State, a: string, b: string ): boolean {
	const others = getFilledContainers( state, b );
	const containers = getFilledContainers( state, a );
	return (
		getName( state, a ) === getName( state, b ) &&
		containers.length === others.length &&
		containers.every( ( id, index ) =>
			hasSameLayout( state, id, others[ index ] )
		)
	);
}

/**
 * Whether two containers next to each other are of the same kind. Two columns
 * with a picture and a text are a layout, and not two of the same thing. Below
 * each other, there also are sections, so everything has to match there.
 *
 * @param state      Block editor state.
 * @param a          Client ID of a container.
 * @param b          Client ID of the other container.
 * @param isArranged Whether they are in a row, a stack, or a grid.
 * @return Whether the containers are similar.
 */
export function isSimilar(
	state: State,
	a: string,
	b: string,
	isArranged: boolean
) {
	if ( ! isArranged ) {
		return (
			hasSameLayout( state, a, b ) &&
			getFirstContent( state, a ) === getFirstContent( state, b )
		);
	}
	const names = getChildren( state, b ).map( ( id ) => getName( state, id ) );
	return (
		getName( state, a ) === getName( state, b ) &&
		getChildren( state, a ).some( ( id ) =>
			names.includes( getName( state, id ) )
		)
	);
}

function getSimilarContainers( state: State, clientId: string ): string[] {
	const containers = getFilledContainers( state, clientId );
	const arrangement = getArrangement( state, clientId );
	if (
		containers.length === 1 &&
		getChildren( state, clientId ).length === 1
	) {
		// The last card of a grid is still a card, so that people can add more.
		const isCard =
			arrangement === 'grid' ||
			getBlockType( getName( state, clientId ) )?.allowedBlocks?.includes(
				getName( state, containers[ 0 ] )
			);
		return isCard ? containers : [];
	}
	return containers.filter( ( id ) =>
		containers.some(
			( other ) =>
				other !== id && isSimilar( state, id, other, !! arrangement )
		)
	);
}

/**
 * Returns the repeated items of a container, such as cards, or the rows of a
 * schedule. Columns inside of a card are its layout, and not items again.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the container.
 * @return Client IDs of the items.
 */
export function getContentItems( state: State, clientId: string ): string[] {
	const items = getSimilarContainers( state, clientId );
	if ( ! items.length || ! isWithinOpenPattern( state, clientId ) ) {
		return [];
	}
	if ( ! getArrangement( state, clientId ) ) {
		return items;
	}
	let child = clientId;
	let parent = state.blocks.parents.get( child );
	while ( parent ) {
		if (
			getArrangement( state, parent ) &&
			getSimilarContainers( state, parent ).includes( child )
		) {
			return [];
		}
		child = parent;
		parent = state.blocks.parents.get( child );
	}
	return items;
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
 * Whether a block is a separator in a content area.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block is an open separator.
 */
function isOpenDivider( state: State, clientId: string ) {
	const parent = state.blocks.parents.get( clientId );
	return (
		getName( state, clientId ) === DIVIDER_BLOCK &&
		!! parent &&
		isContentArea( state, parent )
	);
}

/**
 * Whether people can move and remove a block of an open pattern: its content,
 * its items, separators, and containers that they emptied, but not the layout
 * around the content.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether the block can be moved and removed.
 */
export function canArrangeBlock( state: State, clientId: string ) {
	return (
		isContentBlock( getName( state, clientId ) ) ||
		isContentItem( state, clientId ) ||
		isOpenDivider( state, clientId ) ||
		isEmptyContainer( state, clientId )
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
		isContentItem( state, clientId ) ||
		isOpenDivider( state, clientId )
	);
}

/**
 * Returns the outermost pattern around a container. A change in the container
 * can open or close any other container of that pattern.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the container.
 * @return Client ID of the pattern, or undefined outside of open patterns.
 */
export function getContentAreaScope( state: State, clientId?: string ) {
	if ( ! clientId || ! isWithinOpenPattern( state, clientId ) ) {
		return undefined;
	}
	let scope = clientId;
	let current: string | undefined = clientId;
	while ( current ) {
		if ( isPatternRoot( state, current ) ) {
			scope = current;
		}
		current = state.blocks.parents.get( current );
	}
	return scope;
}
