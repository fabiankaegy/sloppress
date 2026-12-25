import type { AppData } from './router';

/*
 * PHP prints the data of a screen as JSON, and the markup of the classic screen next to it. So the scripts
 * in that markup run, and scripts of plugins can work with it like on the classic screen.
 */
const DATA_ID = 'wp-admin-app-data';
const PRINTED_ID = 'wp-admin-app-printed';

/** The markup that PHP printed on this page, until its component takes it. By name. */
const printed = new Map< string, Element >();

/**
 * Reads the data of a screen from its document.
 *
 * @param source The document.
 * @return The data, or undefined when the app does not show the screen.
 */
export function readData( source: Document ): AppData | undefined {
	const json = source.getElementById( DATA_ID )?.textContent;
	if ( ! json ) {
		return undefined;
	}
	let data: AppData;
	try {
		data = JSON.parse( json );
	} catch {
		// The connection ended before the page did. Then it loads again.
		return undefined;
	}
	const { screen } = data;
	for ( const element of source.getElementById( PRINTED_ID )?.children ??
		[] ) {
		const name = element.getAttribute( 'data-part' );
		if ( name === '' ) {
			screen.html = element.innerHTML;
		} else if ( name ) {
			screen.parts = { ...screen.parts, [ name ]: element.innerHTML };
		}
		if ( source === document && name !== null ) {
			printed.set( name, element );
		}
	}
	return data;
}

/** Takes the markup out of the page, so that the components can put it in its place. */
export function takePrinted() {
	const element = document.getElementById( PRINTED_ID );
	const notices = element?.querySelector( '#wp-admin-app-notices' );
	if ( notices ) {
		printed.set( 'notices', notices );
	}
	element?.remove();
}

/**
 * Moves the markup that PHP printed into its place.
 *
 * @param name   The name of the part.
 * @param parent The element for it.
 * @return Whether there was one. Only the first component on a page gets it.
 */
export function placePrinted( name: string, parent: Element ): boolean {
	const element = printed.get( name );
	if ( ! element ) {
		return false;
	}
	printed.delete( name );
	parent.replaceChildren( ...element.childNodes );
	return true;
}

/** Forgets the markup that no component took, because another version of the screen shows. */
export const forgetPrinted = () => printed.clear();
