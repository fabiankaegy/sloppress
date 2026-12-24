/**
 * The content of a post as the server shows it, in the place of the canvas of the editor.
 * It is there right after a click, and looks the same, so nobody sees when the editor
 * replaces it. See `src/wp-admin/includes/editor-canvas.php`.
 */
import { __ } from '@wordpress/i18n';

/** Where the canvas is in the window: the space on its four sides, in pixels. */
export type CanvasPlace = [
	top: number,
	right: number,
	bottom: number,
	left: number,
];

export interface EditorCanvas {
	frame: HTMLIFrameElement;
	/** Whether there is something to see. False when it could look different in the editor. */
	ready: Promise< boolean >;
	place: CanvasPlace;
	setPlace: ( place: CanvasPlace ) => void;
	/** Gives the focus to it, and to the title of a new post, with what someone wrote already. */
	focus: ( text?: string ) => void;
	/** Waits until the browser has written a key that the user pressed, also in Japanese. */
	finishKey: () => Promise< void >;
	/** Whether someone has written something in it. */
	hasText: () => boolean;
	/** Whether someone can write in it. */
	hasCaret: () => boolean;
	/** Returns what the user did since `getState()`. */
	getRest: () => Input[];
	/** Returns what the user did in it, so that the editor can go on with that. */
	getState: () => {
		scroll: number;
		point?: { x: number; y: number };
		text: string;
		draft?: Draft;
	};
}

/** What someone wrote in a new post before the editor was there. */
interface Draft {
	title: string;
	text: string;
	/** Whether the caret is in the title, and how many characters of it are before the caret. */
	isInTitle: boolean;
	caret: number;
}

/** What someone entered while the editor took over: a key, or text at once. */
type Input =
	| { key: string }
	| { text: string; html?: string }
	/** They went to the other field of a new post. */
	| { isInTitle: boolean };

const PLACE_KEY = 'wpAdminAppCanvas';

const PLACEHOLDER = '[data-rich-text-placeholder]';

/** In the editor, the placeholder is an element in the field, and a block has no focus ring. */
const DRAFT_STYLE = `
	[contenteditable] {
		outline: none !important;
		pointer-events: auto !important;
		white-space: pre-wrap;
	}
	[contenteditable]::after {
		all: unset !important;
	}
	[contenteditable]${ PLACEHOLDER }::after {
		content: attr( data-rich-text-placeholder ) !important;
		opacity: 0.62 !important;
		pointer-events: none !important;
	}
`;

/** The editor has no sidebar on small screens. */
const getPlaceKey = () =>
	window.matchMedia( '(min-width: 782px)' ).matches
		? PLACE_KEY
		: `${ PLACE_KEY }Small`;

/**
 * Keeps where the canvas is. The sidebar, the toolbars and the settings of the user decide
 * that, so only the editor knows it.
 *
 * @param place The place.
 */
export function rememberCanvasPlace( place: CanvasPlace ) {
	try {
		localStorage.setItem( getPlaceKey(), JSON.stringify( place ) );
	} catch {
		// The next editor opens when it is ready.
	}
}

function getCanvasPlace(): CanvasPlace | undefined {
	try {
		return JSON.parse( localStorage.getItem( getPlaceKey() ) ?? '' );
	} catch {
		return undefined;
	}
}

/**
 * Checks whether the text of a document will not change anymore. Its images can be missing.
 *
 * @param source The document.
 */
const hasStyles = ( source: Document ) =>
	source.readyState !== 'loading' &&
	Array.from( source.querySelectorAll( 'link[rel="stylesheet"]' ) ).every(
		( link ) => ( link as HTMLLinkElement ).sheet
	);

/**
 * Lets people write in an empty field of a new post.
 *
 * @param field The field, which has a placeholder.
 */
function makeEditable( field: HTMLElement ) {
	const label =
		field.querySelector< HTMLElement >( PLACEHOLDER )!.dataset
			.richTextPlaceholder!;
	field.contentEditable = 'plaintext-only';
	field.role = 'textbox';
	field.ariaMultiLine = 'true';
	field.ariaLabel = label;
	field.replaceChildren();
	const update = () => {
		if ( field.textContent ) {
			delete field.dataset.richTextPlaceholder;
		} else {
			// Browsers leave a line break behind. The placeholder is in `::after`.
			field.replaceChildren();
			field.dataset.richTextPlaceholder = label;
		}
	};
	update();
	field.addEventListener( 'input', update );
}

/**
 * Lets people write the title and the first line of a new post.
 *
 * @param source The document.
 * @return The fields, if there are some, and what is in them.
 */
function createDraft( source: Document ) {
	const title = source.querySelector< HTMLElement >(
		`.editor-post-title:has( ${ PLACEHOLDER } )`
	);
	const text = source.querySelector< HTMLElement >(
		`.is-root-container > p:only-child:has( ${ PLACEHOLDER } )`
	);
	const fields = [ title, text ].filter( ( field ) => field !== null );
	if ( ! fields.length ) {
		return undefined;
	}
	// Whether the browser has not written a key yet, or waits for others, as in Japanese.
	let isWriting = false;
	let isComposing = false;
	source.addEventListener( 'keydown', ( { key } ) => {
		isWriting = key.length === 1;
	} );
	source.addEventListener( 'input', () => ( isWriting = false ) );
	source.addEventListener( 'compositionstart', () => ( isComposing = true ) );
	source.addEventListener( 'compositionend', () => ( isComposing = false ) );
	source.defaultView?.addEventListener( 'blur', () => {
		isWriting = isComposing = false;
	} );
	source.body.inert = false;
	source.querySelector< HTMLElement >( '.is-root-container' )!.inert = ! text;
	fields.forEach( makeEditable );
	// The document forgets it when the editor takes the focus.
	let [ field ] = fields;
	fields.forEach( ( item ) =>
		item.addEventListener( 'focus', () => ( field = item ) )
	);
	source.head.append(
		Object.assign( source.createElement( 'style' ), {
			textContent: DRAFT_STYLE,
		} )
	);
	title?.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Enter' && ! event.isComposing ) {
			event.preventDefault();
			text?.focus();
		}
	} );
	return {
		focus: ( written: string ) => {
			field.focus();
			if ( written ) {
				const [ line, ...lines ] = written.split( '\n' );
				source.execCommand( 'insertText', false, line );
				if ( lines.length && text ) {
					text.focus();
					source.execCommand(
						'insertText',
						false,
						lines.join( '\n' )
					);
				}
			}
		},
		finishKey: async () => {
			// Some keys write nothing.
			const end = Date.now() + 50;
			while ( isComposing || ( isWriting && Date.now() < end ) ) {
				await new Promise( ( resolve ) => setTimeout( resolve, 4 ) );
			}
		},
		get: (): Draft => {
			const selection = source.getSelection();
			return {
				title: title?.textContent?.replaceAll( '\n', ' ' ) ?? '',
				text: text?.textContent ?? '',
				isInTitle: field === title,
				caret:
					selection?.anchorNode?.nodeType === Node.TEXT_NODE
						? selection.anchorOffset
						: 0,
			};
		},
	};
}

/**
 * Loads the content of a post.
 *
 * @param path The path of the editor.
 * @return The canvas, or undefined when nobody knows yet where it belongs.
 */
export function createCanvas( path: string ): EditorCanvas | undefined {
	const place = getCanvasPlace();
	const url = new URL( path, window.location.href );
	const isNew = url.pathname.endsWith( '/post-new.php' );
	// Templates have no picture.
	if ( ! place || ! ( isNew || url.searchParams.has( 'post' ) ) ) {
		return undefined;
	}
	url.searchParams.set( 'action', 'canvas' );
	const frame = document.createElement( 'iframe' );
	frame.className = 'admin-app-editor__canvas';
	frame.src = url.href;
	// Its content is inert, because the editor has the same.
	frame.title = __( 'The editor is loading' );
	frame.tabIndex = -1;

	let point: { x: number; y: number } | undefined;
	let text = '';
	let draft: ReturnType< typeof createDraft >;
	let isTakenOver = false;
	let isInTitle: boolean | undefined;
	const input: Input[] = [];
	const listen = ( source: Document ) => {
		source.addEventListener(
			'keydown',
			( event ) => {
				const { key, metaKey, ctrlKey } = event;
				if ( isTakenOver && ! metaKey && ! ctrlKey ) {
					event.preventDefault();
					event.stopImmediatePropagation();
					input.push( { key } );
				}
			},
			true
		);
		source.addEventListener( 'compositionend', ( { data } ) => {
			if ( isTakenOver ) {
				input.push( { text: data } );
			}
		} );
		source.addEventListener( 'paste', ( event ) => {
			const pasted = event.clipboardData?.getData( 'text/plain' ) ?? '';
			if ( isTakenOver ) {
				event.preventDefault();
				input.push( {
					text: pasted,
					html: event.clipboardData?.getData( 'text/html' ),
				} );
			} else if ( point ) {
				text += pasted;
			}
		} );
		draft = isNew ? createDraft( source ) : undefined;
		if ( draft ) {
			// A click into the other field belongs between the keys before and after it.
			source.addEventListener( 'focusin', ( { target } ) => {
				const isNowInTitle = ( target as Element ).matches(
					'.editor-post-title'
				);
				if ( isTakenOver && isNowInTitle !== isInTitle ) {
					isInTitle = isNowInTitle;
					input.push( { isInTitle } );
				}
			} );
			return;
		}
		source.addEventListener( 'click', ( { pageX, pageY } ) => {
			point = { x: pageX, y: pageY };
			text = '';
		} );
		source.addEventListener( 'keydown', ( event ) => {
			const { key, metaKey, ctrlKey } = event;
			if ( point && key.length === 1 && ! metaKey && ! ctrlKey ) {
				text += key;
				event.preventDefault();
			}
		} );
	};

	const canvas: EditorCanvas = {
		frame,
		place,
		setPlace: ( newPlace ) => {
			const [ top, right, bottom, left ] = newPlace;
			canvas.place = newPlace;
			frame.style.top = `${ top }px`;
			frame.style.left = `${ left }px`;
			frame.style.width = `calc(100% - ${ left + right }px)`;
			frame.style.height = `calc(100% - ${ top + bottom }px)`;
		},
		focus: ( written = '' ) => {
			frame.focus();
			draft?.focus( written );
		},
		finishKey: async () => draft?.finishKey(),
		hasText: () => {
			const { title, text: firstLine } = draft?.get() ?? {};
			return !! ( text || title || firstLine );
		},
		hasCaret: () => !! ( draft || point ),
		getRest: () => input,
		getState: () => {
			isTakenOver = true;
			isInTitle = draft?.get().isInTitle;
			return {
				scroll: frame.contentWindow?.scrollY ?? 0,
				point,
				text,
				draft: draft?.get(),
			};
		},
		ready: new Promise( ( resolve ) => {
			// It has no scripts that could say when its styles are there.
			const interval = setInterval( () => {
				const source = frame.contentDocument;
				if ( ! frame.isConnected ) {
					clearInterval( interval );
				}
				if (
					! source?.documentElement?.hasAttribute( 'data-wp-canvas' )
				) {
					return;
				}
				if ( hasStyles( source ) ) {
					clearInterval( interval );
					listen( source );
					void source.fonts.ready.then( () => resolve( true ) );
				}
			}, 8 );
			frame.addEventListener( 'load', () => {
				if (
					! frame.contentDocument?.documentElement.hasAttribute(
						'data-wp-canvas'
					)
				) {
					clearInterval( interval );
					resolve( false );
				}
			} );
		} ),
	};
	canvas.setPlace( place );
	return canvas;
}
