// PHP functions that server components can call. They are in `wp-admin/includes/admin-app-form.php`.

declare module 'wordpress' {
	export function wp_admin_app_get_control_assets(): string;
}
