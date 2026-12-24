// PHP functions that server components can call. They are in `wp-admin/includes/admin-app-site-facts.php`.

declare module 'wordpress' {
	export function wp_admin_app_save_site_fact(
		nonce: string,
		fact: import( './types' ).FactValues & { key?: string },
		position: number
	): import( './types' ).SaveResult;
	export function wp_admin_app_remove_site_fact(
		nonce: string,
		key: string
	): void;
	export function wp_admin_app_get_site_fact_places(
		nonce: string,
		key: string
	): import( './types' ).FactPlace[];
}
