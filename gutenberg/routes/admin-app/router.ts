import { useSyncExternalStore } from '@wordpress/element';
import type { ScreenData } from './screen';
import { forgetPrinted } from './screen-data';

/** What PHP knows about a screen. See `wp_admin_app_get_data()`. */
export interface AppData {
	/** The data of the screen, for its component. */
	screen: ScreenData;
	/** For `callFunction()`. */
	nonce: string;
	/** The slug of a screen that only exists in the app. */
	page?: string;
	/** The view and the posts, for a list of posts. */
	posts?: unknown;
	/** The ID of the post, for its form. */
	post?: number;
	/** An error, in place of a screen. */
	error?: unknown;
	/** What the function returned that the request ran. See `callFunction()`. */
	result?: unknown;
}

interface Location {
	/** The path with its query and hash. */
	url: string;
	data: AppData;
}

let current: Location | undefined;
const listeners = new Set< () => void >();

/**
 * Shows the data of a screen, without a change of the address.
 *
 * @param url  The path of the screen.
 * @param data Its data.
 */
export function showData( url: string, data: AppData ) {
	if ( current ) {
		forgetPrinted();
	}
	current = { url, data };
	listeners.forEach( ( listener ) => listener() );
}

/**
 * Opens a screen whose data is here.
 *
 * @param url       The path of the screen.
 * @param data      Its data.
 * @param isReplace Whether it takes the place of the current step in the history.
 */
export function navigate( url: string, data: AppData, isReplace?: boolean ) {
	window.history[ isReplace ? 'replaceState' : 'pushState' ]( {}, '', url );
	showData( url, data );
}

const subscribe = ( listener: () => void ) => {
	listeners.add( listener );
	return () => void listeners.delete( listener );
};

/** The screen that shows now, and its data. */
export const getLocation = () => current!;

export const useLocation = () => useSyncExternalStore( subscribe, getLocation );
