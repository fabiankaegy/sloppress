import { describe, expect, it } from 'vitest';
import { changeList, revertChange } from '../../admin-app/use-optimistic-list';
import { getActionChange, getEdit } from '../post-changes';
import type { Item, Screen, ViewListEntry } from '../types';

const createView = ( slug: string, status?: string ) =>
	( {
		slug,
		view: status && {
			filters: [ { field: 'status', operator: 'isAny', value: status } ],
		},
	} ) as ViewListEntry;

const screen = {
	viewList: [
		createView( 'all' ),
		createView( 'mine' ),
		createView( 'published', 'publish' ),
		createView( 'drafts', 'draft' ),
		createView( 'trash', 'trash' ),
	],
} as Screen;

const createItem = ( id: number, status: string ) =>
	( {
		id,
		title: `Post ${ id }`,
		status,
		states: [],
		cells: {},
	} ) as unknown as Item;

const items = [ createItem( 1, 'publish' ), createItem( 2, 'draft' ) ];
const list = {
	rows: items,
	total: 2,
	counts: { all: 2, mine: 1, published: 1, drafts: 1, trash: 0 },
};
const getId = ( { id }: Item ) => String( id );

describe( 'changes of posts', () => {
	it( 'moves posts to the trash, and back', () => {
		const trash = getActionChange( screen, 'move-to-trash', [
			items[ 1 ],
		] );
		const after = changeList( list, trash, getId );
		expect( after.rows ).toEqual( [ items[ 0 ] ] );
		expect( after.counts ).toEqual( {
			all: 1,
			mine: 1,
			published: 1,
			drafts: 0,
			trash: 1,
		} );
		expect(
			changeList(
				after,
				revertChange( trash, items, [ items[ 1 ] ] ),
				getId
			)
		).toEqual( { ...list, isChanged: true } );
	} );

	it( 'shows what quick edit changes', () => {
		const edit = { title: 'New', status: 'publish', statusLabel: 'Out' };
		const { rows, counts } = changeList(
			list,
			getEdit( screen, items, edit ),
			getId
		);
		expect( rows.map( ( { title } ) => title ) ).toEqual( [
			'New',
			'New',
		] );
		expect( counts ).toMatchObject( { published: 2, drafts: 0, all: 2 } );
		// The view of the drafts does not have it any more.
		expect(
			changeList(
				list,
				getEdit( screen, [ items[ 1 ] ], edit, [ 'draft' ] ),
				getId
			).rows
		).toEqual( [ items[ 0 ] ] );
	} );

	it( 'changes nothing that only the server knows', () => {
		const after = changeList(
			list,
			getActionChange( screen, 'set-as-homepage', items ),
			getId
		);
		expect( after.rows ).toEqual( items );
		expect( after.counts ).toEqual( list.counts );
	} );
} );
