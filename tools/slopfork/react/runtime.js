/**
 * Continues in the browser what `WordPress\React\App` rendered.
 *
 * It hydrates the client components, and calls server functions for them.
 */

import { loaded, provideModule } from './runtime-modules';
import { importModule } from './interactivity';
import { createFromFetch, createFromReadableStream, createServerReference, encodeReply } from 'react-server-dom-webpack/client.browser';
import { createContext, createElement, startTransition, use, useCallback, useContext, useEffect, useState, useSyncExternalStore, useTransition } from 'react';
import { flushSync } from 'react-dom';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { notes, RootBoundary } from './boundary';
import { fiberOf, turnOff } from './dom';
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
 * What an app shows for one page. The router keeps it, so that it can show it again.
 *
 * @param {ReadableStream} stream The rows of the server components.
 * @param {string|undefined} token Lets the server render the app again.
 */
function createPayload( stream, token ) {
	const payload = { app: null, tree: null };
	const send = async ( headers, body ) => {
		const { result, tree, hasTree } = await createFromFetch( request( token ? { ...headers, 'X-WP-React-App': token } : headers, body ), { callServer: payload.callServer } );
		if ( hasTree ) {
			payload.tree = { node: tree };
			startTransition( () => payload.app?.setTree?.( payload.tree ) );
		}
		return result;
	};
	payload.callServer = async ( id, args ) => send( { 'X-WP-React-Function': id }, pack( await encodeReply( args ) ) );
	payload.refresh = () => send( {}, '' );
	payload.model = createFromReadableStream( stream, { callServer: payload.callServer } );
	payload.model.then( ( { tree } ) => ( payload.tree ??= { node: tree } ) );
	return payload;
}

/** The apps on the page, by their container. */
const apps = new Map();
const AppContext = createContext( null );

function createApp( container, payload, url ) {
	const app = { payload, url, setTree: null, navigators: 0 };
	payload.app = app;
	apps.set( container, app );
	app.show = ( next ) => {
		if ( next !== app.payload ) {
			app.payload.app = null;
			app.payload = next;
			next.app = app;
			// The rest of the page changes now, too.
			flushSync( () => app.setTree?.( next.tree ) );
		}
	};
	const first = payload;
	app.Root = () => {
		const model = use( first.model );
		const [ tree, setTree ] = useState( first.tree );
		useEffect( () => {
			app.setTree = setTree;
			setTree( app.payload.tree );
		}, [] );
		const { node } = tree ?? { node: model.tree };
		return createElement( AppContext, { value: app }, container === document ? node : createElement( RootBoundary, { container, name: container.prefix }, node ) );
	};
	return app;
}

function hydrate( container, payload, { prefix = '', url } = {} ) {
	const app = createApp( container, payload, url );
	const start = ( { formState } ) => {
		if ( container !== document && container.childNodes.every( ( { nodeType } ) => nodeType === Node.COMMENT_NODE ) ) {
			// The server could not render the component.
			app.root = createRoot( container, { identifierPrefix: prefix } );
			app.root.render( createElement( app.Root ) );
			return;
		}
		startTransition( () => {
			app.root = hydrateRoot( container, createElement( app.Root ), { identifierPrefix: prefix, formState } );
		} );
	};
	payload.model.then( start, ( error ) => {
		turnOff( container.childNodes );
		window.reportError( error );
	} );
}

/** Reads rows that are in the page, or that it still gets. */
const read = ( start ) => new ReadableStream( { start } );
const encoder = new TextEncoder();
/** Rows with typed arrays are an array with Base64, because a page can only have text. */
const toBytes = ( rows ) => ( typeof rows === 'string' ? encoder.encode( rows ) : Uint8Array.from( atob( rows[ 0 ] ), ( char ) => char.charCodeAt( 0 ) ) );

/** Returns the rows whose text is only in the HTML of a page. */
function readHtml( page, prefix, ids ) {
	return ids
		.map( ( id ) => {
			const element = page.querySelector( `[data-wp-react-html="${ prefix }${ id }"]` );
			// On the first page, scripts can have changed it. See `Page::island()`.
			const html = ( page === document ? window.wpReactHtml?.[ prefix + id ] : null ) ?? element?.innerHTML ?? '';
			element?.removeAttribute( 'data-wp-react-html' );
			return `${ id }:T${ encoder.encode( html ).length.toString( 16 ) },${ html }`;
		} )
		.join( '' );
}

const pages = new WeakMap();

/**
 * Prepares the apps of a page, so that it can show them at once.
 *
 * @param {Document} page
 * @return {Promise<Map<string, Object>>} The payloads by the names of the islands.
 */
export async function readPage( page ) {
	if ( ! pages.has( page ) ) {
		const { islands = {}, notes: newNotes, url } = JSON.parse( page.getElementById( 'wp-react-data' )?.textContent ?? '{}' );
		Object.assign( notes, newNotes );
		const create = ( name, { rows, html, token } ) => {
			const stream = read( ( controller ) => {
				if ( html ) {
					controller.enqueue( encoder.encode( readHtml( page, name, html ) ) );
				}
				controller.enqueue( toBytes( rows ) );
				controller.close();
			} );
			return createPayload( stream, token );
		};
		pages.set( page, { url, payloads: new Map( Object.entries( islands ).map( ( [ name, island ] ) => [ name, create( name, island ) ] ) ) } );
	}
	const { payloads } = pages.get( page );
	await Promise.all( [ ...payloads.values() ].map( ( { model } ) => model ) );
	await loaded();
	// React continues after the components loaded, but not at once.
	await new Promise( ( resolve ) => setTimeout( resolve ) );
	return payloads;
}

function start() {
	readPage( document );
	const { payloads, url } = pages.get( document );
	for ( const island of Island.find( document.body ) ) {
		const payload = payloads.get( island.prefix );
		if ( payload ) {
			hydrate( island, payload, { prefix: island.prefix, url } );
		} else {
			turnOff( island.childNodes );
		}
	}
}

/**
 * Returns the app that an element is in.
 *
 * @param {EventTarget|null} element
 */
function appOf( element ) {
	// An element in a portal is somewhere else on the page. Only React knows where it belongs.
	for ( let node = element; node; node = node.parentNode ) {
		let fiber = fiberOf( node );
		while ( fiber?.return ) {
			fiber = fiber.return;
		}
		if ( apps.has( fiber?.stateNode.containerInfo ) ) {
			return apps.get( fiber.stateNode.containerInfo );
		}
	}
	return apps.get( [ ...apps.keys() ].findLast( ( container ) => container !== document && element instanceof Node && container.contains( element ) ) ) ?? apps.get( document );
}

/** Returns the container that starts at a comment. */
const containerAt = ( comment ) => [ ...apps.keys() ].find( ( container ) => container.start === comment );

if ( window.__wpReactRows ) {
	const rows = read( ( controller ) => {
		const push = ( row ) => ( row === 0 ? controller.close() : controller.enqueue( toBytes( row ) ) );
		window.__wpReactRows.forEach( push );
		window.__wpReactRows = { push };
	} );
	hydrate( document, createPayload( rows, window.__wpReactApp.token ), window.__wpReactApp );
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

// The router calls these. See `react-islands.ts` in the Interactivity API.

/** Shows an app that is new on the page. */
export function mount( first, last, payload ) {
	const container = new Island( first, last );
	const app = createApp( container, payload, pageUrl );
	app.root = createRoot( container );
	flushSync( () => app.root.render( createElement( app.Root ) ) );
}

/** Shows what the server rendered for an app on another page. The app keeps its state. */
export const update = ( first, payload ) => apps.get( containerAt( first ) )?.show( payload );

export function unmount( first ) {
	const container = containerAt( first );
	const app = apps.get( container );
	apps.delete( container );
	if ( app ) {
		app.payload.app = null;
		app.root?.unmount();
	}
}

const withoutHash = ( url ) => new URL( url, window.location.href ).href.replace( /#.*/, '' );
let pageUrl = withoutHash( '' );
const listeners = new Set();

/**
 * Updates the apps that follow the navigation: those with a router region, or with `useNavigation()`.
 *
 * Apps in a router region from PHP are a part of that region.
 *
 * @param {string}              url
 * @param {Map<string, Object>} payloads What `readPage()` returned.
 */
export function showPage( url, payloads ) {
	const REGION = '[data-wp-router-region]';
	for ( const [ container, app ] of apps ) {
		const payload = payloads.get( container.prefix );
		if ( payload && ! container.parentNode.closest( REGION ) && ( app.navigators || container.querySelector( REGION ) ) ) {
			app.show( payload );
		}
	}
	pageUrl = withoutHash( url );
	flushSync( () => listeners.forEach( ( listener ) => listener() ) );
}

let router;
/** Everyone waits for the same promise, so that the last navigation is also the last one for the router. */
const loadRouter = () => ( router ??= importModule( '@wordpress/interactivity-router' ).catch( () => null ) );
const canNavigate = ( url ) => ! isEditor && ! apps.has( document ) && new URL( url, window.location.href ).origin === window.location.origin;

/** Opens a page without loading it as a new document, if that is possible. */
async function navigate( url, options ) {
	if ( isEditor ) {
		return;
	}
	const { actions } = ( canNavigate( url ) && ( await loadRouter() ) ) || {};
	if ( ! actions ) {
		window.location.assign( url );
		return new Promise( () => {} ); // The page ends here.
	}
	await actions.navigate( url, options );
}

/** Lets a page load before someone opens it. */
async function prefetch( url ) {
	if ( canNavigate( url ) ) {
		await ( await loadRouter() )?.actions.prefetch( url );
	}
}

/**
 * Lets a client component go to another page. Its app shows what the server renders there, and keeps its state.
 *
 * @return {{url: string, isPending: boolean, navigate: Function, prefetch: Function}} The address of the page, without
 *         its hash, and whether a navigation that this component started is not ready yet.
 */
export function useNavigation() {
	const app = useContext( AppContext );
	useEffect( () => {
		// In the editor, there is no app, and nowhere to go.
		if ( ! app ) {
			return;
		}
		app.navigators++;
		return () => void app.navigators--;
	}, [ app ] );
	const url = useSyncExternalStore(
		subscribe,
		() => pageUrl,
		() => app?.url ?? pageUrl
	);
	const [ isPending, startNavigation ] = useTransition();
	const go = useCallback( ( href, options ) => startNavigation( () => navigate( href, options ) ), [ startNavigation ] );
	return { url, isPending, navigate: go, prefetch };
}

function subscribe( listener ) {
	listeners.add( listener );
	return () => listeners.delete( listener );
}

/** Connects the forms and buttons of client components to a server function. */
export const reference = ( id ) =>
	// The function is the same for all apps on the page, so the one that the user just used is the best guess.
	createServerReference( id, ( ...call ) => ( isEditor ? Promise.resolve() : ( appOf( window.event?.target ?? document.activeElement )?.payload ?? createPayload( read( () => {} ) ) ).callServer( ...call ) ) );

/**
 * Renders the server components of an app again, for example after something changed.
 *
 * @param {Element} element Any element in the app. Without one, all apps on the page are updated.
 */
export const refresh = ( element ) => ( element ? appOf( element )?.payload.refresh() : Promise.all( [ ...apps.values() ].map( ( { payload } ) => payload.refresh() ) ) );
