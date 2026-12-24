// PHP functions that server components can call. They are in `wp-admin/includes/admin-app-fonts.php`.

declare module 'wordpress' {
	export function wp_admin_app_save_fonts(
		nonce: string,
		changes: Record< string, string[] >
	): string | null;
	export function wp_admin_app_delete_font(
		nonce: string,
		id: string
	): string | null;
	export function wp_admin_app_allow_font_collection(
		nonce: string,
		slug: string,
		isAllowed: boolean
	): void;
}
