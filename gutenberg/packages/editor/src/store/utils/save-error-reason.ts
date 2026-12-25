import { __ } from '@wordpress/i18n';
import type { SaveFailData } from './types';

const LOGGED_OUT_CODES = [ 'rest_cookie_invalid_nonce', 'rest_not_logged_in' ];

/**
 * Checks whether saving failed because the user is not logged in anymore.
 *
 * @param error      The error of the request.
 * @param error.code Its code.
 * @param error.data What the server says about it.
 */
export const isLoggedOutError = ( {
	code,
	data,
}: SaveFailData[ 'error' ] ): boolean =>
	LOGGED_OUT_CODES.includes( String( code ) ) || data?.status === 401;

/**
 * Returns why a post could not be saved, in words for people.
 *
 * @param error The error of the request.
 * @return A sentence, or an empty string when nobody knows.
 */
function getReason( error: SaveFailData[ 'error' ] ): string {
	const status = error.data?.status ?? 0;
	if ( isLoggedOutError( error ) ) {
		return __(
			'You are logged out. Log in again in another tab, then try again.'
		);
	}
	if ( status === 403 ) {
		return __( 'You are not allowed to do this.' );
	}
	if ( error.code === 'fetch_error' || error.code === 'timeout_error' ) {
		return __( 'The server did not answer.' );
	}
	if ( status >= 500 || error.code === 'invalid_json' ) {
		return __( 'The server had a problem.' );
	}
	return '';
}

function getAction( { post, edits }: SaveFailData ): string {
	if ( [ 'publish', 'private', 'future' ].includes( post.status! ) ) {
		return __( 'Updating failed.' );
	}
	switch ( edits.status ) {
		case 'publish':
		case 'private':
			return __( 'Publishing failed.' );
		case 'future':
			return __( 'Scheduling failed.' );
		default:
			return __( 'Saving failed.' );
	}
}

/**
 * Returns the message about a post that could not be saved, when there is more to say than that.
 *
 * @param data What failed.
 * @return The message, or undefined for the general one, which asks to keep the page open.
 */
export function getSaveErrorMessage( data: SaveFailData ): string | undefined {
	const { error, hasUnsavedChanges = true } = data;
	const reason = getReason( error );
	if ( ! reason && hasUnsavedChanges ) {
		return undefined;
	}
	return [
		getAction( data ),
		reason,
		hasUnsavedChanges &&
			__( 'Keep this page open, or your changes will be lost.' ),
	]
		.filter( Boolean )
		.join( ' ' );
}
