/**
 * Continues in the browser what `WordPress\React\App` rendered.
 *
 * It hydrates the client components, and calls server functions for them.
 */

import { provideModule } from './runtime-modules';
import { createFromFetch, createFromReadableStream, createServerReference, encodeReply } from 'react-server-dom-webpack/client.browser';
import { createContext, createElement, startTransition, use, useEffect, useState } from 'react';
import { hydrateRoot } from 'react-dom/client';
import { Island } from './island';

/**
 * Prepares fields for PHP, which changes some names and drops repeated ones.
 *
 * @param {string|FormData} reply
 * @return {string|FormData} The values by number, and all names as JSON.
 */
function pack( reply ) {
	if ( typeof reply === 'string' ) {
		return reply;
	}
	const names = [];
	const body = new FormData();
	for ( const [ name, value ] of reply ) {
		body.append( `f${ names.length }`, value );
		names.push( name );
	}
	body.append( 'names', JSON.stringify( names ) );
	return body;
}

async function request( headers, body ) {
	const response = await fetch( window.location.href, { method: 'POST', headers: { Accept: 'text/x-component', ...headers }, body } );
	const redirect = response.headers.get( 'X-WP-React-Redirect' );
	if ( redirect ) {
		window.location.assign( redirect );
		return new Promise( () => {} ); // The page ends here.
	}
	const type = response.headers.get( 'Content-Type' ) ?? '';
	if ( ! type.startsWith( 'text/x-component' ) ) {
		throw new Error( type.startsWith( 'text/plain' ) ? await response.text() : `The server could not run this function (${ response.status }).` );
	}
	return response;
}

/**
 * Creates the function that calls server functions for one app.
 *
 * @param {string|undefined} token Lets the server render the app again.
 */
function connect( token ) {
	const app = { setTree: null };
	const send = async ( headers, body ) => {
		const { result, tree, hasTree } = await createFromFetch( request( token ? { ...headers, 'X-WP-React-App': token } : headers, body ), { callServer } );
		if ( hasTree ) {
			startTransition( () => app.setTree?.( () => tree ) );
		}
		return result;
	};
	const callServer = async ( id, args ) => send( { 'X-WP-React-Function': id }, pack( await encodeReply( args ) ) );
	app.callServer = callServer;
	app.refresh = () => send( {}, '' );
	return app;
}

const apps = new Map();

function hydrate( container, stream, { prefix = '', token } = {} ) {
	const app = connect( token );
	const data = createFromReadableStream( stream, { callServer: app.callServer } );
	apps.set( container, app );
	const Root = () => {
		const first = use( data ).tree;
		const [ tree, setTree ] = useState( null );
		useEffect( () => {
			app.setTree = ( create ) => setTree( { node: create() } );
		}, [] );
		return tree ? tree.node : first;
	};
	data.then( ( { formState } ) => {
		startTransition( () => {
			hydrateRoot( container, createElement( Root ), { identifierPrefix: prefix, formState } );
		} );
	} );
}

/** Reads rows that are in the page, or that it still gets. */
const read = ( start ) => new ReadableStream( { start } );
const encoder = new TextEncoder();

function start() {
	const data = JSON.parse( document.getElementById( 'wp-react-data' )?.textContent ?? '{}' );
	for ( const island of Island.find( document.body ) ) {
		const { rows, token } = data[ island.prefix ] ?? {};
		if ( ! rows ) {
			continue;
		}
		const stream = read( ( controller ) => {
			controller.enqueue( encoder.encode( rows ) );
			controller.close();
		} );
		hydrate( island, stream, { prefix: island.prefix, token } );
	}
}

/**
 * Returns the app that an element is in.
 *
 * @param {Element|null} element
 */
const appOf = ( element ) => apps.get( element && [ ...apps.keys() ].findLast( ( container ) => container !== document && container.contains( element ) ) ) ?? apps.get( document );

if ( window.__wpReactRows ) {
	const rows = read( ( controller ) => {
		const push = ( row ) => ( row === 0 ? controller.close() : controller.enqueue( encoder.encode( row ) ) );
		window.__wpReactRows.forEach( push );
		window.__wpReactRows = { push };
	} );
	hydrate( document, rows, window.__wpReactApp );
}
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}

/** What PHP rendered stays, so this is only for dates that a component adds later. */
export const formatDate = ( value, format ) => {
	const date = new Date( value );
	if ( Number.isNaN( date.getTime() ) ) {
		return '';
	}
	return format === 'c' ? date.toISOString() : date.toLocaleDateString( document.documentElement.lang || undefined, { dateStyle: 'long' } );
};

/** Whether this is the editor, where nothing may change the site. */
let isEditor = false;

/** The elements that PHP has slots for, by the ids of the slots. `primitives/php.jsx` provides them. */
export const Slots = createContext( null );

provideModule( 'wp-react/slot', { Slot: ( { id } ) => use( Slots )?.get( id ) ?? null } );

/**
 * Reads what PHP rendered for the editor.
 *
 * @param {string} rows
 * @return {Promise<ReactNode>} The tree. It has to be in a `<Suspense>`.
 */
export async function readRows( rows ) {
	isEditor = true;
	const { tree } = await createFromReadableStream( new Response( rows ).body, { callServer: async () => {} } );
	return tree;
}

/** Connects the forms and buttons of client components to a server function. */
export const reference = ( id ) =>
	// The function is the same for all apps on the page, so the one with the focus is the best guess.
	createServerReference( id, ( ...call ) => ( isEditor ? Promise.resolve() : ( appOf( document.activeElement ) ?? connect() ).callServer( ...call ) ) );

/**
 * Renders the server components of an app again, for example after something changed.
 *
 * @param {Element} element Any element in the app. Without one, all apps on the page are updated.
 */
export const refresh = ( element ) => ( element ? appOf( element )?.refresh() : Promise.all( [ ...apps.values() ].map( ( app ) => app.refresh() ) ) );
