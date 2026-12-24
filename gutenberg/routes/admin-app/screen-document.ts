import { morphChildren } from './morph';
import { getPageData } from './page';
import {
	getScripts,
	GLOBALS_SCRIPT,
	type ScreenScripts,
} from './screen-scripts';

/**
 * How the app shows a screen: a list that it draws, a form whose rows PHP put into
 * sections, or a page with the markup of the classic screen.
 */
export type ScreenKind = 'list' | 'form' | 'page';

/** What the document of an admin screen has around the app. */
export interface ScreenDocument {
	kind: ScreenKind;
	/** Whether nothing on the screen is markup of the classic one. */
	isDrawn: boolean;
	/** Whether slow parts are not in the document, so that it needs another request. */
	isPartial: boolean;
	scripts: ScreenScripts;
	/**
	 * The scripts that only the command palette needs, and the one that starts it, with what it knows
	 * on this screen.
	 */
	palette: HTMLScriptElement[];
	/** The admin notices, and the heading of the classic screen. */
	notices: Node[];
	/** What is in the tray of the toolbar. See `admin-notifications.php`. */
	notifications: Node[];
	bodyClasses: string[];
	/** Such as `pagenow` and `typenow`. */
	globals: Record< string, unknown >;
	/** The elements that plugins print outside the content. */
	looseElements: Element[];
	/** What plugins print next to the app, by the ID of its parent. */
	surroundings: Record< string, Element[] >;
	/** The parts of the page around the app, by ID. */
	parts: Record< string, Element | null >;
}

const APP_ID = 'wp-admin-app';
const NOTICES_ID = 'wp-admin-app-notices';
const END_ID = 'wp-admin-app-end';
const NOTIFICATIONS_ID = 'wp-admin-notifications';
/** Where scripts of plugins add something. */
const PLACE_ID = 'wp-admin-app-place';

/** The parts of the page that all screens have, with small differences. */
const SHARED_PARTS = [ 'adminmenu', 'wpadminbar' ];

/** What the command palette knows, such as what this screen edits. */
const PALETTE_ID = 'wp-core-commands-js-after';
const PALETTE_TEMPLATE = 'template.wp-command-palette-scripts';

/** The screen options and the help. */
const META_PARTS = [ 'screen-meta', 'screen-meta-links' ];

const PARTS = [ ...SHARED_PARTS, ...META_PARTS ];

/** The parents that plugins print elements into, from hooks such as `admin_footer`. */
const LOOSE_PARENTS = [ 'body', '#wpwrap' ];

/** The elements around the app, with what is after the elements of plugins in them. */
const SURROUNDINGS = {
	wpcontent: 'wpbody',
	'wpbody-content': APP_ID,
};

/** The children of these elements that are not from plugins, or that something else handles. */
const NO_SURROUNDINGS =
	'#wpadminbar, #wpbody, #wp-admin-app, #screen-meta, #screen-meta-links, .clear, script, noscript, style, link';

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

function getPaletteScripts( source: Document ): HTMLScriptElement[] {
	const template =
		source.querySelector< HTMLTemplateElement >( PALETTE_TEMPLATE );
	return Array.from(
		// Without a template, another script of the screen needs all of them.
		( template?.content ?? source ).querySelectorAll< HTMLScriptElement >(
			template ? 'script' : `script#${ PALETTE_ID }`
		)
	);
}

/**
 * Gives the command palette the scripts of a screen. The page runs those that it does not have.
 *
 * @param scripts The scripts.
 */
function placePalette( scripts: HTMLScriptElement[] ) {
	if ( ! scripts.length ) {
		return;
	}
	let template =
		document.querySelector< HTMLTemplateElement >( PALETTE_TEMPLATE );
	if ( ! template ) {
		template = document.createElement( 'template' );
		template.className = 'wp-command-palette-scripts';
		document.body.append( template );
	}
	template.content.replaceChildren(
		...scripts.map( ( script ) => script.cloneNode( true ) )
	);
	// It starts again, with what the palette knows on this screen.
	document.getElementById( PALETTE_ID )?.remove();
	window.wpCommandPalette?.update();
}

function getLooseElements( source: Document ): Element[] {
	return LOOSE_PARENTS.flatMap( ( parent ) =>
		Array.from(
			source.querySelectorAll(
				`${ parent } > [id]:not(#wpwrap, #adminmenumain, #wp-admin-section, #wpcontent, #wpfooter, script, style, link)`
			)
		)
	);
}

function getSurroundings( source: Document ): Record< string, Element[] > {
	return Object.fromEntries(
		Object.keys( SURROUNDINGS ).map( ( id ) => [
			id,
			Array.from( source.getElementById( id )?.children ?? [] ).filter(
				( element ) => ! element.matches( NO_SURROUNDINGS )
			),
		] )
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
	const app = source.getElementById( APP_ID );
	if ( ! app || ( source === document && ! page ) ) {
		return undefined;
	}

	return {
		kind: app.dataset.kind as ScreenKind,
		isDrawn: ! app.hasAttribute( 'data-has-html' ),
		isPartial: !! source.getElementById( 'wp-admin-app-partial' ),
		scripts: getScripts( source, app ),
		palette: getPaletteScripts( source ),
		notices: Array.from(
			source.getElementById( NOTICES_ID )?.childNodes ?? []
		),
		notifications: Array.from(
			source.getElementById( NOTIFICATIONS_ID )?.childNodes ?? []
		),
		bodyClasses: ( page?.bodyClass ?? source.body.className )
			.split( /\s+/ )
			.filter( ( name ) => name && ! BROWSER_CLASSES.includes( name ) ),
		globals: getGlobals( source ),
		looseElements: page?.looseElements ?? getLooseElements( source ),
		surroundings: page?.surroundings ?? getSurroundings( source ),
		parts:
			page?.parts ??
			Object.fromEntries(
				PARTS.map( ( id ) => [ id, source.getElementById( id ) ] )
			),
	};
}

/**
 * Keeps the time of the user settings up to date. The server ignores the settings that scripts
 * change, such as a folded menu, when the page is older than the last change that it saved. A
 * page of the app can be open for hours, and many requests save them.
 */
export function runSettingsClock() {
	const settings = window.userSettings;
	const pageTime = Number( settings?.time );
	if ( ! settings || ! pageTime ) {
		return;
	}
	Object.defineProperty( settings, 'time', {
		// The clock of the browser can be wrong, so only what passed since the page load counts.
		get: () =>
			String(
				pageTime +
					Math.floor( ( Date.now() - performance.timeOrigin ) / 1000 )
			),
	} );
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

/**
 * Replaces the screen options and the help. `common.js` listens to their elements.
 *
 * @param screen The screen.
 */
function placeMeta( screen: ScreenDocument ) {
	for ( const id of META_PARTS ) {
		document.getElementById( id )?.remove();
	}
	document.getElementById( 'wpbody-content' )?.prepend(
		...META_PARTS.flatMap( ( id ) => {
			const part = screen.parts[ id ];
			return part ? [ document.importNode( part, true ) ] : [];
		} )
	);
	const { screenMeta, columns } = window as any;
	screenMeta?.init();
	columns?.init();
}

/**
 * Replaces what plugins print next to the app, together with what their scripts added there.
 * It stays when the server printed the same, because these scripts may not run again.
 *
 * @param screen   The screen.
 * @param previous The screen that the page is on.
 */
function placeSurroundings( screen: ScreenDocument, previous: ScreenDocument ) {
	const live = getSurroundings( document );
	for ( const [ id, nextId ] of Object.entries( SURROUNDINGS ) ) {
		const elements = screen.surroundings[ id ];
		const old = previous.surroundings[ id ];
		if (
			elements.length === old.length &&
			elements.every( ( element, index ) =>
				element.isEqualNode( old[ index ] )
			) &&
			// The scripts of the last screen are gone, and with them what they added.
			previous.isDrawn
		) {
			continue;
		}
		live[ id ].forEach( ( element ) => element.remove() );
		document
			.getElementById( nextId )
			?.before(
				...elements.map( ( element ) =>
					document.importNode( element, true )
				)
			);
	}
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
	const { elements } = getPageData()!;
	// Scripts move dialogs to the end of the page, such as the warning of the file editors.
	for ( const element of Array.from( document.body.children ) ) {
		if ( elements.has( element ) ) {
			element.remove();
			document.body.classList.remove( 'modal-open' );
		}
	}

	document.body.classList.remove( ...previous.bodyClasses );
	document.body.classList.add( ...screen.bodyClasses );
	Object.assign( window, screen.globals );

	const looseIds = screen.looseElements.map( ( { id } ) => id );
	for ( const { id } of previous.looseElements ) {
		if ( ! looseIds.includes( id ) ) {
			document.getElementById( id )?.remove();
		}
	}
	// The scripts of the screen look for them.
	for ( const element of screen.looseElements ) {
		if ( ! document.getElementById( element.id ) ) {
			( element.parentElement?.id === 'wpwrap'
				? document.getElementById( 'wpwrap' )
				: document.body
			)?.append( document.importNode( element, true ) );
		}
	}

	// The toolbar puts the items back that it moved into its menu. See `admin-bar-more.js`.
	document.dispatchEvent( new Event( 'wp-admin-screen-change' ) );
	for ( const id of SHARED_PARTS ) {
		const element = document.getElementById( id );
		const newElement = screen.parts[ id ];
		if ( element && newElement ) {
			morphChildren( element, newElement, elements );
		}
	}
	placePalette( screen.palette );
	placeMeta( screen );
	placeSurroundings( screen, previous );
	const place = document.getElementById( PLACE_ID );
	if ( place ) {
		getPageData()!.endObserver.observe( place, { childList: true } );
	}
	( window as any ).wp?.svgPainter?.paint?.();

	// They stay as they are for when the user comes back.
	previous.notices = Array.from( noticesElement?.childNodes ?? [] );
	rememberNotices();
	noticesElement?.replaceChildren( ...screen.notices );
	document.getElementById( END_ID )?.replaceChildren();
	const tray = document.getElementById( NOTIFICATIONS_ID );
	previous.notifications = Array.from( tray?.childNodes ?? [] );
	tray?.replaceChildren( ...screen.notifications );
	// The row above the screen and the number of notifications change together with it.
	// See `admin-navigation.js` and `admin-notifications.js`.
	document.dispatchEvent( new Event( 'wp-admin-screen-shown' ) );
	const { jQuery } = window as any;
	// `common.js` adds the buttons that dismiss them then.
	jQuery?.( document ).trigger( 'wp-updates-notice-added' );
}

/** Remembers where the notices of the page are. Call it when the app starts. */
export function rememberNotices() {
	noticesElement = document.getElementById( NOTICES_ID );
}
