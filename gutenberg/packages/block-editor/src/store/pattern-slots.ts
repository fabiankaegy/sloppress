import type { BlockAttributes, State } from './types';

/**
 * What a slot accepts. `true` accepts everything, and so does an empty object.
 * With one of the lists, only what is in the lists is accepted.
 */
export type PatternSlot =
	| true
	| {
			/** Block names. */
			allowedBlocks?: string[];
			/** Names of synced patterns. */
			allowedPatterns?: string[];
	  };

const isPatternInstance = ( state: State, clientId: string ) =>
	state.blocks.byClientId.get( clientId )?.name === 'core/block';

const getDefinedSlot = ( state: State, clientId: string ) => {
	const metadata = (
		state.blocks.attributes.get( clientId ) as BlockAttributes | undefined
	 )?.metadata as { name?: string; slot?: PatternSlot | false } | undefined;
	return metadata?.name && metadata.slot ? metadata.slot : undefined;
};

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
 * Returns whether a slot accepts a type of block.
 *
 * @param slot      What the slot accepts.
 * @param blockName Name of the block type.
 *
 * @return Whether the block type is allowed.
 */
export function isBlockAllowedInSlot( slot: PatternSlot, blockName: string ) {
	if ( slot === true || ( ! slot.allowedBlocks && ! slot.allowedPatterns ) ) {
		return true;
	}
	return blockName === 'core/block'
		? !! slot.allowedPatterns?.length
		: !! slot.allowedBlocks?.includes( blockName );
}
