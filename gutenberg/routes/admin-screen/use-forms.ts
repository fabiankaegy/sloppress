import { useEffect, useRef, type RefObject } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { useAdminNavigation } from '@wordpress/routes-admin-app';
import type { Screen } from './types';
import { watchChanges } from './watch-changes';

type Submit = ReturnType< typeof useAdminNavigation >[ 'submit' ];

/**
 * Shows the rows that depend on the value of another field.
 * @param container
 */
function updateRows( container: HTMLElement ) {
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
	const response = await window.fetch( 'admin-ajax.php', {
		method: 'POST',
		body: data,
	} );
	const answer = new DOMParser().parseFromString(
		await response.text(),
		'text/xml'
	);
	if ( ! answer.querySelector( 'term' ) ) {
		throw new Error(
			answer.querySelector( 'wp_error' )?.textContent ||
				__( 'Something went wrong. Reload the page and try again.' )
		);
	}
}

/**
 * Sends the forms of a screen without a page load, and asks before unsaved changes
 * are lost.
 *
 * @param ref    The element with the forms.
 * @param screen The screen. It is another object once the server has answered.
 * @param submit Sends a request, and shows the screen that the server answers with.
 */
export function useForms(
	ref: RefObject< HTMLElement | null >,
	screen: Screen,
	submit: Submit
) {
	// The version of the screen that has changes.
	const changedRef = useRef< Screen >( undefined );
	useEffect( () => {
		const container = ref.current;
		if ( ! container ) {
			return undefined;
		}
		const forms = Array.from( container.querySelectorAll( 'form' ) );
		// The values are the ones that the server saved.
		const isSent = Boolean( container.dataset.isSent );
		if ( isSent ) {
			delete container.dataset.isSent;
			forms.forEach( ( form ) => form.reset() );
		}
		updateRows( container );

		const onChange = () => updateRows( container );
		const stopWatching = watchChanges( container, isSent, ( isChanged ) => {
			changedRef.current = isChanged ? screen : undefined;
		} );
		const onBeforeUnload = ( event: Event ) => {
			if ( changedRef.current === screen ) {
				event.preventDefault();
			}
		};
		// Scripts of the form can check it, change it, or stop it, so this is the last one.
		const onSubmit = ( event: SubmitEvent ) => {
			const form = event.target as HTMLFormElement;
			// Forms have fields with names such as `action`, which hide the properties.
			const url = new URL(
				form.getAttribute( 'action' ) || window.location.href,
				window.location.href
			);
			const target = form.getAttribute( 'target' );
			if (
				event.defaultPrevented ||
				! container.contains( form ) ||
				form.getAttribute( 'method' )?.toLowerCase() !== 'post' ||
				( target && target !== '_self' ) ||
				! url.pathname.includes( '/wp-admin/' )
			) {
				// The browser sends it.
				if ( ! event.defaultPrevented && container.contains( form ) ) {
					changedRef.current = undefined;
				}
				return;
			}
			event.preventDefault();
			const data = new FormData( form, event.submitter );
			void submit( async ( send ) => {
				container.dataset.isSent = 'true';
				if ( form.getAttribute( 'id' ) === 'addtag' ) {
					await addTerm( data );
					const current = new URL( window.location.href );
					// The notice that the term was added.
					current.searchParams.set( 'message', '1' );
					await send( current.href );
				} else {
					await send( url.href, { method: 'POST', body: data } );
				}
				changedRef.current = undefined;
			} ).then( () => {
				// `options.php` adds it, and expects a page load.
				container
					.querySelectorAll( '.language-install-spinner' )
					.forEach( ( spinner ) => spinner.remove() );
				if ( changedRef.current ) {
					delete container.dataset.isSent;
				}
			} );
		};
		container.addEventListener( 'input', onChange );
		container.addEventListener( 'change', onChange );
		window.addEventListener( 'submit', onSubmit );
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () => {
			stopWatching();
			container.removeEventListener( 'input', onChange );
			container.removeEventListener( 'change', onChange );
			window.removeEventListener( 'submit', onSubmit );
			window.removeEventListener( 'beforeunload', onBeforeUnload );
		};
	}, [ ref, screen, submit ] );
}
