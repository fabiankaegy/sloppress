import { postAjax } from '@wordpress/routes-admin-app';
import { describe, expect, it, vi } from 'vitest';
import { getSaveError, saveFile } from '../save-file';

vi.mock( '@wordpress/routes-admin-app', () => ( {
	postAjax: vi.fn(),
	RequestError: class extends Error {},
} ) );

describe( 'getSaveError', () => {
	it( 'has the line of an error of PHP in the file', () => {
		const error = getSaveError(
			{
				code: 'php_error',
				message: 'Missing function\nStack trace:\n#0 wp-settings.php',
				file: '/srv/wp-content/plugins/acme/acme.php',
				line: 7,
			},
			'acme/acme.php'
		);
		expect( error.message ).toContain( 'due to an error on line 7' );
		expect( error.message ).toMatch( / Missing function$/ );
		expect( error.line ).toBe( 7 );
	} );

	it( 'does not have the line of another file', () => {
		const error = getSaveError(
			{
				code: 'php_error',
				message: 'Missing function',
				file: '/srv/wp-content/plugins/other/acme.php',
				line: 7,
			},
			'acme/acme.php'
		);
		expect( error.message ).toContain( 'other/acme.php' );
		expect( error.line ).toBeUndefined();
	} );

	it.each( [
		[ { code: 'nonce_failure' }, 'This page is out of date.' ],
		[ { code: 'file_not_writable' }, 'can not change this file' ],
		[ { code: 'other', message: 'No.' }, 'No.' ],
		[ undefined, 'An error occurred while saving your changes.' ],
	] )( 'says what is wrong for %o', ( data, message ) => {
		expect( getSaveError( data, 'acme/acme.php' ).message ).toContain(
			message
		);
	} );
} );

describe( 'saveFile', () => {
	it( 'sends the fields of the form with the ajax action', async () => {
		vi.mocked( postAjax ).mockResolvedValue(
			'{"success":true,"data":{"message":"Saved."}}'
		);
		await expect(
			saveFile(
				[
					[ 'nonce', 'abc' ],
					[ 'action', 'update' ],
				],
				'acme/acme.php',
				'<?php'
			)
		).resolves.toBe( 'Saved.' );
		const [ data ] = vi.mocked( postAjax ).mock.lastCall!;
		expect( String( data ) ).toBe(
			'nonce=abc&action=edit-theme-plugin-file&newcontent=%3C%3Fphp'
		);
	} );

	it( 'does not take a broken answer for a file that was saved', async () => {
		vi.mocked( postAjax ).mockResolvedValue( 'Fatal error' );
		await expect( saveFile( [], 'acme/acme.php', '' ) ).rejects.toThrow(
			'An error occurred'
		);
	} );
} );
