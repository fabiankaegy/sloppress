/**
 * Options that the theme defines for several patterns, in `settings.patternOptions` of its
 * `theme.json`. The option of a block then only has the name of the `preset`.
 *
 * Everything else works with the choices of an option. `expandPresets()` adds them when a
 * block is read, and `collapsePresets()` takes them out again before it is saved.
 *
 * The server does the same in `_wp_apply_pattern_option_preset()`.
 */
import type { Block } from '@wordpress/blocks';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { unlock } from '../lock-unlock';
import {
	applyChanges,
	getChanges,
	getDefaultChoice,
	isEmpty,
	isObject,
} from './pattern-options';
import type { Attributes, PatternOptionDefinition } from './pattern-options';
import type { BlockMetadata } from '../types';

const { getSlotDefinition } = unlock( blockEditorPrivateApis ) as {
	getSlotDefinition: ( metadata: unknown ) => unknown;
};

/** Presets by name. */
export type OptionPresets = Record< string, PatternOptionDefinition >;

type BlockAttributes = Attributes & { metadata?: BlockMetadata };
type Options = Record< string, PatternOptionDefinition >;

/**
 * Returns the presets of the theme.
 *
 * @param settings Settings of the block editor.
 *
 * @return The presets, or `undefined` if there are none.
 */
export const getOptionPresets = ( settings: object ) =>
	(
		settings as {
			__experimentalFeatures?: { patternOptions?: OptionPresets };
		}
	 ).__experimentalFeatures?.patternOptions;

/**
 * Adds a `null` for everything that only other choices set, so that a preset looks the same
 * for all blocks that use it.
 *
 * @param changes Changes of a choice.
 * @param all     Changes of all choices.
 *
 * @return The changes, with the additional ones.
 */
function unsetOthers( changes: Attributes, all: Attributes ): Attributes {
	const result = { ...changes };
	for ( const [ key, value ] of Object.entries( all ) ) {
		const change = changes[ key ] ?? null;
		result[ key ] =
			isObject( value ) && ( change === null || isObject( change ) )
				? unsetOthers( change ?? {}, value )
				: change;
	}
	return result;
}

const getClasses = ( attributes?: Attributes ) =>
	String( attributes?.className ?? '' )
		.split( /\s+/ )
		.filter( Boolean );

function expandOption(
	attributes: Attributes,
	option: PatternOptionDefinition,
	preset: PatternOptionDefinition
): PatternOptionDefinition {
	const all = preset.choices.reduce< Attributes >(
		( result, choice ) => applyChanges( result, choice.attributes ?? {} ),
		{}
	);
	const ofChoices = preset.choices.flatMap( ( choice ) =>
		getClasses( choice.attributes )
	);
	const classes = getClasses( attributes ).filter(
		( name ) =>
			! name.startsWith( 'is-style-' ) && ! ofChoices.includes( name )
	);
	return {
		...preset,
		...option,
		choices: preset.choices.map( ( { attributes: changes, ...choice } ) => {
			const next = unsetOthers( changes ?? {}, all );
			// A class of the block stays, unless it is a block style or from a choice.
			if ( classes.length && 'className' in next ) {
				next.className = [ ...classes, ...getClasses( next ) ].join(
					' '
				);
			}
			// Like the choices of the block, it says how the choice is different from it.
			const difference = getChanges(
				attributes,
				applyChanges( attributes, next )
			);
			return isEmpty( difference )
				? choice
				: { ...choice, attributes: difference };
		} ),
	};
}

const withOptions = (
	attributes: BlockAttributes,
	options: Options
): BlockAttributes => ( {
	...attributes,
	metadata: { ...attributes.metadata, options },
} );

const getPresetOf = (
	option: PatternOptionDefinition,
	presets?: OptionPresets
) => {
	const preset = option?.preset ? presets?.[ option.preset ] : undefined;
	// The theme.json file can have anything.
	const choices = Object.values( preset?.choices ?? [] ).filter(
		( choice ) => typeof choice?.value === 'string'
	);
	return preset && choices.length ? { ...preset, choices } : undefined;
};

/**
 * Gives the options of a block the choices of their presets.
 *
 * @param attributes Attributes of the block.
 * @param presets    Presets of the theme.
 *
 * @return The same object if there is nothing to add.
 */
export function expandPresets(
	attributes: BlockAttributes,
	presets?: OptionPresets
) {
	const options = ( attributes.metadata?.options ?? {} ) as Options;
	const expanded = Object.entries( options ).flatMap(
		( [ name, option ] ) => {
			const preset = getPresetOf( option, presets );
			return preset
				? [ [ name, expandOption( attributes, option, preset ) ] ]
				: [];
		}
	);
	return expanded.length
		? withOptions( attributes, {
				...options,
				...Object.fromEntries( expanded ),
			} )
		: attributes;
}

/**
 * Leaves out what the options of a block have from a preset, before the block is saved.
 *
 * @param attributes Attributes of the block.
 * @param presets    Presets of the theme.
 *
 * @return The same object if there is nothing to leave out.
 */
export function collapsePresets(
	attributes: BlockAttributes,
	presets?: OptionPresets
) {
	const options = ( attributes.metadata?.options ?? {} ) as Options;
	const collapsed = Object.entries( options ).flatMap(
		( [ name, option ] ) => {
			const preset = getPresetOf( option, presets );
			if ( ! preset || ! option.choices ) {
				return [];
			}
			const { choices, label, default: previous, ...others } = option;
			const { value } = getDefaultChoice( option );
			return [
				[
					name,
					{
						...others,
						...( label !== undefined &&
							label !== preset.label && { label } ),
						...( value !== getDefaultChoice( preset ).value && {
							default: value,
						} ),
					},
				],
			];
		}
	);
	return collapsed.length
		? withOptions( attributes, {
				...options,
				...Object.fromEntries( collapsed ),
			} )
		: attributes;
}

/**
 * Gives the options in a pattern the choices of their presets.
 *
 * @param blocks  Blocks of the pattern.
 * @param presets Presets of the theme.
 *
 * @return The same array if there is nothing to add.
 */
export function expandPatternPresets(
	blocks: Block[],
	presets?: OptionPresets
): Block[] {
	if ( ! presets ) {
		return blocks;
	}
	const next = blocks.map( ( block ) => {
		const attributes = expandPresets( block.attributes, presets );
		// What is in a slot does not belong to the pattern.
		const innerBlocks = getSlotDefinition( block.attributes.metadata )
			? block.innerBlocks
			: expandPatternPresets( block.innerBlocks, presets );
		return attributes === block.attributes &&
			innerBlocks === block.innerBlocks
			? block
			: { ...block, attributes, innerBlocks };
	} );
	return next.some( ( block, index ) => block !== blocks[ index ] )
		? next
		: blocks;
}
