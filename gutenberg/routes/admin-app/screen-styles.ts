/*
 * The stylesheets of plugins are only for their screens. They stay in the page, and those that
 * the current screen does not have are off.
 */

type StyleElement = HTMLStyleElement | HTMLLinkElement;

/** For a stylesheet that is off. The browser still loads it. */
const OFF = 'not all';

/** The styles that the server printed for the screens that were open, with the media they are for. */
const known = new Map< StyleElement, string >();

const isLink = ( element: StyleElement ): element is HTMLLinkElement =>
	element.nodeName === 'LINK';

const getKey = ( element: StyleElement ) =>
	isLink( element ) ? element.href : element.textContent!;

/**
 * Whether the styles are the ones of components, which need them on all screens. The page can also have them from
 * scripts, so they are only here for the order of the others.
 *
 * @param element The element.
 */
const isOfComponents = ( element: StyleElement ) =>
	element.matches( '[data-wp-hash], [data-emotion]' );

const getStyles = ( source: Document ) =>
	Array.from(
		source.querySelectorAll< StyleElement >(
			':is(style, link[rel="stylesheet"]):not(noscript *)'
		)
	);

/**
 * Remembers the styles of the page, before scripts add more.
 *
 * @return The styles.
 */
export function rememberStyles(): StyleElement[] {
	const styles = getStyles( document ).filter(
		( style ) => ! isOfComponents( style )
	);
	styles.forEach( ( style ) => known.set( style, style.media ) );
	return styles;
}

/**
 * Finds the styles of the page that a screen can use where they are: as many as possible that have the order of the
 * screen. A link counts more, because the browser has to load another one.
 *
 * @param wanted The styles of the screen, in its order.
 * @return For each of them, the one of the page, if any.
 */
function findStylesInOrder( wanted: StyleElement[] ) {
	const styles = getStyles( document ).filter(
		( style ) => known.has( style ) || isOfComponents( style )
	);
	const keys = styles.map( getKey );
	const wantedKeys = wanted.map( getKey );
	// The best value for the rest of both lists. This is the longest common subsequence.
	const best = Array.from( { length: wanted.length + 1 }, () =>
		new Array< number >( styles.length + 1 ).fill( 0 )
	);
	const getValue = ( i: number, j: number ) =>
		wantedKeys[ i ] === keys[ j ]
			? best[ i + 1 ][ j + 1 ] + ( isLink( wanted[ i ] ) ? 100 : 1 )
			: 0;
	for ( let i = wanted.length - 1; i >= 0; i-- ) {
		for ( let j = styles.length - 1; j >= 0; j-- ) {
			best[ i ][ j ] = Math.max(
				best[ i + 1 ][ j ],
				best[ i ][ j + 1 ],
				getValue( i, j )
			);
		}
	}
	let j = 0;
	return wanted.map( ( _, i ) => {
		while ( j < styles.length && best[ i ][ j ] === best[ i ][ j + 1 ] ) {
			j++;
		}
		return j < styles.length && getValue( i, j ) === best[ i ][ j ]
			? styles[ j++ ]
			: undefined;
	} );
}

/**
 * Loads the styles of a screen that the page does not have, without a change of the page.
 *
 * The order decides which rule counts, so it has to be the one that the server printed. An element can not move,
 * because the browser would load it again, and the current screen would not have it meanwhile. So when the page has a
 * stylesheet at another place, it gets a second element for it, which the browser has in its cache.
 *
 * @param source The document of the screen.
 * @return Its styles, as they are in the page.
 */
export async function preloadStyles(
	source: Document
): Promise< StyleElement[] > {
	const wanted = getStyles( source );
	const found = findStylesInOrder( wanted );
	const loading: Promise< unknown >[] = [];
	const styles: StyleElement[] = [];
	const previous: Record< string, StyleElement | undefined > = {};
	wanted.forEach( ( element, index ) => {
		// What scripts add to the end of the head is between the two.
		const place = source.head.contains( element ) ? 'head' : 'body';
		let style = found[ index ];
		if ( ! style ) {
			if ( isOfComponents( element ) ) {
				return;
			}
			style = document.importNode( element, true );
			known.set( style, style.media );
			style.media = OFF;
			if ( isLink( style ) ) {
				loading.push(
					new Promise( ( resolve ) => {
						style!.addEventListener( 'load', resolve );
						style!.addEventListener( 'error', resolve );
					} )
				);
			}
			const next = found.find(
				( other, position ) =>
					position > index &&
					other &&
					document[ place ].contains( other )
			);
			if ( previous[ place ] ) {
				previous[ place ].after( style );
			} else if ( next ) {
				next.before( style );
			} else {
				document[ place ].append( style );
			}
		}
		if ( document[ place ].contains( style ) ) {
			previous[ place ] = style;
		}
		if ( ! isOfComponents( style ) ) {
			styles.push( style );
		}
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
