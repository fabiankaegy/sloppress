// PHP functions that server components can call. They are in `wp-admin/includes/admin-app-templates.php`.

declare module 'wordpress' {
	export function wp_admin_app_get_uses(
		postType: string,
		nonce: string,
		ids: string[]
	): import( '../used-by' ).UsesOfItems;
	export function wp_admin_app_run_template_action(
		postType: string,
		nonce: string,
		action: string,
		ids: string[],
		value?: string
	): { done: number; errors: string[] };
	export function wp_admin_app_create_template(
		postType: string,
		nonce: string,
		template: import( './types' ).NewTemplate
	): { id: string; title: string } | { error: string };
	export function wp_admin_app_search_template_items(
		nonce: string,
		type: string,
		name: string,
		search: string
	): import( './types' ).FoundItem[];
}
