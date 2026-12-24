import * as interfaceApis from '@wordpress/interface';
import { privateApis as mediaEditorPrivateApis } from '@wordpress/media-editor';
import { lock, unlock } from './lock-unlock';
import BackButton from './components/header/back-button';
import Editor from './components/editor';
import PluginPostExcerpt from './components/post-excerpt/plugin';
import PostCardPanel from './components/post-card-panel';
import usePostRecordForm from './components/post-record-form';
import RichTextControl from './components/collab-sidebar/rich-text-control';
import PreferencesModal from './components/preferences-modal';
import { usePostActions } from './components/post-actions/actions';
import usePostFields from './components/post-fields';
import MoreMenuItem from './components/more-menu/more-menu-item';
import MoreMenuPreferenceItem from './components/more-menu/more-menu-preference-item';
import ToolsMoreMenuGroup from './components/more-menu/tools-more-menu-group';
import SiteExport from './components/site-export';
import ViewMoreMenuGroup from './components/more-menu/view-more-menu-group';
import ResizableEditor from './components/resizable-editor';
import GlobalStylesUIWrapper from './components/global-styles';
import { StyleBookPreview } from './components/style-book';
import { useGlobalStyles, useStyle } from './components/global-styles/hooks';
import { GlobalStylesActionMenu } from './components/global-styles/menu';
import UploadProgressSnackbar from './components/upload-progress-snackbar';
import { patternPreferences } from './components/provider/pattern-preferences';
import useRegisterWelcomeGuide from './components/start-page-options/use-register-welcome-guide';

const { store: interfaceStore, ...remainingInterfaceApis } = interfaceApis;

// Screens with the media editor take it from here, because a second copy of the package
// would register its store again.
const { MediaEditor, MediaEditorPanel, MEDIA_EDITOR_PLUGIN_SCOPE } = unlock(
	mediaEditorPrivateApis
);

export const privateApis = {};
lock( privateApis, {
	BackButton,
	Editor,
	MediaEditor,
	MediaEditorPanel,
	MEDIA_EDITOR_PLUGIN_SCOPE,
	PluginPostExcerpt,
	PostCardPanel,
	RichTextControl,
	PreferencesModal,
	usePostActions,
	usePostFields,
	usePostRecordForm,
	MoreMenuItem,
	MoreMenuPreferenceItem,
	ToolsMoreMenuGroup,
	SiteExport,
	ViewMoreMenuGroup,
	ResizableEditor,
	UploadProgressSnackbar,
	useRegisterWelcomeGuide,
	// Global Styles
	GlobalStylesUIWrapper,
	GlobalStylesActionMenu,
	StyleBookPreview,
	useGlobalStyles,
	useStyle,
	patternPreferences,
	// This is a temporary private API while we're updating the site editor to use EditorProvider.
	interfaceStore,
	...remainingInterfaceApis,
} );
