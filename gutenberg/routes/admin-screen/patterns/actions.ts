'use server';

import { refresh } from '@wordpress/react-server';
// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	wp_admin_app_change_pattern_category,
	wp_admin_app_create_pattern,
	wp_admin_app_export_patterns,
	wp_admin_app_get_all_pattern_items,
	wp_admin_app_get_uses,
	wp_admin_app_run_pattern_action,
	wp_admin_app_save_post_list_view,
	wp_admin_app_set_favorite_pattern,
} from 'wordpress';
import type { ViewOverrides } from '../../admin-post-list/types';
import { getPatterns } from './items';
import type { NewPattern } from './types';

/*
 * Each PHP function checks the nonce and what the user can do.
 */

export async function runPatternAction(
	nonce: string,
	action: string,
	ids: string[],
	value?: string | string[]
) {
	const result = wp_admin_app_run_pattern_action( nonce, action, ids, value );
	refresh();
	return result;
}

export async function createPattern( nonce: string, pattern: NewPattern ) {
	const result = wp_admin_app_create_pattern( nonce, pattern );
	refresh();
	return result;
}

export async function exportPatterns( nonce: string, ids: string[] ) {
	return wp_admin_app_export_patterns( nonce, ids );
}

/**
 * Renames a category, or deletes it.
 *
 * @param nonce The nonce of the screen.
 * @param id    The ID of the category.
 * @param label The new name, or null.
 * @return What went wrong.
 */
export async function changeCategory(
	nonce: string,
	id: number,
	label: string | null
) {
	const error = wp_admin_app_change_pattern_category( nonce, id, label );
	refresh();
	return error;
}

export async function setFavorite(
	nonce: string,
	id: string,
	isFavorite: boolean
) {
	wp_admin_app_set_favorite_pattern( nonce, id, isFavorite );
	refresh();
}

/**
 * Returns the patterns together with those of the pattern directory.
 * @param nonce
 */
export async function getAllPatterns( nonce: string ) {
	return getPatterns( wp_admin_app_get_all_pattern_items( nonce ) );
}

export async function getUses( nonce: string, ids: string[] ) {
	return wp_admin_app_get_uses( 'wp_block', nonce, ids );
}

export async function savePatternsView(
	nonce: string,
	changes: ViewOverrides | null
) {
	wp_admin_app_save_post_list_view( 'wp_block', nonce, changes );
	refresh();
}
