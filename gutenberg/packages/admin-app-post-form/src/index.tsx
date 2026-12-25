import { registerBundle } from '@wordpress/routes-admin-app';
import { PostFormScreen } from '../../../routes/admin-post-form/post-form-screen';
import type { PostFormScreenData } from '../../../routes/admin-post-form/types';
import {
	PostPane,
	type PostPaneProps,
} from '../../../routes/admin-post-form/post-pane';
import { QuickEditWithControls } from '../../../routes/admin-post-form/quick-edit-with-controls';
import type { QuickEditData } from '../../../routes/admin-post-list/types';

/*
 * The form of a post, and quick edit when it needs the same controls.
 */

function PostForms(
	props: { screen: PostFormScreenData } | PostPaneProps | QuickEditData
) {
	if ( 'screen' in props ) {
		return <PostFormScreen { ...props } />;
	}
	return 'options' in props ? (
		<PostPane { ...props } />
	) : (
		<QuickEditWithControls { ...props } />
	);
}

registerBundle( 'post-form', PostForms );
