// The PHP function that server functions can call. It is in `wp-admin/includes/admin-app-site-drafts.php`.

declare module 'wordpress' {
	export function wp_admin_app_run_site_draft_action(
		nonce: string,
		id: number,
		action: string,
		args?: Record< string, string | number >
	): { message?: string; error?: string };
}
