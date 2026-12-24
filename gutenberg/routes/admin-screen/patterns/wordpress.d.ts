// PHP functions that server components can call. They are in `wp-admin/includes/admin-app-patterns.php`.

declare module 'wordpress' {
	export function wp_admin_app_run_pattern_action(
		nonce: string,
		action: string,
		ids: string[],
		value?: string | string[]
	): { done: number; errors: string[] };
	export function wp_admin_app_create_pattern(
		nonce: string,
		pattern: import( './types' ).NewPattern
	): { title: string; editUrl: string } | { error: string };
	export function wp_admin_app_export_patterns(
		nonce: string,
		ids: string[]
	): import( './types' ).ExportedFile[];
	export function wp_admin_app_change_pattern_category(
		nonce: string,
		id: number,
		label: string | null
	): string | null;
	export function wp_admin_app_set_favorite_pattern(
		nonce: string,
		id: string,
		isFavorite: boolean
	): void;
	export function wp_admin_app_get_all_pattern_items(
		nonce: string
	): import( './types' ).PatternItem[];
}
