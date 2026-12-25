import { describe, expect, it } from 'vitest';
import { getHistory } from '../image-history';

const SIZE = { width: 640, height: 480 };

describe( 'getHistory', () => {
	it( 'has no changes for an image that stays the same', () => {
		expect( getHistory( {}, SIZE ) ).toEqual( [] );
	} );

	it( 'names the axis that the image turns around', () => {
		const flip = ( horizontal: boolean, vertical: boolean ) =>
			getHistory( { flip: { horizontal, vertical } }, SIZE );
		expect( flip( false, true ) ).toEqual( [ { f: 1 } ] );
		expect( flip( true, false ) ).toEqual( [ { f: 2 } ] );
		expect( flip( true, true ) ).toEqual( [ { f: 3 } ] );
	} );

	it( 'turns the image to the left', () => {
		expect( getHistory( { rotation: 90 }, SIZE ) ).toEqual( [
			{ r: 270 },
		] );
	} );

	it( 'crops the image after it is turned, in its own pixels', () => {
		expect(
			getHistory(
				{
					rotation: 90,
					crop: { x: 0.5, y: 0.25, width: 0.5, height: 0.75 },
				},
				SIZE
			)
		).toEqual( [
			{ r: 270 },
			{ c: { x: 240, y: 160, w: 240, h: 480, r: 1 } },
		] );
	} );
} );
