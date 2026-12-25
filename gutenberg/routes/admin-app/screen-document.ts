import { morphChildren } from './morph';
import { getPageData } from './page';
import type { AppData } from './router';
import { readData } from './screen-data';
import {
	getScripts,
	GLOBALS_SCRIPT,
	type ScreenScripts,
} from './screen-scripts';
import { showStyles } from './screen-styles';

/**
 * How the app shows a screen: a list that it draws, a form whose rows PHP put into
 * sections, or a page with the markup of the classic screen.
 */
export type ScreenKind = 'list' | 'form' | 'page';

/** What the document of an admin screen has around the app. */
export interface ScreenDocument {
	/** What PHP knows about it, for its component. */
	data: AppData;
	/** The title of the page. */
	title: string;
	kind: ScreenKind;
	/** Whether nothing on the screen is markup of the classic one. */
	isDrawn: boolean;
	/** Whether slow parts are not in the document, so that it needs another request. */
	isPartial: boolean;
	scripts: ScreenScripts;
	/** Its styles, as they are in the page. */
	styles: ( HTMLStyleElement | HTMLLinkElement )[];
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
const NOTIFICATIONS_ID = 'wp-admin-notifications';
const END_ID = 'wp-admin-app-end';
/** Where scripts of plugins add something. */
const PLACE_ID = 'wp-admin-app-place';

/** The parts of the page that all screens have, with small differences. */
const SHARED_PARTS = [ 'adminmenu', 'wpadminbar' ];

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
	'#wpadminbar, #wpbody, #wp-admin-app, #screen-meta, #screen-meta-links, #wp-admin-notifications, .clear, script, noscript, style, link';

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

function getLooseElements( source: Document ): Element[] {
	return LOOSE_PARENTS.flatMap( ( parent ) =>
		Array.from(
			source.querySelectorAll(
				`${ parent } > [id]:not(#wpwrap, #adminmenumain, #wpcontent, #wpfooter, script, style, link)`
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
 * @param source The document.
 * @param data   The data of the screen. By default, the one in the document.
 * @return What the document has, or undefined when the app does not show it.
 */
export function readScreen(
	source: Document,
	data: AppData | undefined = readData( source )
): ScreenDocument | undefined {
	const page = source === document ? getPageData() : undefined;
	const app = source.getElementById( APP_ID );
	if ( ! app || ! data ) {
		return undefined;
	}

	return {
		data,
		title: source.title,
		styles: [],
		kind: app.dataset.kind as ScreenKind,
		isDrawn: ! app.hasAttribute( 'data-has-html' ),
		isPartial: !! source.getElementById( 'wp-admin-app-partial' ),
		scripts: getScripts( source, app ),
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

/** A control that needs a script of a plugin. `common.js` adds the button that dismisses a notice. */
const NOTICE_CONTROLS =
	':is(button, [role="button"]):not(.notice-dismiss, [popovertarget]), input:not([type="hidden"]), select, a:not([href]), a[href^="#"]';

/**
 * Returns the notices one by one. The ones above the classic screen and in the tray have elements around them.
 *
 * @param nodes The nodes.
 */
const getNotices = ( nodes: Iterable< Node > ): Element[] =>
	Array.from( nodes ).flatMap( ( node ) => {
		if ( ! ( node instanceof Element ) ) {
			return [];
		}
		if ( node.matches( '.admin-app__classic-start' ) ) {
			return getNotices( node.children );
		}
		return node.matches( '[class^="wp-admin-notifications__"]' )
			? Array.from(
					node.querySelectorAll(
						'.wp-admin-notifications__notice > *'
					)
				)
			: [ node ];
	} );

const getAllNotices = ( screen: ScreenDocument ) =>
	getNotices( [ ...screen.notices, ...screen.notifications ] );

function getNoticeText( notice: Element ) {
	const copy = notice.cloneNode( true ) as Element;
	copy.querySelectorAll( '.notice-dismiss, script, style' ).forEach(
		( element ) => element.remove()
	);
	return copy.textContent!.replace( /\s+/g, ' ' ).trim();
}

/**
 * Finds a notice on the page or in the tray, whose controls a script may have connected already.
 *
 * @param notice The notice, from another screen.
 */
function findNotice( notice: Element ) {
	const text = getNoticeText( notice );
	return getNotices( [
		...( noticesElement?.childNodes ?? [] ),
		...( document.getElementById( NOTIFICATIONS_ID )?.childNodes ?? [] ),
	] ).find(
		( current ) =>
			text &&
			current.id === notice.id &&
			getNoticeText( current ) === text
	);
}

/**
 * Checks whether a screen has a notice that the page does not have, with a control. The script
 * for it can be on all screens, and does not run again.
 *
 * @param screen The screen.
 */
export const hasNewNoticeControls = ( screen: ScreenDocument ) =>
	getAllNotices( screen ).some(
		( notice ) =>
			notice.querySelector( NOTICE_CONTROLS ) && ! findNotice( notice )
	);

/**
 * Moves the notices that the page has to the screen that opens, because scripts listen to what
 * is in them. One that is in the tray now can have been on the page before. The ones from the server take
 * their place on the last screen.
 *
 * @param screen The screen that opens.
 */
function keepNotices( screen: ScreenDocument ) {
	for ( const notice of getAllNotices( screen ) ) {
		const current = findNotice( notice );
		if ( ! current || current === notice ) {
			continue;
		}
		// A link that dismisses a notice leads back to its screen.
		const links = current.querySelectorAll( 'a[href]' );
		notice.querySelectorAll( 'a[href]' ).forEach( ( link, index ) => {
			const href = link.getAttribute( 'href' )!;
			const currentHref = links[ index ]?.getAttribute( 'href' );
			if ( currentHref ) {
				link.setAttribute( 'href', currentHref );
				links[ index ].setAttribute( 'href', href );
			}
		} );
		const place = document.createComment( '' );
		current.replaceWith( place );
		notice.replaceWith( current );
		place.replaceWith( notice );
		screen.notices = screen.notices.map( ( node ) =>
			node === notice ? current : node
		);
	}
}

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

	document.title = screen.title;
	showStyles( screen.styles );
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

	// The toolbar puts the items back that it moved into its menu, and moves the new ones after. See `admin-bar-more.js`.
	document.dispatchEvent( new Event( 'wp-admin-screen-change' ) );
	for ( const id of SHARED_PARTS ) {
		const element = document.getElementById( id );
		const newElement = screen.parts[ id ];
		if ( element && newElement ) {
			morphChildren( element, newElement, elements );
		}
	}
	placeMeta( screen );
	placeSurroundings( screen, previous );
	const place = document.getElementById( PLACE_ID );
	if ( place ) {
		getPageData()!.endObserver.observe( place, { childList: true } );
	}
	( window as any ).wp?.svgPainter?.paint?.();

	// They stay as they are for when the user comes back.
	keepNotices( screen );
	previous.notices = Array.from( noticesElement?.childNodes ?? [] );
	// Otherwise, they keep the whole screen that they were on in memory.
	noticesElement?.replaceChildren();
	rememberNotices();
	noticesElement?.replaceChildren( ...screen.notices );
	const tray = document.getElementById( NOTIFICATIONS_ID );
	previous.notifications = Array.from( tray?.childNodes ?? [] );
	tray?.replaceChildren( ...screen.notifications );
	document.getElementById( END_ID )?.replaceChildren();
	// The menu, the toolbar and the number of notifications wait for it.
	document.dispatchEvent( new Event( 'wp-admin-screen-shown' ) );
	const { jQuery } = window as any;
	// `common.js` adds the buttons that dismiss them then.
	jQuery?.( document ).trigger( 'wp-updates-notice-added' );
}

/** Remembers where the notices of the page are. Call it when the app starts. */
export function rememberNotices() {
	noticesElement = document.getElementById( NOTICES_ID );
}
