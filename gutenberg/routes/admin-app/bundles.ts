import type { ComponentType } from 'react';

export interface BundleScriptEntry {
	id: string;
	src: string;
	before?: string;
	after?: string;
}

/**
 * Registry and on-demand script loader for split admin-app screen chunks.
 */
const registry = new Map< string, ComponentType< any > >();
const pending = new Map< string, Promise< ComponentType< any > > >();
const resolvers = new Map<
	string,
	( component: ComponentType< any > ) => void
>();
const listeners = new Set< () => void >();
const loadedScripts = new Map< string, Promise< void > >();
let idleScheduled = false;

/**
 * Adds what a script has. That is the component of a screen, or the components of the overlays.
 *
 * @param name   The name of the script.
 * @param bundle What it has.
 */
export function registerBundle( name: string, bundle: unknown ) {
	const component = bundle as ComponentType< any >;
	registry.set( name, component );
	resolvers.get( name )?.( component );
	resolvers.delete( name );
	listeners.forEach( ( fn ) => fn() );
}

export function getRegisteredBundle( name: string ) {
	return registry.get( name );
}

export function subscribeBundles( listener: () => void ) {
	listeners.add( listener );
	return () => void listeners.delete( listener );
}

function getBundleEntries(): Record<
	string,
	( string | BundleScriptEntry )[]
> {
	return ( window as any ).wpAdminAppBundles ?? {};
}

function runInline( code?: string ) {
	if ( ! code ) {
		return;
	}
	const el = document.createElement( 'script' );
	el.textContent = code;
	document.head.append( el );
}

function isScriptLoaded( item: BundleScriptEntry ): boolean {
	return Boolean(
		loadedScripts.has( item.id ) ||
		document.getElementById( `${ item.id }-js` ) ||
		document.querySelector( `script[src="${ item.src }"]` )
	);
}

function injectEntry( entry: string | BundleScriptEntry ): Promise< void > {
	const item: BundleScriptEntry =
		typeof entry === 'string' ? { id: entry, src: entry } : entry;
	const inflight = loadedScripts.get( item.id );
	if ( inflight ) {
		return inflight;
	}
	if ( isScriptLoaded( item ) ) {
		const done = Promise.resolve();
		loadedScripts.set( item.id, done );
		return done;
	}
	const promise = new Promise< void >( ( resolve, reject ) => {
		runInline( item.before );
		const el = document.createElement( 'script' );
		el.id = `${ item.id }-js`;
		el.src = item.src;
		el.async = false;
		el.onload = () => {
			runInline( item.after );
			resolve();
		};
		el.onerror = () => {
			// The next click tries it again.
			el.remove();
			loadedScripts.delete( item.id );
			reject( new Error( `Failed to load ${ item.src }` ) );
		};
		document.head.append( el );
	} );
	loadedScripts.set( item.id, promise );
	return promise;
}

export function loadBundle( name: string ): Promise< ComponentType< any > > {
	const existing = registry.get( name );
	if ( existing ) {
		return Promise.resolve( existing );
	}
	const inflight = pending.get( name );
	if ( inflight ) {
		return inflight;
	}
	const entries = getBundleEntries()[ name ] ?? [];
	const promise = ( async () => {
		// Scripts with `async = false` download in parallel and run in insertion order.
		await Promise.all( entries.map( injectEntry ) );
		const loaded = registry.get( name );
		if ( loaded ) {
			return loaded;
		}
		return await new Promise< ComponentType< any > >( ( resolve ) => {
			resolvers.set( name, resolve );
		} );
	} )();
	pending.set( name, promise );
	promise.catch( () => pending.delete( name ) );
	return promise;
}

function scheduleIdle( fn: () => void ) {
	if ( typeof window.requestIdleCallback === 'function' ) {
		window.requestIdleCallback( fn );
	} else {
		window.setTimeout( fn, 200 );
	}
}

/**
 * Loads and runs the scripts of `posts`, `list` and `overlays` ahead in quiet
 * moments after the current screen has shown, one script per idle callback, so
 * the first click stays fast without blocking the first screen.
 * Skipped when the user asked the browser to save data.
 */
export function scheduleIdleBundles() {
	if ( idleScheduled ) {
		return;
	}
	const connection = ( navigator as any ).connection;
	if ( connection?.saveData ) {
		return;
	}
	const bundles = getBundleEntries();
	const queue: BundleScriptEntry[] = [];
	const seen = new Set< string >();
	for ( const name of [ 'posts', 'list', 'overlays' ] ) {
		if ( registry.has( name ) ) {
			continue;
		}
		for ( const raw of bundles[ name ] ?? [] ) {
			const item: BundleScriptEntry =
				typeof raw === 'string' ? { id: raw, src: raw } : raw;
			if ( ! seen.has( item.id ) && ! isScriptLoaded( item ) ) {
				seen.add( item.id );
				queue.push( item );
			}
		}
	}
	if ( ! queue.length ) {
		return;
	}
	idleScheduled = true;

	const step = () => {
		const next = queue.shift();
		if ( ! next ) {
			return;
		}
		void injectEntry( next )
			.catch( () => {} )
			.finally( () => {
				if ( queue.length ) {
					scheduleIdle( step );
				}
			} );
	};

	const start = () => scheduleIdle( step );
	if ( document.readyState === 'complete' ) {
		start();
	} else {
		window.addEventListener( 'load', start, { once: true } );
	}
}

/**
 * Predicts which split bundle a given admin path needs, and starts loading it.
 *
 * @param path Admin path such as `/wp-admin/edit.php`.
 */
export function preloadBundleForPath( path: string ) {
	const file = path.split( '?' )[ 0 ].split( '/' ).pop() ?? '';
	if ( file === 'edit.php' ) {
		void loadBundle( 'posts' );
	} else if (
		[
			'users.php',
			'plugins.php',
			'edit-comments.php',
			'edit-tags.php',
			'link-manager.php',
		].includes( file )
	) {
		void loadBundle( 'list' );
	} else if (
		! [
			'options-general.php',
			'options-writing.php',
			'options-reading.php',
			'options-discussion.php',
			'options-media.php',
			'options-permalink.php',
			'options-privacy.php',
			'profile.php',
			'user-edit.php',
			'user-new.php',
		].includes( file )
	) {
		void loadBundle( 'more' );
	}
}
