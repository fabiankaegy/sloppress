import {
	startTransition,
	useCallback,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
// eslint-disable-next-line @typescript-eslint/no-restricted-imports -- `@wordpress/element` does not have it yet.
import { useOptimistic } from 'react';
import type { Message } from './messages';
import type { AdminScreenState } from './use-admin-screen';

/** What a request can return after it saved a change. */
export interface Saved< Change > {
	/** What to tell the user. */
	message?: string | Message;
	/** The change with what only the server knows, such as an ID. */
	change?: Change;
}

/**
 * What the changes of the user made of a state of the server. The router shows the same
 * state again when someone comes back to a screen.
 */
const savedStates = new WeakMap< object, unknown >();

/**
 * State of the server that shows a change right away.
 *
 * It is back as it was when the server can not make the change, and `useAdminScreen()` tells
 * the user why. The changes reach the server one after another, in the order they were made.
 *
 * @param admin        What `useAdminScreen()` returned.
 * @param admin.change
 * @param serverState  The state that the server sent. It has to be the same object until there is a new version.
 * @param reduce       A function outside of the component that applies a change to the state. It can run twice for a change, so it says what is
 *                     the case after, such as `isHidden: true`, and not what to do.
 * @return The state, and a function that changes it. That gets the change, what saves it, and what to
 *         say when that fails.
 */
export function useOptimisticState< State extends object, Change >(
	{ change: runChange }: Pick< AdminScreenState, 'change' >,
	serverState: State,
	reduce: ( state: State, change: Change ) => State
) {
	const getSaved = useCallback(
		() => ( savedStates.get( serverState ) as State ) ?? serverState,
		[ serverState ]
	);
	const [ saved, setSaved ] = useState( () => ( {
		serverState,
		state: getSaved(),
	} ) );
	if ( saved.serverState !== serverState ) {
		setSaved( { serverState, state: getSaved() } );
	}
	const [ state, show ] = useOptimistic( saved.state, reduce );

	const lastRequestRef = useRef< Promise< unknown > >( Promise.resolve() );
	const apply = useCallback(
		(
			change: Change,
			save: () => Promise< Saved< Change > | void >,
			errorMessage?: string
		) =>
			runChange( async () => {
				show( change );
				const request = lastRequestRef.current.then( save );
				lastRequestRef.current = request.catch( () => {} );
				const { message, change: savedChange = change } =
					( await request ) ?? {};
				// It takes the place of what only lasted as long as the request.
				const newState = reduce( getSaved(), savedChange );
				savedStates.set( serverState, newState );
				startTransition( () =>
					setSaved( ( current ) =>
						current.serverState === serverState
							? { serverState, state: newState }
							: {
									...current,
									state: reduce( current.state, savedChange ),
								}
					)
				);
				return message;
			}, errorMessage ),
		[ runChange, show, reduce, serverState, getSaved ]
	);

	return useMemo( () => [ state, apply ] as const, [ state, apply ] );
}
