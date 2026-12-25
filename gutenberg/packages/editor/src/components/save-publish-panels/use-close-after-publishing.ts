import { __experimentalUseSlotFills as useSlotFills } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useLayoutEffect } from '@wordpress/element';
import { store as editorStore } from '../../store';

/**
 * Closes the panel after publishing, because a message says that the post is published. The panel
 * only stays when a plugin adds something to it.
 */
export default function useCloseAfterPublishing() {
	const { closePublishSidebar } = useDispatch( editorStore );
	const hasExtension = !! useSlotFills( 'PluginPostPublishPanel' )?.length;
	const isDone = useSelect( ( select ) => {
		const {
			isAutosavingPost,
			isCurrentPostPublished,
			isCurrentPostScheduled,
			isEditedPostBeingScheduled,
			isPublishSidebarOpened,
			isSavingPost,
		} = select( editorStore );
		return (
			isPublishSidebarOpened() &&
			( isCurrentPostPublished() ||
				( isCurrentPostScheduled() &&
					isEditedPostBeingScheduled() ) ) &&
			( ! isSavingPost() || isAutosavingPost() )
		);
	}, [] );

	// Before the browser shows what the panel has after publishing.
	useLayoutEffect( () => {
		if ( isDone && ! hasExtension ) {
			void closePublishSidebar();
		}
	}, [ isDone, hasExtension, closePublishSidebar ] );
}
