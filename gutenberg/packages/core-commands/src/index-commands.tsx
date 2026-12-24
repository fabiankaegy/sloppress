import type { CommandConfig } from '@wordpress/commands';
import { __ } from '@wordpress/i18n';
import { settings } from '@wordpress/icons';
import { MenuIcon } from './menu-icon';
import type { IndexItem } from './types';

/**
 * Returns commands for everything in the admin that has an address: the screens of the menu, their
 * sections and settings, and what plugins add in PHP.
 *
 * @param items The items, in the order of the menu. See `wp_get_command_index()` in PHP.
 * @param icons The icons of the menus.
 */
export function getIndexCommands(
	items: IndexItem[],
	icons: Record< string, string > = {}
): CommandConfig[] {
	const isSetting = ( { type }: IndexItem ) =>
		type === 'setting' || type === 'section';
	return [
		// A screen comes before a setting that matches as well.
		...items.filter( ( item ) => ! isSetting( item ) ),
		...items.filter( isSetting ),
	].map( ( item ) => ( {
		name: item.name,
		label: item.label,
		url: item.url,
		path: item.path,
		about: item.about,
		keywords: item.keywords?.split( ',' ),
		category: 'view',
		...( icons[ item.menu! ] && {
			icon: <MenuIcon icon={ icons[ item.menu! ] } />,
		} ),
		...( isSetting( item ) && { icon: settings, kind: __( 'Setting' ) } ),
	} ) );
}
