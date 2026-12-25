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
import { preloadBundleForPath } from './bundles';
import type { Message } from './messages';
import {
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
	updateSettingsTime,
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

/** How long the pointer is on a link before its screen loads. */
const INTENT_DELAY = 80;

/** Says that a request is from the app, which reads the answer and does not show it as a page. */
const HEADER = 'X-WP-Admin-App';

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

/** How often the user opened a screen. */
let openedScreens = 0;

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

const getPath = ( url: string ) => {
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
	const visitedScreen = { ...screen, file: getFile( path ), time };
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

function start() {
	if ( currentScreen ) {
		return;
	}
	const screen = readScreen( document, getLocation().data )!;
	currentPath = getPath( window.location.href );
	screen.styles = rememberStyles();
	currentScreen = visit( currentPath, screen, Date.now() );
	rememberPageScripts( screen.scripts );
	rememberNotices();
	settleServerHtml();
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
		setCurrentMenuItem(
			document.getElementById( 'adminmenu' )!,
			getScreen( currentPath, getPageData()! ),
			getPageData()!
		);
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
 * Loads the scripts and styles of a screen that the page does not have, without using them yet.
 *
 * @param screen The screen.
 * @param source Its document.
 */
async function preloadFiles( screen: ScreenDocument, source: Document ) {
	const [ styles ] = await Promise.all( [
		preloadStyles( source ),
		preloadScripts( screen.scripts ),
	] );
	screen.styles = styles;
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
	updateSettingsTime( version.source );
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
	await preloadFiles( screen, version.source );
	if ( ! isActual() ) {
		return undefined;
	}
	requests.delete( path );
	return visit( path, screen, version.time );
}

/**
 * Loads another page, once the server has all changes. The browser would stop their requests.
 * When one of them does not work, the user stays, and a message says why.
 *
 * @param url      The URL.
 * @param isActual Tells whether someone still waits for the page.
 */
async function leavePage( url: string, isActual: () => boolean ) {
	const changes = await waitForChanges();
	if (
		isActual() &&
		changes.every( ( { status } ) => status === 'fulfilled' )
	) {
		window.location.assign( url );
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

/**
 * Returns the URL that takes back a change. WordPress answers with the page that the request
 * is from, and someone can be on another one by then.
 *
 * @param url  The URL.
 * @param path The path of the screen with the change.
 */
export function getUndoUrl( url: string, path = currentPath ) {
	const undoUrl = new URL( url, window.location.href );
	undoUrl.searchParams.set( '_wp_http_referer', path );
	return undoUrl.href;
}

/**
 * Takes the notices that only confirm a change out of a screen, to show them as messages.
 *
 * One is only read out when the screen shows the same thing in its place, such as a button that says "Saved".
 *
 * @param screen The screen.
 * @param path   Its path.
 * @param undo   Follows a link that takes the change back.
 * @param spoken Gets the texts to read out, when the page is about to show this screen.
 * @return The messages.
 */
function takeMessages(
	screen: ScreenDocument,
	path: string,
	undo: ( url: string ) => void,
	spoken?: string[]
): Message[] {
	// Forms with several buttons or an error do not say it. See `watch-changes.ts`.
	const hasSaved =
		document.querySelector( '[data-admin-app-save]' ) &&
		! screen.notices.some(
			( node ) =>
				node instanceof Element &&
				node.querySelector(
					':is(.notice-error, .error):not(.hide-if-js, .wp-admin-notifications-problem)'
				)
		);
	return screen.notices
		.flatMap( ( node ) =>
			node instanceof Element
				? Array.from(
						node.querySelectorAll( '.notice-success, .updated' )
					)
				: []
		)
		.flatMap( ( notice ) => {
			const [ link, ...others ] = notice.querySelectorAll( 'a' );
			const canUndo = link && isActionLink( link );
			if (
				others.length ||
				notice.querySelector( 'input' ) ||
				// Such as a link to the post. Those of plugins can ask for anything.
				( link && ! canUndo && notice.id !== 'message' )
			) {
				return [];
			}
			const label = link?.textContent?.trim() ?? '';
			const text = notice.textContent?.trim() ?? '';
			const [ before, ...rest ] = label ? text.split( label ) : [ text ];
			let after = rest.join( label );
			if ( ! canUndo && before.trim() ) {
				// "Visit your site to see how it looks." is only about the link.
				after = after.replace( /^\s[^.!?。]*[.!?。]?/, '' );
			}
			const content = ( before + after ).trim();
			if ( label && ! /[.!?。]$/.test( content ) ) {
				// The link is a part of the sentence.
				return [];
			}
			notice.remove();
			const place = notice.getAttribute( 'data-result-in' );
			if ( spoken && ( place === 'row' || ( place && hasSaved ) ) ) {
				spoken.push( content );
				return [];
			}
			return content
				? {
						content,
						actions: link && [
							canUndo
								? {
										label,
										onClick: () =>
											undo(
												getUndoUrl( link.href, path )
											),
									}
								: { label, url: link.href },
						],
					}
				: [];
		} );
}

/** How the answer to a request shows. */
interface AnswerOptions {
	/** Gets the notices that only confirm the change. */
	onMessage?: ( message: Message ) => void;
	/** Takes the change back, with the link in such a notice. */
	undo?: ( url: string ) => void;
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
	if ( ! screen && ! ( response.ok && response.redirected ) ) {
		const message = source.querySelector( '.wp-die-message' );
		// Lines have no space between them.
		for ( const line of message?.querySelectorAll( 'br, p' ) ?? [] ) {
			line.after( ' ' );
		}
		throw new RequestError(
			message?.textContent?.replace( /\s+/g, ' ' ).trim() ||
				__( 'Something went wrong. Reload the page and try again.' )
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
	// The notices of this screen go away with it.
	if ( screen && onMessage && undo && ( isSame || isUndo || ! isActual ) ) {
		takeMessages(
			screen,
			path,
			undo,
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

	updateSettingsTime( source );
	await preloadFiles( screen, source );
	const answer = visit( path, screen, Date.now() + 1 );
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
	const response = await fetchAdmin( path, {
		method: 'POST',
		body: JSON.stringify( args ),
		headers: {
			[ HEADER ]: '1',
			'X-WP-Admin-App-Function': name,
			'X-WP-Nonce': nonce ?? getLocation().data.nonce,
			'Content-Type': 'application/json',
		},
	} );
	if ( response.headers.get( 'Content-Type' )?.includes( 'json' ) ) {
		const answer = await response.json();
		if ( ! response.ok ) {
			nonce = answer.nonce ?? nonce;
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

/** Replaces the current screen with a new version, when it is from a while ago. */
async function refreshOldScreen() {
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
		navigation === lastNavigation && currentScreen === screen;
	const version = await loadScreen( path, isActual );
	if ( version && isActual() ) {
		showData( path, version.data );
	}
}

/** Shows a new version of the current screen, because something changed that can be on it. */
export async function refreshScreen() {
	if ( currentScreen ) {
		currentScreen.time = 0;
		await refreshOldScreen();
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
			const path = new URL( href ).searchParams.get( '_wp_http_referer' );
			return void sendWith( ( sendRequest ) => {
				// Another page has other items.
				if ( path === currentPath ) {
					showUndo?.();
				}
				return inOrder( () => sendRequest( href ) );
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
			start();
			showCurrentScreen( getPath( url ), {
				'': data.html ?? '',
				...data.parts,
			} );
		}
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
			const known = visited.get( path );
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
