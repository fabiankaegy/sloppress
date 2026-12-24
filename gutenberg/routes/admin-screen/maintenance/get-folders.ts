import type { FileNode } from './file-editor-types';

/**
 * The ID of a folder. No file has a slash at the end.
 * @param parent
 * @param name
 */
export const getFolderId = ( parent: string, name: string ) =>
	`${ parent }${ name }/`;

/**
 * Returns the IDs of the folders around a file.
 *
 * @param files  The files.
 * @param path   The path of the file.
 * @param parent The ID of the folder with the files.
 * @return The IDs, or undefined when the file is not there.
 */
export function getFolders(
	files: FileNode[],
	path: string,
	parent = ''
): string[] | undefined {
	for ( const file of files ) {
		if ( file.path === path ) {
			return [];
		}
		if ( file.files ) {
			const id = getFolderId( parent, file.name );
			const folders = getFolders( file.files, path, id );
			if ( folders ) {
				return [ id, ...folders ];
			}
		}
	}
	return undefined;
}
