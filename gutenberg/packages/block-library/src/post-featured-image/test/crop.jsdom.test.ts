import { describe, expect, it } from 'vitest';
import { getFeaturedImageCrop } from '../crop';

const FEATURED = 1;
const all = { x: 0.2, y: 0.4 };
const own = { x: 1, y: 0 };

describe( 'getFeaturedImageCrop', () => {
	it( 'has the focal point for all crops, or its own', () => {
		const stored = {
			image: FEATURED,
			focalPoint: all,
			crops: { tall: { focalPoint: own } },
		};
		expect( getFeaturedImageCrop( stored, FEATURED, 'square' ) ).toEqual( {
			id: FEATURED,
			focalPoint: all,
		} );
		expect( getFeaturedImageCrop( stored, FEATURED, 'tall' ) ).toEqual( {
			id: FEATURED,
			focalPoint: own,
		} );
	} );

	it( 'uses a focal point only for its picture', () => {
		const stored = {
			image: FEATURED,
			focalPoint: all,
			crops: { tall: { id: 2 }, square: { id: 3, focalPoint: own } },
		};
		expect( getFeaturedImageCrop( stored, FEATURED, 'tall' ) ).toEqual( {
			id: 2,
			focalPoint: undefined,
		} );
		// The picture is gone, so the featured image shows.
		expect(
			getFeaturedImageCrop( stored, FEATURED, 'square', FEATURED )
		).toEqual( { id: FEATURED, focalPoint: all } );
	} );

	it( 'starts again with another featured image', () => {
		const stored = {
			image: FEATURED,
			focalPoint: all,
			crops: { tall: { id: 2 } },
		};
		expect( getFeaturedImageCrop( stored, 9, 'tall' ) ).toEqual( {
			id: 9,
			focalPoint: undefined,
		} );
	} );
} );
