export interface AdminAppSettings {
	/** The path of the admin, such as `/wp-admin`. */
	basePath: string;
	/** The lists of posts the app has, such as `/edit.php?post_type=page`. */
	screens: string[];
	/**
	 * The other files of the admin that the app has, such as `/users.php`, with
	 * the values of their `action` argument that only show something.
	 */
	files: Record< string, string[] >;
	/** The query arguments that a URL only has right after an action. */
	removableArgs: string[];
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
