import { beforeEach, describe, expect, it, vi } from 'vitest';
import { installUpdate, UpdateCanceled } from '../updates';

vi.mock( '@wordpress/routes-admin-app', () => ( {
	RequestError: class extends Error {},
	checkAnswer: ( status: number, text: string ) => {
		if ( status !== 200 ) {
			throw new Error( `${ status } ${ text }` );
		}
	},
} ) );

const item = { id: 'acme/acme.php', slug: 'acme' };

let updates: any;

beforeEach( () => {
	updates = {
		ajax: vi.fn( ( action, { success } ) => success() ),
		shouldRequestFilesystemCredentials: false,
		filesystemCredentials: { available: false },
		queue: [],
		requestFilesystemCredentials: vi.fn(),
		showErrorInCredentialsForm: vi.fn(),
	};
	( window as any ).wp = { updates };
} );

const answerWith = ( error: object ) =>
	updates.ajax.mockImplementationOnce( ( action: string, data: any ) =>
		data.error( error )
	);

describe( 'installUpdate', () => {
	it( 'sends the file of a plugin, and only the name of a theme', async () => {
		await installUpdate( 'update-plugin', item );
		await installUpdate( 'update-theme', { id: 'acme', slug: null } );

		expect( updates.ajax ).toHaveBeenNthCalledWith(
			1,
			'update-plugin',
			expect.objectContaining( { plugin: 'acme/acme.php', slug: 'acme' } )
		);
		expect( updates.ajax ).toHaveBeenNthCalledWith(
			2,
			'update-theme',
			expect.not.objectContaining( { plugin: expect.anything() } )
		);
	} );

	it( 'says why it did not work, without HTML', async () => {
		answerWith( {
			errorCode: 'e',
			errorMessage: 'The <b>license</b> has expired.',
		} );
		await expect( installUpdate( 'update-plugin', item ) ).rejects.toThrow(
			'The license has expired.'
		);
	} );

	it( 'reads a request without an answer of WordPress', async () => {
		// jQuery returns the request, which is a promise too.
		answerWith( {
			status: 403,
			responseText: ' -1 ',
			then: ( resolve: unknown, reject: ( reason: string ) => void ) =>
				reject( 'the request' ),
		} );
		await expect( installUpdate( 'update-plugin', item ) ).rejects.toThrow(
			'403 -1'
		);
	} );
} );

describe( 'the credentials of the server', () => {
	const handlers = new Map< string, () => void >();

	beforeEach( () => {
		handlers.clear();
		updates.shouldRequestFilesystemCredentials = true;
		( window as any ).jQuery = () => ( {
			on: ( name: string, ...args: any[] ) =>
				handlers.set( name.split( '.' )[ 0 ], args.at( -1 ) ),
			off: ( name: string ) => handlers.delete( name.split( '.' )[ 0 ] ),
		} );
	} );

	it( 'waits until the user entered them', async () => {
		const update = installUpdate( 'update-plugin', item );
		expect( updates.requestFilesystemCredentials ).toHaveBeenCalled();
		expect( updates.ajax ).not.toHaveBeenCalled();
		handlers.get( 'submit' )!();
		await update;
		expect( updates.ajax ).toHaveBeenCalledTimes( 1 );
		expect( handlers.size ).toBe( 0 );
	} );

	it( 'stops when the user closes the dialog', async () => {
		const update = installUpdate( 'update-plugin', item );
		handlers.get( 'credential-modal-cancel' )!();
		await expect( update ).rejects.toThrow( UpdateCanceled );
		expect( updates.ajax ).not.toHaveBeenCalled();
	} );

	it( 'asks again when they are wrong', async () => {
		updates.filesystemCredentials.available = true;
		answerWith( {
			errorCode: 'unable_to_connect_to_filesystem',
			errorMessage: 'Wrong password.',
		} );
		const update = installUpdate( 'update-plugin', item );
		await vi.waitFor( () => expect( handlers.size ).toBe( 2 ) );
		expect( updates.showErrorInCredentialsForm ).toHaveBeenCalledWith(
			'Wrong password.'
		);
		handlers.get( 'submit' )!();
		await update;
		expect( updates.ajax ).toHaveBeenCalledTimes( 2 );
	} );
} );
