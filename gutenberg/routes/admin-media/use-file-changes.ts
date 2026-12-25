import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	postAjaxJson,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { useOptimisticState } from '@wordpress/routes-admin-app/optimistic-state';
import type { FileData, FileValues } from './types';

export interface FileChange {
	file: FileData;
	values: Partial< FileValues >;
}

export type SaveStatus = '' | 'saving' | 'saved';

/** How long after the last change it gets saved, in milliseconds. */
const SAVE_DELAY = 800;

const save = ( { file: { id, nonce }, values }: FileChange ) =>
	postAjaxJson( {
		action: 'save-attachment',
		id,
		nonce,
		...Object.fromEntries(
			Object.entries( values ).map( ( [ name, value ] ) => [
				`changes[${ name }]`,
				value,
			] )
		),
	} );

/**
 * Changes files, and saves that by itself: a moment after the last change, before another
 * file changes, and when the screen closes.
 *
 * @param admin       What `useAdminScreen()` returned.
 * @param serverState The state of the server that has the files.
 * @param reduce      Applies a change to the state. See `useOptimisticState()`.
 * @return The state with the changes, how to change a file, how to save now, and whether that is done.
 */
export function useFileChanges< State extends object >(
	admin: Pick< AdminScreenState, 'change' >,
	serverState: State,
	reduce: ( state: State, change: FileChange ) => State
) {
	const [ savedState, apply ] = useOptimisticState(
		admin,
		serverState,
		reduce
	);
	const [ status, setStatus ] = useState< SaveStatus >( '' );
	/** What the user is still typing. */
	const [ draft, setDraft ] = useState< FileChange >();
	const draftRef = useRef< FileChange >( undefined );
	const timeoutRef = useRef< ReturnType< typeof setTimeout > >( undefined );

	const saveNow = useCallback( () => {
		clearTimeout( timeoutRef.current );
		const change = draftRef.current;
		if ( ! change ) {
			return;
		}
		draftRef.current = undefined;
		setDraft( undefined );
		setStatus( 'saving' );
		apply(
			change,
			async () => {
				try {
					await save( change );
					setStatus( draftRef.current ? '' : 'saved' );
				} catch ( error ) {
					setStatus( '' );
					throw error;
				}
			},
			sprintf(
				/* translators: %s: Name of a file. */
				__( 'The changes to “%s” could not be saved.' ),
				change.file.filename
			)
		);
	}, [ apply ] );

	const change = useCallback(
		( file: FileData, values: Partial< FileValues > ) => {
			if ( draftRef.current && draftRef.current.file.id !== file.id ) {
				saveNow();
			}
			draftRef.current = {
				file,
				values: { ...draftRef.current?.values, ...values },
			};
			setDraft( draftRef.current );
			setStatus( '' );
			clearTimeout( timeoutRef.current );
			timeoutRef.current = setTimeout( saveNow, SAVE_DELAY );
		},
		[ saveNow ]
	);

	useEffect( () => {
		window.addEventListener( 'pagehide', saveNow );
		return () => {
			window.removeEventListener( 'pagehide', saveNow );
			saveNow();
		};
	}, [ saveNow ] );

	const state = useMemo(
		() => ( draft ? reduce( savedState, draft ) : savedState ),
		[ draft, savedState, reduce ]
	);
	return { state, change, saveNow, status };
}
