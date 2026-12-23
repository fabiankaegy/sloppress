import apiFetch from '@wordpress/api-fetch';
import { getScreen } from './admin-menu';
import {
	addAssets,
	findUnknownScript,
	getPreloads,
	parseScreen,
	readScreen,
	rememberInlineScripts,
	showScreen,
	updateSettingsTime,
	type ScreenDocument,
} from './screen-document';
import { getAdminAppSettings, type AdminAppSettings } from './settings';

declare global {
	interface Window {
		/** From `admin-app-snapshot.js` in core. */
		wpAdminAppSnapshot?: {
			/** Shows how a screen looked before, until `capture()`. */
			open: ( screen?: string ) => void;
			/** Keeps how a screen looks. */
			capture: ( screen: string ) => void;
		};
	}
}

/** How long a screen shows without a request for a new version. */
const FRESH_TIME = 30000;

/** How long the REST responses of a document answer requests. */
const PRELOAD_TIME = 10000;

/** The session's screens that need a page load. */
const PAGES_KEY = 'wpAdminAppPages';

/** A screen of the app, such as `/edit.php?post_type=page`, and its document. */
export interface Screen extends ScreenDocument {
	name: string;
}

interface Request {
	time: number;
	isLoaded: boolean;
	response: Promise< Screen | undefined >;
}

/** The screens that opened before, or the current one. They show right away. */
const visited = new Map< string, Screen >();
const requests = new Map< string, Request >();
const preloads = new Set<
	ReturnType< typeof apiFetch.createPreloadingMiddleware >
>();

let refreshApp = () => {};

/** The screen that the page is on. */
let currentScreen: Screen | undefined;
let settings: AdminAppSettings | undefined;

function getPageScreens(): string[] {
	try {
		return JSON.parse( sessionStorage.getItem( PAGES_KEY ) ?? '[]' );
	} catch {
		return [];
	}
}

/**
 * Checks whether moving from the current screen to another one needs a page load.
 * What the scripts of such a screen do can not be undone, so leaving it does too.
 *
 * @param screen The other screen.
 * @return Whether it needs a page load.
 */
export function needsPageLoad( screen: string ): boolean {
	const pages = getPageScreens();
	return (
		screen !== currentScreen?.name &&
		( pages.includes( screen ) ||
			pages.includes( currentScreen?.name ?? '' ) )
	);
}

/**
 * Loads the page of the current URL. The app stays as it is until then.
 *
 * @return A promise that never resolves.
 */
function loadPage(): Promise< never > {
	window.location.reload();
	return new Promise( () => {} );
}

function loadPageFrom( screen: string, reason: string ): Promise< never > {
	try {
		sessionStorage.setItem(
			PAGES_KEY,
			JSON.stringify( [ ...getPageScreens(), screen ] )
		);
	} catch {
		// It takes a request to find out again.
	}
	// eslint-disable-next-line no-console
	console.info(
		`The admin app loads the page of ${ screen }, because of a script that may not work without it: ${ reason }`
	);
	return loadPage();
}

function isFresh( { time }: Request ) {
	return Date.now() - time < FRESH_TIME;
}

function requestScreen(
	screen: string,
	url: string
): Promise< Screen | undefined > {
	const request = requests.get( screen );
	if ( request && isFresh( request ) ) {
		return request.response;
	}

	const response = window
		.fetch( settings?.basePath + url, { credentials: 'same-origin' } )
		.then( async ( result ) => {
			if ( ! result.ok ) {
				return undefined;
			}
			const source = parseScreen( await result.text() );
			updateSettingsTime( source );

			for ( const data of getPreloads( source ) ) {
				const preload = apiFetch.createPreloadingMiddleware( data );
				preloads.add( preload );
				setTimeout( () => preloads.delete( preload ), PRELOAD_TIME );
			}
			const content = readScreen( source );
			return content && { name: screen, ...content };
		} );
	const newRequest = { time: Date.now(), isLoaded: false, response };
	response.then(
		() => ( newRequest.isLoaded = true ),
		() => requests.delete( screen )
	);
	requests.set( screen, newRequest );
	return response;
}

/** Starts to keep track of the screens. The page has the first one. */
function start() {
	settings = getAdminAppSettings();
	const content = readScreen();
	if ( ! settings || ! content ) {
		return;
	}

	const { pathname, search } = window.location;
	const name = getScreen(
		pathname.slice( settings.basePath.length ) + search
	);
	currentScreen = { name, ...content };
	visited.set( name, currentScreen );
	rememberInlineScripts();

	apiFetch.use( ( options, next ) => {
		if (
			! [ 'GET', 'HEAD', 'OPTIONS' ].includes( options.method ?? 'GET' )
		) {
			// It can change what the server prints.
			requests.clear();
		}
		let handler = next;
		for ( const preload of preloads ) {
			const nextHandler = handler;
			handler = ( newOptions ) => preload( newOptions, nextHandler );
		}
		return handler( options );
	} );
}

/**
 * Loads a screen of the app: from the page when it was loaded for this screen,
 * and else from the document at the screen's URL, like a page load would.
 *
 * A screen that opened before shows as it was. When that is a while ago, or
 * something changed since then, a new version replaces it.
 *
 * @param url          The URL below the admin, such as `/edit.php?paged=2`.
 * @param isNavigation Whether the screen opens, or only loads in case it does.
 * @return The screen, or undefined when the routes are not admin screens.
 */
export async function loadScreen(
	url: string,
	isNavigation: boolean
): Promise< Screen | undefined > {
	if ( ! currentScreen ) {
		start();
	}
	if ( ! settings || ! currentScreen ) {
		return undefined;
	}

	const name = getScreen( url );
	if ( isNavigation && needsPageLoad( name ) ) {
		return loadPage();
	}

	const known = visited.get( name );
	if ( isNavigation ) {
		const isReady = known || requests.get( name )?.isLoaded;
		window.wpAdminAppSnapshot?.open( isReady ? undefined : name );
	}
	if ( known ) {
		const request = requests.get( name );
		if (
			isNavigation &&
			name !== currentScreen.name &&
			! ( request && isFresh( request ) )
		) {
			void refreshScreen( name, url );
		}
		return known;
	}

	if ( ! isNavigation ) {
		const screen = await requestScreen( name, url );
		if ( ! screen ) {
			throw new Error( `The app can not show ${ name }.` );
		}
		return screen;
	}

	// The page load shows what is wrong when the request fails.
	const screen = await requestScreen( name, url ).catch( () => undefined );
	if ( ! screen?.document ) {
		return loadPage();
	}
	const script = findUnknownScript( screen.document );
	if ( script ) {
		return loadPageFrom( name, script );
	}
	if ( ! ( await addAssets( screen.document ) ) ) {
		return loadPageFrom( name, 'it waits for the page to load' );
	}
	visited.set( name, screen );
	return screen;
}

/**
 * Sets what to do when there is a new version of the current screen.
 *
 * @param callback Loads the routes again.
 */
export function onRefresh( callback: () => void ) {
	refreshApp = callback;
}

/**
 * Replaces a screen with a new version from the server.
 *
 * @param name The name of the screen.
 * @param url  The URL below the admin.
 */
async function refreshScreen( name: string, url: string ) {
	const old = visited.get( name );
	const screen = await requestScreen( name, url ).catch( () => undefined );
	if (
		! screen?.document ||
		findUnknownScript( screen.document ) ||
		! ( await addAssets( screen.document ) ) ||
		visited.get( name ) !== old
	) {
		return;
	}
	visited.set( name, screen );
	// Otherwise the user went on to another screen, and it is for the next time.
	if ( currentScreen?.name === name ) {
		refreshApp();
	}
}

/**
 * Makes the page around the app the one of the screen that the app shows now.
 *
 * @param screen The screen.
 */
export function updatePage( screen: Screen ) {
	if ( ! currentScreen || screen === currentScreen ) {
		return;
	}
	showScreen( screen, currentScreen );
	currentScreen = screen;
	window.wpAdminAppSnapshot?.capture( screen.name );

	// The new version can be faster than the screen.
	if ( visited.get( screen.name ) !== screen ) {
		refreshApp();
	}
}
