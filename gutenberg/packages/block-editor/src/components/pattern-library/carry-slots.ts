import { parse, serialize } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { getSlotDefinition } from '../../store/pattern-slots';

const getSlotName = ( { attributes }: Block ) =>
	getSlotDefinition( attributes.metadata )?.name;

const getSlotNames = ( blocks: Block[] ): string[] =>
	blocks.flatMap(
		( block ) => getSlotName( block ) ?? getSlotNames( block.innerBlocks )
	);

/**
 * Empties the slots with these names.
 *
 * @param blocks The blocks, with everything in them.
 * @param names  Names of slots.
 */
const emptySlots = ( blocks: Block[], names: string[] ): Block[] =>
	blocks.map( ( block ) => ( {
		...block,
		innerBlocks: names.includes( getSlotName( block ) ?? '' )
			? []
			: emptySlots( block.innerBlocks, names ),
	} ) );

/**
 * Moves the slots that an instance has filled into another synced pattern, as a
 * whole. A slot goes to the one with the same name.
 *
 * @param slots What the instance stores for its slots.
 * @param from  The current blocks.
 * @param to    The blocks of the new pattern.
 *
 * @return The slots for the new instance, and the blocks of both without what is
 *         in them, because that has its place already.
 */
export function carrySlots(
	slots: string | undefined,
	from: Block[],
	to: Block[]
) {
	const names = slots ? getSlotNames( to ) : [];
	const carried = names.length
		? parse( slots! ).filter(
				( { name, attributes } ) =>
					name === 'core/slot' &&
					names.includes( attributes.name as string )
			)
		: [];
	if ( ! carried.length ) {
		return { from, to };
	}
	const carriedNames = carried.map(
		( { attributes } ) => attributes.name as string
	);
	return {
		slots: serialize( carried ),
		from: emptySlots( from, carriedNames ),
		to: emptySlots( to, carriedNames ),
	};
}
