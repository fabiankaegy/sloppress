import type { AdminScreen } from '../admin-screen/types';

/**
 * The media library, and the editor of a file. WordPress also registers this route for
 * the latter. See `wp_get_admin_app_screens()` in core.
 */
export const route = {
	title: ( { adminScreen }: { adminScreen: AdminScreen } ) =>
		adminScreen.data.title,
};
