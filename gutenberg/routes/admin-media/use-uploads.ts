import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import type { UploadSettings } from './types';
import { getProblem, uploadFile, type Attachment } from './upload-file';

export interface Upload {
	id: number;
	file: File;
	/** How much is done, in percent. */
	progress: number;
	problem?: string;
	/** Whether another try can help, unlike for a file that is too large. */
	canRetry?: boolean;
	/** The attachment, once the server has it. */
	attachment?: Attachment;
}

/**
 * Uploads files, one after another, because the server has to do a lot for each image.
 *
 * @param settings The settings, or null when the user can not upload.
 * @param onDone   Called with the new files after the last one.
 * @return The uploads, and functions to add files, to try one again, and to cancel or hide one.
 */
export function useUploads(
	settings: UploadSettings | null,
	onDone: ( attachments: Attachment[] ) => void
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
					change( id, { progress: 100, attachment } );
				} catch ( error ) {
					change( id, {
						problem: ( error as Error ).message,
						canRetry: true,
					} );
				}
			}
			currentRef.current = undefined;
			if ( done.length ) {
				onDoneRef.current( done );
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
				progress: 0,
				problem: getProblem( file, settings ),
			} ) );
			setUploads( ( old ) => [ ...old, ...added ] );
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

	const dismiss = useCallback( ( { id }: Upload ) => {
		queueRef.current = queueRef.current.filter(
			( item ) => item.id !== id
		);
		if ( currentRef.current?.id === id ) {
			currentRef.current.controller.abort();
		}
		setUploads( ( old ) => old.filter( ( item ) => item.id !== id ) );
	}, [] );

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
		};
	}, [] );

	return { uploads, upload, retry, dismiss };
}
