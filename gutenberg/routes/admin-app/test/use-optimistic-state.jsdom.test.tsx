import { act, renderHook } from '@testing-library/react';
import { useTransition } from '@wordpress/element';
import { describe, expect, it, vi } from 'vitest';
import { useOptimisticState } from '../use-optimistic-state';

type State = { hidden: string[] };

const reduce = ( { hidden }: State, change: { hide: string } ): State => ( {
	hidden: [ ...hidden.filter( ( id ) => id !== change.hide ), change.hide ],
} );

/** Runs a change like `useAdminScreen()`, which tells the user about the error. */
function useTestState( serverState: State, onError: ( error: Error ) => void ) {
	const [ , startTransition ] = useTransition();
	return useOptimisticState(
		{
			change: ( run ) =>
				new Promise( ( resolve ) =>
					startTransition( async () => {
						await run().catch( onError );
						resolve( true );
					} )
				),
		},
		serverState,
		reduce
	);
}

function createRequest() {
	let resolve: () => void;
	let reject: ( error: Error ) => void;
	const promise = new Promise< void >( ( ...functions ) => {
		[ resolve, reject ] = functions;
	} );
	return {
		send: vi.fn( () => promise ),
		succeed: () => act( async () => resolve() ),
		fail: () => act( async () => reject( new Error( 'No' ) ) ),
	};
}

describe( 'useOptimisticState', () => {
	it( 'shows a change before the server has it, and keeps it', async () => {
		const server = { hidden: [ 'a' ] };
		const { result, unmount } = renderHook( () =>
			useTestState( server, vi.fn() )
		);
		const request = createRequest();
		await act( async () => {
			void result.current[ 1 ]( { hide: 'b' }, request.send );
		} );
		expect( result.current[ 0 ].hidden ).toEqual( [ 'a', 'b' ] );
		await request.succeed();
		expect( result.current[ 0 ].hidden ).toEqual( [ 'a', 'b' ] );

		// Someone comes back to the screen, and the router still has the old version.
		unmount();
		const { result: again } = renderHook( () =>
			useTestState( server, vi.fn() )
		);
		expect( again.current[ 0 ].hidden ).toEqual( [ 'a', 'b' ] );
	} );

	it( 'only takes back the change that failed, and sends one after another', async () => {
		const server = { hidden: [] };
		const onError = vi.fn();
		const { result } = renderHook( () => useTestState( server, onError ) );
		const [ first, second ] = [ createRequest(), createRequest() ];
		await act( async () => {
			result.current[ 1 ]( { hide: 'a' }, first.send );
			result.current[ 1 ]( { hide: 'b' }, second.send );
		} );
		expect( result.current[ 0 ].hidden ).toEqual( [ 'a', 'b' ] );
		expect( second.send ).not.toHaveBeenCalled();

		await first.fail();
		expect( onError ).toHaveBeenCalledTimes( 1 );
		expect( second.send ).toHaveBeenCalled();
		await second.succeed();
		expect( result.current[ 0 ].hidden ).toEqual( [ 'b' ] );
	} );

	it( 'takes a new version from the server', async () => {
		const { result, rerender } = renderHook(
			( { server }: { server: State } ) =>
				useTestState( server, vi.fn() ),
			{ initialProps: { server: { hidden: [ 'a' ] } } }
		);
		const request = createRequest();
		await act( async () => {
			void result.current[ 1 ]( { hide: 'b' }, request.send );
		} );
		await request.succeed();
		rerender( { server: { hidden: [ 'c' ] } } );
		expect( result.current[ 0 ].hidden ).toEqual( [ 'c' ] );
	} );
} );
