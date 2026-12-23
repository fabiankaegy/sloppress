import { store as blockEditorStore } from '@wordpress/block-editor';
import { store as blocksStore } from '@wordpress/blocks';
import { __experimentalToolsPanelItem as ToolsPanelItem } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	InputControl,
	SearchableChipSelectControl,
	Stack,
	SwitchControl,
} from '@wordpress/ui';
import { getPatternBlocks } from '../api/pattern-options';
import { unlock } from '../lock-unlock';
import type { BlockMetadata } from '../types';
import type { PatternOptionsProps } from './types';

// `true` is a slot without limits.
type Slot = true | { allowedBlocks?: string[]; allowedPatterns?: string[] };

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

function SlotSettings( {
	name,
	slot,
	takenNames,
	onChange,
}: {
	name: string;
	slot: Slot;
	takenNames: string[];
	onChange: ( metadata: { name?: string; slot?: Slot } ) => void;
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
	const limits = slot === true ? {} : slot;
	const value = [
		...( limits.allowedPatterns ?? [] ).map( ( item ) => PATTERN + item ),
		...( limits.allowedBlocks ?? [] ).map( ( item ) => BLOCK + item ),
	].map(
		( item ) =>
			items.find( ( { value: known } ) => known === item ) ?? {
				value: item,
				// It can come from code, or from a plugin that is not active.
				label: item.slice( item.indexOf( ':' ) + 1 ),
			}
	);

	const isTaken = takenNames.includes( editedName.trim() );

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
						onChange( { name: nextName, slot } );
					}
				} }
			/>
			<SearchableChipSelectControl
				label={ __( 'Allowed blocks and patterns' ) }
				description={ __(
					'Leave this empty to allow everything. With a single pattern, people get a button that adds another one.'
				) }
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
					const allowedPatterns = getNames( PATTERN );
					const allowedBlocks = getNames( BLOCK );
					onChange( {
						name,
						slot:
							allowedPatterns || allowedBlocks
								? {
										...( allowedPatterns && {
											allowedPatterns,
										} ),
										...( allowedBlocks && {
											allowedBlocks,
										} ),
									}
								: true,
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
	if (
		! isContainer ||
		// Slots cannot be nested.
		! patternBlocks.some( ( block ) => block.clientId === clientId )
	) {
		return null;
	}

	const metadata = attributes.metadata ?? {};
	const slot = metadata.slot as Slot | false | undefined;
	const takenNames = patternBlocks.flatMap( ( block ) => {
		const other = block.attributes.metadata as BlockMetadata | undefined;
		return block.clientId !== clientId && other?.slot && other.name
			? other.name
			: [];
	} );

	const update = ( changes: { name?: string; slot?: Slot } ) => {
		const { slot: previous, ...others } = metadata;
		updateBlockAttributes( clientId, {
			metadata: { ...others, ...changes },
		} );
		// Each change is a step to undo.
		__unstableMarkLastChangeAsPersistent();
	};

	const toggle = ( isSlot: boolean ) => {
		if ( ! isSlot ) {
			update( {} );
			return;
		}
		const base = metadata.name || __( 'Content' );
		let name = base;
		for ( let index = 2; takenNames.includes( name ); index++ ) {
			name = `${ base } ${ index }`;
		}
		update( { name, slot: true } );
	};

	return (
		<ToolsPanelItem
			label={ __( 'Slot' ) }
			panelId={ clientId }
			hasValue={ () => !! slot }
			onSelect={ () => toggle( true ) }
			onDeselect={ () => toggle( false ) }
		>
			<Stack direction="column" gap="lg">
				<SwitchControl
					label={ __( 'Slot' ) }
					description={ __(
						'Each instance can have its own blocks in here. The ones that are here now are the default.'
					) }
					checked={ !! slot }
					onCheckedChange={ toggle }
				/>
				{ !! slot && (
					<SlotSettings
						// Starts over when the name changes elsewhere.
						key={ metadata.name }
						name={ metadata.name ?? '' }
						slot={ slot }
						takenNames={ takenNames }
						onChange={ update }
					/>
				) }
			</Stack>
		</ToolsPanelItem>
	);
}
