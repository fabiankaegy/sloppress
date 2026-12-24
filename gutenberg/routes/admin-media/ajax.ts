import { __ } from '@wordpress/i18n';

/**
 * Sends a request to `admin-ajax.php`, which has what the REST API does not have.
 *
 * @param data The action and its arguments.
 * @return What WordPress answers with.
 */
export async function requestAjax< T >(
	data: Record< string, string > | FormData
): Promise< T > {
	const response = await window.fetch( ( window as any ).ajaxurl, {
		method: 'POST',
		body: data instanceof FormData ? data : new URLSearchParams( data ),
	} );
	const result = await response.json().catch( () => undefined );
	if ( ! result?.success ) {
		throw new Error(
			typeof result?.data === 'string'
				? result.data
				: __( 'Something went wrong. Reload the page and try again.' )
		);
	}
	return result.data;
}
