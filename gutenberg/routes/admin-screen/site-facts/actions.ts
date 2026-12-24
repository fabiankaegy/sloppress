'use server';

import { refresh } from '@wordpress/react-server';
// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	wp_admin_app_get_site_fact_places,
	wp_admin_app_remove_site_fact,
	wp_admin_app_save_site_fact,
} from 'wordpress';
import type { FactValues } from './types';

/*
 * Each PHP function checks the nonce and what the user can do.
 */

export async function saveFact(
	nonce: string,
	fact: FactValues & { key?: string },
	position = 0
) {
	const result = wp_admin_app_save_site_fact( nonce, fact, position );
	refresh();
	return result;
}

export async function removeFact( nonce: string, key: string ) {
	wp_admin_app_remove_site_fact( nonce, key );
	refresh();
}

export async function getFactPlaces( nonce: string, key: string ) {
	return wp_admin_app_get_site_fact_places( nonce, key );
}
