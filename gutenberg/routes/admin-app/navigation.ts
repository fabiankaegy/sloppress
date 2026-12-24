import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useTransition,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNavigation } from '@wordpress/react-server';
import {
	getLinkedPath,
	getScreen,
	getScreenArgs,
	setCurrentMenuItem,
} from './admin-menu';
import { getPageData } from './page';
import {
	addScripts,
	enableScriptStyles,
	findUnknownScript,
	parseScreen,
	readScreen,
	rememberInlineScripts,
	rememberNotices,
	showScreen,
	updateSettingsTime,
	type ScreenDocument,
} from './screen-document';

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

/** When something changed that screens from before may not show. */
let changeTime = 0;

/** The last navigation. Those before it stop when they notice. */
let lastNavigation = 0;

const getPath = ( url: string ) => {
	const { pathname, search } = new URL( url, window.location.href );
	return pathname + search;
};

/**
 * Lets all screens load again before they show, because something changed. Call
 * it after a server function.
 */
export function invalidateScreens() {
	changeTime = Date.now();
	requests.clear();
	// The server function has already sent a new version of this one.
	if ( currentScreen && currentPath === getPath( window.location.href ) ) {
		currentScreen.time = changeTime + 1;
	}
}

function start() {
	const screen = readScreen();
	if ( currentScreen || ! screen ) {
		return;
	}
	currentPath = getPath( window.location.href );
	currentScreen = { ...screen, time: Date.now() };
	visited.set( currentPath, currentScreen );
	rememberInlineScripts();
	rememberNotices();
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
	if ( ! page || ! currentScreen ) {
		return true;
	}
	// Such a script only does that when the page loads, so other rows need that too.
	if (
		page.pluginHtml.some(
			( [ element, html ] ) => element.innerHTML !== html
		)
	) {
		rememberPageScreen( currentPath, 'it fills the cells of a column' );
		return true;
	}
	// Such as a form. Its scripts only work with the elements of the page load.
	if ( ! getScreenArgs( currentPath, page ) ) {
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
 * @param path The path of the screen.
 * @return The document, or undefined when the server does not have it.
 */
function request( path: string ): Promise< Version | undefined > {
	const known = requests.get( path );
	if ( known && Date.now() - known.time < FRESH_TIME ) {
		return known.response;
	}
	const time = Date.now();
	const response = window
		.fetch( path, {
			credentials: 'same-origin',
			// The page has the components, so PHP only has to send their data.
			headers: { 'X-WP-React-Rows': '1' },
		} )
		.then( async ( result ) => {
			if ( ! result.ok || result.redirected ) {
				return undefined;
			}
			const html = await result.text();
			return { time, html, source: parseScreen( html ) };
		} )
		.catch( () => undefined );
	requests.set( path, { time, response } );
	return response;
}

/**
 * Loads a screen, with the scripts that the page does not have yet.
 *
 * @param path     The path of the screen.
 * @param isActual Tells whether someone still waits for the screen.
 * @return The HTML of the screen, or undefined when it needs a page load.
 */
async function loadScreen(
	path: string,
	isActual: () => boolean
): Promise< string | undefined > {
	const version = await request( path );
	const screen = version && readScreen( version.source );
	if ( ! screen || ! isActual() ) {
		return undefined;
	}
	updateSettingsTime( version.source );
	const script = findUnknownScript( version.source );
	if ( script ) {
		rememberPageScreen( path, script );
		return undefined;
	}
	if ( ! ( await addScripts( version.source ) ) ) {
		rememberPageScreen( path, 'it waits for the page to load' );
		return undefined;
	}
	if ( ! isActual() ) {
		return undefined;
	}
	requests.delete( path );
	visited.set( path, { ...screen, time: version.time } );
	return version.html;
}

/**
 * Opens a path of the app. A screen that was open before shows right away, unless
 * something changed since then.
 *
 * @param href     The URL.
 * @param options  The options for the router.
 * @param navigate Shows a page.
 */
async function open( href: string, options: object, navigate: Navigate ) {
	const navigation = ++lastNavigation;
	const path = getPath( href );
	const isCurrent = path === getPath( window.location.href );
	const known = visited.get( path );
	if (
		known &&
		! isCurrent &&
		known.time > changeTime &&
		! needsPageLoad( path )
	) {
		navigate( path, options );
		return;
	}
	const isActual = () => navigation === lastNavigation;
	const html = needsPageLoad( path )
		? undefined
		: await loadScreen( path, isActual );
	if ( ! isActual() ) {
		return;
	}
	if ( html ) {
		navigate( path, {
			replace: isCurrent,
			...options,
			html,
			force: true,
		} );
	} else {
		// The page load shows what is wrong when the request failed.
		window.location.assign( path );
	}
}

/** Sends a request, and shows the screen that the server answers with. */
export type Send = ( url: string, init?: RequestInit ) => Promise< void >;

/**
 * Sends a request that changes something, such as the one of a form or of a link with
 * a nonce. The server answers with the screen, and with a notice.
 *
 * @param url       The URL.
 * @param init      The request.
 * @param navigate  Shows a page.
 * @param onMessage Gets the text of a notice that only confirms the change.
 */
async function send(
	url: string,
	init: RequestInit | undefined,
	navigate: Navigate,
	onMessage?: ( message: string ) => void
) {
	const navigation = ++lastNavigation;
	const response = await window.fetch( url, {
		...init,
		credentials: 'same-origin',
		headers: { 'X-WP-React-Rows': '1' },
	} );
	const html = await response.text();
	const source = parseScreen( html );
	const screen = readScreen( source );
	const page = getPageData()!;
	invalidateScreens();
	if ( ! screen && ! ( response.ok && response.redirected ) ) {
		throw new Error(
			source.querySelector( '.wp-die-message' )?.textContent?.trim() ||
				__( 'Something went wrong. Reload the page and try again.' )
		);
	}
	if ( navigation !== lastNavigation ) {
		return;
	}
	// Without the arguments for the notice.
	const canonical = source
		.getElementById( 'wp-admin-canonical' )
		?.getAttribute( 'href' );
	const path = response.redirected
		? getPath( canonical || response.url )
		: currentPath;
	if (
		! screen ||
		getScreen( path, page ) !== getScreen( currentPath, page )
	) {
		window.location.assign( response.url );
		return;
	}

	updateSettingsTime( source );
	for ( const notice of screen.notices.flatMap( ( node ) =>
		node instanceof Element
			? Array.from( node.querySelectorAll( '.notice-success, .updated' ) )
			: []
	) ) {
		const text = notice.textContent?.trim();
		if ( onMessage && text && ! notice.querySelector( 'a, input' ) ) {
			onMessage( text );
			notice.remove();
		}
	}
	visited.set( path, { ...screen, time: Date.now() + 1 } );
	navigate( path, {
		html,
		force: true,
		replace: true,
		loadingAnimation: false,
		screenReaderAnnouncement: false,
	} );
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
		const link = ( event.target as Element ).closest?.( 'a' );
		const path = link && getLinkedPath( link, page );
		return path && ! needsPageLoad( path ) ? path : undefined;
	};

	// A screen starts to load when the pointer rests on its link, so it is usually
	// ready by the time of the click.
	let timeout: ReturnType< typeof setTimeout >;
	const onIntent = ( event: Event ) => {
		clearTimeout( timeout );
		const path = getTarget( event );
		if ( path && path !== currentPath ) {
			timeout = setTimeout(
				() => {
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
		const path = getTarget( event );
		if (
			! path ||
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
	// On the document, so the listeners of the menu run first.
	document.addEventListener( 'click', onClick );
	return () => {
		clearTimeout( timeout );
		intents.forEach( ( type ) =>
			document.removeEventListener( type, onIntent )
		);
		document.removeEventListener( 'click', onClick );
	};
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
	data: unknown,
	{ onMessage }: { onMessage?: ( message: string ) => void } = {}
) {
	const { url, isPending, navigate } = useNavigation();
	const [ isLoading, startLoading ] = useTransition();

	const openUrl = useCallback(
		( href: string, options: { replace?: boolean } = {} ) =>
			startLoading( () => open( href, options, navigate ) ),
		[ navigate ]
	);

	const submit = useCallback(
		( run: ( sendRequest: Send ) => Promise< void > ) =>
			new Promise< void >( ( resolve ) =>
				startLoading( async () => {
					try {
						await run( ( href, init ) =>
							send( href, init, navigate, onMessage )
						);
					} catch ( error ) {
						onMessage?.( ( error as Error ).message );
					}
					resolve();
				} )
			),
		[ navigate, onMessage ]
	);

	// Before the browser paints the new screen.
	useLayoutEffect( () => {
		start();
		enableScriptStyles();
		const path = getPath( url );
		const screen = visited.get( path );
		if ( screen && currentScreen && screen !== currentScreen ) {
			showScreen( screen, currentScreen );
			currentScreen = screen;
			currentPath = path;
		}
	}, [ url, data ] );

	useEffect( () => {
		void refreshOldScreen( navigate );
	}, [ url, navigate ] );

	useEffect( () => {
		const onPopState = () => void ++lastNavigation;
		window.addEventListener( 'popstate', onPopState );
		return () => window.removeEventListener( 'popstate', onPopState );
	}, [] );

	useEffect( () => listenToLinks( openUrl ), [ openUrl ] );

	return { navigate: openUrl, submit, isNavigating: isLoading || isPending };
}
