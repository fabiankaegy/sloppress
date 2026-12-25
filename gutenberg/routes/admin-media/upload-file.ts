import { __ } from '@wordpress/i18n';
import {
	postAjaxJson,
	readJson,
	RequestError,
} from '@wordpress/routes-admin-app';
import type { UploadSettings } from './types';

/** What `wp_prepare_attachment_for_js()` returns, as far as the app uses it. */
export interface Attachment {
	id: number;
	title: string;
	filename: string;
	type: string;
	icon: string;
	editLink: string | false;
	sizes?: Record< string, { url: string } >;
	url: string;
}

/** Why an upload did not work. */
export interface UploadError extends Error {
	/** Whether another try would end the same way. */
	isFinal?: boolean;
}

/** How often the server gets another try to make the smaller versions of an image. */
const MAX_TRIES = 4;

/**
 * Returns why a file can not be uploaded.
 *
 * @param file     The file.
 * @param settings The settings.
 * @return The message, or undefined when it can.
 */
export function getProblem(
	file: File,
	settings: UploadSettings
): string | undefined {
	const { size, type } = file;
	const { maxSize, unsupported } = settings;
	if ( ! size ) {
		return __( 'This file is empty. Please try another.' );
	}
	if ( maxSize && size > maxSize ) {
		return __( 'This file exceeds the maximum upload size for this site.' );
	}
	if ( unsupported.includes( type ) ) {
		return __(
			'The web server cannot generate responsive image sizes for this image. Convert it to JPEG or PNG before uploading.'
		);
	}
	return undefined;
}

/**
 * Makes the smaller versions of an image that the server has, but did not finish. This
 * continues where it stopped, because each request has a limit.
 *
 * @param id       The ID of the attachment.
 * @param settings The settings.
 * @return The attachment.
 */
async function finishImage(
	id: string,
	settings: UploadSettings
): Promise< Attachment > {
	const data = {
		action: 'media-create-image-subsizes',
		_wpnonce: settings.params._wpnonce,
		attachment_id: id,
	};
	for ( let count = 1; count <= MAX_TRIES; count++ ) {
		try {
			return await postAjaxJson< Attachment >( data );
		} catch {
			// The next request has less to do.
		}
	}
	await postAjaxJson( { ...data, _wp_upload_failed_cleanup: '1' } ).catch(
		() => {}
	);
	throw new RequestError(
		__(
			'The server cannot process the image. This can happen if the server is busy or does not have enough resources to complete the task. Uploading a smaller image may help. Suggested maximum size is 2560 pixels.'
		)
	);
}

/**
 * Uploads a file.
 *
 * @param file       The file.
 * @param settings   The settings.
 * @param onProgress Called with how much is done, in percent.
 * @param signal     Stops it.
 * @return The attachment.
 */
export function uploadFile(
	file: File,
	settings: UploadSettings,
	onProgress: ( percent: number ) => void,
	signal: AbortSignal
): Promise< Attachment > {
	return new Promise( ( resolve, reject ) => {
		signal.throwIfAborted();
		const data = new FormData();
		Object.entries( settings.params ).forEach( ( [ name, value ] ) =>
			data.set( name, value )
		);
		// The same names as Plupload.
		data.set( 'name', file.name );
		data.set( 'async-upload', file );

		// `fetch()` does not know how much is done.
		const request = new XMLHttpRequest();
		request.open( 'POST', settings.url );
		request.upload.onprogress = ( { loaded, total } ) =>
			onProgress( Math.round( ( loaded / total ) * 100 ) );
		request.onload = () => {
			const id = request.getResponseHeader( 'X-WP-Upload-Attachment-ID' );
			if ( request.status >= 500 && id ) {
				finishImage( id, settings ).then( resolve, reject );
				return;
			}
			try {
				resolve( readJson( request.responseText ) );
			} catch ( error ) {
				// The server got the file and does not want it, for example because of its type.
				( error as UploadError ).isFinal = /^\s*\{"success":false/.test(
					request.responseText
				);
				reject( error );
			}
		};
		request.onerror = () =>
			reject(
				new RequestError(
					__(
						'The file could not be uploaded. Check your connection and try again.'
					)
				)
			);
		request.onabort = () => reject( signal.reason );
		signal.addEventListener( 'abort', () => request.abort() );
		request.send( data );
	} );
}
