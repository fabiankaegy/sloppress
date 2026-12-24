/**
 * Loads the client components.
 *
 * The client from React expects these functions from webpack, before it runs. The build renames
 * them, so that they do not get in the way of other code on the page.
 */

import { preload } from 'react-dom';
import { Boundary } from './boundary';
import { Interactive, Slot } from './interactivity';

const modules = new Map( [ [ '@wordpress/react-server/blocks', { Boundary, Interactive, Slot } ] ] );
const loading = new Set();

/** Adds a module that is a part of this script. */
export const provideModule = ( id, exports ) => modules.set( id, exports );

window.__wpReactRequire = ( id ) => modules.get( id );
window.__wpReactRequire.u = ( id ) => id;

/** WordPress puts short stylesheets into the page. */
const isInPage = ( { id } ) => id && ( document.getElementById( id ) ?? document.getElementById( id.replace( /(-rtl)?-css$/, '-inline-css' ) ) );

/** Browsers do not run scripts from a parser, so this creates them again. */
function addToPage( tag ) {
	const copy = document.createElement( tag.localName );
	tag.getAttributeNames().forEach( ( name ) => copy.setAttribute( name, tag.getAttribute( name ) ) );
	copy.textContent = tag.textContent;
	copy.dataset.wpReact = ''; // The router leaves its styles alone.
	return new Promise( ( resolve, reject ) => {
		copy.onload = resolve;
		copy.onerror = tag.localName === 'link' ? resolve : () => reject( new Error( `Could not load ${ tag.src }` ) );
		document.head.append( copy );
		if ( ! tag.src && ! tag.href ) {
			resolve();
		}
	} );
}

/** Adds the scripts and styles that a component needs. The server does not know which ones the page has. */
async function addTags( html ) {
	const tags = [ ...new DOMParser().parseFromString( html, 'text/html' ).querySelectorAll( 'link, style, script' ) ].filter( ( tag ) => ! isInPage( tag ) );
	// They run one after the other, but load at the same time.
	tags.forEach( ( { src } ) => src && preload( src, { as: 'script' } ) );
	for ( const tag of tags ) {
		await addToPage( tag );
	}
}

let lastTags = Promise.resolve();

async function load( id ) {
	const file = window.__wpReactRequire.u( id );
	if ( id.startsWith( 'tags:' ) ) {
		lastTags = lastTags.catch( () => {} ).then( () => addTags( file ) );
		return lastTags;
	}
	await lastTags;
	modules.set( id, await import( new URL( file, document.baseURI ).href ) );
}

window.__wpReactLoad = ( id ) => {
	const promise = load( id );
	loading.add( promise );
	// One that failed stays, so that the router loads the next page as a new document.
	promise.then(
		() => loading.delete( promise ),
		() => {}
	);
	return promise;
};

/** Waits for everything that loads now, and rejects if something did not load. */
export const loaded = () => Promise.all( loading );
