import { __ } from '@wordpress/i18n';
import {
	checkAnswer,
	RequestError,
	type Send,
} from '@wordpress/routes-admin-app';
import type { Row } from './types';

interface Updates {
	ajax: ( action: string, data: Record< string, unknown > ) => void;
	shouldRequestFilesystemCredentials: boolean;
	filesystemCredentials: { available: boolean };
	queue: { action: string; data: object }[];
	requestFilesystemCredentials: () => void;
	showErrorInCredentialsForm: ( message: string ) => void;
}

/** What the server says when an update did not work. Without an answer of WordPress, it is the one of the request. */
interface UpdateError {
	errorCode?: string;
	errorMessage?: string;
	status?: number;
	responseText?: string;
}

const getUpdates = (): Updates | undefined => ( window as any ).wp?.updates;

/** Checks whether the server can change files without asking for credentials. */
export function canRunUpdates(): boolean {
	const updates = getUpdates();
	return !! updates && ! updates.shouldRequestFilesystemCredentials;
}

/**
 * Sends one of the requests that the script of WordPress sends for a plugin or a theme.
 *
 * @param action      The name of the action, such as `install-plugin`.
 * @param item        The plugin or the theme.
 * @param item.slug   The slug.
 * @param item.name   The name. Only the activation of a plugin needs it.
 * @param item.plugin The file of an installed plugin.
 */
export const runUpdate = (
	action: string,
	item: { slug: string; name?: string; plugin?: string | null }
) =>
	new Promise< void >( ( resolve, reject ) =>
		getUpdates()!.ajax( action, {
			...item,
			success: () => resolve(),
			error: ( { errorMessage }: { errorMessage?: string } ) =>
				reject( new RequestError( errorMessage ) ),
		} )
	);

/**
 * Updates or deletes plugins or themes one by one, like the classic screens do, and
 * loads the screen again after.
 *
 * @param action The name of the action, such as `update-plugin`.
 * @param items  The plugins or themes.
 * @param send   Sends requests.
 */
export async function runUpdates(
	action: string,
	items: Pick< Row, 'id' | 'slug' >[],
	send: Send
) {
	let problem: Error | undefined;
	try {
		for ( const { id, slug } of items ) {
			await runUpdate( action, {
				slug: slug ?? id,
				...( action.endsWith( '-plugin' ) && { plugin: id } ),
			} );
		}
	} catch ( error ) {
		problem = error as Error;
	}
	// Some can be done.
	await send( window.location.href );
	if ( problem ) {
		throw problem;
	}
}

/** The user closed the dialog for the credentials. */
export class UpdateCanceled extends RequestError {}

/** Checks whether the script for updates is on the page. */
export const hasUpdates = () => !! getUpdates();

/**
 * Asks for the credentials that the server needs to change files, with the dialog of WordPress.
 * It resolves once the user sent the form.
 */
function requestCredentials() {
	const updates = getUpdates()!;
	const $ = ( window as any ).jQuery;
	return new Promise< void >( ( resolve, reject ) => {
		const form = $( '#request-filesystem-credentials-dialog' );
		const stop = () => {
			form.off( 'submit.admin-app' );
			$( document ).off( 'credential-modal-cancel.admin-app' );
		};
		// The dialog only says that the user closed it when something waits for it. The script
		// skips this, because it does not know the action.
		updates.queue.push( { action: 'admin-app', data: {} } );
		form.on( 'submit.admin-app', 'form', () => {
			stop();
			resolve();
		} );
		$( document ).on( 'credential-modal-cancel.admin-app', () => {
			stop();
			reject( new UpdateCanceled( __( 'Update canceled.' ) ) );
		} );
		updates.requestFilesystemCredentials();
	} );
}

/**
 * Updates a plugin or a theme. It asks for credentials when the server needs them.
 *
 * @param  action    `update-plugin` or `update-theme`.
 * @param  item      The plugin or theme.
 * @param  item.id
 * @param  item.slug
 * @throws {RequestError} When it did not work, with the reason.
 */
export async function installUpdate(
	action: string,
	{ id, slug }: { id: string; slug?: string | null }
): Promise< void > {
	const updates = getUpdates()!;
	const needsCredentials = updates.shouldRequestFilesystemCredentials;
	if ( needsCredentials && ! updates.filesystemCredentials.available ) {
		await requestCredentials();
	}
	const error = await new Promise< UpdateError | undefined >( ( resolve ) =>
		updates.ajax( action, {
			...( action.endsWith( '-plugin' ) && { plugin: id } ),
			slug: slug ?? id,
			success: () => resolve( undefined ),
			// Not the object itself. Without an answer it is a request, which has a `then()`.
			error: ( problem: UpdateError ) =>
				resolve( {
					errorCode: problem.errorCode,
					errorMessage: problem.errorMessage,
					status: problem.status,
					responseText: problem.responseText,
				} ),
		} )
	);
	if ( ! error ) {
		return;
	}
	const { errorCode, errorMessage, status, responseText } = error;
	if ( needsCredentials && errorCode === 'unable_to_connect_to_filesystem' ) {
		updates.filesystemCredentials.available = false;
		updates.showErrorInCredentialsForm( errorMessage ?? '' );
		return installUpdate( action, { id, slug } );
	}
	if ( status !== undefined ) {
		checkAnswer( status, ( responseText ?? '' ).trim() );
	}
	const text = new DOMParser().parseFromString(
		errorMessage ?? '',
		'text/html'
	).body.textContent;
	throw new RequestError(
		text?.trim() || __( 'The server could not do that. Try again later.' )
	);
}
