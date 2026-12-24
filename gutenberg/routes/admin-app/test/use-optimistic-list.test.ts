import { describe, expect, it } from 'vitest';
import {
	changeList,
	revertChange,
	type ListState,
} from '../use-optimistic-list';

type Row = { id: string; status: string };

const getId = ( { id }: Row ) => id;
const list: ListState< Row > = {
	rows: [
		{ id: 'a', status: 'publish' },
		{ id: 'b', status: 'draft' },
		{ id: 'c', status: 'publish' },
	],
	total: 25,
	counts: { all: 25, draft: 4, mine: null, trash: 0 },
};

const trash = {
	update: ( row: Row ) => ( row.id === 'b' ? null : row ),
	getCounts: ( { status }: Row ) => ( {
		all: -1,
		[ status ]: -1,
		mine: -1,
		trash: 1,
	} ),
};

describe( 'changeList', () => {
	it( 'removes rows, and counts them', () => {
		const after = changeList( list, trash, getId );
		expect( after.rows.map( getId ) ).toEqual( [ 'a', 'c' ] );
		expect( after.total ).toBe( 24 );
		expect( after.counts ).toEqual( {
			all: 24,
			draft: 3,
			mine: null,
			trash: 1,
		} );
	} );

	it( 'changes nothing when the server has already done it', () => {
		const after = changeList( list, trash, getId );
		expect( changeList( after, trash, getId ) ).toEqual( after );
	} );

	it( 'counts rows on other pages, and takes that back', () => {
		const change = {
			...trash,
			elsewhere: { total: -10, counts: { all: -10, trash: 10 } },
		};
		const after = changeList( list, change, getId );
		expect( after.total ).toBe( 14 );
		expect( after.counts ).toEqual( {
			all: 14,
			draft: 3,
			mine: null,
			trash: 11,
		} );
		const undo = revertChange( change, list.rows, [ list.rows[ 1 ] ] );
		expect( changeList( after, undo, getId ) ).toEqual( {
			...list,
			isChanged: true,
		} );
	} );

	it( 'brings rows back to their place, once', () => {
		const undo = revertChange( trash, list.rows, [ list.rows[ 1 ] ] );
		const after = changeList(
			changeList( list, trash, getId ),
			undo,
			getId
		);
		expect( after ).toEqual( { ...list, isChanged: true } );
		expect( changeList( after, undo, getId ) ).toEqual( after );

		// The server has filled the page with the next row by then.
		const next = { id: 'd', status: 'publish' };
		const filled = {
			...list,
			rows: [ list.rows[ 0 ], list.rows[ 2 ], next ],
		};
		expect( changeList( filled, undo, getId ).rows ).toEqual( list.rows );
	} );
} );
