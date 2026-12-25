import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { createBlobURL, revokeBlobURL } from '@wordpress/blob';
import { speak } from '@wordpress/a11y';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { Attachment, RestAttachment } from '../../utils/types';

export interface Upload {
	/** Stays the same when the server has the file, so that its card does too. */
	id: string;
	file: File;
	/** The file in the browser, which is there before the one on the server. */
	previewUrl: string;
	attachment?: Attachment;
	error?: string;
}

export type UploadFunction = ( args: {
	allowedTypes?: string[];
	filesList: File[];
	/** Gets the files when they are complete, with their sizes. */
	onSuccess?: ( attachments: Partial< Attachment >[] ) => void;
	onError?: ( error: any ) => void;
	multiple?: boolean;
} ) => void;

let lastId = 0;

/**
 * Makes an item for the list out of an upload.
 *
 * @param upload The upload.
 * @return The item, with what the browser knows about the file.
 */
export function getUploadItem( upload: Upload ): RestAttachment {
	const { id, file, previewUrl } = upload;
	const isImage = file.type.startsWith( 'image/' );
	return {
		id,
		title: { raw: file.name, rendered: file.name },
		caption: { raw: '', rendered: '' },
		description: { raw: '', rendered: '' },
		alt_text: '',
		date: new Date( file.lastModified ).toISOString(),
		mime_type: file.type,
		media_type: isImage ? 'image' : 'file',
		media_details: { filesize: file.size },
		source_url: previewUrl,
	} as unknown as RestAttachment;
}

/**
 * Uploads files, which show in the list from the start.
 *
 * @param uploadFiles  Uploads files.
 * @param allowedTypes The types that can be chosen.
 * @return The uploads, the newest first, and functions for them.
 */
export function useUploads(
	uploadFiles: UploadFunction,
	allowedTypes?: string[]
) {
	const [ uploads, setUploads ] = useState< Upload[] >( [] );
	/** The current ones, for functions that wait for them. */
	const uploadsRef = useRef( uploads );
	const waitingRef = useRef( new Map< string, Promise< void > >() );

	const update = useCallback(
		( change: ( current: Upload[] ) => Upload[] ) => {
			uploadsRef.current = change( uploadsRef.current );
			setUploads( uploadsRef.current );
		},
		[]
	);

	const start = useCallback(
		( { id, file }: Upload ) => {
			const finish = ( values: Partial< Upload > ) =>
				update( ( current ) =>
					current.map( ( item ) =>
						item.id === id ? { ...item, ...values } : item
					)
				);
			waitingRef.current.set(
				id,
				new Promise( ( resolve ) => {
					// One request for each file, because each has its own result.
					uploadFiles( {
						allowedTypes,
						filesList: [ file ],
						multiple: false,
						onSuccess: ( [ attachment ] ) => {
							finish( { attachment: attachment as Attachment } );
							resolve();
						},
						onError: ( error ) => {
							finish( {
								error:
									error?.message ??
									( typeof error === 'string'
										? error
										: __(
												'The file could not be uploaded.'
											) ),
							} );
							resolve();
						},
					} );
				} )
			);
			return waitingRef.current.get( id )!;
		},
		[ allowedTypes, update, uploadFiles ]
	);

	const add = useCallback(
		( files: File[] ) => {
			const added = files.map( ( file ) => ( {
				id: `upload-${ ++lastId }`,
				file,
				previewUrl: createBlobURL( file ),
			} ) );
			update( ( current ) => [ ...added, ...current ] );
			speak(
				sprintf(
					/* translators: %d: Number of files. */
					_n(
						'Uploading %d file.',
						'Uploading %d files.',
						files.length
					),
					files.length
				)
			);
			void Promise.all( added.map( start ) ).then( () => {
				const failed = uploadsRef.current.filter(
					( { id, error } ) =>
						error && added.some( ( item ) => item.id === id )
				);
				speak(
					failed[ 0 ]?.error ?? __( 'Upload complete.' ),
					failed.length ? 'assertive' : 'polite'
				);
			} );
			return added.map( ( { id } ) => id );
		},
		[ start, update ]
	);

	const retry = useCallback(
		( id: string ) => {
			update( ( current ) =>
				current.map( ( item ) =>
					item.id === id ? { ...item, error: undefined } : item
				)
			);
			const upload = uploadsRef.current.find(
				( item ) => item.id === id
			);
			if ( upload ) {
				void start( upload );
			}
		},
		[ start, update ]
	);

	const remove = useCallback(
		( id: string ) =>
			update( ( current ) =>
				current.filter( ( item ) => item.id !== id )
			),
		[ update ]
	);

	/** Waits until the server has the files, or has refused them. */
	const waitFor = useCallback( async ( ids: string[] ) => {
		await Promise.all( ids.map( ( id ) => waitingRef.current.get( id ) ) );
		return uploadsRef.current.filter( ( { id } ) => ids.includes( id ) );
	}, [] );

	useEffect(
		() => () =>
			uploadsRef.current.forEach( ( { previewUrl } ) =>
				revokeBlobURL( previewUrl )
			),
		[]
	);

	return { uploads, add, retry, remove, waitFor };
}
