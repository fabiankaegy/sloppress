import {
	useCallback,
	useMemo,
	useState,
	useTransition,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { invalidateScreens, useAdminNavigation } from './navigation';
import type { ScreenData } from './screen';

interface Message {
	id: string;
	content: string;
}

/**
 * Connects a component to the admin app. Each screen calls it once, and gives the
 * result to `AdminScreen`.
 *
 * @param screen What the server knows about the screen.
 */
export function useAdminScreen( screen: ScreenData ) {
	const [ messages, setMessages ] = useState< Message[] >( [] );
	const showMessage = useCallback(
		( content: string ) =>
			setMessages( ( old ) => [
				...old,
				{ id: String( Date.now() ), content },
			] ),
		[]
	);
	const removeMessage = useCallback(
		( id: string ) =>
			setMessages( ( old ) =>
				old.filter( ( message ) => message.id !== id )
			),
		[]
	);

	const {
		navigate,
		submit: send,
		isNavigating,
	} = useAdminNavigation( screen, { onMessage: showMessage } );
	const submit = useCallback< typeof send >(
		( ...args ) => {
			// Next to an error, "Settings saved." from before would be wrong.
			setMessages( [] );
			return send( ...args );
		},
		[ send ]
	);

	const [ isChanging, startChange ] = useTransition();
	const change = useCallback(
		(
			run: () => Promise< string | void >,
			errorMessage: string = __(
				'Something went wrong. Reload the page and try again.'
			)
		) =>
			startChange( async () => {
				try {
					const message = await run();
					invalidateScreens();
					if ( message ) {
						showMessage( message );
					}
				} catch ( error ) {
					// eslint-disable-next-line no-console
					console.error( error );
					showMessage( errorMessage );
				}
			} ),
		[ showMessage ]
	);

	return useMemo(
		() => ( {
			screen,
			/** Opens a URL of the admin, without a page load when that is possible. */
			navigate,
			isNavigating,
			/** Sends a form or a link of a classic screen, and shows the screen that the server answers with. */
			submit,
			/**
			 * Runs server functions that change something. What `useOptimistic()` shows stays until
			 * the server has answered, and goes away when it fails. The function can return a message.
			 */
			change,
			isChanging,
			messages,
			/** Shows a message for a moment. */
			showMessage,
			removeMessage,
		} ),
		[
			screen,
			navigate,
			isNavigating,
			submit,
			change,
			isChanging,
			messages,
			showMessage,
			removeMessage,
		]
	);
}

export type AdminScreenState = ReturnType< typeof useAdminScreen >;
