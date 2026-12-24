import { RequestError, type Send } from '@wordpress/routes-admin-app';
import type { Row } from './types';

interface Updates {
	ajax: ( action: string, data: Record< string, unknown > ) => void;
	shouldRequestFilesystemCredentials: boolean;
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
