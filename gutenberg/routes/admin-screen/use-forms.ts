import { useEffect, useRef, type RefObject } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	askToLogIn,
	canShowAgain,
	checkAnswer,
	createOfflineError,
	fetchAdmin,
	isActionLink,
	isAppUrl,
	isSameWindow,
	RequestError,
	showMessage,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import type { Screen } from './types';
import { watchChanges } from './watch-changes';

/**
 * Shows the rows that depend on the value of another field.
 *
 * @param container The element with the forms.
 */
export function updateRows( container: HTMLElement ) {
	container
		.querySelectorAll< HTMLElement >( '[data-visible-when]' )
		.forEach( ( row ) => {
			const [ name, value ] = JSON.parse( row.dataset.visibleWhen! );
			const inputs = Array.from(
				container.querySelectorAll< HTMLInputElement >(
					`[name="${ CSS.escape( name ) }"]:not([type="hidden"])`
				)
			);
			// A plugin can remove the field.
			row.hidden =
				inputs.length > 0 &&
				! inputs.some( ( input ) =>
					[ 'radio', 'checkbox' ].includes( input.type )
						? input.checked &&
							( value === true || input.value === value )
						: input.value === value
				);
		} );
}

/**
 * Adds a term. Unlike the one without JavaScript, this request says what is wrong.
 *
 * @param data The form.
 */
async function addTerm( data: FormData ) {
	const response = await fetchAdmin( 'admin-ajax.php', {
		method: 'POST',
		body: data,
	} );
	const text = ( await response.text() ).trim();
	if ( ! text.includes( '<wp_ajax' ) ) {
		checkAnswer( response.status, text );
	}
	const answer = new DOMParser().parseFromString( text, 'text/xml' );
	if ( ! answer.querySelector( 'term' ) ) {
		throw new RequestError(
			answer.querySelector( 'wp_error' )?.textContent ||
				__( 'Something went wrong. Reload the page and try again.' )
		);
	}
}

/**
 * Gets the current nonces of a form, when the page has been open for a long time or someone has logged in again.
 *
 * @param form The form.
 * @param data What the form sends. It gets them too.
 * @return Whether one is different.
 */
async function updateNonces( form: HTMLFormElement, data: FormData ) {
	const inputs = Array.from(
		form.querySelectorAll< HTMLInputElement >( 'input[type="hidden"]' )
	).filter( ( { value } ) => /^[\da-f]{10}$/.test( value ) );
	const response = await fetchAdmin( window.location.href );
	const source = new DOMParser().parseFromString(
		await response.text(),
		'text/html'
	);
	const getValue = ( element: Element, name: string ) =>
		element.querySelector< HTMLInputElement >(
			`input[type="hidden"][name="${ CSS.escape( name ) }"]`
		)?.value;
	// A screen can have several forms, whose nonces have the same name.
	const current = Array.from( source.querySelectorAll( 'form' ) ).find(
		( other ) =>
			[ 'action', 'option_page' ].every(
				( name ) => getValue( other, name ) === getValue( form, name )
			) && inputs.every( ( { name } ) => getValue( other, name ) )
	);
	let isDifferent = false;
	for ( const input of inputs ) {
		const value = current && getValue( current, input.name );
		if ( value && value !== input.value ) {
			input.value = value;
			data.set( input.name, value );
			isDifferent = true;
		}
	}
	return isDifferent;
}

/**
 * Asks WordPress whether someone has to log in, before the browser leaves with a form. The page waits for
 * the answer: sending the form afterwards would run the scripts of plugins twice.
 */
function isLoggedOut() {
	const request = new XMLHttpRequest();
	request.open(
		'POST',
		( window as { ajaxurl?: string } ).ajaxurl ?? 'admin-ajax.php',
		false
	);
	request.setRequestHeader(
		'Content-Type',
		'application/x-www-form-urlencoded'
	);
	try {
		request.send( 'action=heartbeat' );
	} catch {
		return false;
	}
	return request.responseText.includes( '"wp-auth-check":false' );
}

/**
 * Returns the request of a form.
 *
 * @param form      The form.
 * @param submitter The button that sends it.
 */
function getRequest( form: HTMLFormElement, submitter: HTMLElement | null ) {
	// A button can have a URL of its own. Forms have fields with names such as `action`,
	// which hide the properties.
	const url = new URL(
		submitter?.getAttribute( 'formaction' ) ||
			form.getAttribute( 'action' ) ||
			window.location.href,
		window.location.href
	);
	const data = new FormData( form, submitter );
	const isPost = form.getAttribute( 'method' )?.toLowerCase() === 'post';
	if ( ! isPost ) {
		url.search = new URLSearchParams( data as any ).toString();
	}
	return { url, data, isPost };
}

/**
 * Checks whether the browser has to send a form: when it leads out of the app, when the
 * answer is a download, or when only the browser can show it.
 *
 * @param form           The form.
 * @param request        What `getRequest()` returned.
 * @param request.url
 * @param request.data
 * @param request.isPost
 */
function needsPageLoad(
	form: HTMLFormElement,
	{ url, data, isPost }: ReturnType< typeof getRequest >
): boolean {
	return (
		! isSameWindow( form.getAttribute( 'target' ) ) ||
		data.has( 'download' ) ||
		( isPost && ( ! isAppUrl( url ) || ! canShowAgain() ) )
	);
}

export interface FormsState {
	changed?: Screen;
	isSending: boolean;
	needsNonces: boolean;
}

/**
 * Attaches form change tracking and AJAX submission to a container.
 *
 * @param container      The element with the forms, or the form.
 * @param screen         The screen.
 * @param admin          What `useAdminScreen()` returned.
 * @param admin.submit
 * @param admin.navigate
 * @param state          Persistent state across screen versions.
 * @param onSentRef      Callback ref invoked after a form submission succeeds.
 * @param initialValues  Optional pre-interaction snapshot when loaded lazily.
 * @return Cleanup function.
 */
export function attachForms(
	container: HTMLElement,
	screen: Screen,
	{ submit, navigate }: Pick< AdminScreenState, 'submit' | 'navigate' >,
	state: FormsState,
	onSentRef?: RefObject< ( ( form: HTMLFormElement ) => void ) | undefined >,
	initialValues?: Map< Element, string >
) {
	const forms = Array.from( container.querySelectorAll( 'form' ) );
	if ( container instanceof HTMLFormElement ) {
		forms.push( container );
	}
	// The values are the ones that the server saved.
	const isSent = Boolean( container.dataset.isSent );
	if ( isSent ) {
		delete container.dataset.isSent;
		forms.forEach( ( form ) => form.reset() );
	}
	updateRows( container );

	const onChange = () => updateRows( container );
	const stopWatching = watchChanges(
		container,
		isSent,
		( isChanged ) => {
			state.changed = isChanged ? screen : undefined;
		},
		initialValues
	);
	const onBeforeUnload = ( event: Event ) => {
		if ( state.changed === screen ) {
			event.preventDefault();
		}
	};
	// Scripts of the form can check it, change it, or stop it, so this is the last one.
	const onSubmit = ( event: SubmitEvent ) => {
		const form = event.target as HTMLFormElement;
		if ( event.defaultPrevented || ! container.contains( form ) ) {
			return;
		}
		const request = getRequest( form, event.submitter );
		if ( needsPageLoad( form, request ) ) {
			if (
				! window.navigator.onLine &&
				isSameWindow( form.getAttribute( 'target' ) )
			) {
				// The browser would show its own error page, and what someone typed would be gone.
				event.preventDefault();
				showMessage( createOfflineError().message );
				return;
			}
			if (
				request.isPost &&
				request.url.origin === window.location.origin
			) {
				if ( isLoggedOut() ) {
					event.preventDefault();
					state.needsNonces = true;
					void submit( () => Promise.reject( askToLogIn() ) );
					return;
				}
				if ( state.needsNonces ) {
					// The old ones do not work after a new login.
					event.preventDefault();
					state.needsNonces = false;
					void updateNonces( form, request.data )
						.catch( () => {} )
						.then( () => form.requestSubmit( event.submitter ) );
					return;
				}
			}
			state.changed = undefined;
			return;
		}
		event.preventDefault();
		const { url, data, isPost } = request;
		if ( data.has( 'bulk_edit' ) && isAppUrl( url ) && canShowAgain() ) {
			// WordPress saves several posts with a form that looks like a search.
			void submit( ( send ) => send( url.href ) );
			return;
		}
		if ( ! isPost ) {
			// Such as a search. It opens the page when it is not a screen of the app.
			state.changed = undefined;
			navigate( url.href );
			return;
		}
		// The button stays there until the answer is.
		if ( state.isSending ) {
			return;
		}
		state.isSending = true;
		const status = form.querySelector( '.admin-app__form-status' );
		const statusText = status?.textContent ?? '';
		if ( status ) {
			status.textContent = __( 'Saving…' );
		}
		void submit( async ( send ) => {
			container.dataset.isSent = 'true';
			const sendForm = async () => {
				if ( form.getAttribute( 'id' ) === 'addtag' ) {
					await addTerm( data );
					const current = new URL( window.location.href );
					// The notice that the term was added.
					current.searchParams.set( 'message', '1' );
					await send( current.href );
				} else {
					await send( url.href, { method: 'POST', body: data } );
				}
			};
			try {
				await sendForm();
			} catch ( error ) {
				// WordPress has refused it, so nothing is saved yet.
				if (
					( error as RequestError ).status !== 403 ||
					! ( await updateNonces( form, data ) )
				) {
					throw error;
				}
				await sendForm();
			}
			state.changed = undefined;
			onSentRef?.current?.( form );
		} ).then( ( isDone ) => {
			state.isSending = false;
			// `options.php` adds it, and expects a page load.
			container
				.querySelectorAll( '.language-install-spinner' )
				.forEach( ( spinner ) => spinner.remove() );
			if ( ! isDone ) {
				delete container.dataset.isSent;
				if ( status ) {
					status.textContent = statusText;
				}
			}
		} );
	};
	// Such as a link that activates a plugin.
	const onClick = ( event: MouseEvent ) => {
		const link = ( event.target as Element ).closest?.( 'a' );
		if (
			link &&
			container.contains( link ) &&
			! event.defaultPrevented &&
			event.button === 0 &&
			! ( event.metaKey || event.ctrlKey || event.shiftKey ) &&
			isActionLink( link ) &&
			canShowAgain()
		) {
			event.preventDefault();
			void submit( ( send ) => send( link.href ) );
		}
	};
	container.addEventListener( 'input', onChange );
	container.addEventListener( 'change', onChange );
	window.addEventListener( 'submit', onSubmit );
	window.addEventListener( 'click', onClick );
	window.addEventListener( 'beforeunload', onBeforeUnload );
	return () => {
		stopWatching();
		container.removeEventListener( 'input', onChange );
		container.removeEventListener( 'change', onChange );
		window.removeEventListener( 'submit', onSubmit );
		window.removeEventListener( 'click', onClick );
		window.removeEventListener( 'beforeunload', onBeforeUnload );
	};
}

/**
 * Sends the forms of a screen without a page load, and asks before unsaved changes
 * are lost.
 *
 * @param ref            The element with the forms, or the form.
 * @param screen         The screen. It is another object once the server has answered.
 * @param admin          What `useAdminScreen()` returned.
 * @param admin.submit
 * @param admin.navigate
 * @param onSent         Runs when the server has answered to a form, for one without a notice.
 */
export function useForms(
	ref: RefObject< HTMLElement | null >,
	screen: Screen,
	{ submit, navigate }: AdminScreenState,
	onSent?: ( form: HTMLFormElement ) => void
) {
	const onSentRef = useRef( onSent );
	useEffect( () => {
		onSentRef.current = onSent;
	} );
	const stateRef = useRef< FormsState >( {
		isSending: false,
		needsNonces: false,
	} );
	useEffect( () => {
		const container = ref.current;
		if ( ! container ) {
			return undefined;
		}
		return attachForms(
			container,
			screen,
			{ submit, navigate },
			stateRef.current,
			onSentRef
		);
	}, [ ref, screen, submit, navigate ] );
}
