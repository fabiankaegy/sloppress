import { __ } from '@wordpress/i18n';

/**
 * Returns the text of an error. Actions of WordPress have it in different places.
 *
 * @param data What the action returned.
 */
function getMessage( data: any ): string | undefined {
	const message = data?.message ?? data?.error ?? data?.[ 0 ]?.message;
	if ( message && typeof message === 'object' ) {
		return getMessage( message );
	}
	return typeof data === 'string' && data ? data : message;
}

/**
 * Reads the answer of an action of `admin-ajax.php`.
 *
 * @param  text The answer.
 * @return What the action returned.
 * @throws {Error} When the action did not work.
 */
export function readAnswer< T >( text: string ): T {
	let answer;
	try {
		answer = JSON.parse( text );
	} catch {
		// Such as `-1` for an old nonce, or an error of PHP.
	}
	if ( ! answer?.success ) {
		throw new Error(
			getMessage( answer?.data ) ??
				__( 'Something went wrong. Reload the page and try again.' )
		);
	}
	return answer.data;
}

/**
 * Runs an action of `admin-ajax.php`.
 *
 * @param data The name of the action, and its arguments.
 * @param init More options for the request.
 * @return What the action returned.
 */
export async function requestAjax< T >(
	data: Record< string, string > | FormData,
	init: RequestInit = {}
): Promise< T > {
	const response = await window.fetch( 'admin-ajax.php', {
		...init,
		method: 'POST',
		body: data instanceof FormData ? data : new URLSearchParams( data ),
	} );
	return readAnswer( await response.text() );
}
