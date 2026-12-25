/*
 * The stylesheets of plugins are only for their screens. They stay in the page, and those that
 * the current screen does not have are off.
 */

type StyleElement = HTMLStyleElement | HTMLLinkElement;

/** For a stylesheet that is off. The browser still loads it. */
const OFF = 'not all';

/** The styles that the server printed for the screens that were open, with the media they are for. */
const known = new Map< StyleElement, string >();

const getKey = ( element: StyleElement ) =>
	element instanceof HTMLLinkElement || element.nodeName === 'LINK'
		? ( element as HTMLLinkElement ).href
		: element.textContent!;

/**
 * Returns the styles that the server printed. The ones with this attribute are from components, which
 * need them on all screens.
 *
 * @param source The document.
 */
const getServerStyles = ( source: Document ) =>
	Array.from(
		source.querySelectorAll< StyleElement >(
			':is(style, link[rel="stylesheet"]):not([data-wp-hash], [data-emotion], noscript *)'
		)
	);

/**
 * Remembers the styles of the page, before scripts add more.
 *
 * @return The styles.
 */
export function rememberStyles(): StyleElement[] {
	const styles = getServerStyles( document );
	styles.forEach( ( style ) => known.set( style, style.media ) );
	return styles;
}

/**
 * Loads the styles of a screen that the page does not have, without a change of the page.
 *
 * @param source The document of the screen.
 * @return Its styles, as they are in the page.
 */
export async function preloadStyles(
	source: Document
): Promise< StyleElement[] > {
	const byKey = new Map(
		Array.from( known.keys(), ( style ) => [ getKey( style ), style ] )
	);
	const loading: Promise< unknown >[] = [];
	let previous: StyleElement | undefined;
	const styles = getServerStyles( source ).map( ( element ) => {
		let style = byKey.get( getKey( element ) );
		if ( ! style ) {
			style = document.importNode( element, true );
			known.set( style, style.media );
			style.media = OFF;
			if ( style.nodeName === 'LINK' ) {
				loading.push(
					new Promise( ( resolve ) => {
						style!.addEventListener( 'load', resolve );
						style!.addEventListener( 'error', resolve );
					} )
				);
			}
			// The order decides which rule counts. A script can have removed the one before, and nothing
			// loads next to that.
			if ( previous?.isConnected ) {
				previous.after( style );
			} else {
				document.head.append( style );
			}
		}
		previous = style;
		return style;
	} );
	await Promise.all( loading );
	return styles;
}

/**
 * Turns on the styles of a screen, and all others off.
 *
 * @param styles The styles.
 */
export function showStyles( styles: StyleElement[] ) {
	for ( const [ style, media ] of known ) {
		const next = styles.includes( style ) ? media : OFF;
		if ( style.media !== next ) {
			style.media = next;
		}
	}
}
