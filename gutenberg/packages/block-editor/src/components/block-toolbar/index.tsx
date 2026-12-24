import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { useRef } from '@wordpress/element';
import { useViewportMatch } from '@wordpress/compose';
import {
	getBlockType,
	hasBlockSupport,
	isReusableBlock,
	isTemplatePart,
} from '@wordpress/blocks';
import { ToolbarGroup } from '@wordpress/components';
import { store as preferencesStore } from '@wordpress/preferences';
import { Stack } from '@wordpress/ui';
import BlockMover from '../block-mover';
import BlockParentSelector from '../block-parent-selector';
import BlockControls from '../block-controls';
import __unstableBlockToolbarLastItem from './block-toolbar-last-item';
import BlockSettingsMenu from '../block-settings-menu';
import { BlockLockToolbar } from '../block-lock';
import { ViewportVisibilityToolbar } from '../block-visibility';
import { BlockGroupToolbar } from '../convert-to-group-buttons';
import BlockEditVisuallyButton from '../block-edit-visually-button';
import { useShowHoveredOrFocusedGestures } from './utils';
import { store as blockEditorStore } from '../../store';
import NavigableToolbar from '../navigable-toolbar';
import { useHasBlockToolbar } from './use-has-block-toolbar';
import ChangeDesign from './change-design';
import SwitchSectionStyle from './switch-section-style';
import EditSectionButton from './edit-section-button';
import { unlock } from '../../lock-unlock';
import BlockToolbarIcon from './block-toolbar-icon';
import SimpleBlockToolbar, { ParentsMenu } from '../simple-block-toolbar';
import { hasViewportBlockStyleState } from '../../hooks/block-style-state';
import type { BlockToolbarProps, PrivateBlockToolbarProps } from './types';

/**
 * Renders the block toolbar.
 *
 * @see https://github.com/WordPress/gutenberg/blob/HEAD/packages/block-editor/src/components/block-toolbar/README.md
 *
 * @param props                             Components props.
 * @param props.hideDragHandle              Show or hide the Drag Handle for drag and drop functionality.
 * @param props.focusOnMount                Focus the toolbar when mounted.
 * @param props.__experimentalInitialIndex  The initial index of the toolbar item to focus.
 * @param props.__experimentalOnIndexChange Callback function to be called when the index of the focused toolbar item changes.
 * @param props.variant                     Style variant of the toolbar: `toolbar` for a toolbar with its own surface, `unstyled` for a flat bar.
 * @param props.showPlaceholder             While no block is selected, show the default block's icon and the mover, disabled.
 * @param props.isFloating                  For the toolbar that floats next to the block: show the parent selector before the toolbar, on its own surface.
 * @param props.toolbarRef                  Receives the toolbar box, which follows the parent selector.
 */
export function PrivateBlockToolbar( {
	hideDragHandle,
	focusOnMount,
	__experimentalInitialIndex,
	__experimentalOnIndexChange,
	variant = 'unstyled',
	showPlaceholder = false,
	isFloating = false,
	toolbarRef,
}: PrivateBlockToolbarProps ) {
	const {
		blockClientId,
		blockClientIds,
		isDefaultEditingMode,
		blockType,
		toolbarKey,
		shouldShowVisualToolbar,
		showParentSelector,
		isUsingBindings,
		isSectionContainer,
		hasContentOnlyLocking,
		showChangeDesignButton,
		showSlots,
		showGroupButtons,
		showLockButtons,
		showBlockVisibilityButton,
		showSwitchSectionStyleButton,
		showStyleStateSlot,
		canEdit,
		isSimple,
		hasParentsMenu,
	} = useSelect( ( select ) => {
		const { canEditBlock } = select( blockEditorStore );
		const {
			getBlockName,
			getBlockMode,
			getSelectedBlockClientIds,
			isBlockValid,
			getBlockEditingMode,
			getBlockAttributes,
			getTemplateLock,
			getParentSectionBlock,
			getEnabledBlockParents,
			isZoomOut,
			isSectionBlock,
			isOpenLayoutBlock,
			getSelectedBlockStyleState,
			isResponsiveEditing,
		} = unlock( select( blockEditorStore ) );
		const selectedBlockClientIds = getSelectedBlockClientIds();
		const selectedBlockClientId = selectedBlockClientIds[ 0 ];
		const parentSection = getParentSectionBlock( selectedBlockClientId );
		// The parent is the nearest one shown in List View and the breadcrumb,
		// skipping any disabled blocks in between.
		const parentClientId = getEnabledBlockParents(
			selectedBlockClientId,
			true
		)[ 0 ];
		const parentBlockName = getBlockName( parentClientId );
		const parentBlockType = getBlockType( parentBlockName );
		const editingMode = getBlockEditingMode( selectedBlockClientId );
		const _isDefaultEditingMode = editingMode === 'default';
		const _blockName = getBlockName( selectedBlockClientId );
		const isValid = selectedBlockClientIds.every( ( id: string ) =>
			isBlockValid( id )
		);
		const isVisual = selectedBlockClientIds.every(
			( id: string ) => getBlockMode( id ) === 'visual'
		);
		const _isUsingBindings =
			selectedBlockClientIds.length > 0 &&
			selectedBlockClientIds.every(
				( clientId: string ) =>
					!! getBlockAttributes( clientId )?.metadata?.bindings
			);

		// If one or more selected blocks are locked, do not show the BlockGroupToolbar.
		const _hasTemplateLock = selectedBlockClientIds.some(
			( id: string ) => getTemplateLock( id ) === 'contentOnly'
		);

		const _isZoomOut = isZoomOut();
		const _isSectionBlock = isSectionBlock( selectedBlockClientId );
		const _canEditBlock = canEditBlock( selectedBlockClientId );
		const _showSwitchSectionStyleButton =
			_canEditBlock && ( _isZoomOut || _isSectionBlock );

		const _isEditingResponsiveStyleState =
			!! selectedBlockClientId &&
			isResponsiveEditing() &&
			hasViewportBlockStyleState(
				getSelectedBlockStyleState( selectedBlockClientId )
			);

		const _isSimple = !! select( preferencesStore ).get(
			'core',
			'simpleBlockToolbar'
		);

		return {
			blockClientId: selectedBlockClientId,
			blockClientIds: selectedBlockClientIds,
			isDefaultEditingMode: _isDefaultEditingMode,
			blockType: selectedBlockClientId && getBlockType( _blockName ),
			shouldShowVisualToolbar: isValid && isVisual,
			toolbarKey: `${ selectedBlockClientId }${ parentClientId }`,
			showParentSelector:
				! _isZoomOut &&
				parentBlockType &&
				( editingMode !== 'contentOnly' || !! parentSection ) &&
				getBlockEditingMode( parentClientId ) !== 'disabled' &&
				hasBlockSupport(
					parentBlockType,
					'__experimentalParentSelector',
					true
				) &&
				selectedBlockClientIds.length === 1,
			isUsingBindings: _isUsingBindings,
			// Their controls are about the layout.
			isSectionContainer:
				_isSectionBlock ||
				( !! parentSection &&
					isOpenLayoutBlock( selectedBlockClientId ) ),
			hasContentOnlyLocking: _hasTemplateLock,
			// Sections, and all blocks while they are arranged like sections.
			showChangeDesignButton:
				_canEditBlock && ( _isZoomOut || _isSectionBlock ),
			showSlots: ! _isZoomOut && ! _isEditingResponsiveStyleState,
			showStyleStateSlot: ! _isZoomOut && _isEditingResponsiveStyleState,
			showGroupButtons: ! _isZoomOut,
			showLockButtons: ! _isZoomOut,
			showBlockVisibilityButton: ! _isZoomOut,
			showSwitchSectionStyleButton: _showSwitchSectionStyleButton,
			canEdit: _canEditBlock,
			isSimple: _isSimple,
			hasParentsMenu:
				_isSimple &&
				getEnabledBlockParents( selectedBlockClientId, true ).length >
					1,
		};
	}, [] );

	// Handles highlighting the current block outline on hover or focus of the
	// block type toolbar area.
	const nodeRef = useRef< HTMLDivElement >( null );
	const showHoveredOrFocusedGestures = useShowHoveredOrFocusedGestures( {
		ref: nodeRef,
	} );

	const isLargeViewport = ! useViewportMatch( 'medium', '<' );

	const hasBlockToolbar = useHasBlockToolbar();
	const isPlaceholder = showPlaceholder && ! blockClientIds.length;
	if ( ! hasBlockToolbar && ! isPlaceholder ) {
		return null;
	}

	const isMultiToolbar = blockClientIds.length > 1;
	const isSynced =
		isReusableBlock( blockType ) || isTemplatePart( blockType );

	const classes = clsx( 'block-editor-block-contextual-toolbar', {
		'is-placeholder': isPlaceholder,
		'is-floating': isFloating,
	} );

	const innerClasses = clsx( 'block-editor-block-toolbar', {
		'is-synced': isSynced,
		'is-connected': isUsingBindings,
	} );

	const parentSelector = showParentSelector &&
		! isMultiToolbar &&
		isLargeViewport && (
			<BlockParentSelector>
				{ hasParentsMenu && <ParentsMenu clientId={ blockClientId } /> }
			</BlockParentSelector>
		);

	const toolbar = (
		<div ref={ toolbarRef } className={ innerClasses }>
			{ ! isFloating && parentSelector }
			{ ( shouldShowVisualToolbar ||
				isMultiToolbar ||
				isPlaceholder ) && (
				<div ref={ nodeRef } { ...showHoveredOrFocusedGestures }>
					<ToolbarGroup className="block-editor-block-toolbar__block-controls">
						<BlockToolbarIcon
							clientIds={ blockClientIds }
							isSynced={ isSynced }
						/>
						{ ! isPlaceholder &&
							isDefaultEditingMode &&
							showBlockVisibilityButton && (
								<ViewportVisibilityToolbar
									clientIds={ blockClientIds }
								/>
							) }
						{ ! isPlaceholder &&
							! isMultiToolbar &&
							isDefaultEditingMode &&
							showLockButtons && (
								<BlockLockToolbar clientId={ blockClientId } />
							) }
						<BlockMover
							clientIds={ blockClientIds }
							hideDragHandle={ hideDragHandle }
						/>
					</ToolbarGroup>
				</div>
			) }
			{ ! hasContentOnlyLocking &&
				shouldShowVisualToolbar &&
				isMultiToolbar &&
				showGroupButtons && <BlockGroupToolbar /> }
			{ ! isPlaceholder && ! isMultiToolbar && canEdit && (
				<EditSectionButton clientId={ blockClientIds[ 0 ] } />
			) }
			{ showChangeDesignButton && ! isMultiToolbar && (
				<ChangeDesign clientId={ blockClientIds[ 0 ] } />
			) }
			{ showSwitchSectionStyleButton && (
				<SwitchSectionStyle clientId={ blockClientIds[ 0 ] } />
			) }
			{ ! isPlaceholder && shouldShowVisualToolbar && (
				<>
					{ ! isSectionContainer && (
						<>
							{ showSlots && (
								<>
									<BlockControls.Slot
										group="parent"
										className="block-editor-block-toolbar__slot"
									/>
									<BlockControls.Slot
										group="block"
										className="block-editor-block-toolbar__slot"
									/>
									<BlockControls.Slot className="block-editor-block-toolbar__slot" />
									<BlockControls.Slot
										group="inline"
										className="block-editor-block-toolbar__slot"
									/>
								</>
							) }
							{ showStyleStateSlot && (
								<BlockControls.Slot
									group="style-state"
									className="block-editor-block-toolbar__slot"
								/>
							) }
						</>
					) }
					{ showSlots && (
						<>
							<BlockControls.Slot
								group="other"
								className="block-editor-block-toolbar__slot"
							/>
							<__unstableBlockToolbarLastItem.Slot />
						</>
					) }
				</>
			) }
			<BlockEditVisuallyButton clientIds={ blockClientIds } />
			<BlockSettingsMenu clientIds={ blockClientIds } />
		</div>
	);

	const simpleToolbar = isSimple && ! isPlaceholder && (
		<SimpleBlockToolbar
			clientIds={ blockClientIds }
			className={ innerClasses }
			toolbarRef={ toolbarRef }
			parentSelector={ ! isFloating && parentSelector }
			hideDragHandle={ hideDragHandle }
			isFloating={ isFloating }
			isVisual={ !! shouldShowVisualToolbar }
			controlGroups={ [
				...( showSlots && ! isSectionContainer
					? [ 'parent', 'block', 'default', 'inline' ]
					: [] ),
				...( showStyleStateSlot && ! isSectionContainer
					? [ 'style-state' ]
					: [] ),
				...( showSlots ? [ 'other' ] : [] ),
			] }
			showChangeDesign={ showChangeDesignButton }
			showSectionStyle={ showSwitchSectionStyleButton }
			showGroupButtons={
				! hasContentOnlyLocking &&
				!! shouldShowVisualToolbar &&
				isMultiToolbar &&
				showGroupButtons
			}
			showVisibility={ isDefaultEditingMode && showBlockVisibilityButton }
			canEdit={ canEdit }
		/>
	);

	return (
		<NavigableToolbar
			focusEditorOnEscape
			shouldUseKeyboardFocusShortcut={ ! isPlaceholder }
			className={ classes }
			/* translators: accessibility text for the block toolbar */
			aria-label={ __( 'Block tools' ) }
			// `"toolbar"` selects the surfaced toolbar. `PrivateBlockToolbar`
			// defaults to `"unstyled"`, which is the flat docked bar.
			variant={ variant === 'toolbar' ? undefined : variant }
			focusOnMount={ focusOnMount }
			__experimentalInitialIndex={ __experimentalInitialIndex }
			__experimentalOnIndexChange={ __experimentalOnIndexChange }
			// Resets the index whenever the active block changes so
			// this is not persisted. See https://github.com/WordPress/gutenberg/pull/25760#issuecomment-717906169
			key={ toolbarKey }
		>
			{ isFloating ? (
				// The parent selector sits before the toolbar, on its own
				// surface, so the toolbar can start at the block's edge.
				<Stack
					direction="row"
					gap="sm"
					align="flex-start"
					className="block-editor-block-contextual-toolbar__stack"
				>
					{ parentSelector }
					{ simpleToolbar || toolbar }
				</Stack>
			) : (
				simpleToolbar || toolbar
			) }
		</NavigableToolbar>
	);
}

/**
 * Private prop of BlockToolbar: while no block is selected, show the default
 * block's icon, the mover and the options menu, disabled.
 */
export const showPlaceholderKey = Symbol( 'showPlaceholder' );

/**
 * Renders the block toolbar.
 *
 * @see https://github.com/WordPress/gutenberg/blob/HEAD/packages/block-editor/src/components/block-toolbar/README.md
 *
 * @param {Object}  props                Components props.
 * @param {boolean} props.hideDragHandle Show or hide the Drag Handle for drag and drop functionality.
 * @param {string}  props.variant        Style variant of the toolbar: `toolbar` for the floating surface, `unstyled` for a flat bar.
 */
export default function BlockToolbar(
	props: BlockToolbarProps & { [ showPlaceholderKey ]?: boolean }
) {
	const { hideDragHandle, variant } = props;
	return (
		<PrivateBlockToolbar
			hideDragHandle={ hideDragHandle }
			variant={ variant }
			showPlaceholder={ !! props[ showPlaceholderKey ] }
			focusOnMount={ undefined }
			__experimentalInitialIndex={ undefined }
			__experimentalOnIndexChange={ undefined }
		/>
	);
}
