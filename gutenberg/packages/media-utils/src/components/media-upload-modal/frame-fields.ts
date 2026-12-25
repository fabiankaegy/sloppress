import { filesizeField } from '@wordpress/media-fields';
import type { Attachment } from '../../utils/types';

declare global {
	interface Window {
		ajaxurl?: string;
		/** Whether a plugin uses the filter `wp_prepare_attachment_for_js`. */
		_wpHasPreparedMedia?: boolean;
	}
}

interface Size {
	source_url: string;
	width: number;
	height: number;
}

interface MediaDetails extends Partial< Size > {
	sizes?: Record< string, Size >;
	filesize?: number;
	length_formatted?: string;
	artist?: string;
	album?: string;
}

const getOrientation = ( { width = 0, height = 0 }: Partial< Size > ) =>
	height > width ? 'portrait' : 'landscape';

/**
 * Adds what `wp.media()` calls the properties of a file. Blocks of plugins read these from
 * `MediaUpload`, such as `sizes`, and `type` for the kind of the file.
 *
 * @param attachment The file, as the REST API has it.
 * @return The file with both.
 */
export function addFrameFields( attachment: Attachment ): Attachment {
	const { description, mime_type: mime = '', post, url } = attachment;
	const details = ( attachment.media_details ?? {} ) as MediaDetails;
	const { width, height, filesize } = details;
	const [ type, subtype = '' ] = mime.split( '/' );
	const { artist, album, length_formatted: fileLength } = details;
	return {
		...attachment,
		description: description?.raw ?? '',
		filename: url?.split( '/' ).pop(),
		mime,
		type,
		subtype,
		uploadedTo: post ?? 0,
		...( filesize && {
			filesizeInBytes: filesize,
			filesizeHumanReadable: filesizeField.getValue?.( {
				item: attachment as any,
			} ),
		} ),
		...( width &&
			height && {
				width,
				height,
				orientation: getOrientation( details ),
			} ),
		...( Object.keys( details.sizes ?? {} ).length && {
			sizes: Object.fromEntries(
				Object.entries( details.sizes! ).map( ( [ name, size ] ) => [
					name,
					{
						url: size.source_url,
						width: size.width,
						height: size.height,
						orientation: getOrientation( size ),
					},
				] )
			),
		} ),
		...( fileLength && {
			fileLength,
			meta: { ...attachment.meta, artist, album },
		} ),
	} as unknown as Attachment;
}

/**
 * Gets files as the server prepares them for `wp.media()`, with what plugins add to them. It
 * only asks for them when a plugin does that.
 *
 * @param ids The IDs of the files.
 * @return The properties of each file by its ID.
 */
export async function getPreparedFiles(
	ids: number[]
): Promise< Map< number, Partial< Attachment > > > {
	if ( ! window._wpHasPreparedMedia || ! window.ajaxurl ) {
		return new Map();
	}
	const body = new URLSearchParams( {
		action: 'query-attachments',
		'query[posts_per_page]': '-1',
	} );
	ids.forEach( ( id ) => body.append( 'query[post__in][]', String( id ) ) );
	try {
		const response = await window.fetch( window.ajaxurl, {
			method: 'POST',
			body,
		} );
		const { data } = await response.json();
		return new Map( data.map( ( file: Attachment ) => [ file.id, file ] ) );
	} catch {
		// The file is still good without what plugins add.
		return new Map();
	}
}
