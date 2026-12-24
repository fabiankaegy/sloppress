import { __, sprintf } from '@wordpress/i18n';
import { postAjax, RequestError } from '@wordpress/routes-admin-app';
import type { FormField } from './types';

/** What `wp_ajax_edit_theme_plugin_file()` answers with. */
interface Answer {
	success: boolean;
	data?: {
		code?: string;
		message?: string;
		/** For an error of PHP. The path is the one on the server. */
		line?: number;
		file?: string;
	};
}

/** The server did not save a file. */
export class SaveError extends RequestError {
	/** The line of the error of PHP in the file. The first one is 1. */
	line?: number;
}

/**
 * Returns why the server did not save a file.
 *
 * @param data What it answered.
 * @param path The path of the file.
 */
export function getSaveError( data: Answer[ 'data' ], path: string ) {
	const { code, message, line, file } = data ?? {};
	const messages: Record< string, string > = {
		php_error: [
			sprintf(
				/* translators: 1: Line number, 2: File path. */
				__(
					'Your PHP code changes were not applied due to an error on line %1$s of file %2$s. Please fix and try saving again.'
				),
				String( line ),
				file ?? path
			),
			// After that is how WordPress got there, which has nothing to do with the change.
			message?.split( /\s+Stack trace:/ )[ 0 ],
		].join( ' ' ),
		file_not_writable: __(
			'The server can not change this file. Make it writable, and try again.'
		),
		nonce_failure: __(
			'This page is out of date. Copy your changes, reload the page, and try again.'
		),
	};
	const error = new SaveError(
		( code && messages[ code ] ) ||
			message ||
			__(
				'An error occurred while saving your changes. Please try again. If the problem persists, you may need to manually update the file via FTP.'
			)
	);
	if ( code === 'php_error' && file?.endsWith( `/${ path }` ) ) {
		error.line = line;
	}
	return error;
}

/**
 * Saves a file. When the site does not work with a new version of a PHP file, the server goes back
 * to the one before.
 *
 * @param  fields  The hidden fields of the form.
 * @param  path    The path of the file.
 * @param  content The new content.
 * @return What the server says.
 * @throws {RequestError} When it did not work.
 */
export async function saveFile(
	fields: FormField[],
	path: string,
	content: string
): Promise< string > {
	const text = await postAjax(
		new URLSearchParams( [
			...fields.filter( ( [ name ] ) => name !== 'action' ),
			[ 'action', 'edit-theme-plugin-file' ],
			[ 'newcontent', content ],
		] )
	);
	let answer: Answer | undefined;
	try {
		answer = JSON.parse( text );
	} catch {
		// Such as an error of PHP.
	}
	if ( ! answer?.success ) {
		throw getSaveError( answer?.data, path );
	}
	return answer.data?.message ?? __( 'File edited successfully.' );
}
