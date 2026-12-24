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

describe( 'changes of files', () => {
	const files = [
		{ id: '1', actions: { attach: {} } },
		{ id: '2', actions: {} },
	] as unknown as Row[];
	const run = ( view: string | undefined, action: string ) =>
		changeList(
			{
				rows: files,
				total: 9,
				counts: { all: 9, mine: 4, detached: 3, trash: 2 },
			},
			getListChange(
				{ file: 'upload.php' } as Screen,
				{ args: { 'attachment-filter': view } } as unknown as List,
				action,
				files
			)!,
			( { id } ) => id
		);

	it( 'moves them to the trash', () => {
		const after = run( undefined, 'trash' );
		expect( after.rows ).toEqual( [] );
		expect( after.counts ).toEqual( {
			all: 7,
			mine: 4,
			detached: 2,
			trash: 4,
		} );
	} );

	it( 'restores and deletes them', () => {
		expect( run( 'trash', 'untrash' ).counts ).toMatchObject( {
			all: 11,
			trash: 0,
		} );
		expect( run( 'trash', 'delete' ).counts ).toMatchObject( {
			all: 9,
			trash: 0,
		} );
	} );

	it( 'knows the tabs of WordPress from those of plugins', () => {
		expect( getTabName( 'upload.php' ) ).toBe( 'all' );
		expect(
			getTabName( '/wp-admin/upload.php?attachment-filter=mine' )
		).toBe( 'mine' );
		expect( getTabName( 'upload.php?large=1' ) ).toBe(
			'upload.php?large=1'
		);
	} );
} );

describe( 'getListChange for posts, sites and users', () => {
	const run = (
		file: string,
		args: Record< string, string >,
		action: string,
		row: object,
		counts: Record< string, number >
	) => {
		const item = { id: '1', actions: {}, cells: {}, ...row } as Row;
		return changeList(
			{ rows: [ item ], total: 1, counts },
			getListChange(
				{ file } as Screen,
				{ args } as unknown as List,
				action,
				[ item ]
			)!,
			( { id } ) => id
		);
	};

	it( 'moves a post to the trash and back', () => {
		const counts = { all: 5, draft: 2, trash: 1 };
		expect(
			run( 'edit.php', {}, 'trash', { status: 'draft' }, counts )
		).toMatchObject( {
			rows: [],
			counts: { all: 4, draft: 1, trash: 2 },
		} );
		expect(
			run( 'edit.php', {}, 'untrash', { status: 'trash' }, counts ).counts
		).toMatchObject( { all: 6, trash: 0 } );
	} );

	it( 'archives a site, and takes it out of the view when that ends', () => {
		const states = [ { id: 'archived', label: 'Archived' } ];
		const archived = run(
			'sites.php',
			{},
			'archive',
			{ actions: { archive: {}, edit: {} } },
			{ all: 5, archived: 1 }
		);
		expect( archived.rows[ 0 ].states ).toMatchObject( states );
		expect( archived.rows[ 0 ].actions ).toEqual( { edit: {} } );
		expect( archived.counts ).toMatchObject( { all: 5, archived: 2 } );

		const restored = run(
			'sites.php',
			{ status: 'archived' },
			'unarchive',
			{ states },
			{ all: 5, archived: 2 }
		);
		expect( restored.rows ).toEqual( [] );
		expect( restored.counts ).toMatchObject( { all: 5, archived: 1 } );
	} );

	it( 'marks a user of the network as spam', () => {
		const { rows: changed } = run( 'users.php', {}, 'spam', {}, {} );
		expect( changed[ 0 ].states ).toMatchObject( [ { id: 'spam' } ] );
	} );
} );
