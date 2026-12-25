import type { ComponentType } from 'react';
import type { AppData } from './router';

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
const listeners = new Set< () => void >();
const loadedScripts = new Map< string, Promise< void > >();
const preloadedScripts = new Map< string, HTMLLinkElement >();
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
	listeners.forEach( ( fn ) => fn() );
}

/**
 * Returns the name of the bundle with a screen that only exists in the app.
 *
 * @param slug The slug from `wp_register_admin_app_page()`.
 */
export function getPageBundle( slug: string ) {
	const name = `page-${ slug }`;
	return registry.has( name ) || getBundles()[ name ] ? name : 'more';
}

/** What a screen can have whose component is in the bundle `more`. */
const MORE_PARTS = [
	'dashboard',
	'request',
	'options',
	'directory',
	'themes',
	'tool',
	'media',
];

/**
 * Returns the name of the bundle with the component of a screen.
 *
 * @param data What PHP knows about the screen.
 * @return The name, or undefined when the app has the component already.
 */
export function getScreenBundle( data: AppData ) {
	const { page, posts, post, error } = data;
	if ( error ) {
		return undefined;
	}
	if ( posts ) {
		return 'posts';
	}
	if ( post ) {
		return 'post-form';
	}
	if ( page ) {
		return getPageBundle( page );
	}
	const parts = data.screen as unknown as Record< string, unknown >;
	if ( MORE_PARTS.some( ( part ) => parts[ part ] ) ) {
		return 'more';
	}
	if ( parts.file === 'term.php' && parts.parent ) {
		return 'terms';
	}
	return parts.list ? 'list' : undefined;
}

export function getRegisteredBundle( name: string ) {
	return registry.get( name );
}

export function subscribeBundles( listener: () => void ) {
	listeners.add( listener );
	return () => void listeners.delete( listener );
}

/** What PHP prints. A script that another bundle describes is only an ID, because its translations are long. */
const getBundles = (): Record< string, ( string | BundleScriptEntry )[] > =>
	( window as any ).wpAdminAppBundles ?? {};

function getBundleEntries( name: string ): BundleScriptEntry[] {
	const all = Object.values( getBundles() ).flat();
	return ( getBundles()[ name ] ?? [] ).flatMap( ( entry ) =>
		typeof entry === 'string'
			? all.filter(
					( other ): other is BundleScriptEntry =>
						typeof other !== 'string' && other.id === entry
				)
			: entry
	);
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

function preloadEntry( item: BundleScriptEntry ) {
	if ( preloadedScripts.has( item.src ) || isScriptLoaded( item ) ) {
		return;
	}
	const link = document.createElement( 'link' );
	link.rel = 'preload';
	link.setAttribute( 'as', 'script' );
	link.href = item.src;
	preloadedScripts.set( item.src, link );
	document.head.append( link );
}

function injectEntry( item: BundleScriptEntry ): Promise< void > {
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
			preloadedScripts.get( item.src )?.remove();
			preloadedScripts.delete( item.src );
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
	const entries = getBundleEntries( name );
	const promise = ( async () => {
		// Preload all scripts in parallel, then run each one in dependency order so its
		// inline `before` code (translations, `wp_add_inline_script( ..., 'before' )`) runs
		// only after every script it depends on and its `after` code have finished.
		if ( entries.length ) {
			entries.forEach( preloadEntry );
			for ( const item of entries ) {
				await injectEntry( item );
			}
		}
		if (
			! registry.get( name ) &&
			! ( entries.length && document.readyState === 'complete' )
		) {
			// It is in the page, and has not run yet.
			await new Promise< unknown >( ( resolve ) => {
				subscribeBundles( () => registry.get( name ) && resolve( 0 ) );
				if ( document.readyState === 'complete' ) {
					window.setTimeout( resolve, 5000 );
				} else {
					window.addEventListener( 'load', resolve );
				}
			} );
		}
		const loaded = registry.get( name );
		if ( ! loaded ) {
			throw new Error( `The script of ${ name } does not work` );
		}
		return loaded;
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
	const queue: BundleScriptEntry[] = [];
	const seen = new Set< string >();
	const names = [
		...( document.querySelector( '.admin-app__content' )
			? [ 'forms' ]
			: [] ),
		'posts',
		'list',
		'overlays',
	];
	for ( const name of names ) {
		if ( registry.has( name ) ) {
			continue;
		}
		for ( const item of getBundleEntries( name ) ) {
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

/** The slugs of the screens that have the address of a file. */
const PAGES: Record< string, string > = {
	'font-library.php': 'fonts',
	'options-connectors.php': 'connectors',
};

/**
 * Predicts which split bundle a given admin path needs, and starts loading it.
 *
 * @param path Admin path such as `/wp-admin/edit.php`.
 */
export function preloadBundleForPath( path: string ) {
	const [ pathname, query ] = path.split( '?' );
	const file = pathname.split( '/' ).pop() ?? '';
	const page = PAGES[ file ] ?? new URLSearchParams( query ).get( 'page' );
	if ( page ) {
		loadBundle( getPageBundle( page ) ).catch( () => {} );
	} else if ( file === 'edit.php' ) {
		loadBundle( 'posts' ).catch( () => {} );
	} else if (
		[
			'users.php',
			'plugins.php',
			'edit-comments.php',
			'edit-tags.php',
			'link-manager.php',
		].includes( file )
	) {
		loadBundle( 'list' ).catch( () => {} );
	} else if ( file === 'term.php' ) {
		loadBundle( 'terms' ).catch( () => {} );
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
		loadBundle( 'more' ).catch( () => {} );
	}
}
