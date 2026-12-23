import { __ } from '@wordpress/i18n';

type SaveError = {
	message?: string;
	data?: { key?: string; params?: object };
};

/**
 * Returns the message for a post that was not saved.
 *
 * @param error What the server answered. Without it, the form has a problem.
 */
export function getSaveErrorMessage( error?: SaveError ) {
	// The form shows what is wrong next to the field.
	if ( ! error || error.data?.params || error.data?.key ) {
		return __( 'Not saved. Check the marked fields.' );
	}
	return error.message || __( 'Saving failed.' );
}
