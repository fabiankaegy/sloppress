import type { AdminScreen } from '../types';

/**
 * Adds a term with the request of the classic list, which says what is wrong with
 * the values.
 *
 * @param form   The form next to the list.
 * @param screen The screen.
 * @return The error, or an empty string.
 */
export async function addTerm(
	form: HTMLFormElement,
	screen: AdminScreen
): Promise< string > {
	const response = await window.fetch( 'admin-ajax.php', {
		method: 'POST',
		body: new FormData( form ),
	} );
	const answer = new DOMParser().parseFromString(
		await response.text(),
		'text/xml'
	);
	const error = answer.querySelector( 'wp_error' );
	if ( error ) {
		return error.textContent ?? '';
	}
	if ( ! answer.querySelector( 'term' ) ) {
		throw new Error();
	}
	const url = new URL( window.location.href );
	// The notice that the term was added.
	url.searchParams.set( 'message', '1' );
	await screen.submit( url.href );
	return '';
}
