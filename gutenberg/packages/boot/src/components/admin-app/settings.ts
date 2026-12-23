export interface AdminAppSettings {
	/** The path of the admin, such as `/wp-admin`. */
	basePath: string;
	/** The admin screens the app has, such as `/edit.php?post_type=page`. */
	screens: string[];
}

/**
 * Returns the settings of a page whose routes are admin screens, such as
 * `/edit.php`, so that the app keeps the URLs of the admin. Other pages have
 * no such settings, and keep their route in the `p` query argument.
 *
 * WordPress prints them with the `script_module_data_@wordpress/boot` filter.
 *
 * @return The settings, or undefined for other pages.
 */
export function getAdminAppSettings(): AdminAppSettings | undefined {
	const data = document.getElementById(
		'wp-script-module-data-@wordpress/boot'
	)?.textContent;
	return data ? JSON.parse( data ).adminApp : undefined;
}
