import apiFetch from '@wordpress/api-fetch';
import { getScreen } from './admin-menu';
import {
	addAssets,
	canUpdateContent,
	findUnknownScript,
	getPreloads,
	parseScreen,
	placeContent,
	readScreen,
	releaseListeners,
	rememberInlineScripts,
	rememberScripts,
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
	/**
	 * Sends a request that changes something, such as a form or the link of an
	 * action, and shows the screen that WordPress answers with.
	 *
	 * @param url  The URL.
	 * @param init The method and body of the request.
	 * @return The notices of the answer.
	 */
	submit: ( url: string, init?: RequestInit ) => Promise< HTMLElement >;
	/**
	 * Opens the link of a click, if it leads to a screen of the app. The app does
	 * this by itself, unless a component stops the event.
	 *
	 * @param event The click.
	 */
	openLink: ( event: MouseEvent ) => void;
}

interface Request {
	time: number;
	isLoaded: boolean;
	response: Promise< Screen | undefined >;
}

/** The screens that opened before, or the current one. They show right away. */
const visited = new Map< string, Screen >();

/** How many screens stay in memory. */
const MAX_VISITED = 30;

const requests = new Map< string, Request >();
const preloads = new Set<
	ReturnType< typeof apiFetch.createPreloadingMiddleware >
>();

/** What the screens need from the app. */
interface App {
	/** Loads the routes again, when there is a new version of the current screen. */
	refresh: () => void;
	/** Opens a URL below the admin. */
	open: ( url: string ) => void;
	/** Opens the link of a click, if it leads to a screen of the app. */
	openLink: ( event: MouseEvent ) => void;
}

let app: App | undefined;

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
 * Leaving a screen that needed one does not: its scripts ran like they always do.
 *
 * @param screen The other screen.
 * @return Whether it needs a page load.
 */
export function needsPageLoad( screen: string ): boolean {
	return (
		screen !== currentScreen?.name && getPageScreens().includes( screen )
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
		`The admin app loads the page of ${ screen }, because of a script: ${ reason }`
	);
	return loadPage();
}

function getFile( name: string ) {
	return name.split( '?' )[ 0 ];
}

function createScreen( name: string, content: ScreenDocument ): Screen {
	return {
		...content,
		name,
		submit,
		openLink: ( event ) => app?.openLink( event ),
	};
}

function keepScreen( screen: Screen ) {
	visited.delete( screen.name );
	visited.set( screen.name, screen );
	if ( visited.size > MAX_VISITED ) {
		visited.delete( visited.keys().next().value as string );
	}
}

/**
 * Checks whether a screen can show again as it was. A form can not: it would have
 * what the user typed before, and maybe values that changed since then.
 *
 * @param screen The screen.
 * @return Whether the screen is a list, or draws itself.
 */
function isReusable( screen: ScreenDocument ) {
	const { content } = screen;
	const list = content?.querySelector( 'table.wp-list-table' );
	return (
		! content ||
		( !! list &&
			// Plugins listen to their own links there, to ask before they are off.
			! list.matches( '.plugins' ) &&
			! list.closest( 'form:has(.form-table)' ) )
	);
}

function getAssets( screen: Screen ) {
	if ( ! screen.document ) {
		return Promise.resolve( true );
	}
	placeContent( screen );
	// Some scripts read these when they start, such as `pagenow`.
	Object.assign( window, screen.globals );
	rememberScripts( screen, getFile( screen.name ) );
	return addAssets( screen.document, screen.content, isReusable( screen ) );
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
			return content && createScreen( screen, content );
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
	currentScreen = createScreen( name, content );
	keepScreen( currentScreen );
	rememberInlineScripts();
	rememberScripts( currentScreen, getFile( name ) );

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

	const last = visited.get( name );
	const known =
		last &&
		( last === currentScreen || last === submitted || isReusable( last ) )
			? last
			: undefined;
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
	if ( ! ( await getAssets( screen ) ) ) {
		return loadPageFrom( name, 'it already ran on this page' );
	}
	keepScreen( screen );
	if ( ! isReusable( screen ) ) {
		// The next visit gets a new one.
		requests.delete( name );
	}
	return screen;
}

/**
 * Requests the document of a screen before it opens.
 *
 * @param name The name of the screen.
 * @return Whether the page has the scripts that the modules of its route need.
 */
export async function preloadScreen( name: string ): Promise< boolean > {
	const screen = await loadScreen( name, false );
	return Array.from(
		screen?.document?.querySelectorAll( 'script[id][src]' ) ?? []
	).every( ( { id } ) => document.getElementById( id ) );
}

/**
 * Connects the screens to the app that shows them.
 *
 * @param newApp The app.
 */
export function connectApp( newApp: App ) {
	app = newApp;
}

/** The screen that answers the last request of `submit()`. */
let submitted: Screen | undefined;

/**
 * Sends a form like the browser does, so the answer is a new page.
 *
 * @param url  The URL.
 * @param data The values.
 * @return Never resolves, because the page goes.
 */
async function submitPage( url: string, data: FormData ) {
	const form = document.createElement( 'form' );
	form.method = 'post';
	form.action = url;
	form.hidden = true;
	data.forEach( ( value, name ) => {
		// A form with files is a page load from the start.
		if ( typeof value !== 'string' ) {
			return;
		}
		const input = document.createElement( 'textarea' );
		input.name = name;
		input.value = value;
		form.append( input );
	} );
	document.body.append( form );
	// The screen first shows that it is busy, and does not ask before it goes.
	await new Promise( ( resolve ) => setTimeout( resolve ) );
	// An element of the form can have the name `submit`.
	HTMLFormElement.prototype.submit.call( form );
	return new Promise< never >( () => {} );
}

async function submit(
	url: string,
	init: RequestInit = {}
): Promise< HTMLElement > {
	if ( ! settings || ! currentScreen ) {
		throw new Error( 'The app does not show a screen.' );
	}
	if (
		init.body instanceof FormData &&
		! isReusable( currentScreen ) &&
		! canUpdateContent( currentScreen )
	) {
		return submitPage( url, init.body );
	}
	const response = await window.fetch( url, {
		credentials: 'same-origin',
		...init,
	} );
	const html = await response.text();
	const source = parseScreen( html );
	const content = response.ok ? readScreen( source ) : undefined;

	// Everything can be different now.
	requests.clear();
	visited.clear();

	const target = new URL( response.url );
	const name =
		target.pathname.slice( settings.basePath.length ) + target.search;
	if ( ! content || ! settings.files[ getFile( name ) ] ) {
		if ( response.redirected ) {
			window.location.assign( response.url );
			return new Promise( () => {} );
		}
		// Such as an error of `wp_die()`.
		throw new Error(
			source
				.querySelector(
					'.wp-die-message, #wpbody-content .error, #error-page'
				)
				?.textContent?.trim() || response.statusText
		);
	}

	updateSettingsTime( source );
	for ( const arg of settings.removableArgs ) {
		target.searchParams.delete( arg );
	}
	// A request that does something is not a place to come back to.
	const isPlace = response.redirected || ! init.method;
	const query = target.searchParams.toString();
	const cleanName = getScreen(
		isPlace
			? getFile( name ) + ( query ? `?${ query }` : '' )
			: currentScreen.name
	);
	const screen = createScreen( cleanName, content );
	if ( ! ( await getAssets( screen ) ) ) {
		window.location.assign( response.url );
		return new Promise( () => {} );
	}
	submitted = screen;
	keepScreen( screen );
	// A new version would not have the notices any more.
	requests.set( cleanName, {
		time: Date.now(),
		isLoaded: true,
		response: Promise.resolve( screen ),
	} );
	if ( cleanName === currentScreen.name ) {
		app?.refresh();
	} else {
		app?.open( cleanName );
	}
	return screen.notices;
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
		visited.get( name ) !== old ||
		! ( await addAssets( screen.document ) ) ||
		visited.get( name ) !== old
	) {
		return;
	}
	keepScreen( screen );
	// Otherwise the user went on to another screen, and it is for the next time.
	if ( currentScreen?.name === name ) {
		app?.refresh();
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
	if ( currentScreen === submitted ) {
		// Its notices are not for the next visit.
		requests.delete( currentScreen.name );
		if ( visited.get( currentScreen.name ) === currentScreen ) {
			visited.delete( currentScreen.name );
		}
	}
	if ( ! isReusable( currentScreen ) ) {
		releaseListeners( currentScreen );
	}
	currentScreen = screen;
	window.wpAdminAppSnapshot?.capture( screen.name );

	// The new version can be faster than the screen.
	if ( visited.get( screen.name ) !== screen ) {
		app?.refresh();
	}
}
