import { lock } from './lock-unlock';
import { store } from './store';
import { MediaEditorModal } from './components/media-editor-modal';
import { MediaEditor } from './components/media-editor';
import MediaEditorPanel, {
	MEDIA_EDITOR_PLUGIN_SCOPE,
} from './components/media-editor-panel';

export const privateApis = {};
lock( privateApis, {
	store,
	MediaEditor,
	MediaEditorModal,
	MediaEditorPanel,
	MEDIA_EDITOR_PLUGIN_SCOPE,
} );
