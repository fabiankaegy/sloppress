/**
 * Options and slots of synced patterns.
 *
 * Both are defined on blocks in the pattern, in their `metadata`. The server does the
 * same in `src/wp-includes/pattern-instances.php`, which also explains what they are.
 */
import { createBlock, parse, serialize } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { privateApis as patternsPrivateApis } from '@wordpress/patterns';
import { unlock } from '../lock-unlock';

const { applyChanges } = unlock( patternsPrivateApis ) as {
	applyChanges: (
		attributes: Record< string, unknown >,
		changes: Record< string, unknown >
	) => Record< string, unknown >;
};

export interface Slot {
	type: 'free' | 'repeat';
	allowedBlocks?: string[];
	allowedPatterns?: string[];
	/** Names of pattern categories. All synced patterns in them are allowed. */
	allowedPatternCategories?: string[];
	min?: number;
	max?: number;
	optional?: boolean;
	/**
	 * Options that all synced patterns in the slot have in common. In an instance, it is
	 * their values by name, for the ones in the slot to read.
	 */
	sharedOptions?: string[] | SharedOptions;
}

/** Values of options, by name. Without a value, it is the default of the pattern. */
export type SharedOptions = Record< string, string | undefined >;

const { getSlotDefinition, getSlotLimits } = unlock(
	blockEditorPrivateApis
) as {
	getSlotDefinition: (
		metadata: unknown
	) => { name: string; slot: Slot } | undefined;
	getSlotLimits: ( slot: Slot ) => { min: number; max: number };
};

interface Choice {
	value: string;
	label?: string;
	/** Attributes of the block to change. `null` removes one, and objects are merged. */
	attributes?: Record< string, unknown >;
	/** Whether the block is left out. */
	hidden?: boolean;
}

interface Metadata {
	options?: Record< string, { label?: string; choices?: Choice[] } >;
}

export interface PatternOption {
	name: string;
	label: string;
	choices: Array< {
		value: string;
		label: string;
		/** Whether the choice leaves out a block. */
		hides: boolean;
		/** Slug of the background color that the choice sets, or keeps. */
		color?: string;
	} >;
	/** Whether the choices change nothing but colors. */
	isColor: boolean;
	/** The value to use when there is none, if it is not the first choice. */
	defaultValue?: string;
}

interface Pattern {
	name: string;
	categories?: unknown[];
}

/** Blocks by the name of their slot. */
export type Slots = Record< string, Block[] >;

const COLOR_ATTRIBUTES = [ 'backgroundColor', 'textColor' ];

const getMetadata = ( block: Block ) =>
	( block.attributes.metadata ?? {} ) as Metadata;

function getBlockOptions( block: Block ) {
	return Object.entries( getMetadata( block ).options ?? {} ).filter(
		( [ , option ] ) => option?.choices?.length
	) as Array< [ string, { label?: string; choices: Choice[] } ] >;
}

const getSlotName = ( block: Block ) =>
	getSlotDefinition( block.attributes.metadata )?.name;

const getSlot = ( block: Block ) =>
	getSlotDefinition( block.attributes.metadata )?.slot;

/**
 * Returns the options that a slot sets for the synced patterns in it.
 *
 * @param slot The slot, as the pattern defines it.
 *
 * @return Their names.
 */
export const getSharedNames = ( slot: Slot ) =>
	Array.isArray( slot.sharedOptions )
		? slot.sharedOptions.filter( ( name ) => typeof name === 'string' )
		: [];

export const findPattern = ( blocks: Block[] ) =>
	blocks.find( ( { name } ) => name === 'core/block' );

/**
 * Completes the definition of a slot with what only the pattern knows, for the editor. The
 * instance can have other blocks in the slot, or none. None of it is saved.
 *
 * - The patterns in the categories that it accepts.
 * - For repeated items without a list, what an item is: the first block that the pattern has
 *   in there.
 * - The values of the options that all patterns in the slot share. By default, they are like
 *   the first pattern in there.
 *
 * @param block    The container, as it is in the pattern.
 * @param values   Values of options, by name.
 * @param patterns All patterns, if a slot accepts categories.
 *
 * @return The attributes of the container.
 */
function getSlotAttributes(
	block: Block,
	values: SharedOptions,
	patterns: Pattern[] = []
) {
	const { attributes, innerBlocks } = block;
	const [ item ] = innerBlocks;
	const slot = getSlot( block )!;
	const sharedNames = getSharedNames( slot );
	const additions: Partial< Slot > & { item?: Block } = {};

	const categories = slot.allowedPatternCategories;
	if ( Array.isArray( categories ) ) {
		additions.allowedPatterns = [
			...( slot.allowedPatterns ?? [] ),
			...patterns
				.filter( ( pattern ) =>
					pattern.categories?.some( ( category ) =>
						categories.includes( category as string )
					)
				)
				.map( ( { name } ) => name ),
		];
	} else if (
		slot.type === 'repeat' &&
		! slot.allowedBlocks &&
		! slot.allowedPatterns &&
		item
	) {
		const { ref } = item.attributes;
		if ( item.name === 'core/block' ) {
			additions.allowedPatterns = [
				typeof ref === 'number'
					? `core/block/${ ref }`
					: ( ref as string ),
			];
		} else {
			additions.allowedBlocks = [ item.name ];
			additions.item = item;
		}
	}
	if ( sharedNames.length ) {
		const defaults = findPattern( innerBlocks )?.attributes.options as
			SharedOptions | undefined;
		additions.sharedOptions = Object.fromEntries(
			sharedNames.map( ( name ) => [
				name,
				values[ name ] ?? defaults?.[ name ],
			] )
		);
	}

	return Object.keys( additions ).length
		? {
				...attributes,
				metadata: {
					...( attributes.metadata as object ),
					slot: { ...slot, ...additions },
				},
			}
		: attributes;
}

/**
 * Returns whether a slot of a pattern accepts pattern categories.
 *
 * @param blocks Blocks of the pattern.
 */
export const hasPatternCategories = ( blocks: Block[] ): boolean =>
	blocks.some( ( block ) => {
		const slot = getSlot( block );
		return slot
			? Array.isArray( slot.allowedPatternCategories )
			: hasPatternCategories( block.innerBlocks );
	} );

/**
 * Collects the options that the blocks of a pattern define.
 *
 * @param blocks Blocks of the pattern.
 *
 * @return The options. The first choice of each is the default.
 */
export function getPatternOptions( blocks: Block[] ): PatternOption[] {
	const options = new Map< string, PatternOption >();

	const collect = ( block: Block ) => {
		for ( const [ name, { label, choices } ] of getBlockOptions( block ) ) {
			const option = options.get( name ) ?? {
				name,
				label: label ?? name,
				choices: [],
				isColor: true,
			};
			options.set( name, option );

			for ( const { value, ...choice } of choices ) {
				let known = option.choices.find( ( c ) => c.value === value );
				if ( ! known ) {
					known = {
						value,
						label: choice.label ?? value,
						hides: false,
					};
					option.choices.push( known );
				}
				known.hides ||= !! choice.hidden;
				known.color ??= ( choice.attributes?.backgroundColor ??
					block.attributes.backgroundColor ) as string | undefined;
				option.isColor &&=
					! choice.hidden &&
					Object.keys( choice.attributes ?? {} ).every( ( key ) =>
						COLOR_ATTRIBUTES.includes( key )
					);
			}
		}

		// Blocks in a slot belong to the instance, once it has its own.
		if ( ! getSlotName( block ) ) {
			block.innerBlocks.forEach( collect );
		}
	};
	blocks.forEach( collect );

	return [ ...options.values() ];
}

/**
 * Returns the value that an option has. What an instance stores can be out of date, so an
 * unknown value means the default.
 *
 * @param option  The option.
 * @param options What the instance stores.
 *
 * @return The value.
 */
export function getOptionValue(
	option: PatternOption,
	options?: SharedOptions
) {
	const value = options?.[ option.name ] ?? option.defaultValue;
	return option.choices.some( ( choice ) => choice.value === value )
		? value!
		: option.choices[ 0 ].value;
}

/**
 * Applies the options and the slots of an instance to the blocks of its pattern. Blocks
 * that do not change stay the same objects.
 *
 * @param blocks   Blocks of the pattern.
 * @param options  Values of the chosen options, by name.
 * @param slots    Blocks of the instance. Slots that are not in here keep their default.
 * @param patterns All patterns, if a slot accepts categories.
 *
 * @return Blocks to show.
 */
export function applyPatternInstance(
	blocks: Block[],
	options: SharedOptions | undefined,
	slots: Slots,
	patterns?: Pattern[]
): Block[] {
	const chosen = Object.fromEntries(
		getPatternOptions( blocks ).map( ( option ) => [
			option.name,
			getOptionValue( option, options ),
		] )
	);

	const applyToList = ( list: Block[] ): Block[] => {
		const result = list.flatMap( applyToBlock );
		return result.length === list.length &&
			result.every( ( block, index ) => block === list[ index ] )
			? list
			: result;
	};

	const applyToBlock = ( block: Block ): Block[] => {
		const choices = getBlockOptions( block ).flatMap(
			( [ name, option ] ) =>
				option.choices.filter(
					( { value } ) => value === chosen[ name ]
				)
		);
		if ( choices.some( ( { hidden } ) => hidden ) ) {
			return [];
		}

		const slotName = getSlotName( block );
		const innerBlocks = slotName
			? ( slots[ slotName ] ?? block.innerBlocks )
			: applyToList( block.innerBlocks );
		const changes = choices.flatMap< Record< string, unknown > >(
			( { attributes } ) => attributes ?? []
		);
		const ownAttributes = slotName
			? getSlotAttributes( block, { ...options, ...chosen }, patterns )
			: block.attributes;
		if (
			innerBlocks === block.innerBlocks &&
			ownAttributes === block.attributes &&
			! changes.length
		) {
			return [ block ];
		}

		const attributes = changes.reduce(
			( result, change ) => applyChanges( result, change ),
			ownAttributes
		);
		return [ { ...block, attributes, innerBlocks } ];
	};

	return applyToList( blocks );
}

/**
 * Finds the slots in blocks.
 *
 * @param blocks Blocks of a pattern, or of an instance.
 *
 * @return The blocks that are in each slot.
 */
export function getSlots( blocks: Block[] ): Slots {
	return blocks.reduce< Slots >( ( slots, block ) => {
		const name = getSlotName( block );
		return name
			? { [ name ]: block.innerBlocks, ...slots }
			: { ...getSlots( block.innerBlocks ), ...slots };
	}, {} );
}

/**
 * Finds the slots that have fewer or more items than the pattern allows. That happens when
 * the pattern changes its limits, or starts with fewer items than it asks for.
 *
 * @param blocks Blocks of an instance.
 *
 * @return The slots, with the limit that they do not meet.
 */
export function getSlotsOutsideLimits(
	blocks: Block[]
): Array< { name: string; min?: number; max?: number } > {
	return blocks.flatMap( ( { attributes, innerBlocks } ) => {
		const definition = getSlotDefinition( attributes.metadata );
		if ( ! definition ) {
			return getSlotsOutsideLimits( innerBlocks );
		}
		const { name, slot } = definition;
		const { min, max } = getSlotLimits( slot );
		if ( ! innerBlocks.length && slot.optional ) {
			return [];
		}
		if ( innerBlocks.length < min ) {
			return { name, min };
		}
		return innerBlocks.length > max ? { name, max } : [];
	} );
}

/**
 * Adds the slots that changed to the ones that an instance has.
 *
 * A slot that nobody changed keeps following the pattern. Slots that the blocks do not
 * have, because an option hides them or the pattern dropped them, are kept.
 *
 * @param slots    Slots that the instance has.
 * @param previous Blocks before the change.
 * @param next     Blocks after the change.
 * @param canAdd   Whether a slot that still follows the pattern can be added.
 *
 * @return The same object if nothing changed.
 */
export function updateSlots(
	slots: Slots,
	previous: Block[],
	next: Block[],
	canAdd = true
): Slots {
	const previousSlots = getSlots( previous );
	const changed = Object.entries( getSlots( next ) ).filter(
		( [ name, blocks ] ) =>
			( canAdd || slots[ name ] ) &&
			serialize( blocks ) !== serialize( previousSlots[ name ] ?? [] )
	);
	return changed.length
		? { ...slots, ...Object.fromEntries( changed ) }
		: slots;
}

export function serializeSlots( slots: Slots ) {
	return serialize(
		Object.entries( slots ).map( ( [ name, innerBlocks ] ) =>
			createBlock( 'core/slot', { name }, innerBlocks )
		)
	);
}

export function parseSlots( content?: string ): Slots {
	return Object.fromEntries(
		( content ? parse( content ) : [] )
			.filter( ( { name } ) => name === 'core/slot' )
			.map( ( { attributes, innerBlocks } ) => [
				attributes.name,
				innerBlocks,
			] )
	);
}

/**
 * Keeps the previous blocks, with new attributes, where the new ones have the same type.
 * With their client IDs, an undo updates the blocks in the editor and does not replace them,
 * which would lose the selection.
 *
 * @param blocks   New blocks.
 * @param previous Blocks that they replace.
 *
 * @return Blocks with the content of the new ones.
 */
function reuseBlocks( blocks: Block[], previous: Block[] = [] ): Block[] {
	return blocks.map( ( block, index ) => {
		const replaced = previous[ index ];
		return block.name === replaced?.name &&
			block.isValid &&
			replaced.isValid
			? {
					...replaced,
					attributes: block.attributes,
					innerBlocks: reuseBlocks(
						block.innerBlocks,
						replaced.innerBlocks
					),
				}
			: block;
	} );
}

/**
 * Keeps track of the blocks of one instance.
 *
 * The slots are saved as a string, so blocks that someone just changed would get new
 * client IDs when that string comes back as an attribute. Every key press would then
 * replace the blocks and lose the selection. This hands out the changed blocks instead.
 */
export function createPatternInstance() {
	let patternBlocks: Block[] | undefined;
	let patterns: Pattern[] | undefined;
	let options: SharedOptions | undefined;
	let savedSlots: string | undefined;
	let slots: Slots = {};
	let blocks: Block[] = [];
	// What the editor has, which can differ from `blocks` in a slot that is not saved yet.
	let editedBlocks: Block[] = [];

	return {
		/**
		 * Returns the blocks to show. They are the same as before if nothing changed.
		 *
		 * @param nextPatternBlocks Blocks of the pattern.
		 * @param nextOptions       Values of the chosen options, by name.
		 * @param nextSavedSlots    Serialized slots.
		 * @param nextPatterns      All patterns, if a slot accepts categories.
		 */
		getBlocks(
			nextPatternBlocks: Block[],
			nextOptions?: SharedOptions,
			nextSavedSlots?: string,
			nextPatterns?: Pattern[]
		) {
			if (
				nextPatternBlocks !== patternBlocks ||
				nextOptions !== options ||
				nextSavedSlots !== savedSlots ||
				nextPatterns !== patterns
			) {
				const editedSlots = getSlots( editedBlocks );
				const previousSlots = slots;
				if ( nextSavedSlots !== savedSlots ) {
					slots = parseSlots( nextSavedSlots );
					for ( const name in slots ) {
						slots[ name ] = reuseBlocks(
							slots[ name ],
							editedSlots[ name ]
						);
					}
				}
				// A block can add blocks to an empty slot when it loads. Dropping them would
				// make an undo replace all blocks.
				const untouchedSlots =
					nextPatternBlocks === patternBlocks
						? Object.entries( editedSlots ).filter(
								( [ name ] ) => ! previousSlots[ name ]
							)
						: [];
				patternBlocks = nextPatternBlocks;
				options = nextOptions;
				savedSlots = nextSavedSlots;
				patterns = nextPatterns;
				blocks = applyPatternInstance(
					patternBlocks,
					options,
					{ ...Object.fromEntries( untouchedSlots ), ...slots },
					patterns
				);
				editedBlocks = blocks;
			}
			return blocks;
		},

		/**
		 * Takes over blocks that were changed in the editor.
		 *
		 * @param nextBlocks   Changed blocks.
		 * @param isPersistent Whether a person made the change. Blocks can also change
		 *                     themselves when they load, and that alone must not stop a slot
		 *                     from following the pattern.
		 *
		 * @return The serialized slots, or `undefined` if there is nothing to save.
		 */
		change( nextBlocks: Block[], isPersistent: boolean ) {
			const nextSlots = updateSlots(
				slots,
				editedBlocks,
				nextBlocks,
				isPersistent
			);
			editedBlocks = nextBlocks;
			if ( nextSlots === slots ) {
				return undefined;
			}
			slots = nextSlots;
			blocks = nextBlocks;
			savedSlots = serializeSlots( slots );
			return savedSlots;
		},
	};
}
