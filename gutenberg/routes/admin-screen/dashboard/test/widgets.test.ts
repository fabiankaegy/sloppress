import { describe, expect, it, vi } from 'vitest';
import { reduceComments } from '../comments';
import { addDraft, getBlocks } from '../quick-draft';
import type { Comment, Draft } from '../types';
import { getScore } from '../widgets/site-health';

// The router comes from the server.
vi.mock( '@wordpress/routes-admin-app', () => ( {} ) );

const comment = ( id: number, status: Comment[ 'status' ] ) =>
	( { id, status } ) as Comment;

const state = {
	comments: [ comment( 1, 'approved' ), comment( 2, 'unapproved' ) ],
	counts: { all: 12, approved: 10, moderated: 2, spam: 0, trash: 1 },
};

describe( 'reduceComments', () => {
	it( 'counts what changes, also when it runs twice', () => {
		const change = { id: 2, status: 'trash' as const };
		const next = reduceComments( state, change );
		expect( next.counts ).toEqual( {
			all: 11,
			approved: 10,
			moderated: 1,
			spam: 0,
			trash: 2,
		} );
		expect( reduceComments( next, change ) ).toEqual( next );
		expect(
			reduceComments( next, { id: 2, status: 'unapproved' } )
		).toEqual( state );
	} );

	it( 'has no counts for people who do not see them', () => {
		expect(
			reduceComments(
				{ ...state, counts: null },
				{ id: 1, status: 'deleted' }
			).counts
		).toBeNull();
	} );

	it( 'approves a comment with a reply', () => {
		const next = reduceComments( state, {
			reply: comment( 3, 'approved' ),
			parent: state.comments[ 1 ],
		} );
		expect( next.comments.map( ( { id } ) => id ) ).toEqual( [ 3, 1, 2 ] );
		expect( next.comments[ 2 ].status ).toBe( 'approved' );
		expect( next.counts ).toMatchObject( {
			all: 13,
			approved: 12,
			moderated: 1,
		} );
	} );
} );

describe( 'getBlocks', () => {
	it( 'has a block for each paragraph', () => {
		expect( getBlocks( ' a & <b>\nc\n\n\n\nd ' ) ).toBe(
			'<!-- wp:paragraph -->\n<p>a &amp; &lt;b&gt;<br>c</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>d</p>\n<!-- /wp:paragraph -->'
		);
		expect( getBlocks( ' \n\n ' ) ).toBe( '' );
	} );
} );

describe( 'addDraft', () => {
	it( 'has a draft only once', () => {
		const drafts = [ 1, 2, 3, 4 ].map( ( id ) => ( { id } ) as Draft );
		expect(
			addDraft( drafts, { id: 3 } as Draft ).map( ( { id } ) => id )
		).toEqual( [ 3, 1, 2, 4 ] );
		expect( addDraft( drafts, { id: 5 } as Draft ) ).toHaveLength( 4 );
	} );
} );

describe( 'getScore', () => {
	it( 'is the one of the Site Health screen', () => {
		expect( getScore( { good: 10, recommended: 0, critical: 0 } ) ).toBe(
			100
		);
		expect( getScore( { good: 10, recommended: 4, critical: 2 } ) ).toBe(
			70
		);
		expect( getScore( { good: 0, recommended: 0, critical: 0 } ) ).toBe(
			0
		);
	} );
} );
