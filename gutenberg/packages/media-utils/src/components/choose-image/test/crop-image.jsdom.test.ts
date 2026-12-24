import { afterEach, describe, expect, it, vi } from 'vitest';
import {
	createImageEditorState,
	type ImageEditorState,
} from '@wordpress/image-editor';
import type { Attachment } from '../../../utils/types';
import { cropImage } from '../crop-image';

const image = { id: 7 } as Attachment;
const size = { width: 512, height: 512, context: 'site-icon' };
const state = {
	...createImageEditorState( { aspectRatio: 1 } ),
	image: { src: 'a.jpg', naturalWidth: 1000, naturalHeight: 500 },
	cropRect: { x: 0.25, y: 0, width: 0.5, height: 1 },
} as ImageEditorState;

const answerWith = ( ...answers: unknown[] ) => {
	const fetch = vi.fn();
	answers.forEach( ( answer ) =>
		fetch.mockResolvedValueOnce( { json: async () => answer } )
	);
	vi.stubGlobal( 'fetch', fetch );
	return fetch;
};

describe( 'cropImage', () => {
	afterEach( () => {
		vi.unstubAllGlobals();
	} );

	it( 'sends the part in pixels, with the nonce of the image', async () => {
		const fetch = answerWith(
			{ success: true, data: { nonces: { edit: 'abc' } } },
			{ success: true, data: { id: 8 } }
		);

		await expect( cropImage( image, state, size ) ).resolves.toEqual( {
			id: 8,
		} );
		expect( Object.fromEntries( fetch.mock.calls[ 1 ][ 1 ].body ) ).toEqual(
			{
				action: 'crop-image',
				id: '7',
				nonce: 'abc',
				context: 'site-icon',
				'cropDetails[x1]': '250',
				'cropDetails[y1]': '0',
				'cropDetails[width]': '500',
				'cropDetails[height]': '500',
				'cropDetails[dst_width]': '512',
				'cropDetails[dst_height]': '512',
			}
		);
	} );

	it( 'says why the server refused it', async () => {
		answerWith(
			{ success: true, data: { nonces: { edit: 'abc' } } },
			{ success: false, data: { message: 'Too large.' } }
		);

		await expect( cropImage( image, state, size ) ).rejects.toThrow(
			'Too large.'
		);
	} );
} );
