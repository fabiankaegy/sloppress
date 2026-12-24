import { __ } from '@wordpress/i18n';
import { getScreen, isSameWindow } from './admin-menu';
import {
	createCanvas,
	rememberCanvasPlace,
	type CanvasPlace,
	type EditorCanvas,
} from './editor-canvas';
import { showStatus } from './editor-status';
import { getPageData } from './page';

/**
 * The block editor over the current screen. It is the ordinary page of the editor in a
 * frame, so that plugins find everything they know, and nothing of it is left when it
 * closes. The frame has its last size from the start, and only its visible part changes.
 *
 * The page can be isolated from this one, so both only send messages. The other side is
 * `src/js/_enqueues/admin/admin-app-editor.js`. `navigation.ts` has the addresses.
 */

/** How long an editor that nobody has opened stays. Its post can change meanwhile. */
const FRESH_TIME = 30000;

/** How long to wait for the frame to say that it has an editor, after it has loaded. */
const ANSWER_TIME = 1000;

/** How long to wait for the content of an editor. After that, it shows as it is. */
const CONTENT_TIME = 10000;

/** How long to wait for the editor before the user reads why it is not there yet. */
const SLOW_TIME = 4000;

const ARGUMENT = 'wp_admin_app_editor';

const PREVIEW = '[data-admin-app-editor]';

interface Editor {
	path: string;
	time: number;
	element: HTMLElement;
	frame: HTMLIFrameElement;
	/** The title of its page. */
	title: string;
	/** Whether it shows its post. False when the frame has no editor. */
	ready: Promise< boolean >;
	/** The post as the server shows it, until the editor does. */
	canvas?: EditorCanvas;
	/** Loads the page of the editor, unless it does that already. */
	start: () => void;
	/** Loads it again. */
	restart: () => void;
	/** Whether it is ready. */
	isReady: boolean;
	/** Whether it knows that the user has opened it. */
	isOpened: boolean;
	/** Whether something was saved since it opened. */
	isSaved: boolean;
	/** The editor that it replaces. It still shows its toolbars, until these are there too. */
	previous?: Editor;
}

/** What the page of the editor sends. */
interface Message {
	wpAdminAppEditor: string;
	title?: string;
	url?: string;
	hasChanges?: boolean;
	place?: CanvasPlace;
}

export interface EditorListeners {
	/** The user follows a link in the editor. */
	onNavigate: ( url: string, hasChanges: boolean ) => void;
	/** The address changed, such as when a new post is saved. */
	onAddress: ( url: string ) => void;
	/** The post was saved. */
	onSave: () => void;
	/** The editor that is open does not work in a frame. */
	onFail: () => void;
}

/** The editor that shows. */
let current: Editor | undefined;

/** An editor that the user will probably open. */
let prepared: Editor | undefined;

/** The path that the editor opened with, and the title of the page before that. */
let before: { path: string; title: string } | undefined;

let listeners: EditorListeners | undefined;

/**
 * What did not come from the user: the pointer is on a link because the editor above it has
 * closed, and the link has the focus again.
 */
let isPointerStill = false;
let isReturningFocus = false;

const getSurface = () => document.querySelector( '.admin-app__surface' );

/**
 * Checks whether the browser isolates the page of the editor. Otherwise it stops this one
 * for a moment while it loads.
 */
export const isEditorSeparate = () => 'userAgentData' in window.navigator;

const isVisible = ( element: Element ) => element.getClientRects().length > 0;

/**
 * Finds the preview of what an editor is for. An element with the address of the editor in
 * `data-admin-app-editor` is one.
 *
 * @param path The path of the editor.
 */
const getPreview = ( path: string ) =>
	Array.from(
		getSurface()?.querySelectorAll< HTMLElement >( PREVIEW ) ?? []
	).find(
		( element ) =>
			isVisible( element ) &&
			getEditorPath( element.dataset.adminAppEditor! ) === path
	);

export function setEditorListeners( newListeners: EditorListeners ) {
	if ( ! listeners ) {
		window.addEventListener( 'beforeunload', ( event ) => {
			if ( hasUnsavedText() ) {
				event.preventDefault();
			}
		} );
	}
	listeners = newListeners;
}

/**
 * Returns the path of an editor.
 *
 * @param url The URL.
 * @return The path, or undefined when the URL is for something else.
 */
export function getEditorPath( url: string ): string | undefined {
	const page = getPageData();
	const { origin, pathname, search, searchParams } = new URL(
		url,
		window.location.href
	);
	if (
		! page ||
		origin !== window.location.origin ||
		Array.from( searchParams.keys() ).some( ( name ) =>
			/nonce/i.test( name )
		) ||
		// The app has a screen of its own for it, such as the one of a file.
		getScreen( pathname + search, page ) in page.screens
	) {
		return undefined;
	}
	const isEditor =
		pathname === `${ page.basePath }/post.php`
			? // Templates, and synced patterns from a file, have no number.
				( searchParams.has( 'post' ) ||
					searchParams.has( 'template' ) ) &&
				searchParams.get( 'action' ) === 'edit'
			: pathname === `${ page.basePath }/post-new.php` &&
				page.editors.includes(
					searchParams.get( 'post_type' ) || 'post'
				);
	return isEditor ? pathname + search : undefined;
}

/**
 * Returns the path of the editor that a link opens.
 *
 * @param link The link.
 */
export const getLinkedEditorPath = ( link: HTMLAnchorElement ) =>
	isSameWindow( link.target ) && ! link.hasAttribute( 'download' )
		? getEditorPath( link.href )
		: undefined;

/**
 * Returns the path of the editor that opens from a preview.
 *
 * @param element What the pointer is on.
 */
export function getPreviewedEditorPath( element: Element ) {
	const url =
		element.closest< HTMLElement >( PREVIEW )?.dataset.adminAppEditor;
	return url ? getEditorPath( url ) : undefined;
}

const post = ( editor: Editor, type: string, data?: object ) =>
	editor.frame.contentWindow?.postMessage(
		{ ...data, wpAdminAppEditor: type },
		window.location.origin
	);

/**
 * Tells an editor that the user has opened it. It locks the post then.
 *
 * @param editor The editor.
 * @param canvas What the user did in the canvas that it replaces.
 */
function open( editor: Editor, canvas?: object ) {
	editor.isOpened = true;
	post( editor, 'open', { canvas, isInstant: !! editor.previous } );
}

/**
 * Removes the editor from before, and the ones that it was still replacing itself.
 *
 * @param editor The editor of the next post.
 */
function removePrevious( editor: Editor ) {
	for ( let { previous } = editor; previous; { previous } = previous ) {
		previous.element.remove();
	}
	editor.previous = undefined;
}

/**
 * Cuts the canvas out of the editor from before, so that the next post shows between its
 * toolbars.
 *
 * @param editor The editor of the next post.
 */
function cutCanvas( editor: Editor ) {
	const { canvas, previous } = editor;
	if ( canvas && previous ) {
		const [ top, right, bottom, left ] = canvas.place.map(
			( side ) => `${ side }px`
		);
		const x = `calc(100% - ${ right })`;
		const y = `calc(100% - ${ bottom })`;
		previous.element.style.clipPath = `polygon( evenodd, 0 0, 100% 0, 100% 100%, 0 100%, 0 0, ${ left } ${ top }, ${ left } ${ y }, ${ x } ${ y }, ${ x } ${ top }, ${ left } ${ top } )`;
	}
}

/**
 * Waits for a message of an editor.
 *
 * @param frame    The frame of the editor.
 * @param type     The type of the message.
 * @param callback Gets the message.
 * @return Stops waiting.
 */
function listen(
	frame: HTMLIFrameElement,
	type: string,
	callback: ( message: Message ) => void
) {
	const onMessage = ( { source, origin, data }: MessageEvent ) => {
		if (
			source === frame.contentWindow &&
			origin === window.location.origin &&
			data?.wpAdminAppEditor === type
		) {
			callback( data );
		}
	};
	window.addEventListener( 'message', onMessage );
	return () => window.removeEventListener( 'message', onMessage );
}

/**
 * Puts the closed editor where it grows from: the panel with the preview of its post, or
 * the whole surface.
 *
 * @param element The element of the editor.
 * @param path    The path that it opened with.
 */
function placeInScreen( element: HTMLElement, path: string ) {
	const preview = getPreview( path );
	document
		.getElementById( 'wp-admin-app' )
		?.classList.toggle( 'has-editor-in-preview', !! preview );
	const { top, right, bottom, left } =
		(
			preview?.closest( '.admin-app__panel' ) ?? getSurface()
		)?.getBoundingClientRect() ?? new DOMRect();
	const { clientWidth, clientHeight } = document.documentElement;
	const sides = [ top, clientWidth - right, clientHeight - bottom, left ].map(
		( side ) => `${ Math.max( 0, side ) }px`
	);
	element.style.setProperty( '--admin-app-editor-inset', sides.join( ' ' ) );
	element.style.setProperty(
		'--admin-app-editor-border',
		sides
			.map( ( side ) => `calc(${ side } + var(--wpds-border-radius-xl))` )
			.join( ' ' )
	);
}

/**
 * Loads an editor, which nobody sees yet.
 *
 * @param path The path.
 */
function load( path: string ): Editor {
	const element = document.createElement( 'div' );
	element.className = 'admin-app-editor';
	// It must not take the focus while it loads.
	element.inert = true;
	const frame = document.createElement( 'iframe' );
	frame.className = 'admin-app-editor__frame';
	// Until the page inside has a title.
	frame.title = __( 'The editor is loading' );
	const url = new URL( path, window.location.href );
	url.searchParams.set( ARGUMENT, '1' );
	const canvas = createCanvas( path );
	if ( canvas ) {
		element.append( canvas.frame );
	}

	const waitForEditor = () =>
		new Promise< boolean >( ( resolve ) => {
			listen( frame, 'start', ( { title = '' } ) => {
				editor.title = title;
				frame.title = title;
				if ( editor === current ) {
					document.title = title;
				}
				// It cannot take over text before it is ready.
				setTimeout(
					() => ! canvas?.hasText() && ! early && resolve( true ),
					CONTENT_TIME
				);
			} );
			listen( frame, 'ready', () => resolve( true ) );
			frame.addEventListener( 'load', () => {
				setTimeout(
					() => ! editor.title && resolve( false ),
					ANSWER_TIME
				);
			} );
		} ).then( ( isReady ) => ( editor.isReady = isReady ) );

	const editor: Editor = {
		path,
		time: Date.now(),
		element,
		frame,
		title: '',
		canvas,
		start: () => {
			// With its address, because a frame that gets that later adds a step to the history.
			if ( ! frame.src ) {
				frame.src = url.href;
				element.append( frame );
			}
		},
		restart: () => {
			editor.title = '';
			editor.ready = waitForEditor();
			// Without a step in the history.
			frame.contentWindow?.location.replace( url.href );
		},
		isReady: false,
		isOpened: false,
		isSaved: false,
		ready: waitForEditor(),
	};
	listen( frame, 'navigate', ( { url: target = '', hasChanges = false } ) =>
		listeners?.onNavigate( target, hasChanges )
	);
	listen( frame, 'address', ( { url: address = '' } ) => {
		const { pathname, search } = window.location;
		// The user may have gone back already.
		const isAddress = pathname + search === editor.path;
		editor.path = getEditorPath( address ) ?? editor.path;
		if ( editor === current && isAddress ) {
			listeners?.onAddress( address );
		}
	} );
	listen( frame, 'place', ( { place } ) => {
		rememberCanvasPlace( place! );
		canvas?.setPlace( place! );
		cutCanvas( editor );
	} );
	listen( frame, 'shown', async () => {
		// Another one may have started since.
		await canvas?.finishKey();
		element.classList.remove( 'is-canvas' );
		showStatus( element );
		if ( canvas?.frame.contentDocument?.hasFocus() ) {
			// Someone clicked into it again, and it goes away now. The editor has the focus
			// otherwise, and would lose it here.
			frame.focus();
		}
		// It writes this first, and takes keys itself after that.
		post( editor, 'rest', {
			input: [
				...( canvas?.getRest() ?? [] ),
				{ text: takeEarlyKeys() },
			],
		} );
		canvas?.frame.remove();
		removePrevious( editor );
	} );
	frame.addEventListener( 'keydown', ( event ) => {
		// It was on its way here when the focus moved to the frame, which has its own process.
		const { key, ctrlKey, metaKey } = event;
		if ( ! ctrlKey && ! metaKey ) {
			event.preventDefault();
			post( editor, 'rest', { input: [ { key } ] } );
		}
	} );
	listen( frame, 'saved', () => {
		editor.isSaved = true;
		listeners?.onSave();
	} );
	document.body.append( element );
	if ( canvas && ! isEditorSeparate() ) {
		// After the movement, so that it does not stop. See `showEditor()`.
		void canvas.ready.then( ( is ) => ! is && editor.start() );
	} else {
		editor.start();
	}
	return editor;
}

/** Removes an editor that nobody has opened, for example because its post has changed. */
export function forgetPreparedEditor() {
	prepared?.element.remove();
	prepared = undefined;
}

/**
 * Loads an editor before the user opens it. The server does not lock the post for that.
 * There is only one at a time, because each is a complete page.
 *
 * @param path The path.
 * @return Whether the user can open it, once there is something to see.
 */
export function prepareEditor( path: string ): Promise< boolean > {
	if ( prepared?.path !== path || Date.now() - prepared.time > FRESH_TIME ) {
		forgetPreparedEditor();
		prepared = load( path );
	}
	const { canvas, ready } = prepared;
	return canvas
		? Promise.race( [ canvas.ready.then( ( is ) => is || ready ), ready ] )
		: ready;
}

/**
 * Checks whether the user moved the pointer or the focus to a link.
 *
 * @param event The event of the link.
 */
export const isIntent = ( event: Event ) =>
	! ( event.type === 'pointerover' ? isPointerStill : isReturningFocus );

/** What someone wrote after they asked for a new post, and before there is a place for it. */
let early: string | undefined;

const onEarlyKey = ( event: KeyboardEvent ) => {
	const { key, ctrlKey, metaKey, altKey, target } = event;
	const isField = ( target as Element ).closest?.(
		'input, textarea, select, [contenteditable="true"]'
	);
	if ( early === undefined || isField || ctrlKey || metaKey || altKey ) {
		return;
	}
	if ( key === 'Backspace' ) {
		early = early.slice( 0, -1 );
	} else if ( key === 'Enter' || key.length === 1 ) {
		early += key === 'Enter' ? '\n' : key;
	} else {
		return;
	}
	event.preventDefault();
	event.stopImmediatePropagation();
	writeEarlyKeys();
};

/** Writes them into the canvas of a new post, once it shows. */
function writeEarlyKeys() {
	if ( early && current?.element.classList.contains( 'is-canvas' ) ) {
		current.canvas?.focus( early );
		early = '';
	}
}

/** Keeps what someone writes from here on, until an editor has a place for it. */
export function keepEarlyKeys() {
	early = '';
	window.addEventListener( 'keydown', onEarlyKey, true );
}

/**
 * Stops that.
 *
 * @return What they wrote.
 */
export function takeEarlyKeys(): string {
	window.removeEventListener( 'keydown', onEarlyKey, true );
	const written = early;
	early = undefined;
	return written ?? '';
}

/** Returns the path of the editor that is open. */
export const getOpenEditor = () => current?.path;

/**
 * Waits until an element does not move anymore. Without a movement, there are no animations.
 *
 * @param element The element.
 */
const afterMovement = ( element: HTMLElement ) =>
	Promise.allSettled(
		element
			.getAnimations( { subtree: true } )
			.map( ( { finished } ) => finished )
	);

/**
 * Returns what a canvas would tell about a text, for an editor without one.
 *
 * @param written The text.
 */
function toDraft( written: string ) {
	const [ title, ...lines ] = written.split( '\n' );
	const isInTitle = ! lines.length;
	return {
		scroll: 0,
		text: '',
		draft: {
			title,
			text: lines.join( '\n' ),
			isInTitle,
			caret: title.length,
		},
	};
}

/**
 * Shows the editor that `prepareEditor()` has loaded.
 */
export function showEditor() {
	const editor = prepared;
	const previous = current;
	if ( ! editor ) {
		return;
	}
	prepared = undefined;
	current = editor;
	before ??= {
		path: editor.path,
		title: document.title,
	};
	document.title = editor.title || document.title;
	document.getElementById( 'wpwrap' )!.inert = true;
	document
		.getElementById( 'wp-admin-app' )
		?.classList.add( 'is-behind-editor' );
	editor.element.inert = false;
	if ( previous ) {
		// It is there already, just with another post.
		editor.element.classList.add( 'is-instant' );
		editor.previous = previous;
		previous.element.inert = true;
		post( previous, 'replace' );
		cutCanvas( editor );
	}
	// The movement starts from here, and not from where it was before.
	editor.element.style.transition = 'none';
	placeInScreen( editor.element, before.path );
	void editor.element.offsetWidth;
	editor.element.style.transition = '';
	editor.element.classList.add( 'is-open' );
	const { canvas, element, frame, isReady, start } = editor;
	if ( isReady || ! canvas ) {
		canvas?.frame.remove();
		if ( early === undefined ) {
			frame.focus();
			open( editor );
		} else {
			// It takes the focus when it has written this, and gets the rest after that.
			const written = early;
			early = '';
			open( editor, toDraft( written ) );
		}
		removePrevious( editor );
		return;
	}
	element.classList.add( 'is-canvas' );
	canvas.focus();
	writeEarlyKeys();
	void afterMovement( element ).then( start );
	void takeOver( editor, canvas );
}

/**
 * Lets the editor replace its canvas, once it is ready.
 *
 * What someone wrote stays in the canvas until the editor has it, also when that never happens.
 *
 * @param editor The editor.
 * @param canvas Its canvas.
 */
async function takeOver( editor: Editor, canvas: EditorCanvas ) {
	const { element, ready } = editor;
	const retry = () => {
		editor.restart();
		canvas.focus();
		void takeOver( editor, canvas );
		showStatus( element, __( 'The editor is loading again.' ) );
	};
	const showSlow = ( onRetry?: () => void ) =>
		showStatus(
			element,
			canvas.hasCaret()
				? __( 'The editor is still loading. You can already write.' )
				: __( 'The editor is still loading.' ),
			onRetry
		);
	const timeouts = [
		setTimeout( showSlow, SLOW_TIME ),
		// Not every browser says that a request failed.
		setTimeout( showSlow, CONTENT_TIME, retry ),
	];
	const isReady = await ready;
	timeouts.forEach( clearTimeout );
	await canvas.finishKey();
	if ( editor !== current || editor.ready !== ready ) {
		return;
	}
	if ( isReady ) {
		open( editor, canvas.getState() );
	} else if ( canvas.hasText() ) {
		showStatus(
			element,
			__( 'The editor could not be loaded. Your text is still here.' ),
			retry
		);
	} else {
		listeners?.onFail();
	}
}

/** Whether someone wrote something that the editor does not have yet. */
const hasUnsavedText = () =>
	!! current?.element.classList.contains( 'is-canvas' ) &&
	!! current.canvas?.hasText();

/**
 * Asks the editor whether it can close. It also unlocks the post.
 *
 * @return Whether there are unsaved changes.
 */
export function leaveEditor(): Promise< boolean > {
	const editor = current;
	return new Promise( ( resolve ) => {
		const hasText = hasUnsavedText();
		if ( ! editor?.isOpened ) {
			resolve( hasText );
			return;
		}
		const done = ( hasChanges: boolean ) => {
			stop();
			clearTimeout( timeout );
			resolve( hasChanges || hasText );
		};
		const stop = listen( editor.frame, 'left', ( { hasChanges = false } ) =>
			done( hasChanges )
		);
		const timeout = setTimeout( () => done( false ), ANSWER_TIME );
		post( editor, 'leave' );
	} );
}

/** Goes on with the editor, after `leaveEditor()`. */
export function stayInEditor() {
	if ( current?.isOpened ) {
		open( current );
	}
}

/**
 * Returns the link that opened the editor, in the version of the screen that is there now,
 * or the row that a preview is for.
 */
const getOpener = () => {
	const links = Array.from(
		getSurface()?.querySelectorAll< HTMLAnchorElement >( 'a[href]' ) ?? []
	).filter(
		( link ) =>
			isVisible( link ) && getLinkedEditorPath( link ) === before?.path
	);
	return (
		// The title, and not the preview of a card, which is another one after a change.
		links.find( ( { textContent } ) => textContent?.trim() ) ??
		links[ 0 ] ??
		getSurface()?.querySelector< HTMLElement >(
			'.is-selected .dataviews-view-list__item'
		)
	);
};

/**
 * Gives the focus back to what opened the editor. A list is locked while it loads what the
 * editor has changed, and takes the focus away from its items for that time.
 *
 * @param opener The element.
 */
function returnFocus( opener: HTMLElement ) {
	if ( current || ! opener.isConnected ) {
		return;
	}
	if ( opener.closest( '[inert]' ) ) {
		requestAnimationFrame( () => {
			const { activeElement } = opener.ownerDocument;
			// The user may have gone on already.
			if ( ! getSurface()?.contains( activeElement ) ) {
				returnFocus( opener );
			}
		} );
		return;
	}
	isReturningFocus = true;
	opener.focus( { preventScroll: true } );
	isReturningFocus = false;
	opener.addEventListener(
		'blur',
		() => opener.closest( '[inert]' ) && returnFocus( opener ),
		{ once: true }
	);
}

/**
 * Closes the editor. The screen below can be used at once.
 *
 * @return Whether something was saved.
 */
export function closeEditor(): boolean {
	const editor = current;
	if ( ! editor ) {
		return false;
	}
	current = undefined;
	removePrevious( editor );
	post( editor, 'close' );
	placeInScreen( editor.element, before?.path ?? editor.path );
	const { element } = editor;
	element.inert = true;
	element.classList.remove( 'is-instant' );
	void element.offsetWidth;
	element.classList.remove( 'is-open' );
	document.getElementById( 'wpwrap' )!.inert = false;
	document
		.getElementById( 'wp-admin-app' )
		?.classList.remove( 'is-behind-editor' );
	if ( document.title === editor.title && before ) {
		document.title = before.title;
	}
	const opener = getOpener();
	if ( opener ) {
		returnFocus( opener );
	}
	before = undefined;
	isPointerStill = true;
	window.addEventListener( 'pointermove', () => ( isPointerStill = false ), {
		once: true,
	} );
	void afterMovement( element ).then( () => element.remove() );
	return editor.isSaved;
}
