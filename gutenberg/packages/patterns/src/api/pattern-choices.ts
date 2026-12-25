/**
 * What the choices of all options of a pattern look like, for a view that shows them next to
 * each other. Several blocks can have the same option, and change together.
 */
import type { Block } from '@wordpress/blocks';
import {
	collapsePresets,
	expandPresets,
	type OptionPresets,
} from './pattern-option-presets';
import {
	getBlockOptions,
	getChanges,
	getDefaultChoice,
	getPatternBlocks,
	getShownChoice,
	isEmpty,
	showChoice,
	type Attributes,
	type PatternChoice,
} from './pattern-options';
import type { BlockMetadata } from '../types';

type BlockAttributes = Attributes & { metadata?: BlockMetadata };

export interface PatternOptionOverview {
	name: string;
	label: string;
	/** Whether the theme has the choices, so that they are not only the ones of this pattern. */
	isPreset: boolean;
	defaultValue: string;
	/** The choice that the blocks look like right now. */
	shownValue: string;
	choices: {
		value: string;
		label: string;
		/** The blocks that the choice leaves out. */
		hiddenIds: string[];
		/** Whether its attributes are not the ones of the default. */
		hasAttributes: boolean;
	}[];
	clientIds: string[];
}

/**
 * Returns the options of a pattern.
 *
 * @param blocks  Blocks of the pattern.
 * @param presets Presets of the theme.
 *
 * @return The options, in the order of the blocks.
 */
export function getPatternOptions(
	blocks: Block[],
	presets?: OptionPresets
): PatternOptionOverview[] {
	const byName = new Map<
		string,
		{ clientId: string; attributes: BlockAttributes }[]
	>();
	for ( const block of getPatternBlocks( blocks ) ) {
		const attributes = expandPresets( block.attributes, presets );
		for ( const name of Object.keys( getBlockOptions( attributes ) ) ) {
			byName.set( name, [
				...( byName.get( name ) ?? [] ),
				{ clientId: block.clientId, attributes },
			] );
		}
	}
	return [ ...byName ].map( ( [ name, owners ] ) => {
		const definitions = owners.map(
			( { attributes } ) => getBlockOptions( attributes )[ name ]
		);
		const [ option ] = definitions;
		const { value: defaultValue } = getDefaultChoice( option );
		// The changes of a choice say how it is different from what shows right now.
		const fromDefault = owners.map(
			( { attributes } ) =>
				getBlockOptions( showChoice( attributes, name, defaultValue ) )[
					name
				]
		);
		const getChoices = ( value: string ) =>
			fromDefault.map( ( { choices } ) =>
				choices.find( ( choice ) => choice.value === value )
			) as ( PatternChoice | undefined )[];
		return {
			name,
			label: option.label ?? name,
			isPreset: definitions.some( ( { preset } ) => preset ),
			defaultValue,
			shownValue: getShownChoice(
				owners.map( ( { attributes } ) => attributes ),
				name
			),
			choices: option.choices.map( ( { value, label } ) => ( {
				value,
				label: label ?? value,
				hiddenIds: getChoices( value ).flatMap( ( choice, index ) =>
					choice?.hidden ? [ owners[ index ].clientId ] : []
				),
				hasAttributes: getChoices( value ).some(
					( choice ) => choice?.attributes
				),
			} ) ),
			clientIds: owners.map( ( { clientId } ) => clientId ),
		};
	} );
}

/**
 * Returns the attributes that make the blocks of a pattern look like some choices.
 *
 * @param blocks  Blocks of the pattern.
 * @param choices The value of the choice, by the name of the option.
 * @param presets Presets of the theme.
 *
 * @return The attributes of the blocks that are different, by client ID.
 */
export function getChoiceAttributes(
	blocks: Block[],
	choices: Record< string, string >,
	presets?: OptionPresets
): Record< string, Attributes > {
	const changed: Record< string, Attributes > = {};
	for ( const block of getPatternBlocks( blocks ) ) {
		const attributes = expandPresets( block.attributes, presets );
		const options = getBlockOptions( attributes );
		const names = Object.keys( options );
		// Two options can change the same attribute. The last one that was applied has to go first.
		const withDefaults = names.reduceRight< BlockAttributes >(
			( result, name ) =>
				choices[ name ] === undefined
					? result
					: showChoice(
							result,
							name,
							getDefaultChoice( options[ name ] ).value
						),
			attributes
		);
		const next = names.reduce< BlockAttributes >(
			( result, name ) =>
				choices[ name ] === undefined
					? result
					: showChoice( result, name, choices[ name ] ),
			withDefaults
		);
		if ( ! isEmpty( getChanges( attributes, next ) ) ) {
			changed[ block.clientId ] = collapsePresets( next, presets );
		}
	}
	return changed;
}

/**
 * Returns the blocks of a pattern with other attributes.
 *
 * @param blocks     The blocks.
 * @param attributes The attributes, by client ID.
 *
 * @return The same array if nothing is different.
 */
export function withAttributes(
	blocks: Block[],
	attributes: Record< string, Attributes >
): Block[] {
	if ( ! Object.keys( attributes ).length ) {
		return blocks;
	}
	return blocks.map( ( block ) => ( {
		...block,
		attributes: attributes[ block.clientId ] ?? block.attributes,
		innerBlocks: withAttributes( block.innerBlocks, attributes ),
	} ) );
}
