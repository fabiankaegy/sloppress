import type { AdminScreen } from './types';

interface Updates {
	ajax: ( action: string, data: Record< string, unknown > ) => void;
	shouldRequestFilesystemCredentials: boolean;
}

interface Item {
	/** What the request says about the plugin or theme. */
	data: Record< string, string | undefined >;
	/** The link of the classic screen that does the same. */
	control?: HTMLElement;
}

/**
 * Updates or deletes plugins or themes one by one, like the classic screens do, and
 * loads the screen again after.
 *
 * @param action The name of the action, such as `update-plugin`.
 * @param items  The plugins or themes.
 * @param screen The screen.
 */
export async function runUpdates(
	action: string,
	items: Item[],
	screen: AdminScreen
) {
	const updates: Updates | undefined = ( window as any ).wp?.updates;
	if ( ! updates || updates.shouldRequestFilesystemCredentials ) {
		// The script of WordPress asks for the credentials of the server.
		items[ 0 ].control?.click();
		return undefined;
	}
	try {
		for ( const { data } of items ) {
			await new Promise< void >( ( resolve, reject ) =>
				updates.ajax( action, {
					...data,
					success: () => resolve(),
					error: ( { errorMessage }: { errorMessage?: string } ) =>
						reject( new Error( errorMessage ) ),
				} )
			);
		}
	} finally {
		await screen.submit( window.location.href );
	}
}
