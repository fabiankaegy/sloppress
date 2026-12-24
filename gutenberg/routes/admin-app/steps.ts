import { __, sprintf } from '@wordpress/i18n';
import { removeMessage, showMessage, updateMessage } from './messages';
import { callServer, inOrder } from './requests';

/** How many items the server gets at once, so that no request takes too long. */
export const STEP = 50;

interface StepResult {
	done: number;
	errors: string[];
}

// Browsers ask before they close the page then. The app sends this event too, before it opens
// another screen, but that does not stop anything.
const onBeforeUnload = ( event: Event ) => {
	if ( event.isTrusted ) {
		event.preventDefault();
	}
};

/**
 * Changes many items, some at a time. A message says how far it is, and can stop it.
 *
 * It goes on when the user opens another screen. With more than one step, it belongs into
 * `changeInBackground()` of `useAdminScreen()`, and with one into `change()`.
 *
 * @param ids The IDs of all items.
 * @param run Changes some of them on the server. The second argument says whether there are more
 *            steps. The answer does not need the new list then, because `changeInBackground()`
 *            gets it after the last one.
 * @return What the last step returned, with all that is done, all errors, and the IDs that the
 *         server got before someone stopped it.
 */
export function runInSteps< Result extends StepResult >(
	ids: number[],
	run: ( ids: number[], hasSteps: boolean ) => Promise< Result >
): Promise< Result & { ids: number[] } > {
	return inOrder( async () => {
		const hasSteps = ids.length > STEP;
		let isStopped = false;
		const getProgress = ( count: number ) =>
			sprintf(
				/* translators: 1: Number of items that are done. 2: Number of all items. */
				__( '%1$s of %2$s items done…' ),
				count.toLocaleString(),
				ids.length.toLocaleString()
			);
		const message =
			hasSteps &&
			showMessage( {
				content: getProgress( 0 ),
				spokenMessage: getProgress( 0 ),
				explicitDismiss: true,
				actions: [
					{
						label: __( 'Stop' ),
						onClick: () => void ( isStopped = true ),
					},
				],
			} );
		if ( hasSteps ) {
			window.addEventListener( 'beforeunload', onBeforeUnload );
		}

		let done = 0;
		const errors = new Set< string >();
		try {
			for ( let start = 0; ; start += STEP ) {
				const end = start + STEP;
				const result = await callServer( () =>
					run( ids.slice( start, end ), hasSteps )
				);
				done += result.done;
				result.errors.forEach( ( error ) => errors.add( error ) );
				// A step without any success is wrong for all of them.
				if ( end >= ids.length || isStopped || ! result.done ) {
					return {
						...result,
						done,
						errors: [ ...errors ],
						ids: ids.slice( 0, end ),
					};
				}
				if ( message ) {
					updateMessage( message, getProgress( end ) );
				}
			}
		} finally {
			if ( message ) {
				removeMessage( message );
				window.removeEventListener( 'beforeunload', onBeforeUnload );
			}
		}
	}, ids.length > STEP );
}
