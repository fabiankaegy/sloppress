import { describe, expect, it } from 'vitest';
import { getColumnCount, getColumns, getRowSpan } from '../masonry';

describe( 'getColumns', () => {
	it( 'puts each item where there is the most room', () => {
		expect( getColumns( [ 100, 40, 40, 20 ], 2 ) ).toEqual( [
			0, 1, 1, 1,
		] );
	} );

	it( 'reads from left to right while all items have the same height', () => {
		expect( getColumns( [ 50, 50, 50, 50 ], 3 ) ).toEqual( [ 0, 1, 2, 0 ] );
	} );
} );

describe( 'getRowSpan', () => {
	it( 'has room for all parts and the gap', () => {
		expect( getRowSpan( 100, 40 ) ).toBe( 39 );
		expect( getRowSpan( 101, 40 ) ).toBe( 40 );
	} );
} );

describe( 'getColumnCount', () => {
	it.each( [
		[ 0, 1 ],
		[ 315, 1 ],
		[ 316, 2 ],
		[ 500, 3 ],
	] )( 'fits a width of %d in %d column(s)', ( width, count ) => {
		expect( getColumnCount( width, 150 ) ).toBe( count );
	} );
} );
