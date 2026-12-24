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

const createOfflineError = () =>
	new RequestError(
		__(
			'The server could not be reached. Check your connection and try again.'
		)
	);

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
		throw createOfflineError();
	}
}

/**
 * Runs a server function, and says why when the server could not be reached.
 *
 * @param run Calls the function.
 * @return What the function returned.
 */
export async function callServer< Result >( run: () => Promise< Result > ) {
	try {
		return await run();
	} catch ( error ) {
		// This is how `fetch()` fails without an answer.
		throw error instanceof TypeError ? createOfflineError() : error;
	}
}

/**
 * Checks the answer of `admin-ajax.php`.
 *
 * @param  status The status. 0 when there was no answer.
 * @param  text   The answer.
 * @throws {RequestError} When the action did not run, or did not work.
 */
export function checkAnswer( status: number, text: string ) {
	if ( status === 0 ) {
		throw createOfflineError();
	}
	if ( status === 403 && text === '-1' ) {
		throw new RequestError(
			__( 'This page is out of date. Reload it and try again.' )
		);
	}
	if ( status === 400 && text === '0' ) {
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
	if ( status < 200 || status > 299 || text.includes( '<wp_error' ) ) {
		throw new RequestError(
			new DOMParser()
				.parseFromString( text, 'text/html' )
				.body.textContent?.trim() ||
				__( 'The server could not do that. Try again later.' )
		);
	}
}

/**
 * Sends one of the requests that the scripts of the classic screens send. These have the
 * nonces, the checks and the hooks that plugins know.
 *
 * It goes on when the user leaves the page.
 *
 * @param data The fields, with the name of the `action`. Several fields can have the same name in a `URLSearchParams`.
 * @return What the server answered.
 */
export async function postAjax(
	data: Record< string, string | number > | URLSearchParams
): Promise< string > {
	const body =
		data instanceof URLSearchParams
			? data
			: new URLSearchParams(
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
	checkAnswer( response.status, text );
	return text;
}

/**
 * Returns the text of an error. Actions of WordPress have it in different places.
 *
 * @param data What the action returned.
 */
function getErrorText( data: any ): string | undefined {
	const message = data?.message ?? data?.error ?? data?.[ 0 ]?.message;
	if ( message && typeof message === 'object' ) {
		return getErrorText( message );
	}
	return typeof data === 'string' && data ? data : message;
}

/**
 * Reads the answer of an action that uses `wp_send_json_success()`.
 *
 * @param  text The answer.
 * @return What the action returned.
 * @throws {RequestError} When the action did not work.
 */
export function readJson< T >( text: string ): T {
	let answer;
	try {
		answer = JSON.parse( text );
	} catch {
		// Such as an error of PHP.
	}
	if ( ! answer?.success ) {
		throw new RequestError(
			getErrorText( answer?.data ) ??
				__( 'The server could not do that. Try again later.' )
		);
	}
	return answer.data;
}

/**
 * Like `postAjax()`, for an action that uses `wp_send_json_success()`.
 *
 * @param data The fields, with the name of the `action`.
 * @return What the action returned.
 */
export const postAjaxJson = async < T >(
	data: Parameters< typeof postAjax >[ 0 ]
): Promise< T > => readJson( await postAjax( data ) );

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

let lastChange: Promise< unknown > = Promise.resolve();

/**
 * Makes a change once those before it are done, so that the server gets them in the order that
 * the user made them, and the last answer has all of them.
 *
 * @param save         Sends the request.
 * @param isBackground Whether it takes long, so that other screens open without waiting for it.
 * @return What `save()` returned.
 */
export function inOrder< Result >(
	save: () => Promise< Result >,
	isBackground = false
): Promise< Result > {
	const change = lastChange.then( save );
	lastChange = change.catch( () => {} );
	if ( ! isBackground ) {
		trackChange( change );
	}
	return change;
}
