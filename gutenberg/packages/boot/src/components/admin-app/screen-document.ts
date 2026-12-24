import { morphChildren, type ServerElements } from './morph';

/** What the document of an admin screen has. */
export interface ScreenDocument {
	/** The data that the screen prints for its route. */
	data: unknown;
	/** The admin notices, and what else is above the screen's heading. */
	notices: HTMLElement;
	/** The markup of the screen, for a screen that the server renders. */
	content?: HTMLElement;
	/** The panels with the screen options and the help, and the links to them. */
	meta: Element[];
	/** The IDs of the stylesheets. */
	styles: Set< string >;
	/** The IDs of the scripts, or their code for the ones without an ID. */
	scripts: Set< string >;
	bodyClasses: string[];
	/** Such as `pagenow` and `typenow`. */
	globals: Record< string, unknown >;
	/** The IDs of the elements that plugins print outside the content. */
	looseIds: string[];
	/** Not there for the page itself, which has nothing to update. */
	document?: Document;
}

declare global {
	interface Window {
		/** What the server printed, before scripts changed it. */
		wpAdminAppPage?: {
			bodyClass?: string;
			looseIds?: string[];
			/** The elements of the admin menu and the toolbar. */
			elements?: ServerElements;
		};
		userSettings?: { time?: string };
		/** From `admin-app-listeners.js` in core. */
		wpAdminAppListeners?: {
			/** Removes the listeners that scripts have on the whole page. */
			release: (
				isDone: ( script: HTMLScriptElement ) => boolean
			) => void;
			/** Calls the listeners that wait for the page to load. */
			start: () => void;
		};
	}
}

const SCREEN_ID = 'wp-admin-app-screen';

/** What is next to the content of a screen, and not a part of it. */
const NO_CONTENT =
	'#screen-meta, #screen-meta-links, .boot-layout-container, .clear, .wp-admin-app-content';
const META = '#wpbody-content > :is(#screen-meta, #screen-meta-links)';
const STYLES = 'link[rel="stylesheet"][id], style[id]';

/** The parents that plugins print elements into, from hooks such as `admin_footer`. */
const LOOSE_PARENTS = [ 'body', '#wpwrap' ];

/** The body classes that the browser sets, or the user, such as a folded menu. */
const BROWSER_CLASSES = [
	'js',
	'no-js',
	'customize-support',
	'no-customize-support',
	'folded',
	'auto-fold',
	'sticky-menu',
];

/** The inline script of `admin-header.php` that sets `pagenow`. */
const GLOBALS_SCRIPT =
	/^\s*Object\.assign\(\s*window,\s*(\{.*"pagenow".*\})\s*\);/;

/** The inline scripts that only matter to a page load, or that the app handles. */
const HANDLED_SCRIPTS =
	/^(utils-js-extra|wp-api-fetch-js-after|admin-app-.*|wp-admin-app-.*)$/;

/**
 * Parses the HTML of an admin screen.
 *
 * Without the `expect` links, which hold back the first paint of a page: WebKit
 * crashes when it parses one outside of a page.
 *
 * @param html The HTML.
 * @return The document.
 */
export function parseScreen( html: string ): Document {
	return new DOMParser().parseFromString(
		html.replace( /<link\b[^>]*\brel=["']?expect\b[^>]*>/gi, '' ),
		'text/html'
	);
}

/**
 * Takes the notices out of a document, to show them in the app.
 *
 * They are above the screen's heading, or below it once `common.js` moved them.
 * The marker that scripts add new notices after moves with them.
 *
 * @param source The document.
 * @return An element with the notices.
 */
function takeNotices( source: Document ): HTMLElement {
	const notices = document.createElement( 'div' );
	const wrap = source.querySelector( '#wpbody-content > .wrap' );
	const marker = wrap?.querySelector( ':scope > .wp-header-end' );
	if ( marker ) {
		notices.append( marker );
	}
	let element = wrap?.previousElementSibling;
	while ( element ) {
		const previous = element.previousElementSibling;
		if ( ! element.matches( NO_CONTENT ) ) {
			notices.insertBefore(
				element,
				marker ? marker.nextSibling : notices.firstChild
			);
		}
		element = previous;
	}
	wrap?.querySelectorAll( ':scope > :is(.notice, .updated, .error)' ).forEach(
		( notice ) => notices.append( notice )
	);
	return notices;
}

/**
 * Takes the markup of a screen out of its document. Scripts find it on the page,
 * where it stays hidden, except for what the app shows of it.
 *
 * @param source The document.
 * @return An element with the markup.
 */
function takeContent( source: Document ): HTMLElement {
	const content = document.createElement( 'div' );
	content.className = 'wp-admin-app-content';
	const body = source.getElementById( 'wpbody-content' );
	content.append(
		...Array.from( body?.children ?? [] ).filter(
			( element ) => ! element.matches( NO_CONTENT )
		)
	);
	if ( source === document ) {
		body?.prepend( content );
	}
	return content;
}

/** The panels whose controls work. */
const readyMeta = new WeakSet< Element[] >();

/**
 * Puts the screen options and the help of a screen on the page. They keep their
 * elements, because scripts have listeners on them.
 *
 * @param screen The screen.
 */
function placeMeta( screen: ScreenDocument ) {
	const { meta, document: source } = screen;
	const old = document.querySelectorAll( META );
	if ( old[ 0 ] !== meta[ 0 ] ) {
		old.forEach( ( element ) => element.remove() );
		document.getElementById( 'wpbody-content' )?.prepend( ...meta );
	}
	if ( source && ! readyMeta.has( meta ) ) {
		readyMeta.add( meta );
		const { screenMeta, columns } = window as any;
		screenMeta?.init();
		columns?.init();
	}
}

/**
 * Puts the markup of a screen on the page, in place of the one before.
 *
 * @param screen The screen.
 */
export function placeContent( screen: ScreenDocument ) {
	const { content } = screen;
	const parent = document.getElementById( 'wpbody-content' );
	parent
		?.querySelectorAll( ':scope > .wp-admin-app-content' )
		.forEach( ( element ) => element !== content && element.remove() );
	if ( content && ! content.isConnected ) {
		// Until the app shows the new screen, it still has elements of the old one with
		// the same IDs. Scripts find the first element with an ID.
		parent?.prepend( content );
	}
	placeMeta( screen );
}

function getGlobals( source: Document ): Record< string, unknown > {
	for ( const script of source.head.querySelectorAll( 'script' ) ) {
		const json = script.textContent?.match( GLOBALS_SCRIPT )?.[ 1 ];
		if ( json ) {
			return JSON.parse( json );
		}
	}
	return {};
}

function getLooseElements( source: Document ): Element[] {
	return LOOSE_PARENTS.flatMap( ( parent ) =>
		Array.from(
			source.querySelectorAll(
				`${ parent } > [id]:not(#wpwrap, #adminmenumain, #wpcontent, #wpfooter, script, style, link)`
			)
		)
	);
}

/**
 * Reads the document of an admin screen.
 *
 * @param source The document. The page itself by default.
 * @return What the document has, or undefined when the app does not show it.
 */
export function readScreen(
	source: Document = document
): ScreenDocument | undefined {
	const json = source.getElementById( SCREEN_ID )?.textContent;
	if ( ! json ) {
		return undefined;
	}

	const isPage = source === document;
	const page = isPage ? window.wpAdminAppPage : undefined;
	const data = JSON.parse( json );
	const notices = takeNotices( source );
	return {
		data,
		notices,
		content: data.file ? takeContent( source ) : undefined,
		meta: Array.from( source.querySelectorAll( META ) ),
		styles: new Set(
			Array.from( source.querySelectorAll( STYLES ), ( { id } ) => id )
		),
		scripts: new Set(
			Array.from( source.querySelectorAll( 'script' ), getScriptKey )
		),
		bodyClasses: ( page?.bodyClass ?? source.body.className )
			.split( /\s+/ )
			.filter( ( name ) => name && ! BROWSER_CLASSES.includes( name ) ),
		globals: getGlobals( source ),
		looseIds:
			page?.looseIds ??
			getLooseElements( source ).map( ( { id } ) => id ),
		document: isPage ? undefined : source,
	};
}

/**
 * Returns the REST responses that a document preloads.
 *
 * @param source The document.
 * @return The responses, for `createPreloadingMiddleware()`.
 */
export function getPreloads( source: Document ): Record< string, unknown >[] {
	const script =
		source.getElementById( 'wp-api-fetch-js-after' )?.textContent ?? '';
	return Array.from(
		script.matchAll( /createPreloadingMiddleware\( (.*) \) \);?$/gm ),
		( [ , json ] ) => JSON.parse( json )
	);
}

/**
 * Keeps the time of the user settings. Otherwise the server ignores the settings
 * that scripts change after it, such as a folded menu, because it only accepts
 * them from pages that are newer than the last change.
 *
 * @param source The document of an admin screen.
 */
export function updateSettingsTime( source: Document ) {
	const time = source
		.getElementById( 'utils-js-extra' )
		?.textContent?.match( /"time":"(\d+)"/ )?.[ 1 ];
	if ( time && window.userSettings ) {
		window.userSettings.time = time;
	}
}

function isCode( { type }: HTMLScriptElement ) {
	return ! type || type === 'module' || type.endsWith( '/javascript' );
}

/**
 * Returns the code of a script without its strings and numbers. Many plugins
 * print the same script on every screen, with the URL of the page in it.
 *
 * @param script The script.
 * @return The code.
 */
function getShape( script: HTMLScriptElement ) {
	return ( script.textContent ?? '' )
		.replace( /"(?:[^"\\\n]|\\.)*"|'(?:[^'\\\n]|\\.)*'/g, '""' )
		.replace( /\d+/g, '0' )
		.replace( /\s+/g, ' ' )
		.trim();
}

/**
 * The scripts of WordPress that work with the content of one screen, or of a few.
 * All others are libraries, or handle the events of elements that come later.
 */
const CONTENT_SCRIPTS =
	/^(accordion|admin-comments|admin-widgets|application-passwords|auth-app|comment|dashboard|image-edit|link|media-gallery|nav-menu|plugin-install|plupload-handlers|privacy-tools|site-health|site-icon|tags-box|theme|updates|user-profile|user-suggest|xfn)-js(-extra|-before|-after)?$/;

/** The files of the admin that opened so far, such as `/export.php`. */
const openedFiles = new Set< string >();

/** The opened files whose documents have each script. */
const scriptFiles = new Map< string, Set< string > >();

function getScriptKey( script: HTMLScriptElement ) {
	return script.id || getShape( script );
}

function isCoreFile( script: HTMLScriptElement ) {
	return /\/wp-(admin|includes)\//.test( script.src );
}

/**
 * Checks whether an inline script sets up a library of WordPress. One for lodash
 * gives `_` back to underscore, and would take it away when it runs again.
 *
 * @param script The script.
 * @return Whether it only runs once, like its library.
 */
function isLibrarySetup( script: HTMLScriptElement ) {
	const { id } = script;
	const library = document.getElementById(
		id.replace( /-(before|after)$/, '' )
	);
	return (
		library?.id !== id &&
		library instanceof HTMLScriptElement &&
		library.src.includes( '/wp-includes/js/dist/' )
	);
}

/**
 * Remembers which screens have a script.
 *
 * @param screen The document of a screen.
 * @param file   The file of the admin, such as `/export.php`.
 */
export function rememberScripts( screen: ScreenDocument, file: string ) {
	openedFiles.add( file );
	for ( const key of screen.scripts ) {
		const files = scriptFiles.get( key ) ?? new Set();
		scriptFiles.set( key, files.add( file ) );
	}
}

/**
 * Checks whether a script works with the content of a screen, so it has to run
 * each time that the screen opens. A script that all screens have does not.
 *
 * @param script The script.
 * @return Whether the script belongs to the content.
 */
function isContentScript( script: HTMLScriptElement ) {
	if ( isCoreFile( script ) || CONTENT_SCRIPTS.test( script.id ) ) {
		return CONTENT_SCRIPTS.test( script.id );
	}
	if ( isLibrarySetup( script ) ) {
		return false;
	}
	const files = scriptFiles.get( getScriptKey( script ) );
	return ! files || files.size < openedFiles.size;
}

/** The scripts that ran for the screen that opened last. */
let contentScripts = new Set< HTMLScriptElement >();

/**
 * Removes what the scripts of a screen listen to. They run again the next time.
 *
 * @param screen The document of a screen that is not on the page any more.
 */
export function releaseListeners( screen: ScreenDocument ) {
	window.wpAdminAppListeners?.release(
		( script ) =>
			! contentScripts.has( script ) &&
			screen.scripts.has( getScriptKey( script ) ) &&
			isContentScript( script )
	);
}

function getInlineScripts( source: Document ): HTMLScriptElement[] {
	return Array.from(
		source.querySelectorAll< HTMLScriptElement >(
			'script:not([src], [id])'
		)
	).filter( ( script ) => isCode( script ) && script.textContent?.trim() );
}

function getNewModules( source: Document ): HTMLScriptElement[] {
	return Array.from(
		source.querySelectorAll< HTMLScriptElement >(
			'script[type="module"][src]'
		)
	).filter( ( { id } ) => ! id || ! document.getElementById( id ) );
}

function getImports( source: Document ): string[] {
	const map = source.querySelector( 'script[type="importmap"]' )?.textContent;
	return map ? Object.keys( JSON.parse( map ).imports ?? {} ) : [];
}

/**
 * Checks whether the modules of a document can run on the page, which can not
 * add to its import map any more.
 *
 * @param source The document.
 * @return Whether the page has all their imports.
 */
function canImportModules( source: Document ) {
	const imports = new Set( getImports( document ) );
	return getImports( source ).every( ( name ) => imports.has( name ) );
}

/** Core prints it without an ID. It only makes a later page load faster. */
const PREFETCH_SCRIPT = /^\/\/# sourceURL=wp_prefetch_admin_assets$/m;

let knownShapes: Set< string > | undefined;

/** Remembers the inline scripts of the page. Call it when the app starts. */
export function rememberInlineScripts() {
	knownShapes = new Set( getInlineScripts( document ).map( getShape ) );
}

/**
 * Finds the script that keeps a screen from opening on the page.
 *
 * That is an inline script without an ID that the page has never run, because
 * there is no way to know what it does, or a module of a plugin with an import
 * that the page does not have.
 *
 * @param source The document of the screen.
 * @return A description of the script, or undefined when the page can run all.
 */
export function findUnknownScript( source: Document ): string | undefined {
	// With its content, all scripts of the screen find what they need.
	const hasContent = JSON.parse(
		source.getElementById( SCREEN_ID )?.textContent ?? '{}'
	).file;
	const inline = hasContent
		? undefined
		: getInlineScripts( source ).find(
				( script ) =>
					! GLOBALS_SCRIPT.test( script.textContent ?? '' ) &&
					! PREFETCH_SCRIPT.test( script.textContent ?? '' ) &&
					! knownShapes?.has( getShape( script ) )
			);
	if ( inline ) {
		return inline.textContent?.trim().replace( /\s+/g, ' ' ).slice( 0, 80 );
	}
	return canImportModules( source )
		? undefined
		: getNewModules( source ).find(
				( { src } ) => ! src.includes( '/wp-includes/' )
			)?.src;
}

// A script that was parsed does not run, but its copy does.
function copyElement( element: Element ): HTMLElement {
	const copy = document.createElement( element.localName );
	for ( const { name, value } of Array.from( element.attributes ) ) {
		copy.setAttribute( name, value );
	}
	copy.textContent = element.textContent;
	return copy;
}

function insert(
	element: HTMLElement,
	parent: HTMLElement,
	before: Node | null = null
): Promise< void > {
	return new Promise( ( resolve ) => {
		if ( element instanceof HTMLScriptElement ) {
			element.async = false;
		}
		const hasFile =
			element.hasAttribute( 'src' ) || element.localName === 'link';
		if ( hasFile ) {
			element.addEventListener( 'load', () => resolve() );
			element.addEventListener( 'error', () => resolve() );
		}
		parent.insertBefore( element, before );
		if ( ! hasFile ) {
			resolve();
		}
	} );
}

/**
 * Checks whether a script has the data of `wp_localize_script()` for this screen.
 *
 * @param script  The script.
 * @param current The same script on the page.
 * @return Whether the data is different.
 */
function isChangedData( script: HTMLScriptElement, current: Element ) {
	return (
		script.id.endsWith( '-js-extra' ) &&
		current.textContent !== script.textContent
	);
}

/** The last stylesheet of the server. The styles of scripts come after it. */
let lastStyle: Element | undefined;

/** The IDs of all stylesheets of the server that are on the page. */
const styleIds = new Set< string >();

const getFolder = ( { src }: HTMLScriptElement ) =>
	src.slice( 0, src.lastIndexOf( '/' ) );

/**
 * Checks whether a script file needs a new page to run again. The ones of plugins
 * may not expect to run twice on a page, and a module can not.
 *
 * @param script A script that is on the page.
 * @return Whether it has to run again, but can not.
 */
function needsNewPage( script: HTMLScriptElement ) {
	return (
		! isCoreFile( script ) &&
		// Nothing tells yet which scripts all screens have when this is the first.
		( openedFiles.size === 1 || isContentScript( script ) )
	);
}

/**
 * Checks whether the scripts of plugins work with a new version of a screen that
 * the page shows.
 *
 * @param screen The document of the screen.
 * @return Whether they do.
 */
export function canUpdateContent( screen: ScreenDocument ) {
	return ! Array.from(
		document.querySelectorAll< HTMLScriptElement >( 'script[id][src]' )
	).some(
		( script ) => screen.scripts.has( script.id ) && needsNewPage( script )
	);
}

/**
 * Checks whether the script files of plugins work on the page.
 *
 * @param source   The document of a screen.
 * @param canReuse Whether scripts that ran for the screen before work without
 *                 running again.
 * @return Whether none of them needs a page load.
 */
function canRunFiles( source: Document, canReuse: boolean ) {
	const folders = Array.from(
		document.querySelectorAll< HTMLScriptElement >(
			'script[type="module"][src]'
		),
		getFolder
	);
	return Array.from(
		source.querySelectorAll< HTMLScriptElement >( 'script[id][src]' )
	).every( ( script ) => {
		if ( isCoreFile( script ) ) {
			return true;
		}
		if ( document.getElementById( script.id ) ) {
			return canReuse || ! needsNewPage( script );
		}
		// It has new data, but can share code with a module that ran without it.
		return (
			script.type !== 'module' ||
			! source.getElementById( `${ script.id }-extra` ) ||
			! folders.includes( getFolder( script ) )
		);
	} );
}

/**
 * Adds the styles and scripts of a screen that the page does not have, in their
 * order, and waits for them. The current screen stays as it is.
 *
 * @param source   The document of the screen.
 * @param content  The markup of the screen, when its scripts work with it.
 * @param canReuse Whether scripts that ran for the screen before work without
 *                 running again.
 * @return Whether the scripts work on this page.
 */
export async function addAssets(
	source: Document,
	content?: HTMLElement,
	canReuse = ! content
): Promise< boolean > {
	if ( ! canRunFiles( source, canReuse ) ) {
		return false;
	}
	lastStyle ??= Array.from( document.head.querySelectorAll( STYLES ) ).pop();
	await Promise.all(
		Array.from( source.querySelectorAll( STYLES ), ( style ) => {
			if ( document.getElementById( style.id ) ) {
				return undefined;
			}
			const copy = copyElement( style );
			const next = lastStyle?.nextSibling ?? null;
			lastStyle = copy;
			return insert( copy, document.head, next );
		} )
	);

	// The scripts can look for the elements.
	for ( const element of getLooseElements( source ) ) {
		if ( ! document.getElementById( element.id ) ) {
			const parent = element.parentElement === source.body;
			( parent
				? document.body
				: document.getElementById( 'wpwrap' )
			)?.append( document.importNode( element, true ) );
		}
	}

	// Without a type that the browser knows, they are data, such as the templates
	// of the media library.
	const isOther = ( script: HTMLScriptElement ) =>
		HANDLED_SCRIPTS.test( script.id ) ||
		GLOBALS_SCRIPT.test( script.textContent ?? '' ) ||
		script.matches(
			'[type="module"], [type="importmap"], [type="speculationrules"]'
		);
	// One that the page never ran, such as from a plugin that was just turned on.
	const isNewInline = ( script: HTMLScriptElement ) =>
		! script.id &&
		isCode( script ) &&
		! PREFETCH_SCRIPT.test( script.textContent ?? '' ) &&
		! knownShapes?.has( getShape( script ) );
	// Files load at the same time and run in their order. Code in the page runs
	// right away, so it waits for the files before it. The data of
	// `wp_localize_script()` does not need them.
	let files: Promise< void >[] = [];
	const run = async ( script: HTMLScriptElement, parent: HTMLElement ) => {
		if ( ! script.src && ! script.id.endsWith( '-js-extra' ) ) {
			await Promise.all( files );
			files = [];
		}
		if ( ! script.id && ! script.src ) {
			knownShapes?.add( getShape( script ) );
		}
		const copy = copyElement( script ) as HTMLScriptElement;
		contentScripts.add( copy );
		files.push(
			insert( copy, parent, parent.contains( script ) ? script : null )
		);
	};
	contentScripts = new Set();
	for ( const script of source.querySelectorAll( 'script' ) ) {
		if ( isOther( script ) ) {
			continue;
		}
		const isAgain =
			! canReuse && isCode( script ) && isContentScript( script );
		const current = script.id && document.getElementById( script.id );
		if ( current && ( isAgain || isChangedData( script, current ) ) ) {
			current.remove();
			await run( script, document.body );
		} else if (
			! current &&
			( script.id || isAgain || isNewInline( script ) )
		) {
			await run( script, document.body );
		}
	}
	// These run in their place, because some look for what is around them.
	for ( const script of content?.querySelectorAll( 'script' ) ?? [] ) {
		if (
			isCode( script ) &&
			! isOther( script ) &&
			script.parentElement &&
			( ! canReuse || isNewInline( script ) )
		) {
			await run( script, script.parentElement );
			script.remove();
		}
	}
	await Promise.all( files );
	window.wpAdminAppListeners?.start();

	if ( canImportModules( source ) ) {
		getNewModules( source ).forEach( ( script ) =>
			document.body.append( copyElement( script ) )
		);
	}
	return true;
}

/**
 * Makes the page around the app the one of another screen.
 *
 * @param screen   The screen.
 * @param previous The screen that the page is on.
 */
export function showScreen( screen: ScreenDocument, previous: ScreenDocument ) {
	for ( const id of previous.styles ) {
		styleIds.add( id );
	}
	for ( const id of screen.styles ) {
		styleIds.add( id );
	}
	for ( const id of styleIds ) {
		const style = document.getElementById( id ) as HTMLStyleElement | null;
		if ( style ) {
			style.disabled = ! screen.styles.has( id );
		}
	}

	document.body.classList.remove( ...previous.bodyClasses );
	document.body.classList.add( ...screen.bodyClasses );
	Object.assign( window, screen.globals );

	for ( const id of previous.looseIds ) {
		if ( ! screen.looseIds.includes( id ) ) {
			document.getElementById( id )?.remove();
		}
	}

	placeContent( screen );

	const elements = window.wpAdminAppPage?.elements;
	for ( const id of [ 'adminmenu', 'wpadminbar' ] ) {
		const element = document.getElementById( id );
		const newElement = screen.document?.getElementById( id );
		if ( element && newElement && elements ) {
			morphChildren( element, newElement, elements );
		}
	}
	( window as any ).wp?.svgPainter?.paint?.();
}
