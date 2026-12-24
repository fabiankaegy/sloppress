/**
 * Content of an instance that its pattern has no place for anymore, because the pattern
 * renamed or removed a block. It is still saved, but it does not show.
 */
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { getOverridableBlocks, getSlots, parseSlots } from './instance';
import type { Overrides, Slot } from './instance';
import type { BlockAttributes } from './types';
import { unlock } from '../lock-unlock';

const { getSlotDefinition, getSlotLimits, isBlockAllowedInSlot } = unlock(
	blockEditorPrivateApis
) as {
	getSlotDefinition: (
		metadata: unknown
	) => { name: string; slot: Slot } | undefined;
	getSlotLimits: ( slot: Slot ) => { min: number; max: number };
	isBlockAllowedInSlot: (
		slot: Slot,
		blockName: string,
		ref?: unknown
	) => boolean;
};

export interface LostContent {
	/** The attribute that has it. */
	type: 'slots' | 'content';
	/** Name that the slot, or the block with the overrides, had. */
	name: string;
	/** The blocks that are in the slot. */
	blocks: Block[];
	/** The overrides of the block. */
	overrides: Record< string, unknown >;
	/** The one place that is still free and that it fits in, if there is only one. */
	target?: string;
}

const getOnly = ( names: string[] ) =>
	names.length === 1 ? names[ 0 ] : undefined;

function getSlotDefinitions( blocks: Block[] ): Array< {
	name: string;
	slot: Slot;
} > {
	return blocks.flatMap(
		( { attributes, innerBlocks } ) =>
			getSlotDefinition( attributes.metadata ) ??
			getSlotDefinitions( innerBlocks )
	);
}

/**
 * Finds the content that does not show.
 *
 * @param patternBlocks      Blocks of the pattern.
 * @param blocks             Blocks of the instance. Their slots know all that they accept.
 * @param attributes         Attributes of the instance.
 *
 * @param attributes.content
 * @param attributes.slots
 * @return The content, and where it could go instead.
 */
export function getLostContent(
	patternBlocks: Block[],
	blocks: Block[],
	{ content = {}, slots }: BlockAttributes
): LostContent[] {
	const instanceSlots = parseSlots( slots );
	const instanceOverrides = Object.entries( content as Overrides );
	const patternSlots = getSlots( patternBlocks );
	const freeSlots = getSlotDefinitions( blocks ).filter(
		( { name } ) => ! instanceSlots[ name ]
	);
	const overridable = getOverridableBlocks( patternBlocks );
	const names = overridable.map( ( { name } ) => name );

	return [
		...Object.entries( instanceSlots )
			.filter(
				( [ name, items ] ) => items.length && ! patternSlots[ name ]
			)
			.map( ( [ name, items ] ) => ( {
				type: 'slots' as const,
				name,
				blocks: items,
				overrides: {},
				target: getOnly(
					freeSlots
						.filter(
							( { slot } ) =>
								items.length <= getSlotLimits( slot ).max &&
								items.every( ( item ) =>
									isBlockAllowedInSlot(
										slot,
										item.name,
										item.attributes.ref
									)
								)
						)
						.map( ( free ) => free.name )
				),
			} ) ),
		...instanceOverrides
			.filter(
				( [ name, overrides ] ) =>
					! names.includes( name ) &&
					Object.values( overrides ?? {} ).some( Boolean )
			)
			.map( ( [ name, overrides ] ) => ( {
				type: 'content' as const,
				name,
				blocks: [],
				overrides,
				target: getOnly(
					overridable
						.filter(
							( free ) =>
								! content[ free.name ] &&
								Object.keys( overrides ).every(
									( key ) =>
										getBlockType( free.block.name )
											?.attributes[ key ]
								)
						)
						.map( ( free ) => free.name )
				),
			} ) ),
	];
}
