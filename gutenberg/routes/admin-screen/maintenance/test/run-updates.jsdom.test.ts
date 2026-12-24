import { describe, expect, it, vi } from 'vitest';
import { checkTranslationAnswer } from '../run-updates';

vi.mock( '@wordpress/routes-admin-app', () => ( {
	RequestError: class extends Error {},
} ) );
vi.mock( '../../updates', () => ( {} ) );

describe( 'checkTranslationAnswer', () => {
	it( 'accepts the page of an update that worked', () => {
		expect( () =>
			checkTranslationAnswer(
				'<div class="wrap"><h1>Update Translations</h1><p>Translation updated successfully.</p></div>'
			)
		).not.toThrow();
	} );

	it.each( [
		[
			'<div class="lp-error"><strong>Error</strong> No file.</div>',
			'Error No file.',
		],
		[
			'<body id="error-page"><div class="wp-die-message">The link has expired.</div>',
			'The link has expired.',
		],
		[ '<form id="loginform"></form>', 'You are logged out.' ],
		[
			'<form><div id="request-filesystem-credentials-form"></div></form>',
			'The server could not change the files',
		],
	] )( 'says what is wrong in %s', ( html, message ) => {
		expect( () => checkTranslationAnswer( html ) ).toThrow( message );
	} );
} );
