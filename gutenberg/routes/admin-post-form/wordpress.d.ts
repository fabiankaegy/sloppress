// PHP functions that server components can call. They are in
// `wp-admin/includes/admin-app-post-form.php`.

declare module 'wordpress' {
	export function wp_admin_app_get_post_form_screen(
		id: number
	): import( './types' ).PostFormScreenData;
	export function wp_admin_app_get_post_form(
		postType: string,
		nonce: string,
		id: number
	): import( './types' ).PostFormData;
	export function wp_admin_app_save_post_form(
		postType: string,
		nonce: string,
		id: number,
		changes: object
	): import( './types' ).SaveResult;
	export function wp_admin_app_preview_post_form(
		postType: string,
		nonce: string,
		id: number,
		changes: object
	): import( './types' ).PreviewResult;
	export function wp_admin_app_get_saved_post_boxes(
		postType: string,
		nonce: string,
		id: number,
		url: string
	): import( './types' ).SavedBoxes;
	export function wp_admin_app_lock_post(
		postType: string,
		nonce: string,
		id: number,
		isTakeOver?: boolean
	): import( './types' ).LockResult;
}
