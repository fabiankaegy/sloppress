import { describe, expect, it } from 'vitest';
import { changeList } from '../../admin-app/use-optimistic-list';
import { getListChange, getRoleChange, getTabName } from '../list-changes';
import type { List, Row, Screen } from '../types';

const comments = { file: 'edit-comments.php' } as Screen;

const createComment = ( id: string, action: 'approve' | 'unapprove' ) =>
	( {
		id,
		cells: { status: '' },
		actions: { [ action ]: {}, trash: {} },
		reply: { postId: 1, commentId: 1, isPending: action === 'approve' },
	} ) as unknown as Row;

const rows = [
	createComment( 'pending', 'approve' ),
	createComment( 'approved', 'unapprove' ),
];

function change( view: string | undefined, action: string, items = rows ) {
	const list = { args: { comment_status: view } } as unknown as List;
	return changeList(
		{
			rows,
			total: 2,
			counts: { all: 9, moderated: 3, approved: 6, spam: 0, trash: 2 },
		},
		getListChange( comments, list, action, items )!,
		( { id } ) => id
	);
}

describe( 'getListChange', () => {
	it( 'approves comments that wait for it', () => {
		const after = change( undefined, 'approve' );
		expect( after.rows ).toHaveLength( 2 );
		expect( after.rows[ 0 ].cells.status ).toBe( 'Approved' );
		expect( after.rows[ 0 ].actions ).toEqual( { trash: {} } );
		expect( after.rows[ 0 ].reply?.isPending ).toBe( false );
		expect( after.rows[ 1 ] ).toBe( rows[ 1 ] );
		expect( after.counts ).toMatchObject( {
			all: 9,
			moderated: 2,
			approved: 7,
		} );
	} );

	it( 'takes comments out of a view that they are not in any more', () => {
		expect( change( 'moderated', 'approve', [ rows[ 0 ] ] ).rows ).toEqual(
			[ rows[ 1 ] ]
		);
		expect( change( 'mine', 'approve', [ rows[ 0 ] ] ).rows ).toHaveLength(
			2
		);
		const { counts, total } = change( undefined, 'trash' );
		expect( total ).toBe( 0 );
		expect( counts ).toMatchObject( {
			all: 7,
			moderated: 2,
			approved: 5,
			trash: 4,
		} );
	} );

	it( 'does not guess what a restored comment is', () => {
		const { rows: restored, counts } = change( 'trash', 'untrash' );
		expect( restored ).toEqual( [] );
		expect( counts ).toMatchObject( { all: 9, trash: 0 } );
	} );

	it( 'leaves the actions of plugins to the server', () => {
		expect(
			getListChange( comments, { args: {} } as List, 'acme', rows )
		).toBeUndefined();
	} );
} );

it( 'shows the name of a role as text', () => {
	const { update } = getRoleChange( 'A <b>', rows );
	expect( update!( rows[ 0 ] )!.cells.role ).toBe( 'A &#60;b&#62;' );
} );

it( 'only gives the tabs of comments short names', () => {
	expect( getTabName( 'edit-comments.php?comment_status=spam' ) ).toBe(
		'spam'
	);
	expect( getTabName( 'edit-comments.php' ) ).toBe( 'all' );
	expect( getTabName( 'users.php?role=editor' ) ).toBe(
		'users.php?role=editor'
	);
} );
