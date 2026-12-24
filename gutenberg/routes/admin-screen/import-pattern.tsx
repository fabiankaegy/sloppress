import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import {
	RequestError,
	showMessage,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import type { Ref } from 'react';

/**
 * Creates a pattern from a file that the action "Export as JSON" made.
 *
 * @param file The file.
 * @return The title of the pattern.
 */
async function importPattern( file: File ) {
	const { __file, title, content, syncStatus } = await file
		.text()
		.then( JSON.parse )
		.catch( () => ( {} ) );
	if ( __file !== 'wp_block' || ! title || ! content ) {
		throw new RequestError( __( 'This file is not a pattern.' ) );
	}
	await apiFetch( {
		path: '/wp/v2/blocks',
		method: 'POST',
		data: {
			title,
			content,
			status: 'publish',
			meta:
				syncStatus === 'unsynced'
					? { wp_pattern_sync_status: syncStatus }
					: undefined,
		},
	} );
	return title as string;
}

/**
 * The hidden control that opens the window of the browser for files. The button for it is in the
 * header of the screen.
 *
 * @param props
 * @param props.submit   Runs the import.
 * @param props.inputRef Gets the control.
 */
export function PatternFileInput( {
	submit,
	inputRef,
}: {
	submit: AdminScreenState[ 'submit' ];
	inputRef: Ref< HTMLInputElement >;
} ) {
	return (
		<input
			ref={ inputRef }
			type="file"
			accept=".json"
			aria-label={ __( 'Import from JSON' ) }
			hidden
			onChange={ ( { target } ) => {
				const file = target.files?.[ 0 ];
				if ( ! file ) {
					return;
				}
				void submit( async ( send ) => {
					const title = await importPattern( file );
					await send( window.location.href );
					showMessage(
						sprintf(
							/* translators: %s: The title of a pattern. */
							__( '"%s" imported.' ),
							title
						)
					);
				} );
				// The same file can be chosen again.
				target.value = '';
			} }
		/>
	);
}
