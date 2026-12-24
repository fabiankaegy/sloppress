import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useTransition,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNavigation } from '@wordpress/react-server';
import {
	canPreload,
	getLinkedPath,
	getMenuPlace,
	getScreen,
	isSameWindow,
	setCurrentMenuItem,
} from './admin-menu';
import {
	closeEditor,
	forgetPreparedEditor,
	getEditorPath,
	getLinkedEditorPath,
	getOpenEditor,
	getPreviewedEditorPath,
	isEditorSeparate,
	isIntent,
	keepEarlyKeys,
	leaveEditor,
	prepareEditor,
	setEditorListeners,
	showEditor,
	stayInEditor,
	takeEarlyKeys,
} from './editor';
import { ignoreMovedItems } from './menu-hover';
import {
	rememberScreen,
	showMovement,
	wasScrolled,
	type Movement,
} from './motion';
import { settleServerHtml, showServerHtml } from './morph';
import { getPageData } from './page';
import type { Message } from './messages';
import {
	fetchAdmin,
	hasPendingChanges,
	inOrder,
	waitForChanges,
} from './requests';
import type { ScreenData } from './screen';
import {
	enableScriptStyles,
	parseScreen,
	readScreen,
	rememberNotices,
	runSettingsClock,
	showScreen,
	type ScreenDocument,
} from './screen-document';
import {
	findBlockingScript,
	getMissingScreens,
	preloadScripts,
	releaseScripts,
	rememberPageScripts,
	rememberScripts,
	runScripts,
} from './screen-scripts';

/** How long a screen shows without a request for a new version. */
const FRESH_TIME = 30000;

/** How long the pointer is on a link before its screen loads. */
const INTENT_DELAY = 80;

/** The session's screens that need a page load. */
const PAGES_KEY = 'wpAdminAppPages';

/** Another version of a screen, from the server. */
interface Version {
	time: number;
	html: string;
	source: Document;
}

interface VisitedScreen extends ScreenDocument {
	/** The file of the admin, such as `/users.php`. */
	file: string;
	time: number;
}

type Navigate = ( path: string, options?: object ) => void;

/** What the server sent for paths that nobody has opened yet. */
const requests = new Map<
	string,
	{ time: number; response: Promise< Version | undefined > }
>();

/** The screens that were open, by their path. The router has their content. */
const visited = new Map< string, VisitedScreen >();

/** The path of the screen that the page is on, and its document. */
let currentPath = '';
let currentScreen: VisitedScreen | undefined;

/** A newer version of the screen that the page shows, after a form was sent. */
let update: VisitedScreen | undefined;

/** The complete version of a screen that the page shows without its slow parts, or an old one. */
let completion: VisitedScreen | undefined;

/** Shows a page, from the screen that is open. */
let showPage: Navigate | undefined;

/** Opens a path, from the screen that is open. */
let openPath:
	( ( path: string, options?: { replace?: boolean } ) => void ) | undefined;

/** Whether an editor only works with a page load. */
let isLoadingPage = false;

/** Whether the user has already agreed to leave the editor. */
let hasLeftEditor = false;

/** When something changed that screens from before may not show. */
let changeTime = 0;

/** The last navigation. Those before it stop when they notice. */
let lastNavigation = 0;

/** How often the user opened a screen. */
let openedScreens = 0;

/** Tells `send()` that the page shows the answer, or that someone opened something else. */
let onShown: ( () => void ) | undefined;

function startNavigation() {
	takeEarlyKeys();
	onShown?.();
	return ++lastNavigation;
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
 * it after a server function.
 */
export function invalidateScreens() {
	settleCells();
	changeTime = Date.now();
	requests.clear();
	forgetPreparedEditor();
	// The server function has already sent a new version of this one.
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
		visited.set( currentPath, currentScreen );
	}
}

const getFile = ( path: string ) =>
	path.slice( getPageData()!.basePath.length ).split( '?' )[ 0 ];

/**
 * Keeps a screen for when the router shows its path.
 *
 * @param path   The path.
 * @param screen The screen.
 * @param time   When the server sent it.
 */
function visit( path: string, screen: ScreenDocument, time: number ) {
	const visitedScreen = { ...screen, file: getFile( path ), time };
	visited.set( path, visitedScreen );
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

/**
 * Keeps the current screen for the movement to another one.
 *
 * @param path The path of the other one.
 */
function rememberScreenBefore( path: string ) {
	if ( ! getOpenEditor() && ! isSameScreen( path ) ) {
		rememberScreen();
	}
}

/**
 * Finds out how the user moves between two screens. For example, the form of a term is a
 * part of the list of terms.
 *
 * @param screens The path and the document of both, in their order.
 */
function getMovement( ...screens: [ string, ScreenDocument ][] ): Movement {
	const page = getPageData()!;
	const [ from, to ] = screens.map(
		( [ path, { parts } ] ) =>
			parts.adminmenu &&
			getMenuPlace( parts.adminmenu, getScreen( path, page ), page )
	);
	if (
		! from ||
		! to ||
		from.item !== to.item ||
		from.isPart === to.isPart
	) {
		return 'fade';
	}
	return to.isPart ? 'in' : 'out';
}

function start() {
	const screen = readScreen();
	if ( currentScreen || ! screen ) {
		return;
	}
	currentPath = getPath( window.location.href );
	currentScreen = visit( currentPath, screen, Date.now() );
	rememberPageScripts( screen.scripts );
	rememberNotices();
	settleServerHtml();
	if ( getMissingScreens().count ) {
		// In a new browser. Otherwise, the first click would have to wait for it.
		const {
			requestIdleCallback = ( callback: () => void ) =>
				setTimeout( callback, 500 ),
		} = window;
		requestIdleCallback( () => void learnScripts() );
	}
	runSettingsClock();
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
				// The page has the components, so PHP only has to send their data.
				headers: { 'X-WP-React-Rows': isComplete ? 'complete' : '1' },
			} );
		} )
		.then( async ( result ) => {
			if ( ! result.ok || result.redirected ) {
				return undefined;
			}
			const html = await result.text();
			return { time, html, source: parseScreen( html ) };
		} )
		.catch( () => undefined );
	if ( ! isComplete ) {
		requests.set( path, { time, response } );
	}
	return response;
}

const canLoseChanges = () =>
	// eslint-disable-next-line no-alert -- The browser asks the same way.
	window.confirm(
		__( 'You have unsaved changes. If you go on, they will be lost.' )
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
		! canLoseChanges()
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
 * Requests screens that nobody has opened, to know which scripts of plugins all screens have.
 * Otherwise, the first screens in a new browser would load the page. It only requests a screen
 * once when it runs a second time.
 */
async function learnScripts() {
	const page = getPageData()!;
	const { count, files } = getMissingScreens();
	const paths = new Map< string, string >();
	document
		.querySelectorAll< HTMLAnchorElement >( '#adminmenu a[href]' )
		.forEach( ( link ) => {
			const path = getLinkedPath( link, page );
			const file = path && getFile( path );
			if ( file && ! files.includes( file ) && ! paths.has( file ) ) {
				paths.set( file, path );
			}
		} );
	await Promise.all(
		Array.from( paths )
			.slice( 0, count )
			.map( async ( [ file, path ] ) => {
				const version = await request( path );
				const screen = version && readScreen( version.source );
				if ( screen ) {
					rememberScripts( { ...screen, file } );
				}
			} )
	);
}

/**
 * Loads a screen, with the files that the page does not have yet.
 *
 * @param path       The path of the screen.
 * @param isActual   Tells whether someone still waits for the screen.
 * @param isComplete Whether to wait for its slow parts.
 * @return The HTML of the screen, or undefined when it needs a page load.
 */
async function loadScreen(
	path: string,
	isActual: () => boolean,
	isComplete?: boolean
): Promise< string | undefined > {
	settleCells();
	const version = await request( path, isComplete );
	const screen = version && readScreen( version.source );
	if ( ! screen || ! isActual() ) {
		return undefined;
	}
	const getBlockingScript = () =>
		screen.kind === 'list' && isSameScreen( path )
			? undefined
			: findBlockingScript(
					{ ...screen, file: getFile( path ) },
					currentScreen!
				);
	let script = getBlockingScript();
	if ( script && getMissingScreens().count ) {
		rememberScripts( { ...screen, file: getFile( path ) } );
		await learnScripts();
		if ( ! isActual() ) {
			return undefined;
		}
		script = getBlockingScript();
	}
	if ( script ) {
		// eslint-disable-next-line no-console
		console.info(
			`The admin app loads the page of ${ path }, because of a script that can not run again: ${ script }`
		);
		return undefined;
	}
	await preloadScripts( screen.scripts );
	if ( ! isActual() ) {
		return undefined;
	}
	requests.delete( path );
	visit( path, screen, version.time );
	return version.html;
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
 * @param href                  The URL.
 * @param routerOptions         The options for the router.
 * @param routerOptions.replace Whether it is not a step in the history.
 * @param navigate              Shows a page.
 */
async function open(
	href: string,
	routerOptions: { replace?: boolean },
	navigate: Navigate
) {
	const options = {
		...routerOptions,
		...( routerOptions.replace && {
			// It is still the same list, which says how many items the search found.
			screenReaderAnnouncement: false,
		} ),
	};
	openedScreens++;
	settleCells();
	const path = getPath( href );
	if ( getEditorPath( path ) ) {
		await openEditor( path, options );
		return;
	}
	const navigation = startNavigation();
	const isActual = () => navigation === lastNavigation;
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
			rememberScreenBefore( path );
			navigate( path + hash, options );
			closeEditor();
		}
		return;
	}
	const html = needsPageLoad( path )
		? undefined
		: await loadScreen( path, isActual );
	if ( ! isActual() ) {
		return;
	}
	if ( ! html ) {
		// The page load shows what is wrong when the request failed.
		await leavePage( path + hash, isActual );
	} else if ( canLeave() ) {
		rememberScreenBefore( path );
		navigate( path + hash, {
			replace: isCurrent,
			...options,
			html,
			force: true,
		} );
		closeEditor();
	}
}

/** A request of a screen. */
export interface SendInit extends RequestInit {
	/** Whether the answer is another screen, such as one that asks first, and not a new version of this one. */
	opensScreen?: boolean;
}

/**
 * Loads a page, also when the app could open its address. Otherwise, the address of a post
 * opens the editor.
 *
 * @param url The URL.
 */
export function loadPage( url: string ) {
	isLoadingPage = true;
	window.location.assign( url );
}

/**
 * Opens the block editor over the current screen, which stays as it is.
 *
 * @param path              The path of the editor.
 * @param options
 * @param options.replace   Whether the address replaces the current one.
 * @param options.isCurrent Whether the page has the address already, because the user went back or forward to it.
 */
async function openEditor(
	path: string,
	{ replace, isCurrent }: { replace?: boolean; isCurrent?: boolean } = {}
) {
	const navigation = startNavigation();
	if ( path.includes( '/post-new.php' ) ) {
		keepEarlyKeys();
	}
	const isAvailable = await prepareEditor( path );
	if ( navigation !== lastNavigation ) {
		return;
	}
	if ( ! isAvailable ) {
		forgetPreparedEditor();
		isLoadingPage = true;
		const [ title, ...lines ] = takeEarlyKeys().split( '\n' );
		if ( isCurrent && ! title ) {
			window.location.reload();
		} else {
			// WordPress starts a new post with these.
			const url = new URL( path, window.location.href );
			if ( title ) {
				url.searchParams.set( 'post_title', title );
			}
			if ( lines.length ) {
				url.searchParams.set( 'content', lines.join( '\n' ) );
			}
			window.location.assign( url );
		}
		return;
	}
	if ( ! isCurrent ) {
		const from = getPath( window.location.href );
		const isReplacing = replace || path === from;
		window.history[ isReplacing ? 'replaceState' : 'pushState' ](
			isReplacing ? window.history.state : { editorFrom: from },
			'',
			path
		);
	}
	showEditor();
}

/**
 * Closes the editor, and shows what it has changed in the screen below.
 */
function returnToScreen() {
	if ( closeEditor() ) {
		refreshScreen();
	}
}

/**
 * Follows a link in the editor.
 *
 * @param url        The URL.
 * @param hasChanges Whether the editor has unsaved changes.
 */
function openFromEditor( url: string, hasChanges: boolean ) {
	if ( hasChanges && ! canLoseChanges() ) {
		stayInEditor();
		return;
	}
	const page = getPageData()!;
	const link = document.createElement( 'a' );
	link.href = url;
	const path = getLinkedPath( link, page ) ?? getEditorPath( url );
	if ( ! path || ! openPath ) {
		window.location.assign( url );
		return;
	}
	const isSame = isSameScreen( path );
	const isPlain = ! Array.from(
		new URLSearchParams( link.search ).keys()
	).some( ( name ) => name !== 'post_type' );
	if (
		isSame &&
		isPlain &&
		window.history.state?.editorFrom === currentPath
	) {
		// With the filters, the page and the order that it had.
		hasLeftEditor = true;
		window.history.back();
		return;
	}
	if ( isSame ) {
		invalidateScreens();
	}
	openPath( path, { replace: isSame } );
}

/**
 * Handles that the user went back or forward.
 *
 * @param event The event. The router does not get it when an editor opens or closes.
 */
function onPopState( event: PopStateEvent ) {
	openedScreens++;
	startNavigation();
	const path = getPath( window.location.href );
	const editor = getOpenEditor();
	if ( ! editor && ! getEditorPath( path ) ) {
		rememberScreenBefore( path );
		return;
	}
	event.stopImmediatePropagation();
	if ( path === editor ) {
		return;
	}
	void ( async () => {
		if ( editor && ! hasLeftEditor && ( await leaveEditor() ) ) {
			if ( ! canLoseChanges() ) {
				stayInEditor();
				window.history.forward();
				return;
			}
		}
		hasLeftEditor = false;
		if ( getEditorPath( path ) ) {
			await openEditor( path, { isCurrent: true } );
		} else if ( path === currentPath ) {
			returnToScreen();
		} else {
			openPath?.( path, { replace: true } );
		}
	} )();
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
 * @param screen  The screen.
 * @param path    Its path.
 * @param undo    Follows a link that takes the change back.
 * @param isShown Whether the page shows this screen, with the result.
 * @return The messages.
 */
function takeMessages(
	screen: ScreenDocument,
	path: string,
	undo: ( url: string ) => void,
	isShown: boolean
): Message[] {
	const hasError = screen.notices.some(
		( node ) =>
			node instanceof Element &&
			node.querySelector( '.notice-error, .error' )
	);
	const places = [
		'row',
		// Forms with several buttons or an error do not say "Saved".
		! hasError &&
			document.querySelector( '[data-admin-app-save]' ) &&
			'button',
	];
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
			return content
				? {
						content,
						isVisible:
							isShown &&
							places.includes(
								notice.getAttribute( 'data-result-in' ) ?? ''
							),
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

/**
 * Sends a request that changes something, such as the one of a form or of a link with
 * a nonce. The server answers with the screen, and with a notice.
 *
 * It is done when the page shows the answer, so that what the user sees until then can stay
 * until then.
 *
 * @param url               The URL.
 * @param init              The request.
 * @param options
 * @param options.navigate  Shows a page.
 * @param options.onMessage Gets the notices that only confirm the change.
 * @param options.undo      Takes the change back, with the link in such a notice.
 * @param options.isUndo    Whether it takes back a change. The user can be on another screen by then, and stays there.
 * @param options.opened    The number of `openedScreens` when the user made the change.
 */
async function send(
	url: string,
	init: SendInit | undefined,
	{
		navigate,
		onMessage,
		undo,
		isUndo,
		opened,
	}: {
		navigate: Navigate;
		onMessage?: ( message: Message ) => void;
		undo: ( url: string ) => void;
		isUndo?: boolean;
		opened: number;
	}
) {
	// A change waits for the ones before it. A screen that the user opens in the meantime stays.
	const navigation = opened === openedScreens ? startNavigation() : undefined;
	const response = await fetchAdmin( url, {
		...init,
		headers: { 'X-WP-React-Rows': '1' },
	} );
	const html = await response.text();
	const source = parseScreen( html );
	const screen = readScreen( source );
	invalidateScreens();
	if ( ! screen && ! ( response.ok && response.redirected ) ) {
		const message = source.querySelector( '.wp-die-message' );
		// Lines have no space between them.
		for ( const line of message?.querySelectorAll( 'br, p' ) ?? [] ) {
			line.after( ' ' );
		}
		throw new Error(
			message?.textContent?.replace( /\s+/g, ' ' ).trim() ||
				__( 'Something went wrong. Reload the page and try again.' )
		);
	}
	// Without the arguments for the notice.
	const canonical = source
		.getElementById( 'wp-admin-canonical' )
		?.getAttribute( 'href' );
	const isOther = init?.opensScreen && ! response.redirected;
	const path =
		response.redirected || isOther
			? getPath( canonical || response.url )
			: currentPath;
	const isSame = ! isOther && isSameScreen( path );
	const isActual = navigation === lastNavigation;
	// The notices of this screen go away with it.
	if ( screen && onMessage && ( isSame || isUndo || ! isActual ) ) {
		takeMessages( screen, path, undo, isSame && isActual ).forEach(
			onMessage
		);
	}
	if ( ! isActual ) {
		return;
	}
	if ( isUndo && ! isSame ) {
		refreshScreen();
		return;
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
		return;
	}

	await preloadScripts( screen.scripts );
	const answer = visit( path, screen, Date.now() + 1 );
	rememberScreenBefore( path );
	if ( isSame && screen.kind !== 'page' ) {
		update = answer;
	}
	const shown = new Promise< void >( ( resolve ) => ( onShown = resolve ) );
	navigate( path, {
		html,
		force: true,
		replace: isSame,
		loadingAnimation: false,
		screenReaderAnnouncement: false,
	} );
	await shown;
}

/**
 * Replaces the current screen with a new version, when it is from a while ago.
 *
 * @param navigate Shows a page.
 */
async function refreshOldScreen( navigate: Navigate ) {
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
	const html = await loadScreen( path, isActual );
	if ( html && isActual() ) {
		navigate( path, {
			html,
			force: true,
			replace: true,
			loadingAnimation: false,
			screenReaderAnnouncement: false,
		} );
	}
}

/** Shows a new version of the current screen, because something changed that can be on it. */
export function refreshScreen() {
	if ( currentScreen && showPage ) {
		currentScreen.time = 0;
		void refreshOldScreen( showPage );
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
	const html = await loadScreen( path, isActual, true );
	if ( ! isActual() ) {
		return;
	}
	if ( ! html || ! showPage ) {
		window.location.reload();
		return;
	}
	completion = visited.get( path );
	showPage( path, {
		html,
		force: true,
		replace: true,
		loadingAnimation: false,
		screenReaderAnnouncement: false,
	} );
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
 * Loads the editor of a link that the user will probably follow. It is a complete page, so
 * this is not for everyone, and a new post would be in the database already.
 *
 * @param path  The path.
 * @param event What the user did.
 */
function prepareLinkedEditor( path: string, event: Event ) {
	const { navigator } = window as unknown as {
		navigator: {
			connection?: { saveData?: boolean };
		};
	};
	const { pathname, searchParams } = new URL( path, window.location.href );
	if (
		pathname.endsWith( '/post.php' ) &&
		// Another one could do something on the server.
		Array.from( searchParams.keys() ).every( ( name ) =>
			[ 'post', 'action' ].includes( name )
		) &&
		// Only browsers that isolate the page of the editor load it without stopping this one.
		( isEditorSeparate() || event.type === 'pointerdown' ) &&
		( event as PointerEvent ).pointerType !== 'touch' &&
		! navigator.connection?.saveData
	) {
		void prepareEditor( path );
	}
}

/**
 * Listens to links that lead to the app, such as those in the admin menu.
 */
function listenToLinks() {
	const page = getPageData();
	const menu = document.getElementById( 'adminmenu' );
	if ( ! page || ! menu ) {
		return undefined;
	}
	const stopIgnoringMovedItems = ignoreMovedItems( menu );

	const getTarget = ( event: Event ) => {
		const link = ( event.target as Element ).closest?.< HTMLAnchorElement >(
			'a[href]'
		);
		const editor = link && getLinkedEditorPath( link );
		if ( editor ) {
			return editor;
		}
		const path = link && getLinkedPath( link, page );
		return path && ! needsPageLoad( path ) ? path : undefined;
	};

	// A screen starts to load when the pointer rests on its link, so it is usually
	// ready by the time of the click.
	let timeout: ReturnType< typeof setTimeout >;
	const onIntent = ( event: Event ) => {
		clearTimeout( timeout );
		const path = isIntent( event )
			? ( getTarget( event ) ??
				getPreviewedEditorPath( event.target as Element ) )
			: undefined;
		if ( ! path || path === currentPath ) {
			return;
		}
		// This one does not lock the post, unlike other requests of its address.
		const isEditor = !! getEditorPath( path );
		if ( isEditor || canPreload( path ) ) {
			timeout = setTimeout(
				() => {
					if ( isEditor ) {
						prepareLinkedEditor( path, event );
						return;
					}
					const known = visited.get( path );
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
		if ( ! getEditorPath( path ) ) {
			setCurrentMenuItem( menu, getScreen( path, page ), page );
		}
		document
			.getElementById( 'wpwrap' )
			?.classList.remove( 'wp-responsive-open' );
		openPath?.( path );
	};

	// Scripts that open an editor by its address, such as the commands.
	const onNavigate = ( event: NavigateEvent ) => {
		const { url, sameDocument } = event.destination;
		const path = getEditorPath( url );
		if (
			path &&
			// Such as a form that loads itself again after it was saved.
			path !== getPath( window.location.href ) &&
			event.cancelable &&
			! sameDocument &&
			! isLoadingPage &&
			event.navigationType !== 'reload' &&
			event.downloadRequest === null
		) {
			event.preventDefault();
			openPath?.( path );
		}
	};
	window.navigation?.addEventListener( 'navigate', onNavigate );

	const intents = [ 'pointerover', 'pointerdown', 'focusin' ];
	intents.forEach( ( type ) =>
		document.addEventListener( type, onIntent, { passive: true } )
	);
	// On the window, so the listeners of the menu and of the screen run first.
	window.addEventListener( 'click', onClick );
	onLinkClick = onClick;
	return () => {
		stopIgnoringMovedItems();
		window.navigation?.removeEventListener( 'navigate', onNavigate );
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
	const isUpdate =
		screen === update || ( screen.kind === 'list' && isSameScreen( path ) );
	const isCompletion = screen === completion;
	const previousPath = currentPath;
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
	if ( path !== previousPath ) {
		if ( wasScrolled() ) {
			document.querySelector( '.admin-app__page' )?.scrollTo( 0, 0 );
		}
		showMovement(
			getMovement( [ previousPath, previous ], [ path, screen ] )
		);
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
	void runScripts( screen, () => currentScreen === screen ).then( () => {
		const { hash } = window.location;
		if ( currentScreen === screen && hash ) {
			document
				.getElementById( decodeURIComponent( hash.slice( 1 ) ) )
				?.scrollIntoView();
		}
	} );
}

/**
 * Connects a screen of the admin to the router, which the site also uses.
 *
 * The router shows the content of a page. This does what an admin screen needs
 * around that: it requests screens, runs the scripts of plugins, and updates the
 * admin menu, the toolbar and the notices. It loads the page instead when a screen
 * can not work without that.
 *
 * @param data              What the server rendered the screen with. It is another object
 *                          for every version of the screen.
 * @param options
 * @param options.onMessage Shows what a request has changed, or why it did not work.
 * @return How to open a URL and to send a request, and whether one is loading.
 */
export function useAdminNavigation(
	data: ScreenData,
	{ onMessage }: { onMessage?: ( message: string | Message ) => void } = {}
) {
	const { url, isPending, navigate } = useNavigation();
	const [ isLoading, startLoading ] = useTransition();

	const openUrl = useCallback(
		( href: string, options: { replace?: boolean } = {} ) =>
			startLoading( () => open( href, options, navigate ) ),
		[ navigate ]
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
							send( href, init, {
								navigate,
								onMessage,
								undo: ( undoUrl ) =>
									takeBack( undoUrl, showUndo ),
								isUndo,
								opened,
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
	}, [ navigate, onMessage ] );

	// Before the browser paints the new screen.
	useLayoutEffect( () => {
		start();
		enableScriptStyles();
		showPage = navigate;
		showCurrentScreen( getPath( url ), {
			'': data.html ?? '',
			...data.parts,
		} );
	}, [ url, data, navigate ] );

	useEffect( () => {
		void refreshOldScreen( navigate );
	}, [ url, navigate ] );

	useEffect( () => {
		openPath = openUrl;
	}, [ openUrl ] );

	// Someone can click right after the screen shows.
	useLayoutEffect( () => {
		getPageData()!.onPopState = onPopState;
		setEditorListeners( {
			onNavigate: openFromEditor,
			onFail: () => {
				isLoadingPage = true;
				window.location.reload();
			},
			onAddress: ( address ) =>
				window.history.replaceState(
					window.history.state,
					'',
					address
				),
			onSave: () => {
				invalidateScreens();
				// So that the screen is there when the editor closes.
				void request( currentPath );
			},
		} );
		return listenToLinks();
	}, [] );

	return {
		navigate: openUrl,
		submit,
		undo,
		isNavigating: isLoading || isPending,
	};
}
