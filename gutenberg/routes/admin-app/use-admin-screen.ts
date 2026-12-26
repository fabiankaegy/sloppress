import { speak } from '@wordpress/a11y';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useTransition,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	removeMessage,
	removeOldMessages,
	removeTopic,
	showMessage,
	useMessages,
	type Message,
} from './messages';
import {
	invalidateScreens,
	openedScreens,
	refreshScreen,
	useAdminNavigation,
} from './navigation';
import { askToLogIn, RequestError, trackChange } from './requests';
import type { ScreenData } from './screen';

/**
 * Returns what to say when a change did not work.
 *
 * @param error   The error.
 * @param message What did not work.
 */
function getErrorMessage( error: unknown, message?: string ) {
	const { code } = error as { code?: string };
	const known =
		// The REST API says this when nobody is logged in anymore.
		code === 'rest_cookie_invalid_nonce' ? askToLogIn() : error;
	const reason = known instanceof RequestError ? known.message : undefined;
	return (
		[ message, reason ].filter( Boolean ).join( ' ' ) ||
		__( 'Something went wrong. Reload the page and try again.' )
	);
}

/**
 * Connects a component to the admin app. Each screen calls it once, and gives the
 * result to `AdminScreen`.
 *
 * @param screen What the server knows about the screen.
 */
export function useAdminScreen( screen: ScreenData ) {
	const messages = useMessages();

	const {
		navigate,
		submit: send,
		undo,
		isNavigating,
	} = useAdminNavigation( screen, { onMessage: showMessage } );
	const submit = useCallback< typeof send >(
		( ...args ) => {
			// Next to an error, "Settings saved." from before would be wrong.
			removeOldMessages();
			return send( ...args );
		},
		[ send ]
	);

	const isOpenRef = useRef( true );
	useEffect( () => {
		isOpenRef.current = true;
		return () => void ( isOpenRef.current = false );
	}, [] );

	const [ isChanging, startChange ] = useTransition();
	const runChange = useCallback(
		async (
			run: () => Promise< string | Message | void >,
			{
				errorMessage,
				topic,
				onEnd,
				isBackground,
			}: {
				errorMessage?: string;
				topic?: string;
				onEnd?: () => void;
				isBackground?: boolean;
			}
		) => {
			const opened = openedScreens;
			removeOldMessages();
			// The screens from before do not show it from here on.
			invalidateScreens();
			let isDone = true;
			const request = run().finally( async () => {
				if ( isBackground && isOpenRef.current ) {
					// eslint-disable-next-line no-console
					await refreshScreen().catch( console.error );
				}
				onEnd?.();
				invalidateScreens();
			} );
			if ( ! isBackground ) {
				trackChange( request );
			}
			try {
				const message = await request;
				if ( typeof message === 'string' ) {
					showMessage( { content: message, topic } );
				} else if (
					message?.isVisible &&
					isOpenRef.current &&
					opened === openedScreens
				) {
					removeTopic( message.topic );
					speak( message.content );
				} else if ( message ) {
					showMessage( message );
				}
			} catch ( error ) {
				isDone = false;
				// eslint-disable-next-line no-console
				console.error( error );
				showMessage( {
					content: getErrorMessage( error, errorMessage ),
					topic,
				} );
			}
			if ( ! isOpenRef.current ) {
				// Another screen is open by now, and it can show the same thing.
				refreshScreen();
			}
			return isDone;
		},
		[]
	);
	const change = useCallback(
		(
			run: () => Promise< string | Message | void >,
			errorMessage?: string,
			topic?: string
		) =>
			new Promise< boolean >( ( resolve ) =>
				startChange( async () =>
					resolve( await runChange( run, { errorMessage, topic } ) )
				)
			),
		[ runChange ]
	);
	const changeInBackground = useCallback(
		( run: () => Promise< string | Message | void >, onEnd?: () => void ) =>
			runChange( run, { onEnd, isBackground: true } ),
		[ runChange ]
	);

	return useMemo(
		() => ( {
			screen,
			/** Opens a URL of the admin, without a page load when that is possible. */
			navigate,
			isNavigating,
			/** Sends a form or a link of a classic screen, and shows the screen that the server answers with. Says whether it worked. */
			submit,
			/**
			 * Follows a link that takes back a change. The user stays on the screen that is open by then.
			 * The second argument can show the change before that.
			 */
			undo,
			/**
			 * Runs what changes something on the server, such as `callFunction()`. What `useOptimistic()` shows stays until
			 * the server has answered, and goes away when it fails. The function can return a message,
			 * which replaces the last one with the same topic. Says whether it worked.
			 */
			change,
			/**
			 * The same for what takes long. Other screens open meanwhile, which React does not do
			 * during `change()`. So `useOptimistic()` does not work in it. The second function runs
			 * when the screen has the new data, or when it failed.
			 */
			changeInBackground,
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
			undo,
			change,
			changeInBackground,
			isChanging,
			messages,
		]
	);
}

export type AdminScreenState = ReturnType< typeof useAdminScreen >;
