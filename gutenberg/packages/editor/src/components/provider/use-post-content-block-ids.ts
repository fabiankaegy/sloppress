import { useSelect } from '@wordpress/data';
import {
	store as blockEditorStore,
	privateApis as blockEditorPrivateApis,
} from '@wordpress/block-editor';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import usePostContentBlockTypes from './use-post-content-block-types';

const { useBlocksWithEditableFields } = unlock( blockEditorPrivateApis );

/**
 * Returns the blocks of a template through which the post itself is edited:
 * the title, the featured image, the content, and the blocks connected to a
 * field that the user may edit.
 *
 * @return The client IDs of the blocks, in the order of the document.
 */
export default function usePostContentBlockIds(): string[] {
	const postContentBlockTypes = usePostContentBlockTypes();
	const fieldIds: string[] = useBlocksWithEditableFields();

	return useSelect(
		( select ) => {
			const { getPostBlocksByName } = unlock( select( editorStore ) );
			const { getBlockParentsByBlockName, getClientIdsWithDescendants } =
				select( blockEditorStore );
			const contentIds: string[] = getPostBlocksByName(
				postContentBlockTypes
			);
			const ids = new Set( contentIds );
			for ( const clientId of fieldIds ) {
				// Synced patterns have their own rules for what can be edited.
				if (
					! getBlockParentsByBlockName( clientId, [
						...postContentBlockTypes,
						'core/block',
					] ).length
				) {
					ids.add( clientId );
				}
			}
			return ids.size === contentIds.length
				? contentIds
				: getClientIdsWithDescendants().filter( ( clientId ) =>
						ids.has( clientId )
					);
		},
		[ postContentBlockTypes, fieldIds ]
	);
}
