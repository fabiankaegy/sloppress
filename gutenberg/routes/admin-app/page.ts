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
	/** Resolves when the scripts of the current screen have run. A page that has only loaded has none. */
	scripts?: Promise< void >;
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

/** Whether the whole page is here, with everything that plugins print after the app, such as their scripts. */
export const isPageReady = () =>
	!! getPageData()?.parts && document.readyState !== 'loading';

/**
 * Tells when the whole page is here. The first screen draws before that.
 *
 * @param listener Runs then, before the scripts that wait for the page.
 */
export function onPageReady( listener: () => void ) {
	document.addEventListener( 'DOMContentLoaded', listener );
	return () => document.removeEventListener( 'DOMContentLoaded', listener );
}

const pageLoad = new Promise< void >( ( resolve ) => {
	if ( document.readyState === 'loading' ) {
		onPageReady( resolve );
	} else {
		resolve();
	}
} );

/**
 * Waits until the scripts of the current screen have run. A plugin can listen to a control of the classic
 * screen, for example to ask first, and the app shows before that.
 */
export async function waitForScripts() {
	await ( getPageData()?.scripts ?? pageLoad );
	const { jQuery } = window as {
		jQuery?: ( listener: () => void ) => void;
	};
	if ( jQuery ) {
		// After those that wait for the page.
		await new Promise< void >( ( resolve ) => jQuery( () => resolve() ) );
	}
}
