import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { selectOne } from '../selection';
import type { Diff, Revisions } from '../types';
import { useDiffs } from '../use-diffs';

const postAjaxJson = vi.fn();

// The router comes from the server.
vi.mock( '@wordpress/routes-admin-app', () => ( {
	postAjaxJson: ( data: URLSearchParams ) => postAjaxJson( data ),
} ) );

const tool = {
	postId: 7,
	revisions: Array.from( { length: 40 }, ( _, id ) => ( { id: id + 1 } ) ),
	diffs: [ { id: '39:40', fields: [] } ],
} as unknown as Revisions;

const answer = ( data: URLSearchParams ): Promise< Diff[] > =>
	Promise.resolve(
		data.getAll( 'compare[]' ).map( ( id ) => ( { id, fields: [] } ) )
	);

describe( 'useDiffs', () => {
	const wait = () => act( () => vi.advanceTimersByTimeAsync( 200 ) );
	const show = ( to: number ) =>
		renderHook( ( { index } ) => useDiffs( tool, selectOne( index ) ), {
			initialProps: { index: to },
		} );

	beforeEach( () => {
		vi.useFakeTimers( { shouldAdvanceTime: true } );
		postAjaxJson.mockReset().mockImplementation( answer );
	} );
	afterEach( () => {
		vi.useRealTimers();
	} );

	it( 'loads what is next, and asks for nothing twice', async () => {
		const { result, rerender } = show( 39 );
		expect( result.current.diff?.id ).toBe( '39:40' );
		await wait();
		expect( postAjaxJson ).toHaveBeenCalledTimes( 1 );
		rerender( { index: 38 } );
		expect( result.current.diff?.id ).toBe( '38:39' );
		await wait();
		const asked = postAjaxJson.mock.calls.flatMap( ( [ data ] ) =>
			data.getAll( 'compare[]' )
		);
		expect( new Set( asked ).size ).toBe( asked.length );
	} );

	it( 'does not load what the slider only goes past', async () => {
		const { rerender } = show( 39 );
		await wait();
		postAjaxJson.mockClear();
		rerender( { index: 20 } );
		rerender( { index: 10 } );
		await wait();
		expect(
			postAjaxJson.mock.calls[ 0 ][ 0 ].getAll( 'compare[]' )
		).toEqual( [ '10:11' ] );
	} );

	it( 'says why one is missing, and tries again', async () => {
		const { result, rerender } = show( 39 );
		await wait();
		postAjaxJson.mockRejectedValue( new Error( 'Offline' ) );
		rerender( { index: 10 } );
		await wait();
		// The ones around it failed after it, and that does not hide the reason.
		expect( result.current.error ).toBe( 'Offline' );
		postAjaxJson.mockImplementation( answer );
		await act( async () => result.current.retry() );
		expect( result.current.error ).toBeUndefined();
		expect( result.current.diff?.id ).toBe( '10:11' );
	} );
} );
