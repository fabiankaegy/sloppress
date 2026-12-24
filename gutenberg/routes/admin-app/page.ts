import type { ServerElements } from './morph';

/** What `wp_admin_app_print_page_data()` prints about the page. */
export interface PageData {
	/** The path of the admin, such as `/wp-admin`. */
	basePath: string;
	/**
	 * The values of the `action` query argument that only show something, for each
	 * screen of the app, such as `/edit.php?post_type=page`.
	 */
	screens: Record< string, string[] >;
	/** The classes of the body, before scripts changed them. */
	bodyClass: string;
	/** Copies of the elements that plugins print outside the content. */
	looseElements: Element[];
	/** Copies of what plugins print next to the app, by the ID of its parent. */
	surroundings: Record< string, Element[] >;
	/** Copies of the parts of the page around the app, by ID. */
	parts: Record< string, Element >;
	/** The elements in these parts, with their copies. */
	elements: ServerElements;
	/** The elements in the app with markup of plugins, and that markup. */
	pluginHtml: [ Element, string ][];
	/** Moves what scripts put at the end of the classic screen below the content. */
	endObserver: MutationObserver;
}

declare global {
	interface Window {
		wpAdminAppPage?: PageData;
		userSettings?: { time?: string };
	}
}

export const getPageData = () => window.wpAdminAppPage;

/** Whether the whole page is here, with what plugins print after the app. */
export const isPageReady = () => !! getPageData()?.parts;

/**
 * Listens to `wp_admin_app_print_page_data()`, which runs before the scripts of plugins.
 *
 * @param listener Runs when the whole page is here.
 */
export function onPageReady( listener: () => void ) {
	document.addEventListener( 'wp-admin-app-page', listener );
	return () =>
		document.removeEventListener( 'wp-admin-app-page', listener );
}
