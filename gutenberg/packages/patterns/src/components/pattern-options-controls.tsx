import {
	BlockControls,
	InspectorControls,
	store as blockEditorStore,
	useBlockDisplayInformation,
} from '@wordpress/block-editor';
import {
	MenuGroup,
	MenuItemsChoice,
	ToolbarDropdownMenu,
	__experimentalItem as WCItem,
	__experimentalItemGroup as ItemGroup,
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import { Icon, Notice, Stack } from '@wordpress/ui';
import {
	getBlockOptions,
	getCanDiffer,
	getDefaultChoice,
	getPatternBlocks,
	getShownChoice,
	getUniqueSlug,
	isVisibilityOption,
	keepOtherChoices,
	setBlockOption,
	showChoice,
} from '../api/pattern-options';
import {
	collapsePresets,
	expandPresets,
	getOptionPresets,
} from '../api/pattern-option-presets';
import AddPatternOptionModal from './add-pattern-option-modal';
import PatternOptionItem from './pattern-option-item';
import PatternOverridesControls, {
	hasOverrides,
	setOverrides,
} from './pattern-overrides-controls';
import PatternSlotItem from './pattern-slot-item';
import type { PatternOptionDefinition } from '../api/pattern-options';
import type { PatternOptionChangeSettings, PatternOptionsProps } from './types';

type Attributes = PatternOptionsProps[ 'attributes' ];

/**
 * Sets the attributes that are gone to `undefined`, because an update keeps the others.
 */
const unsetMissing = (
	before: Attributes,
	after: Attributes
): Attributes => ( {
	...Object.fromEntries(
		Object.keys( before ).map( ( key ) => [ key, undefined ] )
	),
	...after,
} );

/**
 * Returns a function that changes the blocks of the pattern that have an option. Blocks
 * can share one, and then have the same choices.
 */
function useUpdateOption() {
	const { getBlocks, getSettings } = useSelect( blockEditorStore );
	const {
		updateBlockAttributes,
		__unstableMarkNextChangeAsNotPersistent,
		__unstableMarkLastChangeAsPersistent,
	} = useDispatch( blockEditorStore );

	return (
		name: string,
		change: ( attributes: Attributes ) => Attributes,
		{
			isPersistent = true,
			isTyping = false,
			clientId,
		}: {
			isPersistent?: boolean;
			isTyping?: boolean;
			clientId?: string;
		} = {}
	) => {
		const changes: Record< string, Attributes > = {};
		const presets = getOptionPresets( getSettings() );
		for ( const block of getPatternBlocks( getBlocks() ) ) {
			const attributes = expandPresets( block.attributes, presets );
			if (
				! getBlockOptions( attributes )[ name ] ||
				( clientId && block.clientId !== clientId )
			) {
				continue;
			}
			const next = change( attributes );
			if ( next !== attributes ) {
				changes[ block.clientId ] = unsetMissing(
					attributes,
					collapsePresets( next, presets )
				);
			}
		}

		const clientIds = Object.keys( changes );
		if ( ! clientIds.length ) {
			return;
		}
		if ( ! isPersistent ) {
			__unstableMarkNextChangeAsNotPersistent();
		}
		updateBlockAttributes( clientIds, changes, { uniqueByBlock: true } );
		if ( isPersistent && ! isTyping ) {
			// Otherwise, all changes in a row would be a single step to undo, because
			// they change the same attribute.
			__unstableMarkLastChangeAsPersistent();
		}
	};
}

/**
 * Lets the author of a synced pattern define what an instance can change about a block:
 * its content, its options, and whether it is a slot.
 *
 * The toolbar has the choices of the options. The block in the editor looks like the
 * selected one, and changes to the block then belong to it.
 *
 * @param props            Component props.
 * @param props.clientId   Client ID of the block.
 * @param props.name       Name of the block type.
 * @param props.attributes Attributes of the block.
 */
export default function PatternOptionsControls( {
	clientId,
	name: blockName,
	attributes: savedAttributes,
}: PatternOptionsProps ) {
	const { getSelectedBlock } = useSelect( blockEditorStore );
	const {
		updateBlockAttributes,
		__unstableMarkNextChangeAsNotPersistent,
		__unstableMarkLastChangeAsPersistent,
	} = useDispatch( blockEditorStore );
	const updateOption = useUpdateOption();
	const blockTitle = useBlockDisplayInformation( clientId )?.title ?? '';
	const { blocks, presets } = useSelect( ( select ) => {
		const { getBlocks, getSettings } = select( blockEditorStore );
		return {
			blocks: getBlocks(),
			presets: getOptionPresets( getSettings() ),
		};
	}, [] );
	const attributes = useMemo(
		() => expandPresets( savedAttributes, presets ),
		[ savedAttributes, presets ]
	);
	// Which choice shows follows from the blocks, unless several look the same.
	const [ selected, setSelected ] = useState< Record< string, string > >(
		{}
	);
	const [ isAdding, setIsAdding ] = useState( false );
	const [ isMenuOpen, setIsMenuOpen ] = useState( false );
	const addButtonRef = useRef< HTMLButtonElement >( null );
	const isMobile = useViewportMatch( 'medium', '<' );

	const { isPatternBlock, options, blocksByOption } = useMemo( () => {
		const patternBlocks = getPatternBlocks( blocks );
		const _blocksByOption: Record< string, Attributes[] > = {};
		for ( const block of patternBlocks ) {
			const blockAttributes = expandPresets( block.attributes, presets );
			for ( const name in getBlockOptions( blockAttributes ) ) {
				( _blocksByOption[ name ] ??= [] ).push( blockAttributes );
			}
		}
		return {
			isPatternBlock: patternBlocks.some(
				( block ) => block.clientId === clientId
			),
			options: getBlockOptions( attributes ),
			blocksByOption: _blocksByOption,
		};
	}, [ blocks, clientId, attributes, presets ] );

	const getShown = ( name: string ) =>
		getShownChoice(
			blocksByOption[ name ] ?? [ attributes ],
			name,
			selected[ name ]
		);
	const getDefault = ( name: string ) =>
		getDefaultChoice( options[ name ] ).value;

	// Gives a change of the block to the choice that shows.
	const previousAttributesRef = useRef( savedAttributes );
	useEffect( () => {
		const before = previousAttributesRef.current;
		previousAttributesRef.current = savedAttributes;
		if (
			! isPatternBlock ||
			before === savedAttributes ||
			// The choices changed too, so this is an undo, or a change from here.
			before.metadata?.options !== savedAttributes.metadata?.options
		) {
			return;
		}

		const canDiffer = getCanDiffer( blockName, attributes );
		const next = Object.keys( options )
			.filter(
				( name ) =>
					// The choices of a preset are not the ones of this block.
					! options[ name ].preset &&
					getShown( name ) !== getDefault( name )
			)
			.reduce< Attributes >(
				( result, name ) =>
					keepOtherChoices(
						before,
						result,
						name,
						getShown( name ),
						canDiffer
					),
				savedAttributes
			);
		if ( next !== savedAttributes ) {
			__unstableMarkNextChangeAsNotPersistent();
			updateBlockAttributes( clientId, { metadata: next.metadata } );
		}
	} );

	// Shows the default again when a block is selected that does not have the option.
	const leaveRef = useRef( () => {} );
	useEffect( () => {
		leaveRef.current = () => {
			const selectedOptions = getBlockOptions(
				expandPresets( getSelectedBlock()?.attributes ?? {}, presets )
			);
			for ( const name in options ) {
				if ( isPatternBlock && ! selectedOptions[ name ] ) {
					updateOption(
						name,
						( current ) =>
							showChoice( current, name, getDefault( name ) ),
						{ isPersistent: false }
					);
				}
			}
		};
	} );
	useEffect( () => () => leaveRef.current(), [] );

	if ( ! isPatternBlock ) {
		return null;
	}

	const designOptions = Object.entries( options ).filter(
		( [ , option ] ) => ! isVisibilityOption( option )
	);

	// The choices that show instead of the default.
	const designed = designOptions.flatMap(
		( [ name, { label, choices } ] ) => {
			const shown = getShown( name );
			return shown === getDefault( name )
				? []
				: {
						name,
						label: label ?? name,
						choice:
							choices.find( ( { value } ) => value === shown )
								?.label ?? shown,
					};
		}
	);

	const hasOwnDesign = designed.some(
		( { name } ) => ! options[ name ].preset
	);

	const design = ( name: string, value: string ) => {
		setSelected( { ...selected, [ name ]: value } );
		updateOption( name, ( current ) => showChoice( current, name, value ), {
			isPersistent: false,
		} );
	};

	const showDefaults = () => {
		setSelected( {} );
		for ( const { name } of designed ) {
			updateOption(
				name,
				( current ) => showChoice( current, name, getDefault( name ) ),
				{ isPersistent: false }
			);
		}
	};

	const replaceAttributes = ( next: Attributes ) => {
		updateBlockAttributes(
			clientId,
			unsetMissing( attributes, collapsePresets( next, presets ) )
		);
		__unstableMarkLastChangeAsPersistent();
	};

	const addOption = ( name: string, option: PatternOptionDefinition ) =>
		replaceAttributes( setBlockOption( attributes, name, option ) );

	const changeOption = (
		name: string,
		change: ( option: PatternOptionDefinition ) => PatternOptionDefinition,
		{
			show,
			removed,
			isOnlyThisBlock,
			isTyping,
		}: PatternOptionChangeSettings = {}
	) => {
		// A choice that goes away cannot be the one that shows.
		const next =
			show ??
			( removed === getShown( name ) ? getDefault( name ) : undefined );
		if ( next ) {
			setSelected( { ...selected, [ name ]: next } );
		}
		updateOption(
			name,
			( current ) => {
				const shown = next
					? showChoice( current, name, getDefault( name ) )
					: current;
				const changed = setBlockOption(
					shown,
					name,
					change( getBlockOptions( shown )[ name ] )
				);
				return next ? showChoice( changed, name, next ) : changed;
			},
			{ clientId: isOnlyThisBlock ? clientId : undefined, isTyping }
		);
	};

	const removeOption = ( name: string ) =>
		updateOption(
			name,
			( current ) =>
				setBlockOption(
					showChoice( current, name, getDefault( name ) ),
					name
				),
			{ clientId }
		);

	const removeAllOptions = ( current: Attributes ) =>
		Object.keys( options ).reduce(
			( result, name ) =>
				setBlockOption(
					showChoice( result, name, getDefault( name ) ),
					name
				),
			current
		);

	const getToolbarText = () => {
		// A single option is always there. More of them would not fit in the toolbar.
		if ( ! designed.length && designOptions.length > 1 ) {
			return __( 'Default design' );
		}
		if ( designed.length > 1 ) {
			return designed.map( ( { choice } ) => choice ).join( ', ' );
		}
		const [ name, option ] = designOptions[ 0 ];
		const { label, value } = getDefaultChoice( option );
		return sprintf(
			/* translators: 1: Label of an option, for example "Background". 2: Label of the choice that shows, for example "Grey". */
			__( '%1$s: %2$s' ),
			designed[ 0 ]?.label ?? option.label ?? name,
			designed[ 0 ]?.choice ?? label ?? value
		);
	};

	return (
		<>
			{ /* It changes the whole block, and stays in view while the styles are open. */ }
			{ designOptions.length > 0 && (
				<BlockControls group="block">
					<ToolbarDropdownMenu
						icon={ null }
						label={ sprintf(
							/* translators: %s: What shows right now, for example "Background: Grey". */
							__( '%s (design a choice)' ),
							getToolbarText()
						) }
						text={ getToolbarText() }
						popoverProps={ { placement: 'bottom-start' } }
					>
						{ ( { onClose } ) =>
							designOptions.map(
								( [ name, { label, choices } ] ) => (
									<MenuGroup
										key={ name }
										label={ label ?? name }
									>
										<MenuItemsChoice
											value={ getShown( name ) }
											choices={ choices.map(
												( choice ) => ( {
													value: choice.value,
													label:
														choice.label ??
														choice.value,
												} )
											) }
											onSelect={ ( value ) => {
												design( name, value );
												onClose();
											} }
										/>
									</MenuGroup>
								)
							)
						}
					</ToolbarDropdownMenu>
				</BlockControls>
			) }
			<InspectorControls>
				<ToolsPanel
					label={ __( 'Pattern instances' ) }
					panelId={ clientId }
					resetAll={ () => {
						const next = removeAllOptions( attributes );
						const { slot, ...metadata } = next.metadata ?? {};
						replaceAttributes( {
							...next,
							metadata: hasOverrides( metadata )
								? setOverrides( metadata, false )
								: metadata,
						} );
					} }
					dropdownMenuProps={ {
						open: isMenuOpen,
						onToggle: setIsMenuOpen,
						...( ! isMobile && {
							popoverProps: {
								placement: 'left-start',
								// The same as for the panels of blocks.
								offset: 259,
							},
						} ),
					} }
				>
					<PatternOverridesControls
						clientId={ clientId }
						name={ blockName }
						attributes={ attributes }
						onChange={ ( metadata ) =>
							replaceAttributes( { ...attributes, metadata } )
						}
					/>
					<ToolsPanelItem
						label={ __( 'Options' ) }
						panelId={ clientId }
						hasValue={ () => Object.keys( options ).length > 0 }
						onSelect={ () => {
							// It would stay open on top of the modal.
							setIsMenuOpen( false );
							setIsAdding( true );
						} }
						onDeselect={ () =>
							replaceAttributes( removeAllOptions( attributes ) )
						}
					>
						<Stack direction="column" gap="sm">
							<ItemGroup isBordered isSeparated>
								{ Object.entries( options ).map(
									( [ name, option ] ) => (
										<PatternOptionItem
											key={ name }
											name={ name }
											option={ option }
											isShared={
												blocksByOption[ name ]?.length >
												1
											}
											onChange={ ( change, settings ) =>
												changeOption(
													name,
													change,
													settings
												)
											}
											onRemove={ () => {
												removeOption( name );
												addButtonRef.current?.focus();
											} }
										/>
									)
								) }
								<WCItem
									ref={ addButtonRef }
									aria-haspopup="dialog"
									onClick={ () => setIsAdding( true ) }
								>
									<Stack gap="sm" align="center">
										<Icon icon={ plus } />
										{ __( 'Add option' ) }
									</Stack>
								</WCItem>
							</ItemGroup>
							{ designed.length > 0 && (
								<Notice.Root intent="info">
									<Notice.Title>
										{ sprintf(
											/* translators: %s: Labels of choices, for example "Grey". */
											__( 'You are designing “%s”' ),
											designed
												.map( ( { choice } ) => choice )
												.join( ', ' )
										) }
									</Notice.Title>
									<Notice.Description>
										{ hasOwnDesign
											? __(
													'The default keeps its look when you change styles now.'
												)
											: __(
													'The theme sets this look, so changes to its styles do not apply.'
												) }
									</Notice.Description>
									<Notice.Actions>
										<Notice.ActionButton
											variant="outline"
											onClick={ showDefaults }
										>
											{ __( 'Back to default' ) }
										</Notice.ActionButton>
									</Notice.Actions>
								</Notice.Root>
							) }
						</Stack>
					</ToolsPanelItem>
					<PatternSlotItem
						clientId={ clientId }
						name={ blockName }
						attributes={ savedAttributes }
					/>
				</ToolsPanel>
			</InspectorControls>
			{ isAdding && (
				<AddPatternOptionModal
					blockTitle={ blockTitle }
					existingOptions={ Object.entries( blocksByOption )
						.filter( ( [ name ] ) => ! options[ name ] )
						.map( ( [ name, [ block ] ] ) => ( {
							name,
							label:
								getBlockOptions( block )[ name ].label ?? name,
						} ) ) }
					onAdd={ ( label, choices ) => {
						const name = getUniqueSlug(
							label,
							Object.keys( blocksByOption ),
							'option'
						);
						const values: string[] = [];
						addOption( name, {
							label,
							choices: choices.map( ( choice ) => {
								const value = getUniqueSlug(
									choice.label,
									values,
									'choice'
								);
								values.push( value );
								return { value, ...choice };
							} ),
						} );
						setSelected( {
							...selected,
							// The one that has no design yet.
							[ name ]: values[ choices[ 1 ].hidden ? 0 : 1 ],
						} );
					} }
					presets={ Object.entries( presets ?? {} )
						.filter(
							( [ preset ] ) =>
								! Object.values( options ).some(
									( option ) => option.preset === preset
								)
						)
						.map( ( [ name, { label } ] ) => ( {
							name,
							label: label ?? name,
						} ) ) }
					onUsePreset={ ( preset ) =>
						replaceAttributes(
							setBlockOption(
								savedAttributes,
								getUniqueSlug(
									preset,
									Object.keys( blocksByOption ),
									'option'
								),
								{ ...presets![ preset ], preset }
							)
						)
					}
					onJoin={ ( name ) => {
						const { preset, ...option } = getBlockOptions(
							blocksByOption[ name ][ 0 ]
						)[ name ];
						addOption( name, {
							...option,
							choices: option.choices.map(
								( { value, label, hidden } ) => ( {
									value,
									label,
									// Both blocks show and hide together.
									...( isVisibilityOption( option ) &&
										hidden && { hidden } ),
								} )
							),
						} );
					} }
					onClose={ () => setIsAdding( false ) }
				/>
			) }
		</>
	);
}
