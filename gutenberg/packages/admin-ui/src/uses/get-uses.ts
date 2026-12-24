import apiFetch from '@wordpress/api-fetch';
import type { Uses } from './types';

/**
 * Finds out where something is used, with the names of the places.
 *
 * When there are no uses, it also looks for signs of others. That takes longer, so
 * lists get the field `used_by` of the REST API instead.
 *
 * @param type The post type, such as `wp_block`.
 * @param id   The ID. For a pattern from a file, it is the name.
 * @return The uses.
 */
export function getUses( type: string, id: number | string ): Promise< Uses > {
	const query = new URLSearchParams( {
		'input[type]': type,
		'input[id]': String( id ),
	} );
	return apiFetch( {
		path: `/wp-abilities/v1/abilities/core/uses-get/run?${ query }`,
	} );
}
