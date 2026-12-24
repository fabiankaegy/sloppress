import {
	privateApis as blockEditorPrivateApis,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { store as blocksStore } from '@wordpress/blocks';
import {
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Notice,
	SearchableChipSelectControl,
	Stack,
	SwitchControl,
	// eslint-disable-next-line @wordpress/use-recommended-components
	ValidatedInputControl,
} from '@wordpress/ui';
import { getPatternBlocks } from '../api/pattern-options';
import { unlock } from '../lock-unlock';
import type { BlockMetadata } from '../types';
import type { PatternOptionsProps } from './types';

interface Slot {
	type: 'free' | 'repeat';
	name?: string;
	allowedBlocks?: string[];
	allowedPatterns?: string[];
	min?: number;
	max?: number;
}

const { getSlotDefinition, getSlotLimits } = unlock(
	blockEditorPrivateApis
) as {
	getSlotDefinition: (
		metadata: unknown
	) => { name: string; slot: Slot } | undefined;
	getSlotLimits: ( slot: Slot ) => { min: number; max: number };
};

interface Pattern {
	name: string;
	title: string;
	/** The ID of a pattern that was created in the editor. */
	id?: number;
	/** Whether a pattern from code is synced. */
	synced?: boolean;
	syncStatus?: string;
}

const PATTERN = 'pattern:';
const BLOCK = 'block:';

const parseLimit = ( text: string ) => {
	const number = parseInt( text, 10 );
	return Number.isNaN( number ) ? undefined : Math.max( 0, number );
};

/**
 * The fields for the fewest and the most items. They apply when one of them loses focus,
 * and only together, because one can make the other one wrong.
 *
 * @param props          Component props.
 * @param props.slot     The slot.
 * @param props.onChange Called with the new limits.
 */
function LimitControls( {
	slot,
	onChange,
}: {
	slot: Slot;
	onChange: ( limits: Pick< Slot, 'min' | 'max' > ) => void;
} ) {
	const [ edited, setEdited ] = useState< {
		min?: string;
		max?: string;
		last?: 'min' | 'max';
	} >( {} );
	const min = edited.min ?? String( slot.min ?? '' );
	const max = edited.max ?? String( slot.max ?? '' );
	const next = { min: parseLimit( min ), max: parseLimit( max ) };
	const isValid =
		next.max === undefined || next.max >= Math.max( next.min ?? 1, 1 );

	const getProps = ( key: 'min' | 'max', message: string ) => ( {
		type: 'number' as const,
		min: 0,
		step: 1,
		value: key === 'min' ? min : max,
		// The other field was fine before.
		customValidity:
			! isValid && edited.last === key
				? { type: 'invalid' as const, message }
				: undefined,
		onValueChange: ( text: string ) =>
			setEdited( { ...edited, [ key ]: text, last: key } ),
		onBlur: () => {
			if ( ! isValid ) {
				return;
			}
			setEdited( {} );
			if ( next.min !== slot.min || next.max !== slot.max ) {
				onChange( next );
			}
		},
	} );

	return (
		<div className="patterns-pattern-slot-item__limits">
			<ValidatedInputControl
				label={ __( 'Minimum' ) }
				placeholder="1"
				{ ...getProps( 'min', __( 'More than the maximum.' ) ) }
			/>
			<ValidatedInputControl
				label={ __( 'Maximum' ) }
				placeholder={ __( 'No limit' ) }
				{ ...getProps( 'max', __( 'Less than the minimum.' ) ) }
			/>
		</div>
	);
}

function SlotSettings( {
	name,
	slot,
	count,
	takenNames,
	onChange,
}: {
	name: string;
	slot: Slot;
	count: number;
	takenNames: string[];
	onChange: ( name: string, slot: Slot ) => void;
} ) {
	const [ editedName, setEditedName ] = useState( name );
	const { blockTypes, patterns } = useSelect(
		( select ) => ( {
			blockTypes: select( blocksStore ).getBlockTypes(),
			patterns: unlock(
				select( blockEditorStore )
			).getAllPatterns() as Pattern[],
		} ),
		[]
	);
	const items = useMemo(
		() => [
			...patterns
				.filter( ( { synced, id, syncStatus } ) =>
					id ? syncStatus !== 'unsynced' : synced
				)
				.map( ( pattern ) => ( {
					value: PATTERN + pattern.name,
					label: pattern.title,
					description: __( 'Synced pattern' ),
				} ) ),
			...blockTypes
				.filter(
					( { name: blockName, supports, parent, ancestor } ) =>
						blockName !== 'core/block' &&
						! parent &&
						! ancestor &&
						( supports as { inserter?: boolean } | undefined )
							?.inserter !== false
				)
				.map( ( blockType ) => ( {
					value: BLOCK + blockType.name,
					label: blockType.title,
				} ) ),
		],
		[ blockTypes, patterns ]
	);
	const value = [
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

	const nextName = editedName.trim();
	const isTaken = takenNames.includes( nextName );
	const isRepeat = slot.type === 'repeat';
	const { min, max } = getSlotLimits( slot );
	const change = ( changes: Partial< Slot > ) =>
		onChange( name, { ...slot, ...changes } );

	return (
		<>
			<ValidatedInputControl
				label={ __( 'Name' ) }
				description={
					nextName && nextName !== name && ! isTaken
						? __(
								'What instances already have in here belongs to the old name, and no longer shows.'
							)
						: undefined
				}
				customValidity={
					isTaken
						? {
								type: 'invalid',
								message: __(
									'Another slot in this pattern has this name.'
								),
							}
						: undefined
				}
				value={ editedName }
				onValueChange={ setEditedName }
				onBlur={ () => {
					if ( ! nextName ) {
						setEditedName( name );
					} else if ( ! isTaken && nextName !== name ) {
						onChange( nextName, slot );
					}
				} }
			/>
			<ToggleGroupControl
				isBlock
				label={ __( 'Content' ) }
				help={
					isRepeat
						? __(
								'Items of the same kind, like the cards of a grid. A button adds another one.'
							)
						: undefined
				}
				value={ slot.type }
				onChange={ ( type ) =>
					change( {
						type: type as Slot[ 'type' ],
						// Only items are counted.
						min: undefined,
						max: undefined,
					} )
				}
			>
				<ToggleGroupControlOption
					value="free"
					label={ __( 'Any blocks' ) }
				/>
				<ToggleGroupControlOption
					value="repeat"
					label={ __( 'Repeated items' ) }
				/>
			</ToggleGroupControl>
			{ isRepeat && <LimitControls slot={ slot } onChange={ change } /> }
			{ isRepeat && ( count < min || count > max ) && (
				<Notice.Root intent="warning">
					<Notice.Description>
						{ count < min
							? sprintf(
									/* translators: %d: Number of items. */
									_n(
										'The pattern has %d item in here, so new instances start with too few.',
										'The pattern has %d items in here, so new instances start with too few.',
										count
									),
									count
								)
							: sprintf(
									/* translators: %d: Number of items. */
									_n(
										'The pattern has %d item in here, so new instances start with too many.',
										'The pattern has %d items in here, so new instances start with too many.',
										count
									),
									count
								) }
					</Notice.Description>
				</Notice.Root>
			) }
			<SearchableChipSelectControl
				label={ __( 'Allowed blocks and patterns' ) }
				description={
					isRepeat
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
							.filter( ( item ) =>
								item.value.startsWith( prefix )
							)
							.map( ( item ) =>
								item.value.slice( prefix.length )
							);
						return names.length ? names : undefined;
					};
					change( {
						allowedPatterns: getNames( PATTERN ),
						allowedBlocks: getNames( BLOCK ),
					} );
				} }
			/>
		</>
	);
}

/**
 * The item of the panel that turns a container into a slot, which instances fill with
 * their own blocks.
 *
 * @param props            Component props.
 * @param props.clientId   Client ID of the block.
 * @param props.name       Name of the block type.
 * @param props.attributes Attributes of the block.
 */
export default function PatternSlotItem( {
	clientId,
	name: blockName,
	attributes,
}: PatternOptionsProps ) {
	const { updateBlockAttributes, __unstableMarkLastChangeAsPersistent } =
		useDispatch( blockEditorStore );
	const { blocks, count, isContainer } = useSelect(
		( select ) => {
			const {
				getBlocks,
				getBlockCount,
				getBlockListSettings,
				areInnerBlocksControlled,
			} = select( blockEditorStore );
			return {
				blocks: getBlocks(),
				count: getBlockCount( clientId ),
				isContainer:
					blockName !== 'core/block' &&
					!! getBlockListSettings( clientId ) &&
					! areInnerBlocksControlled( clientId ),
			};
		},
		[ clientId, blockName ]
	);

	const patternBlocks = getPatternBlocks( blocks );
	const metadata = attributes.metadata ?? {};
	const definition = getSlotDefinition( metadata );
	const definedSlot = metadata.slot as Partial< Slot > | string | undefined;

	if (
		! isContainer ||
		// This panel cannot show other types of slots, so it leaves them alone.
		( ! definition &&
			( typeof definedSlot === 'string' || definedSlot?.type ) ) ||
		// Slots cannot be nested.
		! patternBlocks.some( ( block ) => block.clientId === clientId )
	) {
		return null;
	}

	const takenNames = patternBlocks.flatMap( ( block ) =>
		block.clientId === clientId
			? []
			: ( getSlotDefinition( block.attributes.metadata )?.name ?? [] )
	);

	const update = ( nextMetadata: BlockMetadata ) => {
		updateBlockAttributes( clientId, { metadata: nextMetadata } );
		// Each change is a step to undo.
		__unstableMarkLastChangeAsPersistent();
	};

	const toggle = ( isSlot: boolean ) => {
		if ( ! isSlot ) {
			const { slot, ...others } = metadata;
			update( others );
			return;
		}
		const base = metadata.name || __( 'Content' );
		let name = base;
		for ( let index = 2; takenNames.includes( name ); index++ ) {
			name = `${ base } ${ index }`;
		}
		update( {
			...metadata,
			name,
			slot: { ...( definedSlot as object ), type: 'free' },
		} );
	};

	return (
		<ToolsPanelItem
			label={ __( 'Slot' ) }
			panelId={ clientId }
			hasValue={ () => !! definition }
			onSelect={ () => toggle( true ) }
			onDeselect={ () => toggle( false ) }
		>
			<Stack direction="column" gap="lg">
				<SwitchControl
					label={ __( 'Slot' ) }
					description={ __(
						'Instances can change the blocks in here. The ones you see are the default.'
					) }
					checked={ !! definition }
					onCheckedChange={ toggle }
				/>
				{ definition && (
					<SlotSettings
						// Starts over when the name changes elsewhere.
						key={ definition.name }
						name={ definition.name }
						slot={ definition.slot }
						count={ count }
						takenNames={ takenNames }
						onChange={ ( name, slot ) => {
							// The slot can have its own name, apart from the block.
							const { name: ownName, ...others } = slot;
							update(
								ownName
									? { ...metadata, slot: { ...slot, name } }
									: { ...metadata, name, slot: others }
							);
						} }
					/>
				) }
			</Stack>
		</ToolsPanelItem>
	);
}
