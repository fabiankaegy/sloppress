// PHP functions that server components can call. They are in `wp-admin/includes/admin-app.php`.

declare module 'wordpress' {
	type ActionResult = import( './types' ).ActionResult;
	type Element = import( './types' ).Element;
	type HomepageSettingsData = import( './types' ).HomepageSettingsData;
	type PageOption = import( './types' ).PageOption;
	type PostGroup = import( './types' ).PostGroup;
	type PostList = import( './types' ).PostList;
	type QuickEditData = import( './types' ).QuickEditData;
	type QuickEditResult = import( './types' ).QuickEditResult;
	type Screen = import( './types' ).Screen;
	type View = import( './types' ).View;

	export function wp_admin_app_get_post_list_screen(
		postType: string
	): Screen;
	export function wp_admin_app_get_posts(
		postType: string,
		view: View,
		isRelevance: boolean
	): PostList;
	export function wp_admin_app_get_all_posts(
		postType: string,
		nonce: string,
		view: View
	): PostGroup[];
	export function wp_admin_app_run_post_action(
		postType: string,
		nonce: string,
		action: string,
		ids: number[],
		value?: unknown
	): ActionResult;
	export function wp_admin_app_save_post_list_view(
		postType: string,
		nonce: string,
		changes: object | null
	): void;
	export function wp_admin_app_get_quick_edit(
		postType: string,
		nonce: string,
		ids: number[]
	): QuickEditData;
	export function wp_admin_app_save_quick_edit(
		postType: string,
		nonce: string,
		ids: number[],
		changes: object
	): QuickEditResult;
	export function wp_admin_app_get_post_list_form(
		postType: string,
		nonce: string,
		id: number
	): import( '../admin-post-form/types' ).PostFormData | null;
	export function wp_admin_app_create_post_form(
		postType: string,
		nonce: string
	): import( '../admin-post-form/types' ).PostFormData;
	export function wp_admin_app_get_homepage_settings(
		nonce: string
	): HomepageSettingsData;
	export function wp_admin_app_find_pages(
		nonce: string,
		search: string
	): PageOption[];
	export function wp_admin_app_save_homepage_settings(
		nonce: string,
		homepage: object | null,
		posts: object | null
	): { errors: string[] };
	export function wp_admin_app_get_field_elements(
		postType: string,
		nonce: string,
		field: string
	): Element[];
}
