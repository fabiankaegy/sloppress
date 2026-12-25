import { callFunction } from '@wordpress/routes-admin-app';
import type { FoundItems, MenuItem, MenuState } from './types';

/*
 * The functions of PHP for the navigation. They are in `wp-admin/includes/admin-app-navigation.php`.
 */

type SavedMenu = Omit< MenuState, 'items' > & {
	items: Omit< MenuItem, 'info' >[];
};

/**
 * Saves a menu.
 *
 * @param key     What identifies the menu.
 * @param version The version that the screen has.
 * @param menu    The menu.
 * @param draft   What identifies this screen. The server knows with it which changes are from here.
 */
export const saveMenu = (
	key: string,
	version: string,
	menu: SavedMenu,
	draft: string
) => callFunction< string >( 'navigation/save', key, version, menu, draft );

/**
 * Creates a menu.
 *
 * @param menu  The menu.
 * @param draft What identifies this screen, so that another try does not create a second one.
 * @return Its key.
 */
export const createMenu = ( menu: SavedMenu, draft: string ) =>
	callFunction< string >( 'navigation/create', menu, draft );

export const deleteMenu = ( key: string ) =>
	callFunction< void >( 'navigation/delete', key );

/**
 * Returns the HTML that plugins add to the settings of an item of a classic menu.
 *
 * @param id The ID of the item in the database.
 */
export const getItemFields = ( id: number ) =>
	callFunction< string >( 'navigation/get-item-fields', id );

export const findItems = (
	search: string,
	source: string,
	page: number,
	inMenu: string[],
	hasBlocks: boolean
) =>
	callFunction< FoundItems >(
		'navigation/find-items',
		search,
		source,
		page,
		inMenu,
		hasBlocks
	);

/**
 * Returns the pages that the block "Page List" shows.
 *
 * @param parent The page whose children to return, or 0 for all pages.
 */
export const getPageItems = ( parent: number ) =>
	callFunction< MenuItem[] >( 'navigation/get-page-items', parent );

export const createPage = ( title: string ) =>
	callFunction< MenuItem | null >( 'navigation/create-page', title );
