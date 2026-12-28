import { askToLogIn, callFunction } from '@wordpress/routes-admin-app';
import { answerRun } from '@wordpress/runs';
import type { Edits, Person } from './limit-types';
import type { Credentials } from './types';

/*
 * The functions of PHP for the screen. They are in `wp-admin/includes/`, in `admin-app-connectors.php`,
 * `admin-app-connected-apps.php` and `admin-app-permissions.php`.
 */

/**
 * Saves the key of a connector, or removes it.
 *
 * @param id    The ID of the connector.
 * @param value The key, or an empty one.
 */
export const saveConnector = ( id: string, value: Credentials ) =>
	callFunction< void >( 'connectors/save', id, value );

/**
 * Lets apps connect to the site, or stops all of them.
 *
 * @param isOn Whether they may.
 */
export const turnOnApps = ( isOn: boolean ) =>
	callFunction< void >( 'connectors/turn-on-apps', isOn );

/**
 * Ends the connection with an app.
 *
 * @param id The ID of the connection.
 */
export const endConnection = ( id: number ) =>
	callFunction< void >( 'connected-apps/end', [ id ] );

/**
 * Changes what somebody may do.
 *
 * @param person       Whose limits they are.
 * @param person.scope Everyone, a role or an app.
 * @param person.id    The ID of the role or the app.
 * @param edits        What is different.
 */
export const saveLimits = (
	{ scope, id }: Pick< Person, 'scope' | 'id' >,
	edits: Edits
) => callFunction< void >( 'app-permissions/save', scope, id, edits );

/**
 * Answers the question of an app. The REST API checks that a person does it.
 *
 * @param request The ID of the request.
 * @param name    The name of the question.
 * @param answer  The answer.
 */
export async function answerQuestion(
	request: string,
	name: string,
	answer: unknown
) {
	try {
		await answerRun( request, name, answer );
	} catch ( error: any ) {
		throw error?.code === 'rest_cookie_invalid_nonce' ||
			error?.data?.status === 401
			? askToLogIn()
			: error;
	}
	// The bell in the toolbar counts it, too.
	document.dispatchEvent( new Event( 'wp-persistent-notices-changed' ) );
}
