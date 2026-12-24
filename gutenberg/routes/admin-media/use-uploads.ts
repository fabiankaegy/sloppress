import { speak } from '@wordpress/a11y';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { _n, sprintf } from '@wordpress/i18n';
import type { UploadSettings } from './types';
import {
	getProblem,
	uploadFile,
	type Attachment,
	type UploadError,
} from './upload-file';

export interface Upload {
	id: number;
	file: File;
	/** The image in the browser, which is there before the one on the server. */
	preview?: string;
	/** How much is done, in percent. */
	progress: number;
	problem?: string;
	/** Whether another try can help, unlike for a file that is too large. */
	canRetry?: boolean;
	/** The attachment, once the server has it. */
	attachment?: Attachment;
	/** Whether the screen has shown what the server knows about the file. */
	isListed?: boolean;
}

/**
 * Returns the URL of the image that the library shows for a file.
 *
 * @param attachment The file.
 */
export const getImage = ( attachment: Attachment ) =>
	attachment.type === 'image'
		? ( attachment.sizes?.medium?.url ?? attachment.url ?? '' )
		: '';

/**
 * Uploads files, one after another, because the server has to do a lot for each image.
 *
 * @param settings The settings, or null when the user can not upload.
 * @param onDone   Called with the new files after the last one. Returns whether the screen shows them now.
 * @return The uploads, and functions to add files, to try one again, to cancel or hide one, and to forget those that the list has.
 */
export function useUploads(
	settings: UploadSettings | null,
	onDone: ( attachments: Attachment[] ) => Promise< boolean > | void
) {
	const [ uploads, setUploads ] = useState< Upload[] >( [] );
	const queueRef = useRef< Upload[] >( [] );
	const nextIdRef = useRef( 1 );
	/** The upload that is running. */
	const currentRef = useRef< { id: number; controller: AbortController } >(
		undefined
	);
	const onDoneRef = useRef( onDone );
	useEffect( () => {
		onDoneRef.current = onDone;
	} );

	const run = useCallback(
		async ( added: Upload[] ) => {
			queueRef.current.push( ...added );
			if ( currentRef.current || ! queueRef.current.length ) {
				return;
			}
			const change = ( id: number, values: Partial< Upload > ) =>
				setUploads( ( old ) =>
					old.map( ( item ) =>
						item.id === id ? { ...item, ...values } : item
					)
				);
			const done: Attachment[] = [];
			for (
				let next = queueRef.current.shift();
				next;
				next = queueRef.current.shift()
			) {
				const { id, file } = next;
				const controller = new AbortController();
				currentRef.current = { id, controller };
				try {
					const attachment = await uploadFile(
						file,
						settings!,
						( progress ) => change( id, { progress } ),
						controller.signal
					);
					done.push( attachment );
					// So that it is there when it takes the place of the preview.
					new window.Image().src = getImage( attachment );
					change( id, { progress: 100, attachment } );
				} catch ( error ) {
					change( id, {
						problem: ( error as UploadError ).message,
						canRetry: ! ( error as UploadError ).isFinal,
					} );
				}
			}
			currentRef.current = undefined;
			if ( done.length && ( await onDoneRef.current( done ) ) ) {
				setUploads( ( old ) =>
					old.map( ( item ) =>
						item.attachment && done.includes( item.attachment )
							? { ...item, isListed: true }
							: item
					)
				);
			}
		},
		[ settings ]
	);

	const upload = useCallback(
		( files: File[] ) => {
			if ( ! settings ) {
				return;
			}
			const added = files.map( ( file ) => ( {
				id: nextIdRef.current++,
				file,
				preview: file.type.startsWith( 'image/' )
					? window.URL.createObjectURL( file )
					: undefined,
				progress: 0,
				problem: getProblem( file, settings ),
			} ) );
			setUploads( ( old ) => [ ...old, ...added ] );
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
			void run( added.filter( ( { problem } ) => ! problem ) );
		},
		[ settings, run ]
	);

	const retry = useCallback(
		( item: Upload ) => {
			const again = {
				...item,
				progress: 0,
				problem: undefined,
				canRetry: false,
			};
			setUploads( ( old ) =>
				old.map( ( other ) => ( other.id === item.id ? again : other ) )
			);
			void run( [ again ] );
		},
		[ run ]
	);

	const dismiss = useCallback( ( { id, preview }: Upload ) => {
		if ( preview ) {
			window.URL.revokeObjectURL( preview );
		}
		queueRef.current = queueRef.current.filter(
			( item ) => item.id !== id
		);
		if ( currentRef.current?.id === id ) {
			currentRef.current.controller.abort();
		}
		setUploads( ( old ) => old.filter( ( item ) => item.id !== id ) );
	}, [] );

	/** Forgets the files that the list has, for example when it gets another order. */
	const forgetListed = useCallback(
		() =>
			setUploads( ( old ) =>
				old.some( ( { isListed } ) => isListed )
					? old.filter( ( { isListed } ) => ! isListed )
					: old
			),
		[]
	);

	const uploadsRef = useRef( uploads );
	useEffect( () => {
		uploadsRef.current = uploads;
	}, [ uploads ] );
	useEffect( () => {
		const onBeforeUnload = ( event: Event ) => {
			if ( currentRef.current ) {
				event.preventDefault();
			}
		};
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () => {
			window.removeEventListener( 'beforeunload', onBeforeUnload );
			queueRef.current = [];
			onDoneRef.current = () => {};
			currentRef.current?.controller.abort();
			uploadsRef.current.forEach(
				( { preview } ) =>
					preview && window.URL.revokeObjectURL( preview )
			);
		};
	}, [] );

	return { uploads, upload, retry, dismiss, forgetListed };
}
