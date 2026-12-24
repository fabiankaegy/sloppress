import { getBlockType } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { BlockAttributes, State } from './types';

const SLOT_TYPES = [ 'free', 'repeat' ];

/**
 * A slot, as the `metadata` of a container defines it. Without a list, a `free` slot
 * accepts everything, and a `repeat` slot what its first block is in the pattern.
 */
export interface PatternSlot {
	/** With `repeat`, the blocks are items of the same kind, which `min` and `max` count. */
	type: 'free' | 'repeat';
	/** Name of the slot, if it is not the name of the block. */
	name?: string;
	/** Block names. */
	allowedBlocks?: string[];
	/** Names of synced patterns. */
	allowedPatterns?: string[];
	/** The fewest items. The default is 1. */
	min?: number;
	/** The most items. There is no limit by default. */
	max?: number;
	/** Whether the slot can be empty, whatever `min` is. The site then leaves out the container. */
	optional?: boolean;
	/** Whether the blocks in the slot keep their design controls in Write mode. */
	design?: boolean;
	/** The block that gets added. It comes from the pattern, and is not saved. */
	item?: Pick< Block, 'name' | 'attributes' | 'innerBlocks' >;
}

/**
 * Returns the slot that the `metadata` of a block defines.
 *
 * The format has more types, for changes that are not possible here. Such a block is not
 * a slot, because opening it would allow more than its author wants.
 *
 * @param metadata The `metadata` attribute.
 *
 * @return The slot with its name, or `undefined` if there is none.
 */
export function getSlotDefinition( metadata: unknown ) {
	const { name: blockName, slot } = ( metadata ?? {} ) as {
		name?: string;
		slot?: PatternSlot;
	};
	const name = slot?.name || blockName;
	return slot && name && SLOT_TYPES.includes( slot.type )
		? { name, slot }
		: undefined;
}

/**
 * Returns how many items a slot can have.
 *
 * @param slot The slot.
 *
 * @return The limits.
 */
export function getSlotLimits( slot: PatternSlot ) {
	return slot.type === 'repeat'
		? { min: slot.min ?? 1, max: slot.max ?? Infinity }
		: { min: 0, max: Infinity };
}

const isPatternInstance = ( state: State, clientId: string ) =>
	state.blocks.byClientId.get( clientId )?.name === 'core/block';

const getDefinedSlot = ( state: State, clientId: string ) =>
	getSlotDefinition(
		(
			state.blocks.attributes.get( clientId ) as
				BlockAttributes | undefined
		 )?.metadata
	)?.slot;

/**
 * Returns what a block accepts as a slot, if it is a container that an instance of a
 * synced pattern can fill with its own blocks.
 *
 * It is not a slot while the pattern itself is edited, and not when the instance is a
 * fixed part of another pattern.
 *
 * @param state    Editor state.
 * @param clientId Client ID of the container.
 *
 * @return What the slot accepts, or `undefined` if the block is not a slot.
 */
export function getPatternSlot(
	state: State,
	clientId: string
): PatternSlot | undefined {
	const slot = getDefinedSlot( state, clientId );
	if ( ! slot ) {
		return undefined;
	}

	let current = state.blocks.parents.get( clientId );
	while ( current ) {
		if ( isPatternInstance( state, current ) ) {
			return isPartOfPattern( state, current ) ? undefined : slot;
		}
		// Whatever is in a slot belongs to the instance, so it has no slots itself.
		if ( getDefinedSlot( state, current ) ) {
			return undefined;
		}
		current = state.blocks.parents.get( current );
	}
	return undefined;
}

/**
 * Returns the ancestors of a block, closest first. It stops at a slot, because a block
 * in a slot does not belong to the pattern around it.
 *
 * @param state    Editor state.
 * @param clientId Client ID of the block.
 *
 * @return Client IDs of the ancestors, without the slot.
 */
export function getParentsWithinSlot( state: State, clientId: string ) {
	const parents: string[] = [];
	let current = state.blocks.parents.get( clientId );
	while ( current && ! getPatternSlot( state, current ) ) {
		parents.push( current );
		current = state.blocks.parents.get( current );
	}
	return parents;
}

/**
 * Returns whether Write mode only opens the content of a block, because it is in a slot
 * that leaves the design to the pattern. Instances of patterns are not affected, because
 * they only have the options that their pattern offers.
 *
 * @param state    Editor state.
 * @param clientId Client ID of the block.
 *
 * @return Whether the design of the block is closed in Write mode.
 */
export function isContentOfSlot( state: State, clientId: string ): boolean {
	const blocks = [ clientId, ...getParentsWithinSlot( state, clientId ) ];
	if ( blocks.some( ( block ) => isPatternInstance( state, block ) ) ) {
		return false;
	}
	const slotClientId = state.blocks.parents.get( blocks.at( -1 )! );
	const slot = slotClientId && getPatternSlot( state, slotClientId );
	return !! slot && ! slot.design;
}

/**
 * Returns whether a synced pattern contains the block, other than in a slot.
 *
 * @param state    Editor state.
 * @param clientId Client ID of the block.
 *
 * @return Whether the block is part of a pattern.
 */
export function isPartOfPattern( state: State, clientId: string ): boolean {
	return getParentsWithinSlot( state, clientId ).some( ( parent ) =>
		isPatternInstance( state, parent )
	);
}

/**
 * Returns the `ref` of an instance of a pattern.
 *
 * @param patternName Name of a synced pattern.
 *
 * @return The name, or the ID if the pattern was created in the editor.
 */
export function getPatternRef( patternName: string ) {
	const [ , id ] = patternName.match( /^core\/block\/(\d+)$/ ) ?? [];
	return id ? Number( id ) : patternName;
}

/**
 * Returns whether a slot accepts a block.
 *
 * @param slot      What the slot accepts.
 * @param blockName Name of the block type.
 * @param ref       The pattern, if the block is an instance of one. Without it, one pattern
 *                  that the slot accepts is enough.
 *
 * @return Whether the block is allowed.
 */
export function isBlockAllowedInSlot(
	slot: PatternSlot,
	blockName: string,
	ref?: unknown
) {
	if ( ! slot.allowedBlocks && ! slot.allowedPatterns ) {
		return true;
	}
	return blockName === 'core/block'
		? !! slot.allowedPatterns?.some(
				( name ) => ref === undefined || getPatternRef( name ) === ref
			)
		: !! slot.allowedBlocks?.includes( blockName );
}

/**
 * Returns whether a container can have more or fewer blocks. Only a slot has limits.
 *
 * The pattern can change its limits later, so an instance can be outside of them. Changes
 * that bring it closer to them are always possible.
 *
 * @param state        Editor state.
 * @param rootClientId Client ID of the container.
 * @param change       How many blocks it gets. A negative number removes blocks.
 *
 * @return Whether the change is possible.
 */
export function canChangeSlotCount(
	state: State,
	rootClientId: string | null | undefined,
	change: number
) {
	const slot =
		rootClientId && change
			? getPatternSlot( state, rootClientId )
			: undefined;
	if ( ! slot ) {
		return true;
	}
	const { min, max } = getSlotLimits( slot );
	const count =
		( state.blocks.order.get( rootClientId! )?.length ?? 0 ) + change;
	return change > 0
		? count <= max
		: count >= min || ( !! slot.optional && count === 0 );
}

/**
 * Returns the first of some blocks that a container does not accept because it is a slot.
 *
 * @param state        Editor state.
 * @param rootClientId Client ID of the container.
 * @param blocks       The blocks, or client IDs of blocks in the editor.
 *
 * @return Name of the block type, or `undefined` if the slot accepts all of them.
 */
export function getBlockRefusedBySlot(
	state: State,
	rootClientId: string | null | undefined,
	blocks: Array< string | Pick< Block, 'name' | 'attributes' > >
) {
	const slot = rootClientId && getPatternSlot( state, rootClientId );
	if ( ! slot ) {
		return undefined;
	}
	for ( const block of blocks ) {
		const { name, attributes } =
			typeof block === 'string'
				? {
						name: state.blocks.byClientId.get( block )?.name,
						attributes: state.blocks.attributes.get( block ) as
							BlockAttributes | undefined,
					}
				: block;
		if ( name && ! isBlockAllowedInSlot( slot, name, attributes?.ref ) ) {
			return name;
		}
	}
	return undefined;
}

/**
 * Returns why a change to a slot is not possible, for the people who try it.
 *
 * @param state        Editor state.
 * @param rootClientId Client ID of the container.
 * @param change       How many blocks it gets. A negative number removes blocks.
 * @param blocks       The new blocks, or client IDs of blocks in the editor.
 *
 * @return The message, or `undefined` if the slot is not the reason.
 */
export function getSlotMessage(
	state: State,
	rootClientId: string | null | undefined,
	change: number,
	blocks: Array< string | Pick< Block, 'name' | 'attributes' > > = []
) {
	const refused = getBlockRefusedBySlot( state, rootClientId, blocks );
	if ( ! refused && canChangeSlotCount( state, rootClientId, change ) ) {
		return undefined;
	}
	const { name, slot } = getSlotDefinition(
		(
			state.blocks.attributes.get( rootClientId! ) as
				BlockAttributes | undefined
		 )?.metadata
	)!;
	if ( refused === 'core/block' ) {
		return sprintf(
			/* translators: %s: Name of an area in a pattern, for example "Members". */
			__( '“%s” does not accept this pattern.' ),
			name
		);
	}
	if ( refused ) {
		return sprintf(
			/* translators: 1: Name of an area in a pattern, for example "Members". 2: Name of a block, for example "Image". */
			__( '“%1$s” does not accept the block “%2$s”.' ),
			name,
			getBlockType( refused )?.title ?? refused
		);
	}
	const { min, max } = getSlotLimits( slot );
	if ( change < 0 && slot.optional ) {
		return sprintf(
			/* translators: 1: Name of an area in a pattern. 2: Number of items. */
			_n(
				'“%1$s” needs at least %2$d item, or none.',
				'“%1$s” needs at least %2$d items, or none.',
				min
			),
			name,
			min
		);
	}
	return change > 0
		? sprintf(
				/* translators: 1: Name of an area in a pattern. 2: Number of items. */
				_n(
					'“%1$s” can have %2$d item at most.',
					'“%1$s” can have %2$d items at most.',
					max
				),
				name,
				max
			)
		: sprintf(
				/* translators: 1: Name of an area in a pattern. 2: Number of items. */
				_n(
					'“%1$s” needs at least %2$d item.',
					'“%1$s” needs at least %2$d items.',
					min
				),
				name,
				min
			);
}
