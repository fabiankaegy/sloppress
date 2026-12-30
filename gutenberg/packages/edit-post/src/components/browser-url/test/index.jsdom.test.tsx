import { render, act } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Mock, MockInstance } from 'vitest';
import { select, useSelect } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { default as BrowserURL, getPostEditURL } from '../';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

vi.mock( import( '../../../../../data/src/components/use-select' ), () => ( {
	default: vi.fn(),
} ) );

function setupUseSelectMock( {
	postId,
	postType,
	postStatus,
	currentRevisionId,
	isTemplate = false,
	isViewingProposal,
}: {
	postId: number | string;
	postType?: string;
	postStatus: string;
	currentRevisionId?: number | null;
	isTemplate?: boolean;
	isViewingProposal?: boolean;
} ) {
	( useSelect as Mock ).mockImplementation( () => {
		return {
			postId,
			postType,
			postStatus,
			currentRevisionId,
			isTemplate,
			isViewingProposal,
		};
	} );
}

function flushURLWrites() {
	act( () => vi.runAllTimers() );
}

describe( 'getPostEditURL', () => {
	it( 'should generate relative path with post and action arguments', () => {
		const url = getPostEditURL( 1 );

		expect( url ).toBe( 'post.php?post=1&action=edit' );
	} );

	it( 'should use the ID of a template', () => {
		expect( getPostEditURL( 'theme//home', null, 'wp_template' ) ).toBe(
			'post.php?post_type=wp_template&template=theme%2F%2Fhome&action=edit'
		);
	} );

	it( 'should use the name of a pattern from a file, and the number of a post', () => {
		expect( getPostEditURL( 'theme/hero', null, 'wp_block' ) ).toBe(
			'post.php?post_type=wp_block&template=theme%2Fhero&action=edit'
		);
		expect( getPostEditURL( 12, null, 'wp_block' ) ).toBe(
			'post.php?post=12&action=edit'
		);
	} );
} );

describe( 'BrowserURL', () => {
	let replaceStateSpy: MockInstance< typeof window.history.replaceState >;

	beforeEach( () => {
		vi.useFakeTimers();
		replaceStateSpy = vi.spyOn( window.history, 'replaceState' );
		window.history.replaceState( {}, '', '/' );
		replaceStateSpy.mockReset();
	} );

	afterEach( () => {
		act( () => vi.runOnlyPendingTimers() );
		vi.useRealTimers();
	} );

	it( 'not update URL if post is auto-draft', () => {
		setupUseSelectMock( {
			postId: 1,
			postStatus: 'auto-draft',
		} );

		render( <BrowserURL /> );
		flushURLWrites();
		expect( replaceStateSpy ).not.toHaveBeenCalled();
	} );

	it( 'updates URL immediately if post is no longer auto-draft', () => {
		setupUseSelectMock( {
			postId: 1,
			postStatus: 'auto-draft',
		} );
		const { rerender } = render( <BrowserURL /> );
		flushURLWrites();

		setupUseSelectMock( {
			postId: 1,
			postStatus: 'draft',
		} );

		rerender( <BrowserURL /> );
		expect( replaceStateSpy ).toHaveBeenCalledWith(
			{ id: 1 },
			'Post 1',
			'post.php?post=1&action=edit'
		);
	} );

	it( 'keeps the address of a proposal until someone leaves it', () => {
		window.history.pushState( {}, '', '/?proposal=7' );
		const post = { postId: 1, postType: 'page', postStatus: 'publish' };
		setupUseSelectMock( post );
		const { rerender } = render( <BrowserURL /> );
		flushURLWrites();
		expect( replaceStateSpy ).not.toHaveBeenCalled();

		setupUseSelectMock( { ...post, isViewingProposal: true } );
		rerender( <BrowserURL /> );
		flushURLWrites();
		expect( replaceStateSpy ).not.toHaveBeenCalled();

		setupUseSelectMock( { ...post, isViewingProposal: false } );
		rerender( <BrowserURL /> );
		flushURLWrites();
		expect( replaceStateSpy ).toHaveBeenCalledWith(
			{ id: 1 },
			'Post 1',
			'post.php?post=1&action=edit'
		);
		window.history.pushState( {}, '', '/' );
	} );

	it( 'updates URL immediately if post ID changes', () => {
		setupUseSelectMock( {
			postId: 1,
			postStatus: 'draft',
		} );
		const { rerender } = render( <BrowserURL /> );
		flushURLWrites();

		setupUseSelectMock( {
			postId: 2,
			postStatus: 'draft',
		} );
		replaceStateSpy.mockReset();

		rerender( <BrowserURL /> );
		expect( replaceStateSpy ).toHaveBeenCalledWith(
			{ id: 2 },
			'Post 2',
			'post.php?post=2&action=edit'
		);
	} );

	it( 'appends the revision arg while previewing a revision', () => {
		setupUseSelectMock( {
			postId: 1,
			postStatus: 'draft',
			currentRevisionId: 5,
		} );

		render( <BrowserURL /> );
		flushURLWrites();
		expect( replaceStateSpy ).toHaveBeenCalledWith(
			{ id: 1 },
			'Post 1',
			'post.php?post=1&action=edit&revision=5'
		);
	} );

	it( 'writes immediately after a quiet period', () => {
		setupUseSelectMock( {
			postId: 1,
			postStatus: 'draft',
			currentRevisionId: 5,
		} );
		const { rerender } = render( <BrowserURL /> );
		flushURLWrites();

		act( () => vi.advanceTimersByTime( 301 ) );
		setupUseSelectMock( {
			postId: 1,
			postStatus: 'draft',
			currentRevisionId: 6,
		} );
		replaceStateSpy.mockReset();

		rerender( <BrowserURL /> );
		expect( replaceStateSpy ).toHaveBeenCalledWith(
			{ id: 1 },
			'Post 1',
			'post.php?post=1&action=edit&revision=6'
		);
	} );

	it( 'removes the revision arg after exiting revisions mode', () => {
		setupUseSelectMock( {
			postId: 1,
			postStatus: 'draft',
			currentRevisionId: 5,
		} );
		const { rerender } = render( <BrowserURL /> );

		setupUseSelectMock( {
			postId: 1,
			postStatus: 'draft',
			currentRevisionId: null,
		} );
		replaceStateSpy.mockReset();

		rerender( <BrowserURL /> );
		expect( replaceStateSpy ).not.toHaveBeenCalled();
		flushURLWrites();
		expect( replaceStateSpy ).toHaveBeenCalledWith(
			{ id: 1 },
			'Post 1',
			'post.php?post=1&action=edit'
		);
	} );

	it( 'does not update URL when editing a template or template part', () => {
		setupUseSelectMock( {
			postId: 42,
			postStatus: 'publish',
			isTemplate: true,
		} );

		render( <BrowserURL /> );
		flushURLWrites();
		expect( replaceStateSpy ).not.toHaveBeenCalled();
	} );

	it( 'updates the URL when the editor was opened with a template', () => {
		window.history.replaceState(
			{},
			'',
			'/post.php?post_type=wp_template&template=theme//home&action=edit'
		);
		replaceStateSpy.mockReset();
		setupUseSelectMock( {
			postId: 'theme//header',
			postType: 'wp_template_part',
			postStatus: 'publish',
			isTemplate: true,
		} );

		render( <BrowserURL /> );
		flushURLWrites();
		expect( replaceStateSpy ).toHaveBeenCalledWith(
			{ id: 'theme//header' },
			'Post theme//header',
			'post.php?post_type=wp_template_part&template=theme%2F%2Fheader&action=edit'
		);
	} );

	it( 'preserves existing URL when switching from post to template focus mode', () => {
		setupUseSelectMock( {
			postId: 1,
			postStatus: 'draft',
			isTemplate: false,
		} );
		const { rerender } = render( <BrowserURL /> );
		flushURLWrites();
		expect( replaceStateSpy ).toHaveBeenCalledWith(
			{ id: 1 },
			'Post 1',
			'post.php?post=1&action=edit'
		);

		setupUseSelectMock( {
			postId: 42,
			postStatus: 'publish',
			isTemplate: true,
		} );
		replaceStateSpy.mockReset();

		rerender( <BrowserURL /> );
		flushURLWrites();
		expect( replaceStateSpy ).not.toHaveBeenCalled();
	} );

	it( 'shows the post after the server has restored a revision', () => {
		window.history.replaceState(
			{},
			'',
			'/post.php?post=1&action=edit&revision=5'
		);
		replaceStateSpy.mockReset();
		setupUseSelectMock( {
			postId: 1,
			postStatus: 'publish',
		} );

		render( <BrowserURL isRevisionRestored /> );
		flushURLWrites();
		expect( replaceStateSpy ).toHaveBeenCalledWith(
			{ id: 1 },
			'Post 1',
			'post.php?post=1&action=edit'
		);
		expect( select( noticesStore ).getNotices() ).toEqual( [
			expect.objectContaining( { content: 'Revision restored.' } ),
		] );
	} );
} );
