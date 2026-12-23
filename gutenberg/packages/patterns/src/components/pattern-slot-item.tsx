import {
	privateApis as blockEditorPrivateApis,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { store as blocksStore } from '@wordpress/blocks';
import { __experimentalToolsPanelItem as ToolsPanelItem } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	InputControl,
	RadioGroupControl,
	SearchableChipSelectControl,
	Stack,
	SwitchControl,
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

/**
 * A field for a number. It applies when it loses focus, so that a number with several
 * digits is one change.
 *
 * @param props             Component props.
 * @param props.label       Label of the field.
 * @param props.placeholder What an empty field means.
 * @param props.value       The number, if there is one.
 * @param props.getError    Returns what is wrong with a number, if anything.
 * @param props.onChange    Called with the new number, or `undefined` for an empty field.
 */
function LimitControl( {
	label,
	placeholder,
	value,
	getError,
	onChange,
}: {
	label: string;
	placeholder: string;
	value?: number;
	getError: ( value: number ) => string | undefined;
	onChange: ( value?: number ) => void;
} ) {
	const [ text, setText ] = useState< string >();
	const number = text ? Math.max( 0, parseInt( text, 10 ) ) : undefined;
	const error = number !== undefined ? getError( number ) : undefined;

	return (
		<InputControl
			type="number"
			min={ 0 }
			step={ 1 }
			label={ label }
			placeholder={ placeholder }
			description={ error }
			value={ text ?? String( value ?? '' ) }
			onValueChange={ setText }
			onBlur={ () => {
				setText( undefined );
				if ( text !== undefined && ! error && number !== value ) {
					onChange( number );
				}
			} }
		/>
	);
}

function SlotSettings( {
	name,
	slot,
	takenNames,
	onChange,
}: {
	name: string;
	slot: Slot;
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

	const isTaken = takenNames.includes( editedName.trim() );
	const isRepeat = slot.type === 'repeat';
	const limits = getSlotLimits( slot );
	const change = ( changes: Partial< Slot > ) =>
		onChange( name, { ...slot, ...changes } );

	return (
		<>
			<InputControl
				label={ __( 'Name' ) }
				description={
					isTaken
						? __( 'Another slot in this pattern has this name.' )
						: __(
								'Blocks in existing instances belong to this name. After a change, they no longer show.'
							)
				}
				value={ editedName }
				onValueChange={ setEditedName }
				onBlur={ () => {
					const nextName = editedName.trim();
					if ( ! nextName || isTaken ) {
						setEditedName( name );
					} else if ( nextName !== name ) {
						onChange( nextName, slot );
					}
				} }
			/>
			<RadioGroupControl
				label={ __( 'Content' ) }
				value={ slot.type }
				onValueChange={ ( type ) =>
					change( {
						type: type as Slot[ 'type' ],
						// Only items are counted.
						min: undefined,
						max: undefined,
					} )
				}
				items={ [
					{
						value: 'free',
						label: __( 'Any blocks' ),
					},
					{
						value: 'repeat',
						label: __( 'Repeated items' ),
						description: __(
							'For example, the cards of a grid. A button adds another one.'
						),
					},
				] }
			/>
			{ isRepeat && (
				<div className="patterns-pattern-slot-item__limits">
					<LimitControl
						label={ __( 'Minimum' ) }
						placeholder="1"
						value={ slot.min }
						getError={ ( min ) =>
							min > limits.max
								? __( 'This is more than the maximum.' )
								: undefined
						}
						onChange={ ( min ) => change( { min } ) }
					/>
					<LimitControl
						label={ __( 'Maximum' ) }
						placeholder={ __( 'No limit' ) }
						value={ slot.max }
						getError={ ( max ) =>
							max < Math.max( limits.min, 1 )
								? __( 'This is less than the minimum.' )
								: undefined
						}
						onChange={ ( max ) => change( { max } ) }
					/>
				</div>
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
	const { blocks, isContainer } = useSelect(
		( select ) => {
			const {
				getBlocks,
				getBlockListSettings,
				areInnerBlocksControlled,
			} = select( blockEditorStore );
			return {
				blocks: getBlocks(),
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
						'Each instance can have its own blocks in here. The ones that are here now are the default.'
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
