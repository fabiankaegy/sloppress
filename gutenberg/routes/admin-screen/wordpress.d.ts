// PHP functions that server components can call. They are in `admin-app-screens.php` and `admin-app-pages.php` in
// `wp-admin/includes/`.

declare module 'wordpress' {
	export function self_admin_url( path?: string ): string;
	export function wp_admin_app_get_page_data( slug: string ): any;
	export function wp_admin_app_get_screen(): Omit<
		import( '@wordpress/routes-admin-app' ).ScreenData,
		'title'
	>;
	export function wp_admin_app_get_screen_data(): import( './types' ).Screen;
}
