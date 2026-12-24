// PHP functions that server components can call. They are in `wp-admin/includes/admin-app-connectors.php`.

declare module 'wordpress' {
	export function wp_admin_app_save_connector(
		nonce: string,
		id: string,
		value: import( './types' ).Credentials
	): string | null;
}
