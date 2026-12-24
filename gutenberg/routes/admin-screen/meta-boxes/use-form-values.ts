import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useState,
	type RefObject,
} from '@wordpress/element';
import type { Screen } from '../types';

/**
 * The values of a form that the app draws, for `useForms()`.
 *
 * @param ref    The form.
 * @param screen The data of the screen.
 * @param saved  What the server has.
 * @return The values, and a function that changes some of them.
 */
export function useFormValues< Values extends object >(
	ref: RefObject< HTMLElement | null >,
	screen: Screen,
	saved: Values
) {
	const [ edits, setEdits ] = useState< Partial< Values > >( {} );
	const values = useMemo(
		(): Values => ( { ...saved, ...edits } ),
		[ saved, edits ]
	);
	// Before `useForms()` removes the mark. After any other request, the edits are not saved yet.
	useLayoutEffect( () => {
		if ( ref.current?.dataset.isSent ) {
			setEdits( {} );
		}
	}, [ ref, screen ] );
	// Not all controls have an event of their own.
	useEffect( () => {
		ref.current?.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}, [ ref, values ] );
	const change = useCallback(
		( changes: Partial< Values > ) =>
			setEdits( ( old ) => ( { ...old, ...changes } ) ),
		[]
	);
	return [ values, change ] as const;
}
