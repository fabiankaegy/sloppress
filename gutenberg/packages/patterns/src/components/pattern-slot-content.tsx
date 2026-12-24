import { store as blockEditorStore } from '@wordpress/block-editor';
import { store as blocksStore } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	CheckboxControl,
	Fieldset,
	SearchableChipSelectControl,
	Stack,
} from '@wordpress/ui';
import { getBlockOptions, getPatternBlocks } from '../api/pattern-options';
import { expandPresets, getOptionPresets } from '../api/pattern-option-presets';
import { getPatternRecord, getRecordBlocks } from '../api/pattern-record';
import { unlock } from '../lock-unlock';
import type { Slot } from './types';

interface Pattern {
	name: string;
	title: string;
	categories?: Array< string | number >;
	/** The ID of a pattern that was created in the editor. */
	id?: number;
	/** Whether a pattern from code is synced. */
	synced?: boolean;
	syncStatus?: string;
}

interface SlotContentProps {
	slot: Slot;
	onChange: ( changes: Partial< Slot > ) => void;
}

const PATTERN = 'pattern:';
const CATEGORY = 'category:';
const BLOCK = 'block:';

function useSyncedPatterns() {
	const patterns = useSelect(
		( select ) =>
			unlock( select( blockEditorStore ) ).getAllPatterns() as Pattern[],
		[]
	);
	return useMemo(
		() =>
			patterns.filter( ( { synced, id, syncStatus } ) =>
				id ? syncStatus !== 'unsynced' : synced
			),
		[ patterns ]
	);
}

/**
 * The list of blocks, patterns, and categories of patterns that a slot accepts.
 *
 * @param props          Component props.
 * @param props.slot     The slot.
 * @param props.onChange Called with the new lists.
 */
export function AllowedContentControl( { slot, onChange }: SlotContentProps ) {
	const patterns = useSyncedPatterns();
	const { blockTypes, categories, userCategories } = useSelect(
		( select ) => ( {
			blockTypes: select( blocksStore ).getBlockTypes(),
			categories: select( coreStore ).getBlockPatternCategories(),
			userCategories: select( coreStore ).getUserPatternCategories(),
		} ),
		[]
	);
	const items = useMemo( () => {
		const used = new Set(
			patterns.flatMap( ( pattern ) => pattern.categories ?? [] )
		);
		const labels = new Map< string, string >( [
			...( userCategories ?? [] ).map(
				( { name, label } ): [ string, string ] => [ name, label ]
			),
			...( categories ?? [] ).map(
				( { name, label } ): [ string, string ] => [ name, label ]
			),
		] );
		return [
			...[ ...labels ]
				.filter( ( [ name ] ) => used.has( name ) )
				.map( ( [ name, label ] ) => ( {
					value: CATEGORY + name,
					label,
					description: __( 'All synced patterns in this category' ),
				} ) ),
			...patterns.map( ( { name, title } ) => ( {
				value: PATTERN + name,
				label: title,
				description: __( 'Synced pattern' ),
			} ) ),
			...blockTypes
				.filter(
					( { name, supports, parent, ancestor } ) =>
						name !== 'core/block' &&
						! parent &&
						! ancestor &&
						( supports as { inserter?: boolean } | undefined )
							?.inserter !== false
				)
				.map( ( { name, title } ) => ( {
					value: BLOCK + name,
					label: title,
				} ) ),
		];
	}, [ blockTypes, patterns, categories, userCategories ] );
	const value = [
		...( slot.allowedPatternCategories ?? [] ).map(
			( item ) => CATEGORY + item
		),
		...( slot.allowedPatterns ?? [] ).map( ( item ) => PATTERN + item ),
		...( slot.allowedBlocks ?? [] ).map( ( item ) => BLOCK + item ),
	].map(
		( item ) =>
			items.find( ( { value: known } ) => known === item ) ?? {
				value: item,
				// It can come from code, or from a plugin that is not active.
				label: item.slice( item.indexOf( ':' ) + 1 ),
			}
	);

	return (
		<SearchableChipSelectControl
			label={ __( 'Allowed blocks and patterns' ) }
			description={
				slot.type === 'repeat'
					? __(
							'Leave this empty to repeat the first block in here.'
						)
					: __( 'Leave this empty to allow everything.' )
			}
			items={ items }
			value={ value }
			onValueChange={ ( next ) => {
				const getNames = ( prefix: string ) => {
					const names = next
						.filter( ( item ) => item.value.startsWith( prefix ) )
						.map( ( item ) => item.value.slice( prefix.length ) );
					return names.length ? names : undefined;
				};
				onChange( {
					allowedPatternCategories: getNames( CATEGORY ),
					allowedPatterns: getNames( PATTERN ),
					allowedBlocks: getNames( BLOCK ),
				} );
			} }
		/>
	);
}

type Ref = string | number;

const getRefs = ( blocks: Block[] ): Ref[] =>
	blocks.flatMap( ( { name, attributes, innerBlocks } ) =>
		name === 'core/block'
			? ( attributes.ref as Ref )
			: getRefs( innerBlocks )
	);

// Each of them can take a request. The ones that the slot has already come first.
const MAX_PATTERNS = 10;

/**
 * The options that a slot can set for all patterns in it, instead of each of them.
 *
 * @param props          Component props.
 * @param props.slot     The slot.
 * @param props.blocks   Blocks that the pattern has in the slot.
 * @param props.onChange Called with the names of the options.
 */
export function SharedOptionsControl( {
	slot,
	blocks,
	onChange,
}: SlotContentProps & { blocks: Block[] } ) {
	const patterns = useSyncedPatterns();
	const { allowedPatterns, allowedPatternCategories, sharedOptions } = slot;
	const refs = useMemo( () => {
		const allowed = patterns.filter(
			( { name, categories } ) =>
				allowedPatterns?.includes( name ) ||
				categories?.some( ( category ) =>
					allowedPatternCategories?.includes( String( category ) )
				)
		);
		return [
			...new Set( [
				...getRefs( blocks ),
				...allowed.map( ( { id, name } ) => id ?? name ),
			] ),
		].slice( 0, MAX_PATTERNS );
	}, [ blocks, patterns, allowedPatterns, allowedPatternCategories ] );
	const records = useSelect(
		( select ) => refs.map( ( ref ) => getPatternRecord( select, ref ) ),
		[ refs ]
	);
	const presets = useSelect(
		( select ) =>
			getOptionPresets( select( blockEditorStore ).getSettings() ),
		[]
	);
	const options = useMemo( () => {
		const labels = new Map< string, string >();
		for ( const { attributes } of records.flatMap( ( record ) =>
			getPatternBlocks( getRecordBlocks( record ) )
		) ) {
			for ( const [ name, { label } ] of Object.entries(
				getBlockOptions( expandPresets( attributes, presets ) )
			) ) {
				if ( ! labels.has( name ) ) {
					labels.set( name, label ?? name );
				}
			}
		}
		// The patterns can lose an option later.
		for ( const option of sharedOptions ?? [] ) {
			if ( ! labels.has( option ) ) {
				labels.set( option, option );
			}
		}
		return [ ...labels ];
	}, [ records, sharedOptions, presets ] );

	// Until the patterns are here, the options have no labels.
	if ( ! options.length || records.every( ( record ) => ! record ) ) {
		return null;
	}

	return (
		<Fieldset.Root>
			<Fieldset.Legend>{ __( 'Shared options' ) }</Fieldset.Legend>
			<Fieldset.Description>
				{ __(
					'Instances choose these once, for all patterns in here.'
				) }
			</Fieldset.Description>
			<Stack direction="column" gap="sm">
				{ options.map( ( [ name, label ] ) => (
					<CheckboxControl
						key={ name }
						label={ label }
						checked={ !! sharedOptions?.includes( name ) }
						onCheckedChange={ ( isShared ) => {
							const next = options
								.map( ( [ option ] ) => option )
								.filter( ( option ) =>
									option === name
										? isShared
										: sharedOptions?.includes( option )
								);
							onChange( {
								sharedOptions: next.length ? next : undefined,
							} );
						} }
					/>
				) ) }
			</Stack>
		</Fieldset.Root>
	);
}
