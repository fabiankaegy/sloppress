import { __ } from '@wordpress/i18n';

/** Why the server did not do something, in words for the user. */
export class RequestError extends Error {}

/**
 * Whether a request can go on after the page is gone. Browsers refuse that for more than 64 KB.
 *
 * @param body What the request sends.
 */
export const canOutlivePage = ( body: string ) =>
	new Blob( [ body ] ).size < 60000;

/** What the server still has to do, so that the next screen does not show the time before that. */
const pending = new Set< Promise< unknown > >();

/**
 * Sends a request to the admin.
 *
 * @param url  The URL.
 * @param init The request.
 * @return The response.
 */
export async function fetchAdmin( url: string, init?: RequestInit ) {
	try {
		return await window.fetch( url, {
			credentials: 'same-origin',
			...init,
		} );
	} catch {
		throw new RequestError(
			__(
				'The server could not be reached. Check your connection and try again.'
			)
		);
	}
}

/**
 * Sends one of the requests that the scripts of the classic screens send. These have the
 * nonces, the checks and the hooks that plugins know.
 *
 * It goes on when the user leaves the page.
 *
 * @param data The fields, with the name of the `action`.
 * @return What the server answered.
 */
export async function postAjax(
	data: Record< string, string | number >
): Promise< string > {
	const body = new URLSearchParams(
		Object.entries( data ).map( ( [ name, value ] ) => [
			name,
			String( value ),
		] )
	);
	const response = await fetchAdmin(
		( window as { ajaxurl?: string } ).ajaxurl ?? 'admin-ajax.php',
		{
			method: 'POST',
			body,
			keepalive: canOutlivePage( body.toString() ),
		}
	);
	const text = ( await response.text() ).trim();
	if ( response.status === 403 && text === '-1' ) {
		throw new RequestError(
			__( 'This page is out of date. Reload it and try again.' )
		);
	}
	if ( response.status === 400 && text === '0' ) {
		// Without a user, WordPress does not know the action.
		throw new RequestError(
			__( 'You are logged out. Log in and try again.' )
		);
	}
	if ( text === '-1' || text === '0' ) {
		throw new RequestError(
			__( 'Sorry, you are not allowed to do that.' )
		);
	}
	if ( ! response.ok || text.includes( '<wp_error' ) ) {
		throw new RequestError(
			new DOMParser()
				.parseFromString( text, 'text/html' )
				.body.textContent?.trim() ||
				__( 'The server could not do that. Try again later.' )
		);
	}
	return text;
}

/**
 * Remembers a change until the server has made it.
 *
 * @param change The change.
 */
export function trackChange( change: Promise< unknown > ) {
	pending.add( change );
	const remove = () => void pending.delete( change );
	change.then( remove, remove );
}

/** Whether the server still has something to do. */
export const hasPendingChanges = () => pending.size > 0;

/** Waits until the server has done everything. */
export const waitForChanges = () => Promise.allSettled( [ ...pending ] );
