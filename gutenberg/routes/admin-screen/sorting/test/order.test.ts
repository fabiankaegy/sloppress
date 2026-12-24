import { describe, expect, it } from 'vitest';
import { getPlaceAt } from '../drag-row';
import { getSiblings, moveRow } from '../order';

const tree = [
	{ id: 'tea', level: 0 },
	{ id: 'green', level: 1 },
	{ id: 'sencha', level: 2 },
	{ id: 'black', level: 1 },
	{ id: 'teaware', level: 0 },
	{ id: 'pots', level: 1 },
	{ id: 'other', level: 0 },
];

describe( 'getSiblings', () => {
	it( 'has the rows with the same parent, with what is below them', () => {
		expect( getSiblings( tree, 'black' ) ).toEqual( [
			{ id: 'green', start: 1, end: 3 },
			{ id: 'black', start: 3, end: 4 },
		] );
		expect( getSiblings( tree, 'other' ) ).toEqual( [
			{ id: 'tea', start: 0, end: 4 },
			{ id: 'teaware', start: 4, end: 6 },
			{ id: 'other', start: 6, end: 7 },
		] );
	} );

	it( 'works for a page that starts in the middle of a tree', () => {
		const page = [ { id: 'deep', level: 2 }, ...tree.slice( 3 ) ];
		expect( getSiblings( page, 'black' ) ).toEqual( [
			{ id: 'black', start: 1, end: 2 },
		] );
	} );
} );

describe( 'moveRow', () => {
	it( 'moves a row with everything below it', () => {
		expect( moveRow( tree, 'teaware', 0 ) ).toEqual( {
			rows: [
				'teaware',
				'pots',
				'tea',
				'green',
				'sencha',
				'black',
				'other',
			],
			siblings: [ 'teaware', 'tea', 'other' ],
		} );
		expect( moveRow( tree, 'green', 1 ).rows.slice( 0, 4 ) ).toEqual( [
			'tea',
			'black',
			'green',
			'sencha',
		] );
	} );
} );

describe( 'getPlaceAt', () => {
	const blocks = [
		{ top: 0, height: 40 },
		{ top: 40, height: 100 },
		{ top: 140, height: 40 },
	];

	it( 'takes the place of another one at its middle', () => {
		expect( getPlaceAt( blocks, 0, 49 ) ).toBe( 0 );
		expect( getPlaceAt( blocks, 0, 51 ) ).toBe( 1 );
		expect( getPlaceAt( blocks, 0, 140 ) ).toBe( 2 );
		expect( getPlaceAt( blocks, 2, -49 ) ).toBe( 2 );
		expect( getPlaceAt( blocks, 2, -51 ) ).toBe( 1 );
		expect( getPlaceAt( blocks, 2, -140 ) ).toBe( 0 );
	} );
} );
