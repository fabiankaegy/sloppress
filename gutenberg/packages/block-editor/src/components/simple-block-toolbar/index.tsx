import clsx from 'clsx';
import { getBlockSupport, getBlockType } from '@wordpress/blocks';
import { useMergeRefs } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import BlockControls from '../block-controls';
import BlockEditVisuallyButton from '../block-edit-visually-button';
import { useBlockElement } from '../block-list/use-block-props/use-block-refs';
import BlockMover from '../block-mover';
import { getBlockDisplayTitle } from '../block-title/use-block-display-title';
import __unstableBlockToolbarLastItem from '../block-toolbar/block-toolbar-last-item';
import ChangeDesign from '../block-toolbar/change-design';
import EditSectionButton from '../block-toolbar/edit-section-button';
import SwitchSectionStyle from '../block-toolbar/switch-section-style';
import { useShowHoveredOrFocusedGestures } from '../block-toolbar/utils';
import { ViewportVisibilityToolbar } from '../block-visibility';
import { BlockGroupToolbar } from '../convert-to-group-buttons';
import NoteIconToolbarSlotFill from '../collab/note-icon-toolbar-slot';
import { store as blockEditorStore } from '../../store';
import BlockName from './block-name';
import DeleteButton from './delete-button';
import { getLayoutEntries } from './groups';
import LayoutButton from './layout-button';
import {
	createMenuEntriesStore,
	MenuEntriesProvider,
	MenuEntry,
	useMenuEntriesList,
} from './menu';
import type { Item } from './menu';
import Options from './options';
import MoreTools from './more-tools';
import SelectionToolbar, { useIsPointerUp } from './selection-toolbar';
import type {
	SimpleBlockToolbarProps,
	SimpleBlockToolbarVariants,
} from './types';

export { default as ParentsMenu } from './parents-menu';

const NO_VARIANTS: SimpleBlockToolbarVariants = {};

/**
 * A block toolbar where every button explains itself, always in the same order:
 * the name of the block, moving, what people do most with this block, Options,
 * and Delete.
 *
 * Blocks and plugins do not have to know about it. The controls that they add
 * with `BlockControls` move to the Options menu on their own, because
 * `ToolbarButton`, `ToolbarDropdownMenu`, and `ToolbarGroup` ask where they are.
 * What does not use these components stays in the toolbar as it is.
 *
 * @param props
 * @param props.clientIds
 * @param props.className
 * @param props.toolbarRef
 * @param props.parentSelector
 * @param props.hideDragHandle
 * @param props.isFloating
 * @param props.isVisual
 * @param props.controlGroups
 * @param props.showChangeDesign
 * @param props.showSectionStyle
 * @param props.showGroupButtons
 * @param props.showVisibility
 * @param props.canEdit
 */
export default function SimpleBlockToolbar( {
	clientIds,
	className,
	toolbarRef,
	parentSelector,
	hideDragHandle,
	isFloating,
	isVisual,
	controlGroups,
	showChangeDesign,
	showSectionStyle,
	showGroupButtons,
	showVisibility,
	canEdit,
}: SimpleBlockToolbarProps ) {
	const [ store ] = useState( createMenuEntriesStore );
	const [ parentStore ] = useState( createMenuEntriesStore );
	const entries: Item[] = useMenuEntriesList( store );
	const parentEntries: Item[] = useMenuEntriesList( parentStore );
	const ref = useRef< HTMLDivElement >( null );
	const nameRef = useRef< HTMLDivElement >( null );
	const nameGestures = useShowHoveredOrFocusedGestures( { ref: nameRef } );
	const isSingleBlock = clientIds.length === 1;

	const { isContainer, isText, selectionKey, parentTitle, variants } =
		useSelect(
			( select ) => {
				const {
					getBlockName,
					getBlockRootClientId,
					getSelectionStart,
					getSelectionEnd,
					getSettings,
				} = select( blockEditorStore );
				const start = getSelectionStart();
				const end = getSelectionEnd();
				const name = getBlockName( clientIds[ 0 ] ) ?? '';
				const { simpleBlockToolbar } = getSettings() as {
					simpleBlockToolbar?: SimpleBlockToolbarVariants | boolean;
				};
				return {
					isContainer:
						isSingleBlock && !! getBlockSupport( name, 'layout' ),
					isText: isSingleBlock && !! getBlockType( name )?.merge,
					// Only there when some text is selected.
					selectionKey:
						isSingleBlock &&
						start.attributeKey !== undefined &&
						start.attributeKey === end.attributeKey &&
						start.offset !== end.offset
							? `${ start.offset }-${ end.offset }`
							: '',
					parentTitle:
						getBlockDisplayTitle(
							select,
							getBlockRootClientId( clientIds[ 0 ] )
						) ?? '',
					variants:
						typeof simpleBlockToolbar === 'object'
							? simpleBlockToolbar
							: NO_VARIANTS,
				};
			},
			[ clientIds, isSingleBlock ]
		);

	const layoutEntries = getLayoutEntries( entries, isContainer );
	const hasLayoutButton = !! layoutEntries.length;
	useLayoutEffect( () => {
		store.setMaximumPrimary( hasLayoutButton ? 1 : 2 );
	}, [ store, hasLayoutButton ] );

	const blockElement = useBlockElement( clientIds[ 0 ] );
	const isPointerUp = useIsPointerUp( blockElement );
	const isTextSelected = !! selectionKey && isPointerUp;
	const isFormattingAtSelection =
		isTextSelected &&
		isFloating &&
		variants.formatting === 'selection' &&
		!! blockElement;
	const hasMovers =
		( ! isTextSelected || isFormattingAtSelection ) &&
		( ! isText || variants.hasMoversForText !== false );
	const formatting = (
		<BlockControls.Slot
			group="inline"
			className="block-editor-block-toolbar__slot"
		/>
	);

	return (
		<div
			ref={ useMergeRefs( [ ref, toolbarRef ?? null ] ) }
			className={ clsx( className, 'block-editor-simple-block-toolbar' ) }
		>
			{ parentSelector }
			<div
				ref={ nameRef }
				className="block-editor-simple-block-toolbar__section block-editor-simple-block-toolbar__name"
				{ ...nameGestures }
			>
				<BlockName clientIds={ clientIds } />
				{ showVisibility && (
					<ViewportVisibilityToolbar clientIds={ clientIds } />
				) }
			</div>
			{ hasMovers && (
				<div className="block-editor-simple-block-toolbar__section">
					<BlockMover
						clientIds={ clientIds }
						hideDragHandle={ hideDragHandle }
						hasArrows
					/>
				</div>
			) }
			<div className="block-editor-simple-block-toolbar__actions">
				{ controlGroups.includes( 'inline' ) && isVisual && (
					<div className="block-editor-simple-block-toolbar__section">
						{ isFormattingAtSelection ? (
							<SelectionToolbar
								element={ blockElement }
								selectionKey={ selectionKey }
								toolbarRef={ ref }
							>
								{ formatting }
							</SelectionToolbar>
						) : (
							<MenuEntriesProvider
								// Formatting is for the text that is selected.
								store={ isTextSelected ? undefined : store }
							>
								{ formatting }
							</MenuEntriesProvider>
						) }
					</div>
				) }
				<div className="block-editor-simple-block-toolbar__section">
					{ hasLayoutButton && (
						<LayoutButton
							entries={ layoutEntries }
							store={ store }
						/>
					) }
					<MoreTools>
						<MenuEntriesProvider store={ store }>
							{ isSingleBlock && (
								<MenuEntry isPrimary>
									{ canEdit && (
										<EditSectionButton
											clientId={ clientIds[ 0 ] }
										/>
									) }
									{ showChangeDesign && (
										<ChangeDesign
											clientId={ clientIds[ 0 ] }
										/>
									) }
								</MenuEntry>
							) }
							{ showSectionStyle && (
								<MenuEntry section="styles">
									<SwitchSectionStyle
										clientId={ clientIds[ 0 ] }
									/>
								</MenuEntry>
							) }
							{ showGroupButtons && (
								<MenuEntry section="group">
									<BlockGroupToolbar />
								</MenuEntry>
							) }
							{ isVisual &&
								controlGroups
									.filter( ( group ) => group !== 'inline' )
									.map( ( group ) => (
										<MenuEntriesProvider
											key={ group }
											store={
												group === 'parent'
													? parentStore
													: store
											}
										>
											<BlockControls.Slot
												group={ group }
												className="block-editor-block-toolbar__slot"
											/>
										</MenuEntriesProvider>
									) ) }
							{ isVisual && controlGroups.includes( 'other' ) && (
								<__unstableBlockToolbarLastItem.Slot />
							) }
							<MenuEntry isPrimary>
								<BlockEditVisuallyButton
									clientIds={ clientIds }
								/>
							</MenuEntry>
						</MenuEntriesProvider>
					</MoreTools>
					<NoteIconToolbarSlotFill.Slot fillProps={ { clientIds } } />
				</div>
				<div className="block-editor-simple-block-toolbar__section">
					<Options
						clientIds={ clientIds }
						store={ store }
						entries={ entries.filter(
							( entry ) => ! layoutEntries.includes( entry )
						) }
						parent={ {
							title: parentTitle,
							store: parentStore,
							entries: parentEntries,
						} }
					/>
				</div>
			</div>
			<div className="block-editor-simple-block-toolbar__last">
				<DeleteButton clientIds={ clientIds } />
			</div>
		</div>
	);
}
