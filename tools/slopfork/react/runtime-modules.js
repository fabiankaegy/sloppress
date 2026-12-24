/**
 * Loads the client components.
 *
 * The client from React expects these functions from webpack, before it runs. The build renames
 * them, so that they do not get in the way of other code on the page.
 */

const modules = new Map();

window.__wpReactRequire = ( id ) => modules.get( id );
window.__wpReactRequire.u = ( id ) => id;
window.__wpReactLoad = async ( id ) => {
	modules.set( id, await import( new URL( window.__wpReactRequire.u( id ), document.baseURI ).href ) );
};
