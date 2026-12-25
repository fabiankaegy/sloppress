import { describe, expect, it } from 'vitest';
import { getIndexAt } from '../drag';
import { getPlace, getStep, getVisibleWidgets, moveWidget } from '../layout';

const board = ( count: number, hidden: string[] = [] ) => ( {
	columns: [ [ 'a', 'b' ], [ 'c' ], [ 'd', 'e' ], [] ],
	hidden,
	count,
} );

describe( 'getVisibleWidgets', () => {
	it( 'puts the four contexts in the columns that fit', () => {
		expect( getVisibleWidgets( board( 1 ) ) ).toEqual( [
			[ 'a', 'b', 'd', 'e', 'c' ],
		] );
		expect( getVisibleWidgets( board( 2, [ 'd' ] ) ) ).toEqual( [
			[ 'a', 'b', 'e' ],
			[ 'c' ],
		] );
		expect( getVisibleWidgets( board( 3 ) ) ).toEqual( [
			[ 'a', 'b' ],
			[ 'c' ],
			[ 'd', 'e' ],
		] );
		expect( getVisibleWidgets( board( 4 ) ) ).toHaveLength( 4 );
	} );
} );

describe( 'getPlace', () => {
	it( 'finds the context of a place that someone sees', () => {
		// Before "d", which is in the third context, but in the first column.
		expect( getPlace( board( 2 ), 'c', 0, 2 ) ).toEqual( {
			context: 2,
			index: 0,
		} );
		// After "b", with a hidden widget in between.
		expect( getPlace( board( 2, [ 'b' ] ), 'c', 0, 1 ) ).toEqual( {
			context: 2,
			index: 0,
		} );
	} );

	it( 'uses the first context of an empty column', () => {
		expect( getPlace( board( 4 ), 'a', 3, 0 ) ).toEqual( {
			context: 3,
			index: 0,
		} );
		expect( getPlace( board( 2, [ 'c' ] ), 'a', 1, 0 ) ).toEqual( {
			context: 1,
			index: 1,
		} );
	} );
} );

describe( 'getStep', () => {
	it( 'moves one place that someone sees', () => {
		const state = board( 2, [ 'd' ] );
		const step = getStep( state, 'b', 'down' )!;
		expect( step ).toMatchObject( { column: 0, position: 2 } );
		const columns = moveWidget( state.columns, 'b', step );
		expect( columns ).toEqual( [
			[ 'a' ],
			[ 'c' ],
			[ 'd', 'e', 'b' ],
			[],
		] );
	} );

	it( 'has none at the edges', () => {
		expect( getStep( board( 2 ), 'a', 'up' ) ).toBeUndefined();
		expect( getStep( board( 2 ), 'e', 'down' ) ).toBeUndefined();
		expect( getStep( board( 2 ), 'a', 'previous' ) ).toBeUndefined();
		expect( getStep( board( 2 ), 'c', 'next' ) ).toBeUndefined();
		expect( getStep( board( 1 ), 'a', 'next' ) ).toBeUndefined();
	} );

	it( 'stays at the same height in another column', () => {
		expect( getStep( board( 3 ), 'e', 'previous' ) ).toMatchObject( {
			context: 1,
			index: 1,
		} );
	} );
} );

describe( 'getIndexAt', () => {
	it( 'takes the half of a widget that the pointer is on', () => {
		const heights = [ 100, 200 ];
		expect( getIndexAt( heights, 20, -5 ) ).toBe( 0 );
		expect( getIndexAt( heights, 20, 49 ) ).toBe( 0 );
		expect( getIndexAt( heights, 20, 51 ) ).toBe( 1 );
		expect( getIndexAt( heights, 20, 219 ) ).toBe( 1 );
		expect( getIndexAt( heights, 20, 221 ) ).toBe( 2 );
		expect( getIndexAt( [], 20, 10 ) ).toBe( 0 );
	} );
} );
