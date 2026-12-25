import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { UploadSettings } from '../types';
import { uploadFile, type Attachment } from '../upload-file';
import { useUploads } from '../use-uploads';

// The router comes from the server.
vi.mock( '@wordpress/routes-admin-app', () =>
	vi.importActual( '../../admin-app/requests' )
);
vi.mock( '../upload-file', async ( original ) => ( {
	...( await original< typeof import( '../upload-file' ) >() ),
	uploadFile: vi.fn(),
} ) );

const SETTINGS: UploadSettings = {
	url: 'async-upload.php',
	params: {},
	maxSize: 10,
	maxSizeText: '10 B',
	unsupported: [ 'image/heic' ],
};

const getFile = ( name: string, text = 'text', type = 'image/png' ) =>
	new File( [ text ], name, { type } );

describe( 'useUploads', () => {
	const upload = vi.mocked( uploadFile );
	const onDone = vi.fn();
	const renderUploads = () =>
		renderHook( () => useUploads( SETTINGS, onDone ) );

	beforeEach( () => {
		window.URL.createObjectURL = vi.fn( () => 'blob:preview' );
		window.URL.revokeObjectURL = vi.fn();
		onDone.mockReset();
		upload.mockReset();
		upload.mockImplementation( async ( file ) => ( {
			...( {} as Attachment ),
			title: file.name,
		} ) );
	} );

	it( 'uploads one file after another', async () => {
		const { result } = renderUploads();
		act( () =>
			result.current.upload( [ getFile( 'a' ), getFile( 'b' ) ] )
		);
		expect( upload ).toHaveBeenCalledTimes( 1 );
		await waitFor( () => expect( onDone ).toHaveBeenCalledTimes( 1 ) );
		expect( onDone ).toHaveBeenCalledWith( [
			{ title: 'a' },
			{ title: 'b' },
		] );
	} );

	it( 'does not send files that the server refuses', () => {
		const { result } = renderUploads();
		act( () =>
			result.current.upload( [
				getFile( 'empty', '' ),
				getFile( 'large', 'more than ten' ),
				getFile( 'heic', 'text', 'image/heic' ),
			] )
		);
		expect(
			result.current.uploads.map( ( { problem } ) => problem )
		).toEqual( [
			expect.stringContaining( 'empty' ),
			expect.stringContaining( 'maximum upload size' ),
			expect.stringContaining( 'responsive image sizes' ),
		] );
		expect(
			result.current.uploads.some( ( { canRetry } ) => canRetry )
		).toBe( false );
		expect( upload ).not.toHaveBeenCalled();
	} );

	it( 'forgets files only when the list has them', async () => {
		onDone.mockResolvedValue( true );
		const { result } = renderUploads();
		act( () => result.current.upload( [ getFile( 'a' ) ] ) );
		act( () => result.current.forgetListed() );
		expect( result.current.uploads ).toHaveLength( 1 );
		await waitFor( () =>
			expect( result.current.uploads[ 0 ].isListed ).toBe( true )
		);
		act( () => result.current.forgetListed() );
		expect( result.current.uploads ).toHaveLength( 0 );
	} );

	it( 'tries a file again', async () => {
		upload.mockRejectedValueOnce( new Error( 'No connection' ) );
		const { result } = renderUploads();
		act( () => result.current.upload( [ getFile( 'a' ) ] ) );
		await waitFor( () =>
			expect( result.current.uploads[ 0 ].problem ).toBe(
				'No connection'
			)
		);
		expect( result.current.uploads[ 0 ].canRetry ).toBe( true );
		expect( onDone ).not.toHaveBeenCalled();

		act( () => result.current.retry( result.current.uploads[ 0 ] ) );
		await waitFor( () => expect( onDone ).toHaveBeenCalledTimes( 1 ) );
		expect( result.current.uploads[ 0 ].problem ).toBeUndefined();
	} );

	it( 'cancels the upload that is running, and goes on with the next', async () => {
		upload.mockImplementationOnce(
			( _file, _settings, _onProgress, signal ) =>
				new Promise( ( _resolve, reject ) => {
					signal.addEventListener( 'abort', () =>
						reject( signal.reason )
					);
				} )
		);
		const { result } = renderUploads();
		act( () =>
			result.current.upload( [ getFile( 'a' ), getFile( 'b' ) ] )
		);
		act( () => result.current.dismiss( result.current.uploads[ 0 ] ) );
		await waitFor( () =>
			expect( onDone ).toHaveBeenCalledWith( [ { title: 'b' } ] )
		);
		expect( result.current.uploads ).toHaveLength( 1 );
	} );
} );
