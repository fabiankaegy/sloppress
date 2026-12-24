import {
	privateApis as blockEditorPrivateApis,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { store as blocksStore } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import type { ReactNode } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { privateApis as patternsPrivateApis } from '@wordpress/patterns';
import { Stack, Text, Tooltip } from '@wordpress/ui';
import { getOptionValue } from './instance';
import {
	OptionControl,
	useChoiceColors,
	useInstanceOptions,
} from './instance-controls';
import { unlock } from '../lock-unlock';
import type { PatternOption, Slot as SlotDefinition } from './instance';

const { getSlotDefinition } = unlock( blockEditorPrivateApis ) as {
	getSlotDefinition: (
		metadata: unknown
	) => { name: string; slot: SlotDefinition } | undefined;
};
const {
	expandPatternPresets,
	getOptionPresets,
	getPatternRecord,
	getRecordBlocks,
} = unlock( patternsPrivateApis );

type Values = Record< string, string >;

interface Slot extends SlotDefinition {
	name: string;
	/** The first block that the pattern has in the slot. */
	item?: Block;
}

interface PatternOptionsControlProps {
	patternRef: number | string;
	blocks?: Block[];
	values?: Values;
	onChange: ( values: Values | undefined ) => void;
	isCompact?: boolean;
	tabIndex?: number;
	children?: ( blocks: Block[] ) => ReactNode;
}

/**
 * Collects the slots of a pattern, with what they accept.
 *
 * @param blocks Blocks of the pattern.
 */
function getSlotDetails( blocks: Block[] ): Slot[] {
	return blocks.flatMap( ( { attributes, innerBlocks } ) => {
		const definition = getSlotDefinition( attributes.metadata );
		return definition
			? [
					{
						...definition.slot,
						name: definition.name,
						item: innerBlocks[ 0 ],
					},
				]
			: getSlotDetails( innerBlocks );
	} );
}

function useSourceBlocks( ref: number | string, isKnown: boolean ): Block[] {
	const record = useSelect(
		( select ) => ( isKnown ? undefined : getPatternRecord( select, ref ) ),
		[ ref, isKnown ]
	);
	return useMemo( () => getRecordBlocks( record ), [ record ] );
}

function Swatches( {
	option,
	value,
	onChange,
	tabIndex,
}: {
	option: PatternOption;
	value: string;
	onChange: ( value: string ) => void;
	tabIndex?: number;
} ) {
	const colors = useChoiceColors( option );
	if ( ! colors ) {
		return null;
	}
	return (
		<div
			role="group"
			aria-label={ option.label }
			className="block-library-pattern-swatches"
		>
			{ option.choices.map( ( choice, index ) => (
				<Tooltip.Root key={ choice.value }>
					<Tooltip.Trigger
						render={
							<button
								type="button"
								aria-label={ choice.label }
								aria-pressed={ choice.value === value }
								tabIndex={ tabIndex }
								className="block-library-pattern-swatches__swatch"
								style={ { color: colors[ index ] } }
								onClick={ () => onChange( choice.value ) }
							/>
						}
					/>
					<Tooltip.Popup>{ choice.label }</Tooltip.Popup>
				</Tooltip.Root>
			) ) }
		</div>
	);
}

function SlotDetails( { slot }: { slot: Slot } ) {
	const accepted = useSelect(
		( select ) => {
			const { getBlockType } = select( blocksStore );
			const getPatternTitle = ( name: string ) =>
				unlock( select( blockEditorStore ) )
					.getAllPatterns()
					.find(
						( pattern: { name: string } ) => pattern.name === name
					)?.title ?? name;
			const {
				type,
				allowedPatterns = [],
				allowedPatternCategories = [],
				allowedBlocks = [],
				item,
			} = slot;
			const names = [
				...allowedPatterns.map( getPatternTitle ),
				...allowedPatternCategories.map( ( name ) => {
					const categories: Array< { name: string; label: string } > =
						select( coreStore ).getBlockPatternCategories() ?? [];
					return sprintf(
						/* translators: %s: Name of a pattern category. */
						__( 'patterns in “%s”' ),
						categories.find(
							( category ) => category.name === name
						)?.label ?? name
					);
				} ),
				...allowedBlocks.map(
					( name ) => getBlockType( name )?.title ?? name
				),
			];
			// Without a list, more of the same can be added.
			if ( ! names.length && type === 'repeat' && item ) {
				const { ref, metadata } = item.attributes as {
					ref?: number | string;
					metadata?: { name?: string };
				};
				names.push(
					ref
						? getPatternTitle(
								typeof ref === 'number'
									? `core/block/${ ref }`
									: ref
							)
						: ( metadata?.name ??
								getBlockType( item.name )?.title ??
								item.name )
				);
			}
			return names.join( ', ' );
		},
		[ slot ]
	);
	return (
		<li>
			<strong>{ slot.name }</strong>
			<br />
			{ accepted
				? sprintf(
						/* translators: %s: Names of blocks and patterns. */
						__( 'Takes %s.' ),
						accepted
					)
				: __( 'Takes any block.' ) }
			{ slot.type === 'repeat' && slot.max !== undefined && (
				<>
					{ ' ' }
					{ sprintf(
						/* translators: %d: Number of items. */
						_n( 'Up to %d item.', 'Up to %d items.', slot.max ),
						slot.max
					) }
				</>
			) }
		</li>
	);
}

/**
 * The options of a synced pattern that is not inserted yet, and what its slots
 * accept. The inserter and the Site Editor get it as a setting.
 *
 * @param props
 * @param props.patternRef What an instance has as its `ref`.
 * @param props.blocks     Blocks of the pattern, when they are known.
 * @param props.values     The chosen options. Defaults are left out.
 * @param props.onChange   Called with the new values.
 * @param props.isCompact  Shows only the first option that is a color.
 * @param props.tabIndex   Whether the swatches are tab stops.
 * @param props.children   Shows more, from the blocks of the pattern.
 */
export function PatternOptionsControl( {
	patternRef,
	blocks,
	values,
	onChange,
	isCompact,
	tabIndex,
	children,
}: PatternOptionsControlProps ) {
	const loadedBlocks = useSourceBlocks( patternRef, !! blocks );
	const optionPresets = useSelect(
		( select ) =>
			getOptionPresets( select( blockEditorStore ).getSettings() ),
		[]
	);
	const sourceBlocks = blocks ?? loadedBlocks;
	const patternBlocks = useMemo(
		() => expandPatternPresets( sourceBlocks, optionPresets ),
		[ sourceBlocks, optionPresets ]
	);
	const options = useInstanceOptions( patternBlocks );
	const slots = useMemo(
		() => ( isCompact ? [] : getSlotDetails( patternBlocks ) ),
		[ patternBlocks, isCompact ]
	);

	const setOption = ( option: PatternOption, value: string ) => {
		const { [ option.name ]: previous, ...next } = values ?? {};
		// The default is not stored, so that the pattern can change it.
		if ( value !== getOptionValue( option ) ) {
			next[ option.name ] = value;
		}
		onChange( Object.keys( next ).length ? next : undefined );
	};

	if ( isCompact ) {
		const option = options.find( ( { isColor } ) => isColor );
		return option ? (
			<Swatches
				option={ option }
				value={ getOptionValue( option, values ) }
				onChange={ ( value ) => setOption( option, value ) }
				tabIndex={ tabIndex }
			/>
		) : null;
	}

	return (
		<>
			{ options.length > 0 && (
				<Stack direction="column" gap="lg">
					{ options.map( ( option ) => (
						<OptionControl
							key={ option.name }
							option={ option }
							value={ getOptionValue( option, values ) }
							onChange={ ( value ) => setOption( option, value ) }
						/>
					) ) }
				</Stack>
			) }
			{ slots.length > 0 && (
				<div className="block-library-pattern-slots">
					<Text variant="heading-sm" render={ <h3 /> }>
						{ __( 'Areas for your own blocks' ) }
					</Text>
					<ul>
						{ slots.map( ( slot ) => (
							<SlotDetails key={ slot.name } slot={ slot } />
						) ) }
					</ul>
				</div>
			) }
			{ children?.( patternBlocks ) }
		</>
	);
}
