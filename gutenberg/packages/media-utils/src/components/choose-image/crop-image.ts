import { __ } from '@wordpress/i18n';
import { getImageEdit, type ImageEditorState } from '@wordpress/image-editor';
import type { Attachment } from '../../utils/types';

export interface CropSize {
	/** The width in pixels. */
	width: number;
	/** The height in pixels. */
	height: number;
	/** What the image is for. WordPress and plugins make other sizes for a `site-icon`. */
	context: string;
}

/**
 * Sends a request to `admin-ajax.php`.
 *
 * @param data What to send.
 */
async function post< Result >( data: Record< string, string > ) {
	const response = await window.fetch( window.ajaxurl!, {
		method: 'POST',
		body: new URLSearchParams( data ),
	} );
	const answer = await response.json().catch( () => undefined );
	if ( ! answer?.success ) {
		throw new Error(
			answer?.data?.message || __( 'The image could not be cropped.' )
		);
	}
	return answer.data as Result;
}

/**
 * Saves a part of an image as a new one.
 *
 * @param image The image.
 * @param state What someone chose of it.
 * @param size  The size of the new one.
 * @return The new image, as the server prepares it for `wp.media()`.
 */
export async function cropImage(
	image: Attachment,
	state: ImageEditorState,
	size: CropSize
): Promise< Attachment > {
	const { id } = image;
	const { width, height, context } = size;
	const { naturalWidth, naturalHeight } = state.image!;
	const crop = getImageEdit( state )?.crop ?? {
		x: 0,
		y: 0,
		width: 1,
		height: 1,
	};
	const { nonces } = await post< { nonces: { edit: string } } >( {
		action: 'get-attachment',
		id: String( id ),
	} );
	const toPixels = ( fraction: number, length: number ) =>
		String( Math.round( fraction * length ) );
	return post( {
		action: 'crop-image',
		id: String( id ),
		nonce: nonces.edit,
		context,
		'cropDetails[x1]': toPixels( crop.x, naturalWidth ),
		'cropDetails[y1]': toPixels( crop.y, naturalHeight ),
		'cropDetails[width]': toPixels( crop.width, naturalWidth ),
		'cropDetails[height]': toPixels( crop.height, naturalHeight ),
		'cropDetails[dst_width]': String( width ),
		'cropDetails[dst_height]': String( height ),
	} );
}
