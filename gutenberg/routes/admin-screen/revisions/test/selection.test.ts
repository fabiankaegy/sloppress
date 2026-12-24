import { describe, expect, it } from 'vitest';
import {
	getPair,
	getPairsAhead,
	selectOne,
	selectSide,
	setCompare,
} from '../selection';
import type { Revision } from '../types';

const revisions = Array.from(
	{ length: 30 },
	( _, index ) => ( { id: 100 + index } ) as Revision
);

describe( 'the revisions that show', () => {
	it( 'compares a revision with the one before it', () => {
		expect( getPair( revisions, selectOne( 5 ) ) ).toBe( '104:105' );
		// The first one has nothing before it.
		expect( getPair( revisions, selectOne( 0 ) ) ).toBe( '0:100' );
	} );

	it( 'keeps the older one first', () => {
		const selection = { from: 3, to: 5, isCompare: true };
		expect( selectSide( selection, 'from', 8, 30 ) ).toMatchObject( {
			from: 8,
			to: 9,
		} );
		expect( selectSide( selection, 'to', 2, 30 ) ).toMatchObject( {
			from: 1,
			to: 2,
		} );
		// There has to be one on each side.
		expect( selectSide( selection, 'from', 29, 30 ) ).toMatchObject( {
			from: 28,
			to: 29,
		} );
		expect( selectSide( selection, 'to', 0, 30 ) ).toMatchObject( {
			from: 0,
			to: 1,
		} );
	} );

	it( 'keeps the newer one when someone picks both', () => {
		expect( setCompare( selectOne( 5 ), true ) ).toEqual( {
			from: 4,
			to: 5,
			isCompare: true,
		} );
		expect( setCompare( selectOne( 0 ), true ) ).toMatchObject( {
			from: 0,
			to: 1,
		} );
		expect(
			setCompare( { from: 1, to: 5, isCompare: true }, false )
		).toEqual( selectOne( 5 ) );
	} );
} );

describe( 'getPairsAhead', () => {
	it( 'has the closest ones first, and only those that exist', () => {
		expect(
			getPairsAhead( revisions, selectOne( 10 ) ).slice( 0, 4 )
		).toEqual( [ '108:109', '110:111', '107:108', '111:112' ] );
		const first = getPairsAhead( revisions, selectOne( 1 ) );
		expect( first ).toContain( '0:100' );
		expect( first ).toHaveLength( 9 );
	} );

	it( 'has both sides when the user picks both', () => {
		const pairs = getPairsAhead( revisions, {
			from: 0,
			to: 2,
			isCompare: true,
		} );
		expect( pairs ).toContain( '100:101' );
		expect( pairs ).toContain( '101:102' );
		expect( pairs ).toContain( '100:103' );
		expect( pairs.some( ( pair ) => pair.startsWith( '0:' ) ) ).toBe(
			false
		);
	} );
} );
