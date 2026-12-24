import type { Send } from '@wordpress/routes-admin-app';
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
			await new Promise< void >( ( resolve, reject ) =>
				getUpdates()!.ajax( action, {
					...( action.endsWith( '-plugin' ) && { plugin: id } ),
					slug: slug ?? id,
					success: () => resolve(),
					error: ( { errorMessage }: { errorMessage?: string } ) =>
						reject( new Error( errorMessage ) ),
				} )
			);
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
