'use server';

import { refresh } from '@wordpress/react-server';
// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	wp_admin_app_allow_font_collection,
	wp_admin_app_delete_font,
	wp_admin_app_save_fonts,
} from 'wordpress';

/*
 * Each PHP function checks the nonce and what the user can do.
 */

/**
 * Sets which styles of fonts the site uses.
 *
 * @param nonce   The nonce of the screen.
 * @param changes The keys of the styles, by the ID of the font.
 * @return What went wrong.
 */
export async function saveFonts(
	nonce: string,
	changes: Record< string, string[] >
) {
	const error = wp_admin_app_save_fonts( nonce, changes );
	refresh();
	return error;
}

export async function deleteFont( nonce: string, id: string ) {
	const error = wp_admin_app_delete_font( nonce, id );
	refresh();
	return error;
}

export async function allowCollection(
	nonce: string,
	slug: string,
	isAllowed: boolean
) {
	wp_admin_app_allow_font_collection( nonce, slug, isAllowed );
	refresh();
}
