'use server';

import { refresh } from '@wordpress/react-server';
// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	wp_admin_app_create_menu_page,
	wp_admin_app_delete_menu,
	wp_admin_app_find_menu_items,
	wp_admin_app_get_menu_item_fields,
	wp_admin_app_get_page_list_items,
	wp_admin_app_save_menu,
} from 'wordpress';
import type { FoundItems, MenuItem, MenuState } from './types';

/*
 * Each PHP function checks the nonce and what the user can do.
 */

/**
 * Saves a menu.
 *
 * @param nonce   The nonce of the screen.
 * @param key     What identifies the menu, or `new`.
 * @param version The version that the screen has.
 * @param menu    The menu.
 * @return What went wrong, or the key of the menu.
 */
export async function saveMenu(
	nonce: string,
	key: string,
	version: string,
	menu: Omit< MenuState, 'items' > & { items: Omit< MenuItem, 'info' >[] }
) {
	const result = wp_admin_app_save_menu( nonce, key, version, menu );
	// A new menu has another address.
	if ( ! result.error && key !== 'new' ) {
		refresh();
	}
	return result;
}

export async function deleteMenu( nonce: string, key: string ) {
	return wp_admin_app_delete_menu( nonce, key );
}

/**
 * Returns the HTML that plugins add to the settings of an item of a classic menu.
 *
 * @param nonce The nonce of the screen.
 * @param id    The ID of the item in the database.
 */
export async function getItemFields( nonce: string, id: number ) {
	return wp_admin_app_get_menu_item_fields( nonce, id );
}

export async function findItems(
	nonce: string,
	search: string,
	source: string,
	page: number,
	inMenu: string[],
	hasBlocks: boolean
): Promise< FoundItems > {
	return wp_admin_app_find_menu_items(
		nonce,
		search,
		source,
		page,
		inMenu,
		hasBlocks
	);
}

/**
 * Returns the pages that the block "Page List" shows.
 *
 * @param nonce  The nonce of the screen.
 * @param parent The page whose children to return, or 0 for all pages.
 */
export async function getPageItems(
	nonce: string,
	parent: number
): Promise< MenuItem[] > {
	return wp_admin_app_get_page_list_items( nonce, parent );
}

export async function createPage(
	nonce: string,
	title: string
): Promise< MenuItem | null > {
	return wp_admin_app_create_menu_page( nonce, title );
}
