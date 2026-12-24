import { describe, expect, it } from 'vitest';
import { mergeHeights } from '../widget-heights';

describe( 'mergeHeights', () => {
	it( 'keeps the heights of a complete visit', () => {
		expect( mergeHeights( { a: 300, b: 100 }, { a: 120 }, true ) ).toEqual(
			{ a: 120, b: 100 }
		);
	} );

	it( 'does not make a widget lower that may not have loaded', () => {
		expect(
			mergeHeights( { a: 300, b: 100 }, { a: 120, b: 180, c: 90 }, false )
		).toEqual( { a: 300, b: 180, c: 90 } );
	} );

	it( 'keeps the height of a widget that is closed', () => {
		expect( mergeHeights( { a: 300 }, { a: 0 }, true ) ).toEqual( {
			a: 300,
		} );
	} );
} );
