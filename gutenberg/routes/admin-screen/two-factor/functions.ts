import { callFunction } from '@wordpress/routes-admin-app';
import type { NewApp } from './types';

/*
 * The functions of PHP for two-factor authentication. They are in
 * `wp-admin/includes/admin-app-two-factor.php`.
 */

/**
 * Lets the bell ask the server again, because it can have a problem that is solved now.
 *
 * @param result What to return.
 */
function refreshBell< Result >( result: Result ) {
	document
		.getElementById( 'wp-admin-notifications' )
		?.dispatchEvent( new Event( 'wp-notifications-changed' ) );
	return result;
}

/** Starts to set up an app. */
export const startApp = () => callFunction< NewApp >( 'two-factor/start' );

/**
 * Turns the app on. Returns new recovery codes when there were none.
 *
 * @param code A code of the app.
 */
export const confirmApp = ( code: string ) =>
	callFunction< string[] >( 'two-factor/confirm-app', code ).then(
		refreshBell
	);

/** Creates new recovery codes. Those before do not work anymore. */
export const createCodes = () =>
	callFunction< string[] >( 'two-factor/create-codes' ).then( refreshBell );

/** Turns two-factor authentication off. */
export const turnOff = () =>
	callFunction< boolean >( 'two-factor/turn-off' ).then( refreshBell );

/**
 * Confirms that it is the user.
 *
 * @param value A code of the app, a recovery code, the password, or the code by email.
 * @param way   How someone without a second factor does it.
 */
export const confirmSession = ( value: string, way: 'password' | 'email' ) =>
	callFunction< boolean >( 'two-factor/confirm', value, way );

/** Sends a code by email, for someone who does not know their password. */
export const sendCode = () => callFunction< boolean >( 'two-factor/send-code' );

/**
 * Turns two-factor authentication off for another user.
 *
 * @param userId The user.
 */
export const resetUser = ( userId: number ) =>
	callFunction< boolean >( 'two-factor/reset', userId );
