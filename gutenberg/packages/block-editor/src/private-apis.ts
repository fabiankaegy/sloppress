import type { Block } from '@wordpress/blocks';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { DisplayAsFields, getBlockForms } from './hooks/display-as';
import * as globalStyles from './components/global-styles';
import { ExperimentalBlockEditorProvider } from './components/provider';
import { lock, unlock } from './lock-unlock';
import { getRichTextValues } from './components/rich-text/get-rich-text-values';
import ResizableBoxPopover from './components/resizable-box-popover';
import { default as PrivateQuickInserter } from './components/inserter/quick-inserter';
import {
	SEARCH_RANK,
	normalizeString,
	searchItems,
} from './utils/search-ranking';
import { getPopulatedCategories } from './components/inserter/block-patterns-tab/utils';
import { PrivateListView } from './components/list-view';
import InspectorControlsLastItem from './components/inspector-controls/last-item';
import { PrivateBlockInspectorEditOriginal } from './components/block-inspector/edit-original-slot-fill';
import { useHasBlockToolbar } from './components/block-toolbar/use-has-block-toolbar';
import SizeControl from './components/size-control';
import { showPlaceholderKey as blockToolbarShowPlaceholderKey } from './components/block-toolbar';
import { useSpacePreview } from './hooks/block-space';
import { getMenuButtonQuery, setMenuPlace } from './hooks/menu-place';
import { cleanEmptyObject, usePrivateStyleOverride } from './hooks/utils';
import { isDefaultBlockStyleState } from './hooks/block-style-state';
import BlockQuickNavigation from './components/block-quick-navigation';
import { LayoutStyle } from './components/block-list/layout';
import BlockManager from './components/block-manager';
import { BlockRemovalWarningModal } from './components/block-removal-warning-modal';
import {
	setBackgroundStyleDefaults,
	useLayoutClasses,
	useLayoutStyles,
	BlockStyleVariationOverridesWithConfig,
	useZoomOut,
} from './hooks';
import DimensionsTool from './components/dimensions-tool';
import ResolutionTool from './components/resolution-tool';
import TextAlignmentControl from './components/text-alignment-control';
import { usesContextKey } from './components/rich-text/format-edit';
import { selectObjectContentKey } from './components/rich-text/object-content';
import {
	ExperimentalBlockCanvas,
	BlockCanvasCover,
} from './components/block-canvas';
import { useFlashEditableBlocks } from './components/use-flash-editable-blocks';
import {
	selectBlockPatternsKey,
	reusableBlocksSelectKey,
	currentUserIdSelectKey,
	userPatternCategoriesSelectKey,
	globalStylesDataKey,
	globalStylesLinksDataKey,
	patternPreferencesKey,
	patternOptionsKey,
	sectionRootClientIdKey,
	mediaEditKey,
	getMediaSelectKey,
	deviceTypeKey,
	isIsolatedEditorKey,
	isNavigationOverlayContextKey,
	isNavigationPostEditorKey,
	mediaUploadOnSuccessKey,
	mediaSideloadFromUrlKey,
	openMediaEditorModalKey,
	dynamicLinksKey,
} from './store/private-keys';
import { requiresWrapperOnCopy } from './components/writing-flow/utils';
import { PrivateBlockPopover } from './components/block-popover';
import { PrivateInserterLibrary } from './components/inserter/library';
import { PrivatePublishDateTimePicker } from './components/publish-date-time-picker';
import useSpacingSizes from './components/spacing-sizes-control/hooks/use-spacing-sizes';
import useBlockDisplayTitle from './components/block-title/use-block-display-title';
import TabbedSidebar from './components/tabbed-sidebar';
import NoteIconSlotFill from './components/collab/note-icon-slot';
import NoteIconToolbarSlotFill from './components/collab/note-icon-toolbar-slot';
import HTMLElementControl from './components/html-element-control';
import {
	useBlockElementRef,
	useBlockElement,
} from './components/block-list/use-block-props/use-block-refs';
import { LinkPicker } from './components/link-picker';
import useRemoteUrlData from './components/link-control/use-rich-url-data';
import BlockContext from './components/block-context';
import { PrivateBlockContext } from './components/block-list/private-block-context';
import useListViewPanelState from './components/use-list-view-panel-state';
import InnerContent from './components/inner-content';
import SafeRawHTML from './components/safe-raw-html';
import { useNativeUndo, usesNativeUndo } from './utils/native-undo';
import isURLLike, {
	isHashLink,
	isRelativePath,
} from './components/link-control/is-url-like';
import { getFrameScale, isElementVisible } from './utils/dom';
import {
	getSlotDefinition,
	getSlotLimits,
	isBlockAllowedInSlot,
} from './store/pattern-slots';
import { addPrivateSelectors } from './store';
import {
	getPreviewBlocks,
	FavoriteButton,
	NoPatternsFound,
	PatternLibraryModal,
	PatternOptions,
	PatternPreview,
	PatternThumbnail,
	patternFilterRules,
	searchPatterns,
} from './components/pattern-library';
import {
	useBlocksWithEditableFields,
	useBoundList,
	useEditableBoundAttributes,
} from './utils/bound-fields';
import {
	BlockEditContextProvider,
	blockBindingsKey,
	isInListViewBlockSupportTreeKey,
	mayDisplayPatternEditingControlsKey,
} from './components/block-edit/context';

const { getDuotoneFilter } = unlock( globalStylesEnginePrivateApis );

// `core-data` only knows the store by its name, so that it does not load this package.
addPrivateSelectors( {
	getRichTextValues: ( state: unknown, blocks: Block[] ) =>
		getRichTextValues( blocks ),
} );

/**
 * Private `@wordpress/block-editor` APIs.
 */
export const privateApis = {};
lock( privateApis, {
	...globalStyles,
	PrivateBlockInspectorEditOriginal,
	ExperimentalBlockCanvas,
	BlockCanvasCover,
	ExperimentalBlockEditorProvider,
	getDuotoneFilter,
	getRichTextValues,
	PrivateQuickInserter,
	SEARCH_RANK,
	normalizeString,
	PrivateListView,
	ResizableBoxPopover,
	getFrameScale,
	InspectorControlsLastItem,
	useHasBlockToolbar,
	blockToolbarShowPlaceholderKey,
	cleanEmptyObject,
	isDefaultBlockStyleState,
	usePrivateStyleOverride,
	BlockQuickNavigation,
	LayoutStyle,
	BlockManager,
	BlockRemovalWarningModal,
	useLayoutClasses,
	useLayoutStyles,
	DimensionsTool,
	ResolutionTool,
	TabbedSidebar,
	TextAlignmentControl,
	usesContextKey,
	selectObjectContentKey,
	useFlashEditableBlocks,
	useSpacePreview,
	HTMLElementControl,
	useZoomOut,
	globalStylesDataKey,
	globalStylesLinksDataKey,
	selectBlockPatternsKey,
	requiresWrapperOnCopy,
	PrivateInserterLibrary,
	reusableBlocksSelectKey,
	currentUserIdSelectKey,
	userPatternCategoriesSelectKey,
	PrivateBlockPopover,
	PrivatePublishDateTimePicker,
	useSpacingSizes,
	useBlockDisplayTitle,
	BlockStyleVariationOverridesWithConfig,
	setBackgroundStyleDefaults,
	sectionRootClientIdKey,
	NoteIconSlotFill,
	NoteIconToolbarSlotFill,
	mediaEditKey,
	getMediaSelectKey,
	deviceTypeKey,
	isIsolatedEditorKey,
	isNavigationOverlayContextKey,
	isNavigationPostEditorKey,
	mediaUploadOnSuccessKey,
	mediaSideloadFromUrlKey,
	openMediaEditorModalKey,
	dynamicLinksKey,
	useBlockElement,
	getBlockForms,
	DisplayAsFields,
	SizeControl,
	getMenuButtonQuery,
	setMenuPlace,
	useBlockElementRef,
	LinkPicker,
	useRemoteUrlData,
	BlockContext,
	PrivateBlockContext,
	useListViewPanelState,
	isHashLink,
	isRelativePath,
	isURLLike,
	InnerContent,
	SafeRawHTML,
	useNativeUndo,
	usesNativeUndo,
	isElementVisible,
	getPopulatedCategories,
	searchItems,
	getSlotDefinition,
	getSlotLimits,
	isBlockAllowedInSlot,
	patternPreferencesKey,
	patternOptionsKey,
	FavoriteButton,
	NoPatternsFound,
	PatternLibraryModal,
	PatternOptions,
	PatternPreview,
	PatternThumbnail,
	searchPatterns,
	getPreviewBlocks,
	patternFilterRules,
	useBlocksWithEditableFields,
	useBoundList,
	useEditableBoundAttributes,
	BlockEditContextProvider,
	blockBindingsKey,
	isInListViewBlockSupportTreeKey,
	mayDisplayPatternEditingControlsKey,
} );
