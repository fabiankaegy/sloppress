import type { AdminScreen } from './types';

/**
 * A screen that the server renders. WordPress registers this route for the file of
 * each one. See `wp_get_admin_app_screens()` in core.
 */
export const route = {
	title: ( { adminScreen }: { adminScreen: AdminScreen } ) =>
		adminScreen.data.title,
};
