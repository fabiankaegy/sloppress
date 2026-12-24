import { __ } from '@wordpress/i18n';
import { postAjax } from '@wordpress/routes-admin-app';
import type { Category } from './types';

/**
 * Adds categories for links.
 *
 * @param  names Their names, with commas between them.
 * @param  nonce The nonce.
 * @return The new ones.
 * @throws {Error} When there is no new one.
 */
export async function addCategory(
	names: string,
	nonce: string
): Promise< Category[] > {
	const answer = new DOMParser().parseFromString(
		await postAjax( {
			action: 'add-link-category',
			_ajax_nonce: nonce,
			newcat: names,
		} ),
		'text/xml'
	);
	const categories = Array.from(
		answer.querySelectorAll( 'response_data' )
	).flatMap( ( { textContent } ) =>
		Array.from(
			new DOMParser()
				.parseFromString( textContent ?? '', 'text/html' )
				.querySelectorAll( 'label' )
		).map( ( label ) => ( {
			id: Number( label.querySelector( 'input' )?.value ),
			name: label.textContent?.trim() ?? '',
			isChecked: true,
		} ) )
	);
	if ( ! categories.length ) {
		throw new Error( __( 'No category was added. It may exist already.' ) );
	}
	return categories;
}
