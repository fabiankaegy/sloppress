/**
 * Options that a slot sets for all synced patterns in it.
 */
import {
	privateApis as blockEditorPrivateApis,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import type { Block } from '@wordpress/blocks';
import type { select as globalSelect } from '@wordpress/data';
import { findPattern, getPatternOptions, getSharedNames } from './instance';
import type { PatternOption, SharedOptions, Slot, Slots } from './instance';
import { unlock } from '../lock-unlock';

const { getSlotDefinition } = unlock( blockEditorPrivateApis ) as {
	getSlotDefinition: (
		metadata: unknown
	) => { name: string; slot: Slot } | undefined;
};

type Select = typeof globalSelect;
type Ref = string | number;

/** A slot that sets options, and the patterns that are in it. */
export interface SharingSlot {
	names: string[];
	refs: Ref[];
	/** What the options are by default. */
	defaults?: SharedOptions;
}

const getRefs = ( blocks: Block[] ): Ref[] =>
	blocks.flatMap( ( { name, attributes, innerBlocks } ) =>
		name === 'core/block'
			? ( ( attributes.ref as Ref | undefined ) ?? [] )
			: getRefs( innerBlocks )
	);

/**
 * Finds the slots of a pattern that set options for the patterns in them.
 *
 * @param patternBlocks Blocks of the pattern.
 * @param slots         Blocks of the instance.
 *
 * @return The slots.
 */
export function getSharingSlots(
	patternBlocks: Block[],
	slots: Slots
): SharingSlot[] {
	return patternBlocks.flatMap( ( { attributes, innerBlocks } ) => {
		const definition = getSlotDefinition( attributes.metadata );
		if ( ! definition ) {
			return getSharingSlots( innerBlocks, slots );
		}
		const names = getSharedNames( definition.slot );
		if ( ! names.length ) {
			return [];
		}
		return {
			names,
			refs: [
				...new Set(
					getRefs( [
						...( slots[ definition.name ] ?? [] ),
						...innerBlocks,
					] )
				),
			],
			defaults: findPattern( innerBlocks )?.attributes.options as
				SharedOptions | undefined,
		};
	} );
}

/**
 * Adds the options that slots set for the patterns in them to the ones of the pattern.
 *
 * @param options       Options of the pattern. One with the same name has the choices already.
 * @param slots         The slots.
 * @param patternBlocks Blocks of the patterns that are in the slots, by ID or slug.
 *
 * @return All options that an instance has.
 */
export function addSharedOptions(
	options: PatternOption[],
	slots: SharingSlot[],
	patternBlocks: Map< Ref, Block[] >
): PatternOption[] {
	const all = [ ...options ];
	for ( const { names, refs, defaults } of slots ) {
		const available = refs.flatMap( ( ref ) =>
			getPatternOptions( patternBlocks.get( ref ) ?? [] )
		);
		for ( const name of names ) {
			const same = available.filter( ( option ) => option.name === name );
			if ( ! same.length || all.some( ( o ) => o.name === name ) ) {
				continue;
			}
			const choices = same.flatMap( ( option ) => option.choices );
			all.push( {
				...same[ 0 ],
				choices: choices.filter(
					( { value }, index ) =>
						index ===
						choices.findIndex( ( c ) => c.value === value )
				),
				isColor: same.every( ( { isColor } ) => isColor ),
				defaultValue: defaults?.[ name ] ?? same[ 0 ].defaultValue,
			} );
		}
	}
	return all;
}

/**
 * Returns the closest slot around a block.
 *
 * @param select   The function that `useSelect` passes on.
 * @param clientId Client ID of the block.
 *
 * @return The name of the slot, the options it sets, and the instance that has the slot, or
 *         `undefined` if the block is not in a slot.
 */
export function getParentSlot( select: Select, clientId: string ) {
	const { getBlockRootClientId, getBlockName, getBlockAttributes } =
		select( blockEditorStore );
	let slot: { name: string; sharedOptions?: SharedOptions } | undefined;
	let current = getBlockRootClientId( clientId );
	while ( current ) {
		if ( getBlockName( current ) === 'core/block' ) {
			return slot && { ...slot, instanceId: current };
		}
		const definition: ReturnType< typeof getSlotDefinition > =
			getSlotDefinition( getBlockAttributes( current )?.metadata );
		if ( definition && ! slot ) {
			const { sharedOptions } = definition.slot;
			slot = {
				name: definition.name,
				// While the pattern itself is edited, these are only the names.
				sharedOptions: Array.isArray( sharedOptions )
					? undefined
					: sharedOptions,
			};
		}
		current = getBlockRootClientId( current );
	}
	return undefined;
}

/**
 * Returns the instance that stores an option. It is another one around it, if the option is
 * the same for all patterns in its slot.
 *
 * @param select   The function that `useSelect` passes on.
 * @param clientId Client ID of the instance.
 * @param name     Name of the option.
 *
 * @return Client ID of the instance.
 */
export function getOptionOwner(
	select: Select,
	clientId: string,
	name: string
): string {
	const slot = getParentSlot( select, clientId );
	return slot?.sharedOptions && name in slot.sharedOptions
		? getOptionOwner( select, slot.instanceId, name )
		: clientId;
}
