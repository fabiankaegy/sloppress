import { describe, expect, it } from 'vitest';
import { getColumnCount, getMasonryLayout } from '../masonry';

describe( 'getMasonryLayout', () => {
	it( 'puts each item where there is the most room', () => {
		expect( getMasonryLayout( [ 100, 40, 40, 20 ], 2, 10 ) ).toEqual( {
			items: [
				{ column: 0, top: 0 },
				{ column: 1, top: 0 },
				{ column: 1, top: 50 },
				{ column: 1, top: 100 },
			],
			height: 120,
		} );
	} );

	it( 'reads from left to right while all items have the same height', () => {
		const { items } = getMasonryLayout( [ 50, 50, 50, 50 ], 3, 10 );
		expect( items.map( ( { column } ) => column ) ).toEqual( [
			0, 1, 2, 0,
		] );
	} );

	it( 'takes no space without items', () => {
		expect( getMasonryLayout( [], 3, 10 ) ).toEqual( {
			items: [],
			height: 0,
		} );
	} );
} );

describe( 'getColumnCount', () => {
	it.each( [
		[ 0, 1 ],
		[ 319, 1 ],
		[ 320, 2 ],
		[ 500, 3 ],
	] )( 'fits a width of %d in %d column(s)', ( width, count ) => {
		expect( getColumnCount( width, 150, 20 ) ).toBe( count );
	} );
} );
