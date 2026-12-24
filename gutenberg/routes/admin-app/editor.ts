import { isSameWindow } from './admin-menu';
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
	/** Whether something was saved since it opened. */
	isSaved: boolean;
}

/** What the page of the editor sends. */
interface Message {
	wpAdminAppEditor: string;
	title?: string;
	url?: string;
	hasChanges?: boolean;
}

export interface EditorListeners {
	/** The user follows a link in the editor. */
	onNavigate: ( url: string, hasChanges: boolean ) => void;
	/** The address changed, such as when a new post is saved. */
	onAddress: ( url: string ) => void;
	/** The post was saved. */
	onSave: () => void;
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
		)
	) {
		return undefined;
	}
	const isEditor =
		pathname === `${ page.basePath }/post.php`
			? searchParams.has( 'post' ) &&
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

const post = ( editor: Editor, type: string ) =>
	editor.frame.contentWindow?.postMessage(
		{ wpAdminAppEditor: type },
		window.location.origin
	);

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
	const url = new URL( path, window.location.href );
	url.searchParams.set( ARGUMENT, '1' );
	frame.src = url.href;
	element.append( frame );

	const editor: Editor = {
		path,
		time: Date.now(),
		element,
		frame,
		title: '',
		isSaved: false,
		ready: new Promise( ( resolve ) => {
			listen( frame, 'start', ( { title = '' } ) => {
				editor.title = title;
				frame.title = title;
				setTimeout( () => resolve( true ), CONTENT_TIME );
			} );
			listen( frame, 'ready', () => resolve( true ) );
			frame.addEventListener( 'load', () =>
				setTimeout( () => {
					if ( ! editor.title ) {
						resolve( false );
					}
				}, ANSWER_TIME )
			);
		} ),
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
	listen( frame, 'saved', () => {
		editor.isSaved = true;
		listeners?.onSave();
	} );
	document.body.append( element );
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
 * @return Whether the user can open it, once it is there.
 */
export function prepareEditor( path: string ): Promise< boolean > {
	if ( prepared?.path !== path || Date.now() - prepared.time > FRESH_TIME ) {
		forgetPreparedEditor();
		prepared = load( path );
	}
	return prepared.ready;
}

/**
 * Checks whether the user moved the pointer or the focus to a link.
 *
 * @param event The event of the link.
 */
export const isIntent = ( event: Event ) =>
	! ( event.type === 'pointerover' ? isPointerStill : isReturningFocus );

/** Returns the path of the editor that is open. */
export const getOpenEditor = () => current?.path;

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
	document.title = editor.title;
	document.getElementById( 'wpwrap' )!.inert = true;
	document
		.getElementById( 'wp-admin-app' )
		?.classList.add( 'is-behind-editor' );
	editor.element.inert = false;
	if ( previous ) {
		// It is there already, just with another post.
		editor.element.classList.add( 'is-instant' );
		previous.element.remove();
	}
	// The movement starts from here, and not from where it was before.
	editor.element.style.transition = 'none';
	placeInScreen( editor.element, before.path );
	void editor.element.offsetWidth;
	editor.element.style.transition = '';
	editor.element.classList.add( 'is-open' );
	post( editor, 'open' );
	editor.frame.focus();
}

/**
 * Asks the editor whether it can close. It also unlocks the post.
 *
 * @return Whether there are unsaved changes.
 */
export function leaveEditor(): Promise< boolean > {
	const editor = current;
	return new Promise( ( resolve ) => {
		if ( ! editor ) {
			resolve( false );
			return;
		}
		const done = ( hasChanges: boolean ) => {
			stop();
			clearTimeout( timeout );
			resolve( hasChanges );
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
	if ( current ) {
		post( current, 'open' );
	}
}

/**
 * Returns the link that opened the editor, in the version of the screen that is there now,
 * or the row that a preview is for.
 */
const getOpener = () =>
	Array.from(
		getSurface()?.querySelectorAll< HTMLAnchorElement >( 'a[href]' ) ?? []
	).find(
		( link ) =>
			isVisible( link ) && getLinkedEditorPath( link ) === before?.path
	) ??
	getSurface()?.querySelector< HTMLElement >(
		'.is-selected .dataviews-view-list__item'
	);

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
	isReturningFocus = true;
	getOpener()?.focus( { preventScroll: true } );
	isReturningFocus = false;
	before = undefined;
	isPointerStill = true;
	window.addEventListener( 'pointermove', () => ( isPointerStill = false ), {
		once: true,
	} );
	// Without a movement, there are no animations.
	void Promise.allSettled(
		element
			.getAnimations( { subtree: true } )
			.map( ( { finished } ) => finished )
	).then( () => element.remove() );
	return editor.isSaved;
}
