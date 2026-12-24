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
	/** Returns what the user did in it, so that the editor can go on with that. */
	getState: () => {
		scroll: number;
		point?: { x: number; y: number };
		text: string;
	};
}

const PLACE_KEY = 'wpAdminAppCanvas';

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
 * Loads the content of a post.
 *
 * @param path The path of the editor.
 * @return The canvas, or undefined when nobody knows yet where it belongs.
 */
export function createCanvas( path: string ): EditorCanvas | undefined {
	const place = getCanvasPlace();
	const url = new URL( path, window.location.href );
	if ( ! place || ! url.searchParams.has( 'post' ) ) {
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
	const listen = ( source: Document ) => {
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
		getState: () => ( {
			scroll: frame.contentWindow?.scrollY ?? 0,
			point,
			text,
		} ),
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
