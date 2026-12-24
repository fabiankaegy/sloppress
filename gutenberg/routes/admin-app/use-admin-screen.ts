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
	content: string;
	/** What the user can do about it, such as undo it. */
	actions?: { label: string; url?: string; onClick?: () => void }[];
}

/**
 * Connects a component to the admin app. Each screen calls it once, and gives the
 * result to `AdminScreen`.
 *
 * @param screen What the server knows about the screen.
 */
export function useAdminScreen( screen: ScreenData ) {
	const [ messages, setMessages ] = useState<
		( Message & { id: string } )[]
	>( [] );
	const showMessage = useCallback(
		( message: string | Message ) =>
			setMessages( ( old ) => [
				...old,
				{
					...( typeof message === 'string'
						? { content: message }
						: message ),
					id: String( Date.now() ),
				},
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

	const { navigate, submit, isNavigating } = useAdminNavigation( screen, {
		onMessage: showMessage,
	} );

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
			/** Shows a message for a moment. It can have actions. */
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
