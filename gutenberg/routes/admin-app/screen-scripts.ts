import { getPageData } from './page';

/**
 * The scripts of a screen, in the order of its document. The app shows the screen in
 * between, and its content can have scripts, too.
 */
export interface ScreenScripts {
	before: HTMLScriptElement[];
	after: HTMLScriptElement[];
	/** Whether the page has what its modules import. A page can not add to its import map. */
	canImport: boolean;
}

/** What decides which scripts run when one screen replaces another. */
export interface ScriptScreen {
	/** The file of the admin, such as `/users.php`. */
	file: string;
	/**
	 * Whether the app draws the whole screen. Scripts work with the markup of the
	 * others, which is new each time.
	 */
	isDrawn: boolean;
	scripts: ScreenScripts;
}

declare global {
	interface Window {
		/** From `admin-app-listeners.js` in core. */
		wpAdminAppListeners?: {
			/** Checks whether a script did nothing with the page while it ran. */
			isLibrary: ( script: HTMLScriptElement ) => boolean;
			/** Checks whether a script can run again. */
			canRepeat: ( script: HTMLScriptElement ) => boolean;
			/** Removes the listeners that scripts have on the whole page. */
			release: (
				isDone: ( script: HTMLScriptElement ) => boolean
			) => void;
			/** Calls the listeners that wait for the page to load. */
			start: () => void;
		};
		/** From `wp_print_command_palette_loader()` in core. The palette comes after the page. */
		wpCommandPalette?: {
			/** Resolves when the palette is there. */
			ready: Promise< void >;
			/** Its scripts that run now. */
			loading?: Promise< void >;
			/** The scripts of the screen that run now. Those of the palette wait for them. */
			screenScripts?: Promise< void >;
			/** Runs its scripts that the page does not have, if it has started. */
			update: () => void;
		};
	}
}

/** The inline script of `admin-header.php` that sets `pagenow`. */
export const GLOBALS_SCRIPT =
	/^\s*Object\.assign\(\s*window,\s*(\{.*"pagenow".*\})\s*\);/;

/** The scripts that only matter to a page load, or that the app handles. */
const HANDLED_ID =
	/^(utils-js-extra|wp-core-commands-js-after|wp-react-.*|wp-admin-app-.*)$/;

/**
 * The same for those without an ID: the one that keeps early clicks for React, the one
 * that cleans up the URL, and the one of core that makes a later page load faster.
 */
const HANDLED_CODE =
	/\b__wpReactFailed\b|'wp-admin-canonical'|^\/\/# sourceURL=wp_prefetch_admin_assets$/m;

/**
 * The files of WordPress that work with the markup of a screen. The others are libraries, or
 * follow the screen on their own.
 */
const CONTENT_FILE =
	/\/wp-admin\/js\/(?!common|svg-painter|admin-notifications)|\/(plupload\/handlers|media-grid)(\.min)?\.js/;

/** The packages of WordPress, and what they need, and jQuery. The app adds its own script to that one. */
const LIBRARY_FILE = /\/wp-includes\/js\/(dist\/|jquery\/jquery(\.min)?\.js)/;

/** The scripts in the markup of a screen that have not run. */
const CONTENT_SCRIPTS = '.admin-app__server-html script:not([data-ran])';

/** How many different screens it takes to know which scripts all screens have. */
const MIN_FILES = 3;
const MAX_FILES = 8;

type Files = [ file: string, scripts: string[] ][];

/** The scripts of the files that opened last, across page loads. */
let knownFiles: Files | undefined;

/** The inline scripts without an ID that ran, without their strings and numbers. */
const ranCode = new Set< string >();

/** The scripts in the page that declare something for all scripts, and ran. */
const declaredCode = new Set< string >();

/** The files of plugins that already ran for a screen that is gone. */
const spentFiles = new Set< string >();

const isCode = ( { type }: HTMLScriptElement ) =>
	! type || type === 'module' || type.endsWith( '/javascript' );

const isCoreFile = ( { src }: HTMLScriptElement ) =>
	/\/wp-(admin|includes)\//.test( src );

const isModule = ( script: HTMLScriptElement ) => script.type === 'module';

/**
 * Returns the code of a script without its strings and numbers. Many plugins print the
 * same script on every screen, with the URL of the page in it.
 *
 * @param script The script.
 */
const getCode = ( script: HTMLScriptElement ) =>
	( script.textContent ?? '' )
		.replace( /"(?:[^"\\\n]|\\.)*"|'(?:[^'\\\n]|\\.)*'/g, '""' )
		.replace( /\d+/g, '0' )
		.replace( /\s+/g, ' ' )
		.trim();

/**
 * Returns what a script is recognized by: its ID, or else its file or its code.
 *
 * @param script The script.
 */
const getKey = ( script: HTMLScriptElement ) =>
	script.id || script.src || getCode( script );

/**
 * Checks whether a script sets up a library of WordPress. The library stays on the page,
 * so that can only happen once. Lodash gives `_` back to Underscore, for example.
 *
 * @param script    The script.
 * @param script.id
 */
function isLibraryCode( script: HTMLScriptElement ) {
	const file = script.id.match(
		/^(.+-js)-(before|after|translations)$/
	)?.[ 1 ];
	const library = file && document.getElementById( file );
	return (
		library instanceof HTMLScriptElement && LIBRARY_FILE.test( library.src )
	);
}

/**
 * Returns the element of a file that ran on the page.
 *
 * @param script     The script.
 * @param script.id
 * @param script.src
 */
function getCurrent( { id, src }: HTMLScriptElement ) {
	const current = src && id && document.getElementById( id );
	return current instanceof HTMLScriptElement && current.src === src
		? current
		: undefined;
}

/**
 * Checks whether a file of a plugin only defines something, such as a jQuery plugin. The page
 * keeps that, so the file does not have to run again.
 *
 * @param script The script.
 */
function isLibraryFile( script: HTMLScriptElement ) {
	const current = getCurrent( script );
	return !! current && !! window.wpAdminAppListeners?.isLibrary( current );
}

/**
 * Checks whether a file of a plugin can run again: it is not known to fail then, and it left
 * nothing on the page that the app can not remove.
 *
 * @param script The script.
 */
function canRepeat( script: HTMLScriptElement ) {
	const current = getCurrent( script );
	return (
		!! current &&
		! getFailedFiles().includes( getFileName( script ) ) &&
		!! window.wpAdminAppListeners?.canRepeat( current )
	);
}

/** The files that failed when they ran again, such as with a constant that exists already. */
const FAILED_KEY = 'wpAdminAppFailedScripts';

const getFileName = ( { src }: HTMLScriptElement ) => src.split( '?' )[ 0 ];

function getFailedFiles(): string[] {
	try {
		return JSON.parse( sessionStorage.getItem( FAILED_KEY ) ?? '[]' );
	} catch {
		return [];
	}
}

/** The files of plugins that ran for a screen before, and run again now. */
const repeatedFiles = new Set< string >();

/**
 * Loads the page when a file fails that runs again, and never runs it again after that.
 *
 * @param event          The error.
 * @param event.filename
 */
function onScriptError( { filename }: ErrorEvent ) {
	if ( repeatedFiles.has( filename ) ) {
		try {
			sessionStorage.setItem(
				FAILED_KEY,
				JSON.stringify( [
					...getFailedFiles(),
					filename.split( '?' )[ 0 ],
				] )
			);
		} catch {
			// Without it, this could go on forever.
			return;
		}
		window.location.reload();
	}
}

function getImports( source: Document ): string[] {
	const map = source.querySelector( 'script[type="importmap"]' )?.textContent;
	return map ? Object.keys( JSON.parse( map ).imports ?? {} ) : [];
}

/**
 * Returns the scripts of a document that the app does not handle in another way.
 *
 * @param source The document.
 * @param app    The element with the app.
 * @return The scripts.
 */
export function getScripts( source: Document, app: Element ): ScreenScripts {
	const imports = new Set( getImports( document ) );
	const scripts: ScreenScripts = {
		before: [],
		after: [],
		canImport: getImports( source ).every( ( name ) =>
			imports.has( name )
		),
	};
	for ( const script of source.querySelectorAll( 'script' ) ) {
		const code = script.textContent ?? '';
		if (
			app.contains( script ) ||
			HANDLED_ID.test( script.id ) ||
			script.matches( '[type="importmap"], [type="speculationrules"]' ) ||
			( ! script.id &&
				! script.src &&
				( ! code.trim() ||
					! isCode( script ) ||
					HANDLED_CODE.test( code ) ||
					GLOBALS_SCRIPT.test( code ) ) )
		) {
			continue;
		}
		const isAfter =
			app.compareDocumentPosition( script ) ===
			Node.DOCUMENT_POSITION_FOLLOWING;
		scripts[ isAfter ? 'after' : 'before' ].push( script );
	}
	return scripts;
}

const getStorageKey = () =>
	`wpAdminAppScripts ${ getPageData()?.basePath ?? '' }`;

function getKnownFiles(): Files {
	if ( ! knownFiles ) {
		try {
			knownFiles = JSON.parse(
				localStorage.getItem( getStorageKey() ) ?? '[]'
			) as Files;
		} catch {
			knownFiles = [];
		}
	}
	return knownFiles;
}

/**
 * Remembers which scripts a screen has, to know those that all screens have.
 *
 * @param screen The screen.
 */
export function rememberScripts( screen: ScriptScreen ) {
	const { file, scripts } = screen;
	const keys = [ ...scripts.before, ...scripts.after ]
		.filter( ( script ) => ! isCoreFile( script ) )
		.map( getKey );
	knownFiles = [
		[ file, keys ] as Files[ number ],
		...getKnownFiles().filter( ( [ name ] ) => name !== file ),
	].slice( 0, MAX_FILES );
	try {
		localStorage.setItem( getStorageKey(), JSON.stringify( knownFiles ) );
	} catch {
		// The next page has to find out again.
	}
}

/**
 * Returns how many screens are missing to know which scripts all of them have, and the files
 * that are known already.
 */
export function getMissingScreens() {
	const files = getKnownFiles().map( ( [ file ] ) => file );
	return { count: Math.max( 0, MIN_FILES - files.length ), files };
}

/**
 * Checks whether a script works with the markup of its screen, so that it has to run
 * each time the screen opens. A script that all screens have does not.
 *
 * @param script The script.
 * @return Whether it does.
 */
function isContentScript( script: HTMLScriptElement ) {
	if ( isCoreFile( script ) ) {
		return CONTENT_FILE.test( script.src );
	}
	if ( isLibraryCode( script ) || isLibraryFile( script ) ) {
		return false;
	}
	const files = getKnownFiles();
	const key = getKey( script );
	return (
		files.length < MIN_FILES ||
		files.some( ( [ , scripts ] ) => ! scripts.includes( key ) )
	);
}

const isOnPage = ( script: HTMLScriptElement ) =>
	script.id
		? !! document.getElementById( script.id )
		: ranCode.has( getKey( script ) );

/**
 * Finds the script that keeps a screen from opening on the page.
 *
 * That is a file of a plugin that would have to run again, which it may not expect, or a
 * module with an import that the page does not have.
 *
 * @param screen  The screen.
 * @param current The screen that the page is on.
 * @return The URL of the script, or undefined when the page can run all.
 */
export function findBlockingScript(
	screen: ScriptScreen,
	current: ScriptScreen
): string | undefined {
	const leaving = new Set(
		current.isDrawn
			? []
			: [ ...current.scripts.before, ...current.scripts.after ].map(
					getKey
				)
	);
	return [ ...screen.scripts.before, ...screen.scripts.after ].find(
		( script ) => {
			if ( ! script.src || isCoreFile( script ) ) {
				return false;
			}
			if ( spentFiles.has( getKey( script ) ) ) {
				return true;
			}
			if ( ! isOnPage( script ) ) {
				return isModule( script ) && ! screen.scripts.canImport;
			}
			// A screen that the app draws has no markup for it, so it does not have to
			// run again. It only can't stay when it goes away with the current screen.
			return (
				! ( screen.isDrawn && ! leaving.has( getKey( script ) ) ) &&
				isContentScript( script ) &&
				! canRepeat( script )
			);
		}
	)?.src;
}

/**
 * Loads the files of a screen that the page does not have, without running them.
 *
 * @param scripts        The scripts.
 * @param scripts.before
 * @param scripts.after
 */
export async function preloadScripts( { before, after }: ScreenScripts ) {
	await Promise.all(
		[ ...before, ...after ]
			.filter( ( script ) => script.src && ! isOnPage( script ) )
			.map(
				( { src, type, crossOrigin } ) =>
					new Promise< void >( ( resolve ) => {
						const link = document.createElement( 'link' );
						link.rel =
							type === 'module' ? 'modulepreload' : 'preload';
						link.as = 'script';
						link.crossOrigin = crossOrigin;
						link.href = src;
						link.onload = link.onerror = () => {
							link.remove();
							resolve();
						};
						document.head.append( link );
					} )
			)
	);
}

/**
 * Checks whether a script in the page declares constants, variables or classes that all
 * scripts can read. Unlike with `var`, it would fail when it runs again.
 *
 * @param script The script.
 */
const declaresNames = ( script: HTMLScriptElement ) =>
	! script.src &&
	isCode( script ) &&
	! isModule( script ) &&
	/(^|[;}])\s*(const|let|class)\s/m.test( script.textContent ?? '' );

// A script that was parsed does not run, but its copy does.
function copyScript( script: HTMLScriptElement ) {
	const copy = document.createElement( 'script' );
	for ( const { name, value } of Array.from( script.attributes ) ) {
		copy.setAttribute( name, value );
	}
	copy.textContent = script.textContent;
	copy.async = false;
	if ( declaresNames( script ) ) {
		const key = getKey( script );
		if ( declaredCode.has( key ) ) {
			// A constant can only exist once, so this one is only in the block.
			copy.textContent = `{\n${ script.textContent }\n}`;
		}
		declaredCode.add( key );
	}
	return copy;
}

/**
 * Removes the scripts of a screen that the page leaves, with what they listen to on
 * the whole page. They run again when their screen opens the next time.
 *
 * @param screen The screen.
 * @param next   The one that opens. Between two that the app draws, scripts stay.
 */
export function releaseScripts( screen: ScriptScreen, next?: ScriptScreen ) {
	if ( screen.isDrawn && ( ! next || next.isDrawn ) ) {
		return;
	}
	const scripts = new Map(
		[ ...screen.scripts.before, ...screen.scripts.after ]
			.filter( isContentScript )
			.map( ( script ) => [ getKey( script ), script ] )
	);
	window.wpAdminAppListeners?.release(
		( script ) =>
			scripts.has( getKey( script ) ) ||
			// It was in the markup of the screen.
			( ! script.isConnected && ! script.src )
	);
	for ( const [ key, script ] of scripts ) {
		const isFile = script.src && ! isCoreFile( script );
		if ( isFile && ! canRepeat( script ) ) {
			spentFiles.add( key );
		} else if ( script.id ) {
			if ( isFile ) {
				repeatedFiles.add( script.src );
			}
			document.getElementById( script.id )?.remove();
		} else {
			ranCode.delete( key );
		}
	}
}

const rememberDeclarations = ( script: HTMLScriptElement ) =>
	declaresNames( script ) && declaredCode.add( getKey( script ) );

/**
 * Remembers the scripts that ran when the page loaded.
 *
 * @param scripts        The scripts of the page.
 * @param scripts.before
 * @param scripts.after
 */
export function rememberPageScripts( { before, after }: ScreenScripts ) {
	document
		.querySelectorAll< HTMLScriptElement >( CONTENT_SCRIPTS )
		.forEach( ( script ) => {
			script.dataset.ran = '';
			rememberDeclarations( script );
		} );
	[ ...before, ...after ].forEach( rememberDeclarations );
	[ ...before, ...after ]
		.filter( ( { id } ) => ! id )
		.forEach( ( script ) => ranCode.add( getKey( script ) ) );
}

/**
 * Runs the scripts of a screen that the page does not have, in their order.
 *
 * @param screen   The screen, which the page shows by now.
 * @param isActual Tells whether the page still shows it.
 */
export function runScripts( screen: ScriptScreen, isActual: () => boolean ) {
	const palette = window.wpCommandPalette;
	const running = runScreenScripts( screen, isActual, palette?.loading );
	if ( palette ) {
		// Both can have the same script, and it must only run once.
		palette.screenScripts = running;
	}
	return running;
}

async function runScreenScripts(
	screen: ScriptScreen,
	isActual: () => boolean,
	previous?: Promise< void >
) {
	// An error later, such as after a click, has another reason.
	window.addEventListener( 'error', onScriptError );
	try {
		await runInOrder( screen, isActual, previous );
	} finally {
		window.removeEventListener( 'error', onScriptError );
	}
}

async function runInOrder(
	screen: ScriptScreen,
	isActual: () => boolean,
	previous?: Promise< void >
) {
	const { scripts } = screen;
	// The router changes the URL right after it shows the screen.
	await previous;
	// For `common.js`, which all screens have.
	( window as any ).jQuery?.( document ).trigger( 'wp-admin-app-screen' );

	// Files load at the same time and run in their order. Code in the page runs right
	// away, so it waits for the files before it. The data of `wp_localize_script()`
	// does not need them.
	let files: Promise< void >[] = [];
	const run = async (
		script: HTMLScriptElement,
		insert: ( copy: HTMLScriptElement ) => void
	) => {
		if ( ! script.src && ! script.id.endsWith( '-js-extra' ) ) {
			await Promise.all( files );
			files = [];
			if ( ! isActual() ) {
				return;
			}
		}
		const copy = copyScript( script );
		if ( script.src ) {
			files.push(
				new Promise( ( resolve ) => {
					copy.addEventListener( 'load', () => resolve() );
					copy.addEventListener( 'error', () => resolve() );
				} )
			);
		}
		insert( copy );
	};

	const runAll = async ( all: HTMLScriptElement[] ) => {
		for ( const script of all ) {
			if ( ! isActual() ) {
				return;
			}
			const current = script.id
				? document.getElementById( script.id )
				: null;
			if ( ! isOnPage( script ) ) {
				// Without it, the module of WordPress would only fail.
				if ( isModule( script ) && ! scripts.canImport ) {
					continue;
				}
				if ( ! script.id ) {
					ranCode.add( getKey( script ) );
				}
				await run( script, ( copy ) => document.body.append( copy ) );
			} else if (
				current &&
				current.textContent !== script.textContent &&
				// The data for this screen, such as of `wp_localize_script()`, or other
				// code with the same ID.
				( script.id.endsWith( '-js-extra' ) ||
					! isCode( script ) ||
					( getCode( current as HTMLScriptElement ) !==
						getCode( script ) &&
						! script.textContent!.includes( '.noConflict(' ) ) )
			) {
				await run( script, ( copy ) => current.replaceWith( copy ) );
			}
		}
	};

	await runAll( scripts.before );
	// These run in their place, because some look for what is around them.
	for ( const script of document.querySelectorAll< HTMLScriptElement >(
		CONTENT_SCRIPTS
	) ) {
		if ( isCode( script ) && isActual() ) {
			await run( script, ( copy ) => {
				copy.dataset.ran = '';
				script.replaceWith( copy );
			} );
		}
	}
	await runAll( scripts.after );
	await Promise.all( files );
	if ( isActual() ) {
		window.wpAdminAppListeners?.start();
	}
}
