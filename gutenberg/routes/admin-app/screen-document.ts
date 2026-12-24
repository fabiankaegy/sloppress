import { morphChildren } from './morph';
import { getPageData } from './page';

/** What the document of an admin screen has around the app. */
export interface ScreenDocument {
	/** The admin notices, and the heading of the classic screen. */
	notices: Node[];
	bodyClasses: string[];
	/** Such as `pagenow` and `typenow`. */
	globals: Record< string, unknown >;
	/** The IDs of the elements that plugins print outside the content. */
	looseIds: string[];
	/** The parts of the page around the app, by ID. */
	parts: Record< string, Element | null >;
}

const APP_ID = 'wp-admin-app';
const NOTICES_ID = 'wp-admin-app-notices';

/** The parts of the page that are different on each screen. */
const PARTS = [ 'adminmenu', 'wpadminbar', 'screen-meta', 'screen-meta-links' ];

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
const HANDLED_SCRIPTS = /^(utils-js-extra|wp-react-.*|wp-admin-app-.*)$/;

/**
 * The same for those without an ID: the one that keeps early clicks for React, and
 * the one of core that makes a later page load faster.
 */
const HANDLED_CODE =
	/\b__wpReactFailed\b|^\/\/# sourceURL=wp_prefetch_admin_assets$/m;

/**
 * Parses the HTML of an admin screen.
 *
 * Without `expect` links, which hold back the first paint of a page: WebKit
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
	const page = source === document ? getPageData() : undefined;
	if (
		! source.getElementById( APP_ID ) ||
		( source === document && ! page )
	) {
		return undefined;
	}

	return {
		notices: Array.from(
			source.getElementById( NOTICES_ID )?.childNodes ?? []
		),
		bodyClasses: ( page?.bodyClass ?? source.body.className )
			.split( /\s+/ )
			.filter( ( name ) => name && ! BROWSER_CLASSES.includes( name ) ),
		globals: getGlobals( source ),
		looseIds:
			page?.looseIds ??
			getLooseElements( source ).map( ( { id } ) => id ),
		parts:
			page?.parts ??
			Object.fromEntries(
				PARTS.map( ( id ) => [ id, source.getElementById( id ) ] )
			),
	};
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
	).filter(
		( script ) =>
			isCode( script ) &&
			script.textContent?.trim() &&
			! HANDLED_CODE.test( script.textContent )
	);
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
function copyScript( script: HTMLScriptElement ): HTMLScriptElement {
	const copy = document.createElement( 'script' );
	for ( const { name, value } of Array.from( script.attributes ) ) {
		copy.setAttribute( name, value );
	}
	copy.textContent = script.textContent;
	return copy;
}

function addScript( script: HTMLScriptElement ): Promise< void > {
	return new Promise( ( resolve ) => {
		script.async = false;
		script.addEventListener( 'load', () => resolve() );
		script.addEventListener( 'error', () => resolve() );
		document.body.append( script );
		if ( ! script.hasAttribute( 'src' ) ) {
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

/**
 * Adds the scripts of a screen that the page does not have, in their order, and
 * waits for them. The router adds the styles. The current screen stays as it is.
 *
 * @param source The document of the screen.
 * @return Whether the scripts work on this page.
 */
export async function addScripts( source: Document ): Promise< boolean > {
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
			await addScript( copyScript( script ) );
		} else if (
			// The data of `wp_localize_script()`, as this screen has it.
			script.id.endsWith( '-js-extra' ) &&
			current.textContent !== script.textContent
		) {
			current.replaceWith( copyScript( script ) );
		}
	}
	if ( hasLoadListener() ) {
		return false;
	}

	if ( canImportModules( source ) ) {
		getNewModules( source ).forEach( ( script ) =>
			document.body.append( copyScript( script ) )
		);
	}
	return true;
}

/**
 * Turns the styles back on that scripts added, and those of the components. The
 * router turns off all that are not in the document of the page that it shows, and
 * it marks those it adds.
 */
export function enableScriptStyles() {
	const styles = getPageData()?.styles;
	document
		.querySelectorAll< HTMLStyleElement | HTMLLinkElement >(
			'style:not([media="preload"]), link[rel="stylesheet"]:not([media="preload"])'
		)
		.forEach( ( style ) => {
			if (
				style.sheet &&
				( style.dataset.wpHash || ! styles?.has( style ) )
			) {
				style.sheet.disabled = false;
			}
		} );
}

/** Where the notices are that show now. React can replace the element. */
let noticesElement: HTMLElement | null = null;

/**
 * Makes the page around the app the one of another screen.
 *
 * @param screen   The screen.
 * @param previous The screen that the page is on.
 */
export function showScreen( screen: ScreenDocument, previous: ScreenDocument ) {
	document.body.classList.remove( ...previous.bodyClasses );
	document.body.classList.add( ...screen.bodyClasses );
	Object.assign( window, screen.globals );

	for ( const id of previous.looseIds ) {
		if ( ! screen.looseIds.includes( id ) ) {
			document.getElementById( id )?.remove();
		}
	}

	const { elements } = getPageData()!;
	for ( const id of PARTS ) {
		const element = document.getElementById( id );
		const newElement = screen.parts[ id ];
		if ( element && newElement ) {
			morphChildren( element, newElement, elements );
		}
	}
	( window as any ).wp?.svgPainter?.paint?.();

	// They stay as they are for when the user comes back.
	previous.notices = Array.from( noticesElement?.childNodes ?? [] );
	rememberNotices();
	noticesElement?.replaceChildren( ...screen.notices );
	const { jQuery } = window as any;
	// `common.js` adds the buttons that dismiss them then.
	jQuery?.( document ).trigger( 'wp-updates-notice-added' );
}

/** Remembers where the notices of the page are. Call it when the app starts. */
export function rememberNotices() {
	noticesElement = document.getElementById( NOTICES_ID );
}
