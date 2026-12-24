import { useSettings } from '@wordpress/block-editor';
import { parse, store as blocksStore } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import type { ReactNode } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Stack, Text, Tooltip } from '@wordpress/ui';
import { getOptionValue, getPatternOptions } from './instance';
import { OptionControl } from './instance-controls';
import type { PatternOption } from './instance';

type Values = Record< string, string >;

interface Slot {
	name: string;
	allowedBlocks?: string[];
	allowedPatterns?: string[];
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
export function getSlotDetails( blocks: Block[] ): Slot[] {
	return blocks.flatMap( ( { attributes, innerBlocks } ) => {
		const { name, slot } = ( attributes.metadata ?? {} ) as {
			name?: string;
			slot?: true | Omit< Slot, 'name' >;
		};
		return name && slot
			? [ { name, ...( slot === true ? {} : slot ) } ]
			: getSlotDetails( innerBlocks );
	} );
}

function useSourceBlocks( ref: number | string, isKnown: boolean ) {
	const content = useSelect(
		( select ) => {
			if ( isKnown ) {
				return;
			}
			// The same request as the block makes for its preview.
			const record = select( coreStore ).getEntityRecord(
				'postType',
				'wp_block',
				ref,
				{ context: 'view' }
			) as { content?: { raw?: string } } | undefined;
			return record?.content?.raw;
		},
		[ ref, isKnown ]
	);
	return useMemo( () => ( content ? parse( content ) : [] ), [ content ] );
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
	const palettes = useSettings(
		'color.palette.custom',
		'color.palette.theme',
		'color.palette.default'
	) as Array< Array< { slug: string; color: string } > | undefined >;
	const colors = option.choices.map(
		( { color } ) =>
			palettes
				.flatMap( ( palette ) => palette ?? [] )
				.find( ( { slug } ) => slug === color )?.color
	);
	if ( ! colors.every( ( color ) => color ) ) {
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
	const { name, allowedBlocks, allowedPatterns } = slot;
	const accepted = useSelect(
		( select ) => {
			const patterns: Array< { name: string; title: string } > =
				allowedPatterns?.length
					? ( select( coreStore ).getBlockPatterns() ?? [] )
					: [];
			return [
				...( allowedPatterns ?? [] ).map(
					( slug ) =>
						patterns.find( ( pattern ) => pattern.name === slug )
							?.title ?? slug
				),
				...( allowedBlocks ?? [] ).map(
					( type ) =>
						select( blocksStore ).getBlockType( type )?.title ??
						type
				),
			].join( ', ' );
		},
		[ allowedBlocks, allowedPatterns ]
	);
	return (
		<li>
			<strong>{ name }</strong>
			<br />
			{ accepted
				? sprintf(
						/* translators: %s: Names of blocks and patterns. */
						__( 'Takes %s.' ),
						accepted
					)
				: __( 'Takes any block.' ) }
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
	const patternBlocks = blocks ?? loadedBlocks;
	const options = useMemo(
		() => getPatternOptions( patternBlocks ),
		[ patternBlocks ]
	);
	const slots = useMemo(
		() => ( isCompact ? [] : getSlotDetails( patternBlocks ) ),
		[ patternBlocks, isCompact ]
	);

	const setOption = ( option: PatternOption, value: string ) => {
		const { [ option.name ]: previous, ...next } = values ?? {};
		// The default is not stored, so that the pattern can change it.
		if ( value !== option.choices[ 0 ].value ) {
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
