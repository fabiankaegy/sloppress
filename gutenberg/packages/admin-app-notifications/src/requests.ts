import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import type { Action, ActionRequest, Answer, PageQuery } from './types';

const PATH = '/wp/v2/notifications';

/** How many come with one request. */
export const PER_PAGE = 20;

export function getNotifications( query: PageQuery ): Promise< Answer > {
	const params = new URLSearchParams( { per_page: String( PER_PAGE ) } );
	for ( const [ name, value ] of Object.entries( query ) ) {
		if ( Array.isArray( value ) ) {
			value.forEach( ( part ) => params.append( `${ name }[]`, part ) );
		} else {
			params.set( name, String( value ) );
		}
	}
	return apiFetch( { path: `${ PATH }?${ params }` } );
}

/**
 * Hides a notification until tomorrow, or brings it back.
 *
 * @param id      The ID. Without it, all of them come back.
 * @param isLater Whether to hide it.
 */
export const postpone = ( id: string, isLater: boolean ) =>
	apiFetch( {
		path: `${ PATH }/later`,
		method: 'POST',
		data: { id, isLater },
	} );

const toText = ( html: string ) =>
	new DOMParser()
		.parseFromString( html, 'text/html' )
		.body.textContent!.trim();

/**
 * Returns why something did not work, in words for the user.
 *
 * @param error What a request threw.
 */
export function getReason( error: any ): string {
	if (
		[ 'rest_cookie_invalid_nonce', 'rest_not_logged_in' ].includes(
			error?.code
		) ||
		error?.data?.status === 401
	) {
		// The login of WordPress opens on top of the screen.
		( window as any )
			.jQuery?.( document )
			.trigger( 'heartbeat-tick.wp-auth-check', [
				{ 'wp-auth-check': false },
			] );
		return __( 'You are logged out. Log in and try again.' );
	}
	const message = error?.message;
	return typeof message === 'string' && message
		? toText( message )
		: __( 'The server could not do that. Try again later.' );
}

async function sendAjax( action: string, data: Record< string, unknown > ) {
	let response;
	try {
		response = await window.fetch( ( window as any ).ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			body: new URLSearchParams( {
				...( data as Record< string, string > ),
				action,
			} ),
		} );
	} catch {
		throw new Error(
			__(
				'The server could not be reached. Check your connection and try again.'
			)
		);
	}
	const text = ( await response.text() ).trim();
	if ( response.status === 400 && text === '0' ) {
		throw { code: 'rest_not_logged_in' };
	}
	if ( text === '-1' ) {
		throw new Error(
			__( 'This page is out of date. Reload it and try again.' )
		);
	}
	let answer;
	try {
		answer = JSON.parse( text );
	} catch {
		// Such as an error of PHP.
	}
	if ( ! answer?.success ) {
		const reason = answer?.data;
		throw new Error(
			typeof reason === 'string'
				? reason
				: ( reason?.errorMessage ??
						reason?.message ??
						reason?.[ 0 ]?.message )
		);
	}
	return answer.data;
}

async function sendRequest( {
	path,
	ajax,
	data = {},
	hasPages,
}: ActionRequest ) {
	if ( path ) {
		await apiFetch( { path, method: 'POST', data } );
		return;
	}
	for ( let page = 1, isDone = false; ! isDone; page++ ) {
		const answer = await sendAjax(
			ajax!,
			hasPages ? { ...data, page } : data
		);
		isDone = ! hasPages || answer?.done !== false;
	}
}

/** The requests of each action that the server has done, so that "Try again" does not do them twice. */
const finished = new WeakMap< Action, Set< ActionRequest > >();

/**
 * Sends the requests of an action.
 *
 * @param action The action.
 * @param text   What the user wrote, for an action with a field.
 */
export async function runAction( action: Action, text?: string ) {
	const requests = action.requests ?? [];
	const done = finished.get( action ) ?? new Set();
	finished.set( action, done );
	const errors: unknown[] = [];
	for ( const [ index, request ] of requests.entries() ) {
		if ( done.has( request ) ) {
			continue;
		}
		try {
			await sendRequest(
				action.field && index === 0
					? {
							...request,
							data: {
								...request.data,
								[ action.field.name ]: text,
							},
						}
					: request
			);
			done.add( request );
		} catch ( error ) {
			if ( ! action.goesOn ) {
				throw error;
			}
			errors.push( error );
		}
	}
	if ( errors.length ) {
		const reason = getReason( errors[ 0 ] );
		throw new Error(
			requests.length === 1
				? reason
				: sprintf(
						/* translators: 1: Number, 2: Number, 3: The reason. */
						__( '%1$d of %2$d did not work. %3$s' ),
						errors.length,
						requests.length,
						reason
					)
		);
	}
	// It can come back after "Undo", and then all of it has to run again.
	finished.delete( action );
}

export const undoAction = ( { path, data }: NonNullable< Action[ 'undo' ] > ) =>
	apiFetch( { path, method: 'POST', data } );
