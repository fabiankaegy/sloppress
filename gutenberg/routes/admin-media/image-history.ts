import type { ImageEdit, Size } from '@wordpress/image-editor';

/** A step for `image_edit_apply_changes()`. */
export type Change =
	| { f: number }
	| { r: number }
	| { c: { x: number; y: number; w: number; h: number; r: 1 } };

/**
 * Describes an edit like the classic image editor does. The order is the same: the image
 * is flipped, then rotated, then cropped.
 *
 * @param edit The edit. Its rotation is a multiple of 90.
 * @param size The size of the image before it.
 * @return The changes.
 */
export function getHistory( edit: ImageEdit, size: Size ): Change[] {
	const { flip, rotation = 0, crop } = edit;
	const changes: Change[] = [];
	// WordPress names the axis that the image turns around.
	const axis = ( flip?.vertical ? 1 : 0 ) + ( flip?.horizontal ? 2 : 0 );
	if ( axis ) {
		changes.push( { f: axis } );
	}
	const angle = Math.round( rotation ) % 360;
	if ( angle ) {
		// WordPress turns it to the left.
		changes.push( { r: 360 - angle } );
	}
	if ( crop ) {
		const isTurned = angle % 180 !== 0;
		const width = isTurned ? size.height : size.width;
		const height = isTurned ? size.width : size.height;
		const x = Math.round( crop.x * width );
		const y = Math.round( crop.y * height );
		changes.push( {
			c: {
				x,
				y,
				w: Math.min( Math.round( crop.width * width ), width - x ),
				h: Math.min( Math.round( crop.height * height ), height - y ),
				// The numbers are pixels of the image, and not of a preview.
				r: 1,
			},
		} );
	}
	return changes;
}
