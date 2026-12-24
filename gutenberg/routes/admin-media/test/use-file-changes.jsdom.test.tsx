import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { requestAjax } from '../ajax';
import type { FileData } from '../types';
import { useFileChanges } from '../use-file-changes';

vi.mock( '../ajax', () => ( { requestAjax: vi.fn() } ) );
// The router comes from the server.
vi.mock( '@wordpress/routes-admin-app', () => ( {
	invalidateScreens: vi.fn(),
} ) );

const FILE = {
	id: '1',
	title: 'Old',
	caption: '',
	filename: 'old.jpg',
	nonce: 'abc',
} as FileData;

describe( 'useFileChanges', () => {
	const request = vi.mocked( requestAjax );
	const showMessage = vi.fn();

	beforeEach( () => {
		vi.useFakeTimers( { shouldAdvanceTime: true } );
		showMessage.mockReset();
		request.mockReset();
		request.mockResolvedValue( undefined );
	} );
	afterEach( () => {
		vi.useRealTimers();
	} );

	it( 'saves once, a moment after the last change', async () => {
		const { result } = renderHook( () => useFileChanges( showMessage ) );
		act( () => result.current.change( FILE, { title: 'N' } ) );
		act( () => result.current.change( FILE, { title: 'New' } ) );
		act( () => result.current.change( FILE, { caption: 'Text' } ) );
		expect( result.current.getFile( FILE ).title ).toBe( 'New' );
		expect( request ).not.toHaveBeenCalled();

		await act( async () => {
			await vi.advanceTimersByTimeAsync( 1000 );
		} );
		expect( request ).toHaveBeenCalledTimes( 1 );
		expect( request.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			action: 'save-attachment',
			id: '1',
			nonce: 'abc',
			'changes[title]': 'New',
			'changes[caption]': 'Text',
		} );
		expect( result.current.status ).toBe( 'saved' );
	} );

	it( 'shows the old value again when the server refuses the new one', async () => {
		request.mockRejectedValue( new Error( 'No' ) );
		const { result } = renderHook( () => useFileChanges( showMessage ) );
		act( () => result.current.change( FILE, { title: 'New' } ) );
		await act( async () => {
			await vi.advanceTimersByTimeAsync( 1000 );
		} );
		expect( result.current.getFile( FILE ).title ).toBe( 'Old' );
		expect( result.current.status ).toBe( '' );
		expect( showMessage ).toHaveBeenCalledWith(
			expect.stringContaining( 'old.jpg' )
		);
	} );

	it( 'saves what is left when the screen closes', () => {
		const { result, unmount } = renderHook( () =>
			useFileChanges( showMessage )
		);
		act( () => result.current.change( FILE, { title: 'New' } ) );
		unmount();
		expect( request ).toHaveBeenCalledTimes( 1 );
	} );
} );
