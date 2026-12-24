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
	/** The post types with the block editor. */
	editors: string[];
	/** The classes of the body, before scripts changed them. */
	bodyClass: string;
	/** Copies of the elements that plugins print outside the content. */
	looseElements: Element[];
	/** Copies of what plugins print next to the app, by the ID of its parent. */
	surroundings: Record< string, Element[] >;
	/** The styles that the server printed. */
	styles: Set< Element >;
	/** Copies of the parts of the page around the app, by ID. */
	parts: Record< string, Element >;
	/** The elements in these parts, with their copies. */
	elements: ServerElements;
	/** Runs when the user went back or forward, before the router does something. */
	onPopState?: ( event: PopStateEvent ) => void;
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
