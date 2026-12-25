import { callFunction } from '@wordpress/routes-admin-app';
import type {
	LockResult,
	PostFormData,
	PreviewResult,
	SavedBoxes,
	SaveResult,
	Values,
} from './types';

/*
 * The functions of PHP for the form of a post. They are in `wp-admin/includes/admin-app-post-form.php`.
 */

/**
 * Returns the form of a post, or null when the user can not edit it.
 *
 * @param postType The post type.
 * @param id       The ID of the post.
 */
export const getPostForm = ( postType: string, id: number ) =>
	callFunction< PostFormData | null >( 'posts/get-form', postType, id );

/**
 * Creates a post, and returns its empty form.
 *
 * @param postType The post type.
 */
export const createPostForm = ( postType: string ) =>
	callFunction< PostFormData >( 'posts/create-form', postType );

export const savePostForm = ( postType: string, id: number, changes: Values ) =>
	callFunction< SaveResult >( 'posts/save-form', postType, id, changes );

export const previewPostForm = (
	postType: string,
	id: number,
	changes: Values
) =>
	callFunction< PreviewResult >(
		'posts/preview-form',
		postType,
		id,
		changes
	);

export const getSavedBoxes = ( postType: string, id: number, url: string ) =>
	callFunction< SavedBoxes >( 'posts/get-saved-boxes', postType, id, url );

export const lockPost = ( postType: string, id: number, isTakeOver = false ) =>
	callFunction< LockResult >( 'posts/lock', postType, id, isTakeOver );
