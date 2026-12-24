/**
 * Loads the client components.
 *
 * The client from React expects these functions from webpack, before it runs. The build renames
 * them, so that they do not get in the way of other code on the page.
 */

import { Interactive, Slot } from './interactivity';

const modules = new Map( [ [ '@wordpress/react-server/interactivity', { Interactive, Slot } ] ] );
const loading = new Set();

/** Adds a module that is a part of this script. */
export const provideModule = ( id, exports ) => modules.set( id, exports );

window.__wpReactRequire = ( id ) => modules.get( id );
window.__wpReactRequire.u = ( id ) => id;
window.__wpReactLoad = async ( id ) => {
	if ( modules.has( id ) ) {
		return;
	}
	const file = import( new URL( window.__wpReactRequire.u( id ), document.baseURI ).href );
	loading.add( file );
	try {
		modules.set( id, await file );
	} finally {
		loading.delete( file );
	}
};

/** Waits for everything that loads now. */
export const loaded = () => Promise.all( loading );
