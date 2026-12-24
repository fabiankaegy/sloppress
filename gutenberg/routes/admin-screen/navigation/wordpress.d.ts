// PHP functions that server components can call. They are in `wp-admin/includes/admin-app-navigation.php`.

declare module 'wordpress' {
	type MenuItem = import( './types' ).MenuItem;

	export function wp_admin_app_save_menu(
		nonce: string,
		key: string,
		version: string,
		menu: object
	): { error?: string; key?: string };
	export function wp_admin_app_delete_menu(
		nonce: string,
		key: string
	): boolean;
	export function wp_admin_app_get_menu_item_fields(
		nonce: string,
		id: number
	): string;
	export function wp_admin_app_find_menu_items(
		nonce: string,
		search: string,
		source: string,
		page: number,
		inMenu: string[],
		hasBlocks: boolean
	): import( './types' ).FoundItems;
	export function wp_admin_app_get_page_list_items(
		nonce: string,
		parent: number
	): MenuItem[];
	export function wp_admin_app_create_menu_page(
		nonce: string,
		title: string
	): MenuItem | null;
}
