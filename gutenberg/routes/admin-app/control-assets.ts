'use server';

// The functions of PHP have the names that they have there.
// eslint-disable-next-line camelcase
import { wp_admin_app_get_control_assets } from 'wordpress';

/** Returns the scripts and styles that the controls of the editor need, as HTML. */
export async function getControlAssets() {
	return wp_admin_app_get_control_assets();
}
