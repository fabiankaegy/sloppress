import { describe, expect, it } from 'vitest';
import { getSaveErrorMessage } from '../save-error-reason';

const draft = { post: { status: 'draft' }, edits: {} };
const KEEP = 'Keep this page open, or your changes will be lost.';

describe( 'getSaveErrorMessage()', () => {
	it.each( [
		[
			{ code: 'rest_cookie_invalid_nonce', data: { status: 403 } },
			'You are logged out. Log in again in another tab, then try again.',
		],
		[
			{ code: 'rest_cannot_edit', data: { status: 401 } },
			'You are logged out. Log in again in another tab, then try again.',
		],
		[
			{ code: 'rest_cannot_edit', data: { status: 403 } },
			'You are not allowed to do this.',
		],
		[ { code: 'fetch_error' }, 'The server did not answer.' ],
		[ { code: 'timeout_error' }, 'The server did not answer.' ],
		[ { code: 'invalid_json' }, 'The server had a problem.' ],
		[
			{ code: 'internal_server_error', data: { status: 500 } },
			'The server had a problem.',
		],
	] )( 'says why: %o', ( error, reason ) => {
		expect( getSaveErrorMessage( { ...draft, error } ) ).toBe(
			`Saving failed. ${ reason } ${ KEEP }`
		);
	} );

	it( 'leaves the general message when nobody knows why', () => {
		const error = { code: 'my-plugin', message: 'No.' };
		expect( getSaveErrorMessage( { ...draft, error } ) ).toBeUndefined();
	} );

	it( 'does not ask to keep the page open when nothing can be lost', () => {
		expect(
			getSaveErrorMessage( {
				post: { status: 'draft' },
				edits: { status: 'publish' },
				error: { code: 'fetch_error' },
				hasUnsavedChanges: false,
			} )
		).toBe( 'Publishing failed. The server did not answer.' );
	} );
} );
