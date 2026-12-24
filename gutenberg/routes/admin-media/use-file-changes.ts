import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { invalidateScreens } from '@wordpress/routes-admin-app';
import { requestAjax } from './ajax';
import type { FileData, FileValues } from './types';

type Changes = Partial< FileValues >;

export type SaveStatus = '' | 'saving' | 'saved';

/** How long after the last change it gets saved, in milliseconds. */
const SAVE_DELAY = 800;

const save = ( { id, nonce }: FileData, changes: Changes ) =>
	requestAjax(
		{
			action: 'save-attachment',
			id,
			nonce,
			...Object.fromEntries(
				Object.entries( changes ).map( ( [ name, value ] ) => [
					`changes[${ name }]`,
					value,
				] )
			),
		},
		// It can go on when the page closes.
		{ keepalive: true }
	);

/**
 * Saves the changes of files by themselves: a moment after the last one, and when the
 * screen closes. They show at once, and go away when the server refuses them.
 *
 * @param showMessage Shows a message.
 * @return How to change a file, how to save now, whether that is done, and a function that returns a file with its changes.
 */
export function useFileChanges( showMessage: ( text: string ) => void ) {
	const [ changes, setChanges ] = useState< Record< string, Changes > >( {} );
	const waitingRef = useRef(
		new Map< string, { file: FileData; values: Changes } >()
	);
	const timeoutRef = useRef< ReturnType< typeof setTimeout > >( undefined );
	const hasSavedRef = useRef( false );
	const [ status, setStatus ] = useState< SaveStatus >( '' );

	const saveNow = useCallback( async () => {
		clearTimeout( timeoutRef.current );
		const waiting = Array.from( waitingRef.current.values() );
		waitingRef.current.clear();
		if ( ! waiting.length ) {
			return;
		}
		setStatus( 'saving' );
		await Promise.all(
			waiting.map( async ( { file, values } ) => {
				try {
					await save( file, values );
					hasSavedRef.current = true;
					setStatus( 'saved' );
				} catch {
					setStatus( '' );
					setChanges( ( { [ file.id ]: old, ...others } ) => ( {
						...others,
						// What the user has typed since then gets another try.
						[ file.id ]: Object.fromEntries(
							Object.entries( old ?? {} ).filter(
								( [ name, value ] ) =>
									values[ name as keyof FileValues ] !== value
							)
						),
					} ) );
					showMessage(
						sprintf(
							/* translators: %s: Name of a file. */
							__(
								'The changes to “%s” could not be saved. Reload the page and try again.'
							),
							file.filename
						)
					);
				}
			} )
		);
	}, [ showMessage ] );

	const change = useCallback(
		( file: FileData, values: Changes ) => {
			setChanges( ( old ) => ( {
				...old,
				[ file.id ]: { ...old[ file.id ], ...values },
			} ) );
			waitingRef.current.set( file.id, {
				file,
				values: {
					...waitingRef.current.get( file.id )?.values,
					...values,
				},
			} );
			clearTimeout( timeoutRef.current );
			timeoutRef.current = setTimeout( saveNow, SAVE_DELAY );
			setStatus( '' );
		},
		[ saveNow ]
	);

	useEffect( () => {
		const onPageHide = () => void saveNow();
		window.addEventListener( 'pagehide', onPageHide );
		return () => {
			window.removeEventListener( 'pagehide', onPageHide );
			// The library has to load again when the user goes back to it.
			void saveNow().then( () => {
				if ( hasSavedRef.current ) {
					invalidateScreens();
				}
			} );
		};
	}, [ saveNow ] );

	return useMemo(
		() => ( {
			change,
			saveNow,
			status,
			getFile: ( file: FileData ): FileData =>
				changes[ file.id ] ? { ...file, ...changes[ file.id ] } : file,
		} ),
		[ change, saveNow, status, changes ]
	);
}
