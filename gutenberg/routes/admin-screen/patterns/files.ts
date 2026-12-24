import { __, sprintf } from '@wordpress/i18n';
import type { ExportedFile, NewPattern } from './types';

/**
 * Saves files on the computer of the user.
 *
 * @param files The files.
 */
export function downloadFiles( files: ExportedFile[] ) {
	for ( const { name, data, type } of files ) {
		const link = document.createElement( 'a' );
		link.download = name;
		link.href = `data:${ type };base64,${ data }`;
		link.click();
	}
}

/**
 * Asks for files.
 *
 * @param onPick Called with the files.
 * @param accept The types to offer.
 */
export function pickFiles(
	onPick: ( files: File[] ) => void,
	accept = 'application/json'
) {
	const input = document.createElement( 'input' );
	input.type = 'file';
	input.accept = accept;
	input.multiple = true;
	input.onchange = () => onPick( Array.from( input.files ?? [] ) );
	input.click();
}

/**
 * Reads a pattern from a file that someone exported.
 *
 * @param file The file.
 */
export async function readPattern( file: File ): Promise< NewPattern > {
	const data = await file
		.text()
		.then( JSON.parse )
		.catch( () => null );
	if (
		data?.__file !== 'wp_block' ||
		! data.title ||
		! data.content ||
		typeof data.title !== 'string' ||
		typeof data.content !== 'string'
	) {
		throw new Error(
			/* translators: %s: Name of a file. */
			sprintf( __( '“%s” is not a pattern.' ), file.name )
		);
	}
	return {
		title: data.title,
		content: data.content,
		isSynced: data.syncStatus !== 'unsynced',
	};
}
