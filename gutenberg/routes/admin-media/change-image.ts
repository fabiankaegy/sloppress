import { postAjaxJson } from '@wordpress/routes-admin-app';
import type { FileForm } from './types';

/**
 * Changes an image with the same request as the classic image editor. WordPress keeps the
 * original.
 *
 * @param id             The ID of the image.
 * @param settings       What the request needs.
 * @param settings.nonce
 * @param data           What to do.
 */
export const changeImage = (
	id: string,
	{ nonce }: NonNullable< FileForm[ 'imageEditor' ] >,
	data: Record< string, string >
) =>
	postAjaxJson( {
		action: 'image-editor',
		postid: id,
		_ajax_nonce: nonce,
		target: 'all',
		...data,
	} );
