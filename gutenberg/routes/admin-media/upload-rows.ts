import { __ } from '@wordpress/i18n';
import type { Row } from '../admin-screen/types';
import type { FileData } from './types';
import type { Upload } from './use-uploads';

/**
 * Makes a row for a file that the server does not have yet, or that the list does not have yet.
 *
 * @param upload The upload.
 */
function getUploadRow( upload: Upload ): Row {
	const { id, file, preview, attachment } = upload;
	return {
		id: `upload-${ id }`,
		isSelectable: false,
		title: attachment?.title || file.name,
		detail: attachment?.filename ?? __( 'Uploading…' ),
		image: null,
		href: null,
		level: 0,
		cells: {},
		actions: {},
		file: {
			type: file.type.split( '/' )[ 0 ],
			filename: file.name,
			format: file.name.split( '.' ).at( -1 )!.toLowerCase(),
			image: preview ?? '',
		} as FileData,
		upload,
	};
}

/**
 * Adds uploads to the rows of the library, in the places where the files stay: the newest is
 * the first one. When the server has sent the row of a file, that one is in its place.
 *
 * @param rows    The rows from the server.
 * @param uploads The uploads, in their order.
 */
export function addUploads( rows: Row[], uploads: Upload[] ): Row[] {
	if ( ! uploads.length ) {
		return rows;
	}
	const known = new Map( rows.map( ( row ) => [ row.id, row ] ) );
	const first = uploads.toReversed().flatMap( ( upload ): Row[] => {
		const row =
			upload.attachment && known.get( String( upload.attachment.id ) );
		if ( row ) {
			return [ row ];
		}
		// One that the list had is deleted by now, or belongs to another page.
		return upload.isListed ? [] : [ getUploadRow( upload ) ];
	} );
	return [ ...first, ...rows.filter( ( row ) => ! first.includes( row ) ) ];
}
