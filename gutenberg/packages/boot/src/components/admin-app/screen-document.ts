import { morphChildren, type ServerElements } from './morph';

/** What the document of an admin screen has. */
export interface ScreenDocument {
	/** The data that the screen prints for its route. */
	data: unknown;
	/** The admin notices, and what else is above the screen's heading. */
	notices: HTMLElement;
	/** The IDs of the stylesheets. */
	styles: Set< string >;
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
	}
}

const SCREEN_ID = 'wp-admin-app-screen';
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
		if ( ! element.matches( '#screen-meta, #screen-meta-links' ) ) {
			marker?.after( element );
		}
		element = previous;
	}
	wrap?.querySelectorAll( ':scope > :is(.notice, .updated, .error)' ).forEach(
		( notice ) => notices.append( notice )
	);
	return notices;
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
	return {
		data: JSON.parse( json ),
		notices: takeNotices( source ),
		styles: new Set(
			Array.from( source.querySelectorAll( STYLES ), ( { id } ) => id )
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
	const inline = getInlineScripts( source ).find(
		( script ) =>
			! GLOBALS_SCRIPT.test( script.textContent ?? '' ) &&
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
 * Watches for scripts of plugins that wait until the page has loaded. That is
 * long over, so they would never start.
 *
 * @return A function that ends the watch, and returns whether there was one.
 */
function watchLoadListeners() {
	let hasListener = false;
	for ( const target of [ document, window ] ) {
		const { addEventListener } = target;
		target.addEventListener = function (
			this: EventTarget,
			...args: Parameters< typeof addEventListener >
		) {
			const script = document.currentScript as HTMLScriptElement | null;
			if (
				script &&
				! /\/wp-(admin|includes)\//.test( script.src ) &&
				( args[ 0 ] === 'DOMContentLoaded' ||
					( args[ 0 ] === 'load' && target === window ) )
			) {
				hasListener = true;
			}
			return addEventListener.apply( this, args );
		} as typeof addEventListener;
	}
	return () => {
		// The methods of the prototypes are back then.
		delete ( document as Partial< Document > ).addEventListener;
		delete ( window as Partial< Window > ).addEventListener;
		return hasListener;
	};
}

/** The last stylesheet of the server. The styles of scripts come after it. */
let lastStyle: Element | undefined;

/** The IDs of all stylesheets of the server that are on the page. */
const styleIds = new Set< string >();

/**
 * Adds the styles and scripts of a screen that the page does not have, in their
 * order, and waits for them. The current screen stays as it is.
 *
 * @param source The document of the screen.
 * @return Whether the scripts work on this page.
 */
export async function addAssets( source: Document ): Promise< boolean > {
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

	const hasLoadListener = watchLoadListeners();
	// Without a type that the browser knows, they are data, such as the templates
	// of the media library.
	for ( const script of source.querySelectorAll< HTMLScriptElement >(
		'script[id]:not([type="module"], [type="importmap"], [type="speculationrules"])'
	) ) {
		if ( HANDLED_SCRIPTS.test( script.id ) ) {
			continue;
		}
		const current = document.getElementById( script.id );
		if ( ! current ) {
			await insert( copyElement( script ), document.body );
		} else if (
			// The data of `wp_localize_script()`, as this screen has it.
			script.id.endsWith( '-js-extra' ) &&
			current.textContent !== script.textContent
		) {
			current.replaceWith( copyElement( script ) );
		}
	}
	if ( hasLoadListener() ) {
		return false;
	}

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
