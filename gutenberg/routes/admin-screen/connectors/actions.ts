'use server';

import { refresh } from '@wordpress/react-server';
// The function of PHP has the name that it has there.
// eslint-disable-next-line camelcase
import { wp_admin_app_save_connector } from 'wordpress';
import type { Credentials } from './types';

/**
 * Saves the key of a connector, or removes it. PHP checks the nonce and what the user can do.
 *
 * @param nonce The nonce of the screen.
 * @param id    The ID of the connector.
 * @param value The key, or an empty one.
 * @return What went wrong.
 */
export async function saveConnector(
	nonce: string,
	id: string,
	value: Credentials
) {
	const error = wp_admin_app_save_connector( nonce, id, value );
	refresh();
	return error;
}
