import { speak } from '@wordpress/a11y';
import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useSyncExternalStore,
	useTransition,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	canPreload,
	getLinkedPath,
	getScreen,
	isSameWindow,
	setCurrentMenuItem,
} from './admin-menu';
import type { ScreenData } from './screen';
import { settleServerHtml, showServerHtml } from './morph';
import { getPageData, isPageReady, onPageReady } from './page';
import { getScreenBundle, loadBundle, preloadBundleForPath } from './bundles';
import { removeOldMessages, showMessage, type Message } from './messages';
import { sendUndo, takeMessages } from './notice-messages';
import {
	createOfflineError,
	askToLogIn,
	fetchAdmin,
	hasPendingChanges,
	inOrder,
	RequestError,
	waitForChanges,
} from './requests';
import {
	getLocation,
	navigate,
	showData,
	useLocation,
	type AppData,
} from './router';
import {
	hasNewNoticeControls,
	parseScreen,
	readScreen,
	rememberNotices,
	showScreen,
	type ScreenDocument,
} from './screen-document';
import {
	findBlockingScript,
	preloadScripts,
	releaseScripts,
	rememberPageScripts,
	rememberScripts,
	runScripts,
} from './screen-scripts';
import { preloadStyles, rememberStyles } from './screen-styles';

/** How long a screen shows without a request for a new version. */
const FRESH_TIME = 30000;

/** What WordPress prints when the page of a list loads after a change. */
const CORE_NOTICE = '#message:is(.updated, .notice-success)';

/** How long the pointer is on a link before its screen loads. */
const INTENT_DELAY = 80;

/** Says that a request is from the app, which reads the answer and does not show it as a page. */
export const HEADER = 'X-WP-Admin-App';

/** The session's screens that need a page load. */
const PAGES_KEY = 'wpAdminAppPages';

/** Another version of a screen, from the server. */
interface Version {
	time: number;
	source: Document;
}

interface VisitedScreen extends ScreenDocument {
	/** The file of the admin, such as `/users.php`. */
	file: string;
	time: number;
	/**
	 * Whether it is only what the server said to a request, such as the result of an upload. Its path has
	 * another screen, which shows the next time.
	 */
	isResult?: boolean;
}

/** How a screen opens. */
export interface NavigateOptions {
	/** Whether it takes the place of the current step in the history. */
	replace?: boolean;
}

/** What the server sent for paths that nobody has opened yet. */
const requests = new Map<
	string,
	{ time: number; response: Promise< Version | undefined > }
>();

/** How many screens stay in memory. The app asks the server again for the ones before. */
const MAX_VISITED = 10;

/** The screens that were open last, by their path. The current one is at the end. */
const visited = new Map< string, VisitedScreen >();

/** The path of the screen that the page is on, and its document. */
let currentPath = '';
let currentScreen: VisitedScreen | undefined;

/** A newer version of the screen that the page shows, after a form was sent. */
let update: VisitedScreen | undefined;

/** The complete version of a screen that the page shows without its slow parts, or an old one. */
let completion: VisitedScreen | undefined;

/** When something changed that screens from before may not show. */
let changeTime = 0;

/** The last navigation. Those before it stop when they notice. */
let lastNavigation = 0;

/** For `callFunction()`. The one that the server sent last, because screens from before can have an old one. */
let nonce: string | undefined;

/** How often the user opened a screen. It only shows when the change that runs is done. */
export let openedScreens = 0;

/** Tells `send()` that the page shows the answer, or that someone opened something else. */
let onShown: ( () => void ) | undefined;

function startNavigation() {
	onShown?.();
	return ++lastNavigation;
}

/**
 * Keeps a screen in memory, and forgets the ones that nobody opened for the longest time.
 *
 * @param path   The path. A screen can have several, when it changed its address.
 * @param screen The screen.
 */
function keepScreen( path: string, screen: VisitedScreen ) {
	visited.delete( path );
	visited.set( path, screen );
	const last = new Set(
		[ ...new Set( [ ...visited.values() ].reverse() ) ].slice(
			0,
			MAX_VISITED
		)
	);
	for ( const [ key, value ] of visited ) {
		if ( ! last.has( value ) ) {
			visited.delete( key );
		}
	}
}

export const getPath = ( url: string ) => {
	const { pathname, search } = new URL( url, window.location.href );
	return pathname + search;
};

/** Checks whether a script has filled cells of the list. */
const hasFilledCells = () =>
	getPageData()!.pluginHtml.some(
		( [ element, html ] ) => element.innerHTML !== html
	);

/** From here on, the app changes the cells itself. Only what is different before that is from a script. */
function settleCells() {
	if ( ! hasFilledCells() ) {
		getPageData()!.pluginHtml = [];
	}
}

/**
 * Lets all screens load again before they show, because something changed. Call
 * it after a change on the server.
 */
export function invalidateScreens() {
	settleCells();
	changeTime = Date.now();
	requests.clear();
	// The answer already had a new version of this one.
	if ( currentScreen && currentPath === getPath( window.location.href ) ) {
		currentScreen.time = changeTime + 1;
	}
}

/**
 * Changes the URL of the current screen, without a request and without a step in the
 * history. For what the screen shows by itself, such as the item that is selected.
 *
 * @param url The URL.
 */
export function replaceAddress( url: string ) {
	window.history.replaceState( window.history.state, '', url );
	currentPath = getPath( url );
	if ( currentScreen ) {
		keepScreen( currentPath, currentScreen );
	}
}

const getFile = ( path: string ) =>
	path.slice( getPageData()!.basePath.length ).split( '?' )[ 0 ];

/**
 * Keeps a screen for when someone opens its path.
 *
 * @param path   The path.
 * @param screen The screen.
 * @param time   When the server sent it.
 */
function visit( path: string, screen: ScreenDocument, time: number ) {
	const visitedScreen: VisitedScreen = {
		...screen,
		file: getFile( path ),
		time,
	};
	keepScreen( path, visitedScreen );
	nonce = screen.data.nonce;
	rememberScripts( visitedScreen );
	return visitedScreen;
}

/**
 * Checks whether a path is on the screen that the page shows, such as another page of
 * the same list.
 *
 * @param path The path.
 */
const isSameScreen = ( path: string ) =>
	getScreen( path, getPageData()! ) ===
	getScreen( currentPath, getPageData()! );

/** Reads the screen of the page, and returns it the first time. */
function start() {
	if ( currentScreen ) {
		return undefined;
	}
	const screen = readScreen( document, getLocation().data )!;
	currentPath = getPath( window.location.href );
	screen.styles = rememberStyles();
	currentScreen = visit( currentPath, screen, Date.now() );
	rememberPageScripts( screen.scripts );
	rememberNotices();
	settleServerHtml();
	return screen;
}

function getPageScreens(): string[] {
	try {
		return JSON.parse( sessionStorage.getItem( PAGES_KEY ) ?? '[]' );
	} catch {
		return [];
	}
}

/**
 * Checks whether going from the current screen to a path needs a page load. What
 * the scripts of such a screen do can not be undone, so leaving it does too.
 *
 * @param path The path.
 * @return Whether it needs a page load.
 */
function needsPageLoad( path: string ): boolean {
	const page = getPageData();
	if (
		! page ||
		! currentScreen ||
		// All data on the page is about the theme of a preview, or not.
		/[?&]wp_theme_preview=/.test( path + currentPath )
	) {
		return true;
	}
	// Such a script only does that when the page loads, so other rows need that too.
	if ( hasFilledCells() ) {
		rememberPageScreen( currentPath, 'it fills the cells of a column' );
		return true;
	}
	const screens = getPageScreens();
	const next = getScreen( path, page );
	const current = getScreen( currentPath, page );
	return (
		next !== current &&
		( screens.includes( next ) || screens.includes( current ) )
	);
}

function rememberPageScreen( path: string, reason: string ) {
	const name = getScreen( path, getPageData()! );
	if ( getPageScreens().includes( name ) ) {
		return;
	}
	try {
		sessionStorage.setItem(
			PAGES_KEY,
			JSON.stringify( [ ...getPageScreens(), name ] )
		);
	} catch {
		// It takes a request to find out again.
	}
	// eslint-disable-next-line no-console
	console.info(
		`The admin app loads the page of ${ name }, because of a script that may not work without it: ${ reason }`
	);
}

/**
 * Requests the document of a screen, unless that just happened.
 *
 * @param path       The path of the screen.
 * @param isComplete Whether to wait for what is slow. Otherwise the document says when something is not in it.
 * @return The document, or undefined when the server does not have it.
 */
function request(
	path: string,
	isComplete = false
): Promise< Version | undefined > {
	const known = requests.get( path );
	if ( ! isComplete && known && Date.now() - known.time < FRESH_TIME ) {
		return known.response;
	}
	let time = Date.now();
	const response = waitForChanges()
		.then( () => {
			time = Math.max( Date.now(), changeTime + 1 );
			return fetchAdmin( path, {
				headers: { [ HEADER ]: isComplete ? 'complete' : '1' },
			} );
		} )
		.then( async ( result ) => {
			if ( ! result.ok || result.redirected ) {
				return undefined;
			}
			return { time, source: parseScreen( await result.text() ) };
		} )
		.catch( () => undefined );
	if ( ! isComplete ) {
		for ( const [ key, old ] of requests ) {
			if ( Date.now() - old.time >= FRESH_TIME ) {
				requests.delete( key );
			}
		}
		requests.set( path, { time, response } );
	}
	return response;
}

/** Marks the current screen in the menu again, because the user stays there. */
const resetMenu = () =>
	setCurrentMenuItem(
		document.getElementById( 'adminmenu' )!,
		getScreen( currentPath, getPageData()! ),
		getPageData()!
	);

/**
 * Asks before the user loses changes, like the browser does before it leaves a page.
 *
 * @return Whether to go on.
 */
export function canLeave(): boolean {
	const event = document.createEvent( 'BeforeUnloadEvent' );
	event.initEvent( 'beforeunload', false, true );
	window.dispatchEvent( event );
	if (
		( event.defaultPrevented || event.returnValue ) &&
		// eslint-disable-next-line no-alert -- The browser asks the same way.
		! window.confirm(
			__( 'You have unsaved changes. If you go on, they will be lost.' )
		)
	) {
		resetMenu();
		return false;
	}
	// The next screen has other scripts.
	window.onbeforeunload = null;
	return true;
}

/**
 * Checks whether the app can show the current screen again, with new markup. Otherwise,
 * the browser has to send its requests, because the answer needs a page load.
 */
export const canShowAgain = () =>
	!! currentScreen && ! findBlockingScript( currentScreen, currentScreen );

/**
 * Checks whether a URL is one of a file that the app shows.
 *
 * @param url          The URL.
 * @param url.origin
 * @param url.pathname
 * @param url.search
 */
export function isAppUrl( {
	origin,
	pathname,
	search,
}: Pick< URL, 'origin' | 'pathname' | 'search' > ): boolean {
	const page = getPageData();
	return (
		!! page &&
		origin === window.location.origin &&
		pathname.startsWith( `${ page.basePath }/` ) &&
		( pathname.slice( page.basePath.length ) in page.screens ||
			// Such as the one for files, which `post.php` only shows for that post type.
			getScreen( pathname + search, page ) in page.screens )
	);
}

/**
 * Checks whether a link of the current screen only changes something, and leads back to a
 * screen of the app. Those of plugins can do anything, such as start a download.
 *
 * @param link The link.
 */
export function isActionLink( link: HTMLAnchorElement ): boolean {
	const args = new URLSearchParams( link.search );
	return (
		isAppUrl( link ) &&
		args.has( '_wpnonce' ) &&
		! args.has( 'page' ) &&
		isSameWindow( link.target ) &&
		! link.hasAttribute( 'download' )
	);
}

/**
 * Loads the scripts and styles of a screen that the page does not have, without using them yet. The
 * component is one of them, so the last screen stays until the next one can draw.
 *
 * @param screen The screen.
 * @param source Its document.
 * @return Whether the component is here. Otherwise, a page load tries it again.
 */
async function preloadFiles( screen: ScreenDocument, source: Document ) {
	const bundle = getScreenBundle( screen.data );
	const [ styles, , hasComponent ] = await Promise.all( [
		preloadStyles( source ),
		preloadScripts( screen.scripts ),
		! bundle ||
			loadBundle( bundle ).then(
				() => true,
				() => false
			),
	] );
	screen.styles = styles;
	return hasComponent;
}

/**
 * Loads a screen, with the files that the page does not have yet.
 *
 * @param path       The path of the screen.
 * @param isActual   Tells whether someone still waits for the screen.
 * @param isComplete Whether to wait for its slow parts.
 * @return The screen, or undefined when it needs a page load.
 */
async function loadScreen(
	path: string,
	isActual: () => boolean,
	isComplete?: boolean
): Promise< VisitedScreen | undefined > {
	settleCells();
	const version = await request( path, isComplete );
	const screen = version && readScreen( version.source );
	if ( ! screen || ! isActual() ) {
		return undefined;
	}
	// The more screens it knows, the better it knows which scripts all of them have.
	rememberScripts( { ...screen, file: getFile( path ) } );
	const script =
		screen.kind === 'list' && isSameScreen( path )
			? undefined
			: findBlockingScript(
					{ ...screen, file: getFile( path ) },
					currentScreen!
				);
	if ( script ) {
		// eslint-disable-next-line no-console
		console.info(
			`The admin app loads the page of ${ path }, because of a script that can not run again: ${ script }`
		);
		return undefined;
	}
	if ( ! isSameScreen( path ) && hasNewNoticeControls( screen ) ) {
		return undefined;
	}
	if ( ! ( await preloadFiles( screen, version.source ) ) || ! isActual() ) {
		return undefined;
	}
	requests.delete( path );
	return visit( path, screen, version.time );
}

/**
 * Loads another page, once the server has all changes. The browser would stop their requests.
 * When one of them does not work, or there is no connection, the user stays, and a message says why.
 *
 * @param url      The URL.
 * @param isActual Tells whether someone still waits for the page.
 */
async function leavePage( url: string, isActual: () => boolean ) {
	if ( ! window.navigator.onLine ) {
		// The browser would show its own page, and what someone typed would be gone.
		resetMenu();
		showMessage( createOfflineError().message );
		return;
	}
	const changes = await waitForChanges();
	if (
		isActual() &&
		changes.every( ( { status } ) => status === 'fulfilled' )
	) {
		window.location.assign( url );
	}
}

function getActiveColorScheme() {
	return document.body.className.match( /\badmin-color-([\w-]+)\b/ )?.[ 1 ];
}

/**
 * Invalidates cached screens when Profile's AJAX color picker changed the scheme on `body`.
 */
function syncColorScheme() {
	const scheme = getActiveColorScheme();
	if (
		scheme &&
		currentScreen?.data.screen.colorScheme &&
		scheme !== currentScreen.data.screen.colorScheme
	) {
		invalidateScreens();
	}
}

/**
 * Opens a path of the app. A screen that was open before shows right away, unless
 * something changed since then.
 *
 * @param href            The URL.
 * @param options
 * @param options.replace Whether it takes the place of the current step in the history.
 */
async function open( href: string, { replace }: NavigateOptions = {} ) {
	syncColorScheme();
	openedScreens++;
	settleCells();
	startNavigation();
	const navigation = lastNavigation;
	const path = getPath( href );
	preloadBundleForPath( path );
	const { hash } = new URL( href, window.location.href );
	const isCurrent = path === getPath( window.location.href );
	const known = visited.get( path );
	if (
		known?.isDrawn &&
		! isCurrent &&
		known.time > changeTime &&
		! hasPendingChanges() &&
		! needsPageLoad( path ) &&
		! findBlockingScript( known, currentScreen! )
	) {
		if ( canLeave() ) {
			navigate( path + hash, known.data, replace );
		}
		return;
	}
	const isActual = () => navigation === lastNavigation;
	const screen = needsPageLoad( path )
		? undefined
		: await loadScreen( path, isActual );
	if ( ! isActual() ) {
		return;
	}
	if ( ! screen ) {
		// The page load shows what is wrong when the request failed.
		await leavePage( path + hash, isActual );
	} else if ( canLeave() ) {
		navigate( path + hash, screen.data, replace ?? isCurrent );
	}
}

/** A request of a screen. */
export interface SendInit extends RequestInit {
	/** Whether the answer is another screen, such as one that asks first, and not a new version of this one. */
	opensScreen?: boolean;
}

/**
 * Sends a request, and shows the screen that the server answers with. When someone takes the change
 * back, `showUndo()` can show that before the server has done it.
 */
export type Send = (
	url: string,
	init?: SendInit,
	showUndo?: () => void
) => Promise< void >;

/** How the answer to a request shows. */
interface AnswerOptions {
	/** Gets the notices that only confirm the change. */
	onMessage?: ( message: Message ) => void;
	/** Takes the change back, with the link in such a notice. */
	undo?: ( url: string ) => Promise< boolean >;
	/** Whether it takes back a change. The user can be on another screen by then, and stays there. */
	isUndo?: boolean;
	/** Whether the answer is another screen, and not a new version of this one. */
	opensScreen?: boolean;
	/** The navigation that the request belongs to. Undefined when the user has opened something else. */
	navigation?: number;
	/** The path of the screen in the answer, when the request was for that. */
	path?: string;
}

/**
 * Sends a request that changes something, such as the one of a form or of a link with
 * a nonce. The server answers with the screen, and with a notice.
 *
 * It is done when the page shows the answer, so that what the user sees until then can stay
 * until then.
 *
 * @param url     The URL.
 * @param init    The request.
 * @param opened  The number of `openedScreens` when the user made the change.
 * @param options How the answer shows.
 */
async function send(
	url: string,
	init: SendInit | undefined,
	opened: number,
	options: AnswerOptions
) {
	// A change waits for the ones before it. A screen that the user opens in the meantime stays.
	const navigation = opened === openedScreens ? startNavigation() : undefined;
	const response = await fetchAdmin( url, {
		...init,
		headers: { [ HEADER ]: '1' },
	} );
	await showAnswer( response, {
		...options,
		navigation,
		opensScreen: init?.opensScreen,
	} );
}

/**
 * Shows the screen that the server answered a request with.
 *
 * @param response            The answer.
 * @param options             How it shows.
 * @param options.onMessage
 * @param options.undo
 * @param options.isUndo
 * @param options.opensScreen
 * @param options.navigation
 * @param options.path
 * @return The data of the screen.
 */
async function showAnswer(
	response: Response,
	{
		onMessage,
		undo,
		isUndo,
		opensScreen,
		navigation,
		path: ownPath,
	}: AnswerOptions
): Promise< AppData | undefined > {
	const source = parseScreen( await response.text() );
	const screen = readScreen( source );
	invalidateScreens();
	if (
		! screen &&
		response.redirected &&
		// A plugin can have a login of its own. A function never leads to another page.
		( ownPath || source.body.classList.contains( 'login' ) )
	) {
		throw askToLogIn();
	}
	if ( ! screen && ! ( response.ok && response.redirected ) ) {
		const message = source.querySelector( '.wp-die-message' );
		// Lines have no space between them.
		for ( const line of message?.querySelectorAll( 'br, p' ) ?? [] ) {
			line.after( ' ' );
		}
		throw new RequestError(
			message?.textContent?.replace( /\s+/g, ' ' ).trim() ||
				__( 'Something went wrong. Reload the page and try again.' ),
			response.status
		);
	}
	// Without the arguments for the notice.
	const canonical = source
		.getElementById( 'wp-admin-canonical' )
		?.getAttribute( 'href' );
	const isOther = opensScreen && ! response.redirected;
	const path =
		response.redirected || isOther
			? getPath( canonical || response.url )
			: ( ownPath ?? currentPath );
	const isSame = ! isOther && isSameScreen( path );
	const isActual = navigation === lastNavigation;
	const spoken: string[] = [];
	if ( screen && onMessage && undo && ! isOther ) {
		takeMessages(
			screen,
			path,
			undo,
			undefined,
			isSame && isActual ? spoken : undefined
		).forEach( onMessage );
	}
	if ( ! isActual ) {
		if ( screen?.isDrawn && ownPath ) {
			// For when the user goes back.
			await preloadFiles( screen, source );
			visit( ownPath, screen, Date.now() );
		}
		return screen?.data;
	}
	if ( isUndo && ! isSame ) {
		refreshScreen();
		return undefined;
	}
	if (
		! screen ||
		( ! isSame &&
			findBlockingScript(
				{ ...screen, file: getFile( path ) },
				currentScreen!
			) )
	) {
		window.location.assign( response.url );
		return screen?.data;
	}

	if ( ! ( await preloadFiles( screen, source ) ) ) {
		window.location.assign( response.url );
		return screen.data;
	}
	const answer = visit( path, screen, Date.now() + 1 );
	answer.isResult =
		! response.redirected &&
		! isOther &&
		! ownPath &&
		getFile( getPath( response.url ) ) !== getFile( path );
	if ( isSame && screen.kind !== 'page' ) {
		update = answer;
	}
	const shown = new Promise< void >( ( resolve ) => ( onShown = resolve ) );
	navigate( path, answer.data, isSame );
	await shown;
	if ( spoken.length ) {
		// After the title of the screen.
		speak( spoken.join( ' ' ) );
	}
	return answer.data;
}

/**
 * Calls a PHP function that `wp_register_admin_app_function()` has registered, at the address of the
 * current screen. It runs with the hooks and the checks of that screen.
 *
 * A function that changes something also answers with the new version of the screen, which shows
 * before this is done. Such calls belong into `change()` of `useAdminScreen()`.
 *
 * @param name The name.
 * @param args Its arguments.
 * @return What the function returned.
 */
export async function callFunction< Result >(
	name: string,
	...args: unknown[]
): Promise< Result > {
	const opened = openedScreens;
	const path = getPath( window.location.href );
	const postCall = () =>
		fetchAdmin( path, {
			method: 'POST',
			body: JSON.stringify( args ),
			headers: {
				[ HEADER ]: '1',
				'X-WP-Admin-App-Function': name,
				'X-WP-Nonce': nonce ?? getLocation().data.nonce,
				'Content-Type': 'application/json',
			},
		} );
	let response = await postCall();
	const isJson = () =>
		response.headers.get( 'Content-Type' )?.includes( 'json' );
	let answer = isJson() && ( await response.json() );
	if ( answer?.nonce ) {
		// The page was open for a long time, or someone has logged in again. Nothing has run yet.
		nonce = answer.nonce;
		response = await postCall();
		answer = isJson() && ( await response.json() );
	}
	if ( answer ) {
		if ( ! response.ok ) {
			throw new RequestError( answer.message );
		}
		return answer.result;
	}
	const data = await showAnswer( response, {
		navigation: opened === openedScreens ? startNavigation() : undefined,
		path,
	} );
	return data?.result as Result;
}

/**
 * Replaces the current screen with a new version, when it is from a while ago.
 *
 * @param isWanted Tells whether the new version is still the last one.
 */
async function refreshOldScreen( isWanted = () => true ) {
	const path = currentPath;
	const screen = currentScreen;
	if (
		! screen ||
		// The user may have changed something in its markup, and scripts too.
		! screen.isDrawn ||
		( screen.time > changeTime && Date.now() - screen.time < FRESH_TIME )
	) {
		return;
	}
	const navigation = lastNavigation;
	const isActual = () =>
		navigation === lastNavigation && currentScreen === screen && isWanted();
	const version = await loadScreen( path, isActual );
	if ( version && isActual() ) {
		showData( path, version.data );
	}
}

/**
 * Shows a new version of the current screen, because something changed that can be on it.
 *
 * @param isWanted Tells whether to show the answer. The next change can be on its way before it is here.
 */
export async function refreshScreen( isWanted?: () => boolean ) {
	invalidateScreens();
	if ( currentScreen ) {
		currentScreen.time = 0;
		await refreshOldScreen( isWanted );
	}
}

/**
 * Loads all parts of the current screen, and shows them. The scripts of the screen wait
 * for that, because they can work with these parts.
 */
async function completeScreen() {
	const path = currentPath;
	const screen = currentScreen;
	const isActual = () => currentScreen === screen && currentPath === path;
	const version = await loadScreen( path, isActual, true );
	if ( ! isActual() ) {
		return;
	}
	if ( ! version ) {
		window.location.reload();
		return;
	}
	completion = version;
	showData( path, version.data );
}

/** Opens the link of a click in the app, when it leads there. */
let onLinkClick: ( ( event: MouseEvent ) => void ) | undefined;

/**
 * Opens a link in the app, when it leads there. For links whose click does not reach the
 * window, such as the ones of the items in `DataViews`.
 *
 * @param event The click.
 */
export function openLink( event: MouseEvent ) {
	onLinkClick?.( event );
}

/**
 * Listens to links that lead to the app, such as those in the admin menu.
 * @param openPath
 */
function listenToLinks( openPath: ( path: string ) => void ) {
	const page = getPageData();
	const menu = document.getElementById( 'adminmenu' );
	if ( ! page || ! menu ) {
		return undefined;
	}

	const getTarget = ( event: Event ) => {
		const link = ( event.target as Element ).closest?.< HTMLAnchorElement >(
			'a[href]'
		);
		const path = link && getLinkedPath( link, page );
		return path && ! needsPageLoad( path ) ? path : undefined;
	};

	// A screen starts to load when the pointer rests on its link, so it is usually
	// ready by the time of the click.
	let timeout: ReturnType< typeof setTimeout >;
	const onIntent = ( event: Event ) => {
		clearTimeout( timeout );
		const path = getTarget( event );
		if ( path && path !== currentPath && canPreload( path ) ) {
			timeout = setTimeout(
				() => {
					syncColorScheme();
					const known = visited.get( path );
					preloadBundleForPath( path );
					if ( ! known || known.time <= changeTime ) {
						void request( path );
					}
				},
				event.type === 'pointerover' ? INTENT_DELAY : 0
			);
		}
	};

	const onClick = ( event: MouseEvent ) => {
		if (
			// Such as the first tap on a menu with a submenu on a phone.
			event.defaultPrevented ||
			event.button !== 0 ||
			event.metaKey ||
			event.ctrlKey ||
			event.shiftKey ||
			event.altKey
		) {
			return;
		}
		const path = getTarget( event );
		if ( ! path ) {
			const link = (
				event.target as Element
			 ).closest?.< HTMLAnchorElement >( 'a[href]' );
			if (
				link &&
				hasPendingChanges() &&
				[ '', '_self' ].includes( link.target ) &&
				/^https?:$/.test( link.protocol ) &&
				! link.hasAttribute( 'download' ) &&
				! link.getAttribute( 'href' )!.startsWith( '#' )
			) {
				event.preventDefault();
				openedScreens++;
				const navigation = startNavigation();
				void leavePage(
					link.href,
					() => navigation === lastNavigation
				);
			}
			return;
		}
		event.preventDefault();
		setCurrentMenuItem( menu, getScreen( path, page ), page );
		document
			.getElementById( 'wpwrap' )
			?.classList.remove( 'wp-responsive-open' );
		openPath( path );
	};

	const intents = [ 'pointerover', 'pointerdown', 'focusin' ];
	intents.forEach( ( type ) =>
		document.addEventListener( type, onIntent, { passive: true } )
	);
	// On the window, so the listeners of the menu and of the screen run first.
	window.addEventListener( 'click', onClick );
	onLinkClick = onClick;
	return () => {
		clearTimeout( timeout );
		intents.forEach( ( type ) =>
			document.removeEventListener( type, onIntent )
		);
		window.removeEventListener( 'click', onClick );
	};
}

/**
 * Makes the page around the app the one of the screen that the router shows now, and
 * starts the scripts of the screen.
 *
 * @param path  The path.
 * @param parts The markup of the classic screen in it, by the name of the part.
 */
function showCurrentScreen( path: string, parts: Record< string, string > ) {
	const screen = visited.get( path );
	const previous = currentScreen;
	if ( ! screen || ! previous || screen === previous ) {
		return;
	}
	keepScreen( path, screen );
	const isUpdate =
		screen === update || ( screen.kind === 'list' && isSameScreen( path ) );
	const isCompletion = screen === completion;
	const isNewPath = path !== currentPath;
	onShown?.();
	if ( previous.isResult && visited.get( currentPath ) === previous ) {
		visited.delete( currentPath );
	}
	currentScreen = screen;
	currentPath = path;
	showServerHtml( parts, isUpdate || isCompletion );
	if ( isUpdate ) {
		showScreen( screen, previous );
		return;
	}
	if ( ! previous.isPartial ) {
		releaseScripts( previous, screen );
	}
	showScreen( screen, previous );
	if ( isNewPath ) {
		document.querySelector( '.admin-app__page' )?.scrollTo( 0, 0 );
		speak( screen.title );
	}
	if ( findBlockingScript( screen, previous ) ) {
		// It was open before, and the user went back to it.
		window.location.reload();
		return;
	}
	if (
		screen.isPartial ||
		// The user went back to it, and something changed since then.
		( ! screen.isDrawn && screen.time <= changeTime )
	) {
		void completeScreen();
		return;
	}
	const scripts = runScripts( screen, () => currentScreen === screen );
	getPageData()!.scripts = scripts;
	void scripts.then( () => {
		const { hash } = window.location;
		if ( currentScreen === screen && hash ) {
			document
				.getElementById( decodeURIComponent( hash.slice( 1 ) ) )
				?.scrollIntoView();
		}
	} );
}

/**
 * Connects a screen of the admin to the page around the app.
 *
 * The router only knows the data. This requests screens, runs the scripts of plugins, and updates the
 * admin menu, the toolbar and the notices. It loads the page instead when a screen can not work without
 * that.
 *
 * @param data              What PHP knows about the screen. It is another object for every version
 *                          of the screen.
 * @param options
 * @param options.onMessage Shows what a request has changed, or why it did not work.
 * @return How to open a URL and to send a request, and whether one is loading.
 */
export function useAdminNavigation(
	data: ScreenData,
	{ onMessage }: { onMessage?: ( message: string | Message ) => void } = {}
) {
	const { url } = useLocation();
	const isReady = useSyncExternalStore( onPageReady, isPageReady );
	const [ isNavigating, startLoading ] = useTransition();

	const openUrl = useCallback(
		( href: string, options?: NavigateOptions ) =>
			startLoading( () => open( href, options ) ),
		[]
	);

	const [ submit, undo ] = useMemo( () => {
		/**
		 * Says whether it worked.
		 * @param run
		 * @param isUndo
		 */
		const sendWith = (
			run: ( sendRequest: Send ) => Promise< void >,
			isUndo?: boolean
		) =>
			new Promise< boolean >( ( resolve ) => {
				const opened = openedScreens;
				settleCells();
				startLoading( async () => {
					try {
						await run( ( href, init, showUndo ) =>
							send( href, init, opened, {
								onMessage,
								undo: ( undoUrl ) =>
									takeBack( undoUrl, showUndo ),
								isUndo,
							} )
						);
						resolve( true );
					} catch ( error ) {
						onMessage?.( ( error as Error ).message );
						resolve( false );
					}
				} );
			} );
		const takeBack = ( href: string, showUndo?: () => void ) => {
			removeOldMessages();
			const path = new URL( href ).searchParams.get( '_wp_http_referer' );
			return sendWith( ( sendRequest ) => {
				// Another page has other items.
				if ( path === currentPath ) {
					showUndo?.();
				}
				return inOrder( () => sendUndo( href, sendRequest ) );
			}, true );
		};
		return [
			( run: ( sendRequest: Send ) => Promise< void > ) =>
				sendWith( run ),
			takeBack,
		];
	}, [ onMessage ] );

	// Before the browser paints the new screen.
	useLayoutEffect( () => {
		if ( isReady ) {
			// Such as after the editor has moved a post to the trash. A plugin can expect its notice to stay.
			const screen = start();
			if ( screen && onMessage ) {
				takeMessages( screen, currentPath, undo, CORE_NOTICE ).forEach(
					onMessage
				);
			}
			showCurrentScreen( getPath( url ), {
				'': data.html ?? '',
				...data.parts,
			} );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only another screen is a reason to run.
	}, [ url, data, isReady ] );

	useEffect( () => {
		void refreshOldScreen();
	}, [ url ] );

	useEffect( () => {
		const onPopState = () => {
			const { href } = window.location;
			const path = getPath( href );
			preloadBundleForPath( path );
			if ( path === currentPath ) {
				return;
			}
			syncColorScheme();
			const activeScheme = getActiveColorScheme();
			const cached = visited.get( path );
			const known =
				cached &&
				( ! activeScheme ||
					! cached.data.screen.colorScheme ||
					cached.data.screen.colorScheme === activeScheme )
					? cached
					: undefined;
			startNavigation();
			openedScreens++;
			if ( known ) {
				showData( path, known.data );
			} else {
				openUrl( href, { replace: true } );
			}
		};
		window.addEventListener( 'popstate', onPopState );
		return () => window.removeEventListener( 'popstate', onPopState );
	}, [ openUrl ] );

	// Someone can click right after the screen shows.
	useLayoutEffect(
		() => ( isReady ? listenToLinks( openUrl ) : undefined ),
		[ openUrl, isReady ]
	);

	return { navigate: openUrl, submit, undo, isNavigating };
}
