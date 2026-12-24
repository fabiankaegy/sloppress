import type { ServerElements } from './morph';

/** What `wp_admin_app_print_page_data()` prints about the page. */
export interface PageData {
	/** The path of the admin, such as `/wp-admin`. */
	basePath: string;
	/** The admin screens the app has, such as `/edit.php?post_type=page`. */
	screens: string[];
	/** The query arguments that a screen of the app can have. */
	args: string[];
	/** The classes of the body, before scripts changed them. */
	bodyClass: string;
	/** The IDs of the elements that plugins print outside the content. */
	looseIds: string[];
	/** The styles that the server printed. */
	styles: Set< Element >;
	/** Copies of the parts of the page around the app, by ID. */
	parts: Record< string, Element >;
	/** The elements in these parts, with their copies. */
	elements: ServerElements;
	/** The elements in the app with markup of plugins, and that markup. */
	pluginHtml: [ Element, string ][];
}

declare global {
	interface Window {
		wpAdminAppPage?: PageData;
		userSettings?: { time?: string };
	}
}

export const getPageData = () => window.wpAdminAppPage;
