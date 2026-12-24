/**
 * Options of synced patterns, as their author edits them.
 *
 * Options are in the `metadata` of the blocks of a pattern. Each choice has the changes
 * that turn the attributes of the block into its look, so a choice without changes looks
 * like the block does.
 *
 * To design another choice, `showChoice()` makes its look the one of the block, and turns
 * the changes of all choices around. That never alters what a choice looks like, so the
 * pattern can be saved at any time, no matter which choice shows.
 */
import {
	getBlockType,
	getSaveContent,
	type Block,
	type BlockAttribute,
} from '@wordpress/blocks';
import { cleanForSlug } from '@wordpress/url';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { unlock } from '../lock-unlock';
import type { BlockMetadata } from '../types';

const { getSlotDefinition } = unlock( blockEditorPrivateApis ) as {
	getSlotDefinition: ( metadata: unknown ) => unknown;
};

export type Attributes = Record< string, unknown >;

export interface PatternChoice {
	value: string;
	label?: string;
	/** Attributes of the block to change. `null` removes one. */
	attributes?: Attributes;
	/** Whether the block is left out. */
	hidden?: boolean;
}

export interface PatternOptionDefinition {
	label?: string;
	/** The value of the default, if it is not the first choice. */
	default?: string;
	/** Name of the preset in `theme.json` that has the label and the choices. */
	preset?: string;
	choices: PatternChoice[];
}

type BlockAttributes = Attributes & { metadata?: BlockMetadata };

// What the server can change in the saved HTML of a block. The list is the same in
// `_wp_update_static_block_wrapper()`.
const WRAPPER_ATTRIBUTES = [
	'align',
	'backgroundColor',
	'borderColor',
	'className',
	'fontFamily',
	'fontSize',
	'gradient',
	'layout',
	'style',
	'textColor',
];
const MEDIA_TEXT_ATTRIBUTES = [
	'mediaPosition',
	'mediaWidth',
	'verticalAlignment',
];

export const isObject = ( value: unknown ): value is Attributes =>
	!! value && Object.getPrototypeOf( value ) === Object.prototype;

export const isEmpty = ( value: Attributes ) => ! Object.keys( value ).length;

/**
 * Applies the changes of a choice. Objects are merged, so that a choice which changes the
 * background does not hold on to the padding that the block had at the time.
 *
 * @param attributes Attributes of the block.
 * @param changes    Values to change. `null` removes one.
 *
 * @return Changed attributes.
 */
export function applyChanges( attributes: Attributes, changes: Attributes ) {
	const result = { ...attributes };
	for ( const [ key, change ] of Object.entries( changes ) ) {
		const current = result[ key ];
		const next = isObject( change )
			? applyChanges( isObject( current ) ? current : {}, change )
			: change;
		if ( next === null || ( isObject( next ) && isEmpty( next ) ) ) {
			delete result[ key ];
		} else {
			result[ key ] = next;
		}
	}
	return result;
}

/**
 * Returns the changes that turn some attributes into others.
 *
 * @param from Attributes to start from.
 * @param to   Attributes to end up with.
 *
 * @return Changes for `applyChanges()`.
 */
export function getChanges( from: Attributes, to: Attributes ) {
	const changes: Attributes = {};
	for ( const key of Object.keys( { ...from, ...to } ) ) {
		const before = from[ key ] ?? null;
		const after = to[ key ] ?? null;
		if ( before === after ) {
			continue;
		}
		if ( isObject( before ) && isObject( after ) ) {
			const nested = getChanges( before, after );
			if ( ! isEmpty( nested ) ) {
				changes[ key ] = nested;
			}
		} else if ( JSON.stringify( before ) !== JSON.stringify( after ) ) {
			changes[ key ] = after;
		}
	}
	return changes;
}

export function getBlockOptions( attributes: BlockAttributes ) {
	const options = ( attributes.metadata?.options ?? {} ) as Record<
		string,
		PatternOptionDefinition
	>;
	return Object.fromEntries(
		Object.entries( options ).filter(
			( [ , option ] ) => option?.choices?.length
		)
	);
}

/**
 * Sets an option of a block, or removes it.
 *
 * @param attributes Attributes of the block.
 * @param name       Name of the option.
 * @param option     The option. Leave it out to remove it.
 *
 * @return Changed attributes.
 */
export function setBlockOption(
	attributes: BlockAttributes,
	name: string,
	option?: PatternOptionDefinition
): BlockAttributes {
	const { options, ...metadata } = attributes.metadata ?? {};
	const { [ name ]: previous, ...others } = ( options ?? {} ) as Attributes;
	const next = option
		? // An option keeps its position, because a later one can change the same attribute.
			{ ...( options as Attributes ), [ name ]: option }
		: others;
	const nextMetadata = isEmpty( next )
		? metadata
		: { ...metadata, options: next };
	return {
		...attributes,
		metadata: isEmpty( nextMetadata ) ? undefined : nextMetadata,
	};
}

const withChanges = (
	{ attributes, ...choice }: PatternChoice,
	changes: Attributes
): PatternChoice =>
	isEmpty( changes ) ? choice : { ...choice, attributes: changes };

/**
 * Collects the blocks that belong to a pattern itself. The ones in a slot belong to the
 * instances, and the ones in another pattern to that pattern.
 *
 * @param blocks Blocks of the pattern.
 *
 * @return All of them, without nesting.
 */
export function getPatternBlocks( blocks: Block[] ): Block[] {
	return blocks.flatMap( ( block ) => [
		block,
		...( block.name === 'core/block' ||
		getSlotDefinition( block.attributes.metadata )
			? []
			: getPatternBlocks( block.innerBlocks ) ),
	] );
}

/**
 * Returns the choice that an instance has until someone picks another one.
 *
 * @param option Definition of the option.
 *
 * @return The choice.
 */
export const getDefaultChoice = ( option: PatternOptionDefinition ) =>
	option.choices.find( ( { value } ) => value === option.default ) ??
	option.choices[ 0 ];

/**
 * Returns the choice that the blocks look like right now.
 *
 * @param blocks    Attributes of the blocks that have the option.
 * @param name      Name of the option.
 * @param preferred The one to return if several choices look like the blocks.
 *
 * @return Value of the choice.
 */
export function getShownChoice(
	blocks: BlockAttributes[],
	name: string,
	preferred?: string
) {
	const options = blocks.map( ( block ) => getBlockOptions( block )[ name ] );
	const candidates = options[ 0 ].choices
		.map( ( { value } ) => value )
		.filter( ( value ) =>
			options.every(
				( { choices } ) =>
					! choices.find( ( choice ) => choice.value === value )
						?.attributes
			)
		);
	const { value: defaultValue } = getDefaultChoice( options[ 0 ] );
	return (
		[ preferred, defaultValue ].find(
			( value ) => value !== undefined && candidates.includes( value )
		) ??
		candidates[ 0 ] ??
		defaultValue
	);
}

/**
 * Makes a block look like one of its choices. What each choice looks like stays the same.
 *
 * @param attributes Attributes of the block.
 * @param name       Name of the option.
 * @param value      Value of the choice.
 *
 * @return The same object if the block already looks like that.
 */
export function showChoice(
	attributes: BlockAttributes,
	name: string,
	value: string
) {
	const option = getBlockOptions( attributes )[ name ];
	const changes = option.choices.find(
		( choice ) => choice.value === value
	)?.attributes;
	if ( ! changes ) {
		return attributes;
	}

	const shown = applyChanges( attributes, changes );
	return setBlockOption( shown, name, {
		...option,
		choices: option.choices.map( ( choice ) =>
			withChanges(
				choice,
				getChanges(
					shown,
					applyChanges( attributes, choice.attributes ?? {} )
				)
			)
		),
	} );
}

/**
 * Keeps the look of the other choices after a block changed while one of them shows, so
 * that the change belongs to that choice alone.
 *
 * @param before    Attributes before the change.
 * @param after     Attributes after the change.
 * @param name      Name of the option.
 * @param value     Value of the choice that shows.
 * @param canDiffer Whether an attribute can be different between choices. A change to
 *                  another attribute applies to all of them.
 *
 * @return The same object as `after` if there is nothing to keep.
 */
export function keepOtherChoices(
	before: BlockAttributes,
	after: BlockAttributes,
	name: string,
	value: string,
	canDiffer: ( attribute: string ) => boolean
) {
	const option = getBlockOptions( after )[ name ];
	const pick = ( attributes: Attributes, isDifferent = true ) =>
		Object.fromEntries(
			Object.entries( attributes ).filter(
				( [ key ] ) => canDiffer( key ) === isDifferent
			)
		);
	const choices = option.choices.map( ( choice ) =>
		choice.value === value
			? choice
			: withChanges( choice, {
					...pick( choice.attributes ?? {}, false ),
					...getChanges(
						pick( after ),
						pick( applyChanges( before, choice.attributes ?? {} ) )
					),
				} )
	);
	return isEmpty( getChanges( { choices }, { choices: option.choices } ) )
		? after
		: setBlockOption( after, name, { ...option, choices } );
}

/**
 * Returns a function that tells whether an attribute of a block can be different between
 * choices. Content cannot, because it belongs to the instances. The saved HTML of a block
 * limits it further, because the server cannot run the `save` function.
 *
 * @param blockName  Name of the block type.
 * @param attributes Attributes of the block.
 *
 * @return The function.
 */
export function getCanDiffer( blockName: string, attributes: Attributes ) {
	const hasSavedHtml = /^\s*<\w/.test(
		getSaveContent( blockName, attributes ) ?? ''
	);
	if ( hasSavedHtml ) {
		return ( key: string ) =>
			WRAPPER_ATTRIBUTES.includes( key ) ||
			( blockName === 'core/media-text' &&
				MEDIA_TEXT_ATTRIBUTES.includes( key ) );
	}
	const definitions = ( getBlockType( blockName )?.attributes ??
		{} ) as Record< string, BlockAttribute & { role?: string } >;
	return ( key: string ) =>
		! [ 'metadata', 'lock' ].includes( key ) &&
		! (
			blockName === 'core/block' && [ 'content', 'slots' ].includes( key )
		) &&
		definitions[ key ]?.role !== 'content';
}

/**
 * Turns a label into a name that is not taken yet.
 *
 * @param label    The label.
 * @param taken    Names that exist.
 * @param fallback Used if nothing of the label is left.
 *
 * @return The name.
 */
export function getUniqueSlug(
	label: string,
	taken: string[],
	fallback: string
) {
	const slug = cleanForSlug( label ) || fallback;
	let unique = slug;
	for ( let index = 2; taken.includes( unique ); index++ ) {
		unique = `${ slug }-${ index }`;
	}
	return unique;
}

/**
 * Makes a choice the default. All of them keep their order.
 *
 * @param option Definition of the option.
 * @param value  The choice.
 *
 * @return The new definition.
 */
export function setDefaultChoice(
	option: PatternOptionDefinition,
	value: string
): PatternOptionDefinition {
	const { default: previous, choices, ...others } = option;
	return choices[ 0 ].value === value
		? { ...others, choices }
		: { ...others, default: value, choices };
}

/**
 * Whether an option only shows or hides a block. Instances get a switch for it.
 *
 * @param option         Definition of the option.
 * @param option.choices The choices.
 */
export function isVisibilityOption( {
	choices,
}: PatternOptionDefinition ): boolean {
	return (
		choices.length === 2 &&
		choices.filter( ( { hidden } ) => hidden ).length === 1 &&
		! choices.some( ( { attributes } ) => attributes )
	);
}
