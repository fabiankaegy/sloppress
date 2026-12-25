import { act, renderHook } from '@testing-library/react';
import { startTransition } from '@wordpress/element';
import { postAjaxJson } from '@wordpress/routes-admin-app';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { FileData } from '../types';
import { useFileChanges, type FileChange } from '../use-file-changes';

// The router comes from the server.
vi.mock( '@wordpress/routes-admin-app', async () => ( {
	postAjaxJson: vi.fn(),
	...( await vi.importActual< object >(
		'../../admin-app/use-optimistic-state'
	) ),
} ) );

const FILE = {
	id: '1',
	title: 'Old',
	caption: '',
	filename: 'old.jpg',
	nonce: 'abc',
} as FileData;
const OTHER = { ...FILE, id: '2', filename: 'other.jpg' };

const reduce = ( files: FileData[], { file, values }: FileChange ) =>
	files.map( ( item ) =>
		item.id === file.id ? { ...item, ...values } : item
	);

describe( 'useFileChanges', () => {
	const request = vi.mocked( postAjaxJson );
	const onError = vi.fn();
	/** Runs a change like `useAdminScreen()`, which tells the user about the error. */
	const admin = {
		change: ( run: () => Promise< unknown >, message?: string ) =>
			new Promise< boolean >( ( resolve ) =>
				startTransition( async () => {
					await run().catch( () => onError( message ) );
					resolve( true );
				} )
			),
	};
	const render = () => {
		const files = [ FILE, OTHER ];
		return renderHook( () => useFileChanges( admin, files, reduce ) );
	};
	const wait = () =>
		act( async () => {
			await vi.advanceTimersByTimeAsync( 1000 );
		} );

	beforeEach( () => {
		vi.useFakeTimers( { shouldAdvanceTime: true } );
		onError.mockReset();
		request.mockReset();
		request.mockResolvedValue( undefined );
	} );
	afterEach( () => {
		vi.useRealTimers();
	} );

	it( 'saves once, a moment after the last change', async () => {
		const { result } = render();
		act( () => result.current.change( FILE, { title: 'N' } ) );
		act( () => result.current.change( FILE, { title: 'New' } ) );
		act( () => result.current.change( FILE, { caption: 'Text' } ) );
		expect( result.current.state[ 0 ].title ).toBe( 'New' );
		expect( request ).not.toHaveBeenCalled();

		await wait();
		expect( request ).toHaveBeenCalledTimes( 1 );
		expect( request.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			action: 'save-attachment',
			id: '1',
			nonce: 'abc',
			'changes[title]': 'New',
			'changes[caption]': 'Text',
		} );
		expect( result.current.status ).toBe( 'saved' );
		expect( result.current.state[ 0 ].title ).toBe( 'New' );
	} );

	it( 'keeps what the user types while the server saves', async () => {
		let finish = () => {};
		request.mockReturnValueOnce(
			new Promise( ( resolve ) => {
				finish = () => resolve( undefined );
			} )
		);
		const { result } = render();
		act( () => result.current.change( FILE, { title: 'New' } ) );
		await wait();
		expect( result.current.status ).toBe( 'saving' );
		act( () => result.current.change( FILE, { title: 'Newer' } ) );
		await act( async () => finish() );
		expect( result.current.state[ 0 ].title ).toBe( 'Newer' );
		await wait();
		expect( request ).toHaveBeenCalledTimes( 2 );
		expect( result.current.state[ 0 ].title ).toBe( 'Newer' );
	} );

	it( 'shows the old value again when the server refuses the new one', async () => {
		request.mockRejectedValue( new Error( 'No' ) );
		const { result } = render();
		act( () => result.current.change( FILE, { title: 'New' } ) );
		await wait();
		expect( result.current.state[ 0 ].title ).toBe( 'Old' );
		expect( result.current.status ).toBe( '' );
		expect( onError ).toHaveBeenCalledWith(
			expect.stringContaining( 'old.jpg' )
		);
	} );

	it( 'saves a file before another one changes, and when the screen closes', async () => {
		const { result, unmount } = render();
		act( () => result.current.change( FILE, { title: 'New' } ) );
		await act( async () =>
			result.current.change( OTHER, { title: 'Two' } )
		);
		expect( request ).toHaveBeenCalledTimes( 1 );
		unmount();
		await vi.advanceTimersByTimeAsync( 0 );
		expect( request ).toHaveBeenCalledTimes( 2 );
	} );
} );
