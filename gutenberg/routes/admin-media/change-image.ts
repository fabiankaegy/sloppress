import { postAjaxJson } from '@wordpress/routes-admin-app';
import type { FileData } from './types';

/**
 * Changes an image with the same request as the classic image editor. WordPress keeps the
 * original.
 *
 * @param file             The image.
 * @param file.id
 * @param file.imageEditor
 * @param data             What to do.
 */
export const changeImage = (
	{ id, imageEditor }: FileData,
	data: Record< string, string >
) =>
	postAjaxJson( {
		action: 'image-editor',
		postid: id,
		_ajax_nonce: imageEditor!.nonce,
		target: 'all',
		...data,
	} );
