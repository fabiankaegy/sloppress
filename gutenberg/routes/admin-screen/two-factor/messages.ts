import { __ } from '@wordpress/i18n';
import { RequestError } from '@wordpress/routes-admin-app';

/** Something that the browser did not do. Its message is for the person. */
export class BrowserError extends Error {}

export const getMessage = ( error: unknown ) =>
	error instanceof RequestError || error instanceof BrowserError
		? error.message
		: __( 'That did not work. Please try again.' );
