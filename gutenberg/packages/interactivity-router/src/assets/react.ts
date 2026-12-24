/**
 * Prepares the React components of a page that the router shows. They are in
 * `tools/slopfork/react/`, and `react-islands.ts` in the Interactivity API
 * renders those in router regions.
 */
import { privateApis } from '@wordpress/interactivity';

const { getReactPayloads } = privateApis(
	'I acknowledge that using private APIs means my theme or plugin will inevitably break in the next version of WordPress.'
);

type Payloads = Map< string, object >;

interface ReactServer {
	readPage: ( page: Document ) => Promise< Payloads >;
	showPage: ( url: string, payloads: Payloads ) => void;
}

const getReact = () =>
	( window as { wp?: { reactServer?: ReactServer } } ).wp?.reactServer;

/** The code of inline scripts that ran because of a navigation. */
const inlineScripts = new Set< string >();

/**
 * Runs the scripts that React needs, if they are not in the document yet.
 *
 * @param page    The page with the scripts.
 * @param handles The names of the scripts.
 */
async function loadScripts( page: Document, handles: string[] ) {
	const missing = [
		...page.querySelectorAll< HTMLScriptElement >( 'script[id]' ),
	].filter( ( script ) => {
		const [ , handle, position ] =
			/^(.+)-js(?:-(\w+))?$/.exec( script.id ) ?? [];
		const code = script.text;
		const live = document.getElementById( script.id );
		// Every page only has the translations for its own components.
		const isTranslation =
			handle === 'wp-react-server' && position === 'before';
		return (
			handles.includes( handle ) &&
			! inlineScripts.has( code ) &&
			( ! live ||
				( isTranslation &&
					( live as HTMLScriptElement ).text !== code ) )
		);
	} );
	// They run one after the other, but load at the same time.
	for ( const { src } of missing ) {
		if ( src ) {
			const preload = document.createElement( 'link' );
			preload.rel = 'preload';
			preload.as = 'script';
			preload.href = src;
			document.head.append( preload );
		}
	}
	for ( const script of missing ) {
		const copy = document.createElement( 'script' );
		copy.id = script.id;
		if ( ! script.src ) {
			inlineScripts.add( script.text );
			copy.text = script.text;
			document.head.append( copy );
			continue;
		}
		copy.src = script.src;
		await new Promise( ( resolve, reject ) => {
			copy.onload = resolve;
			copy.onerror = reject;
			document.head.append( copy );
		} );
	}
}

/**
 * Loads what React needs to show a page.
 *
 * @param page The page.
 * @return What the components of the page show, by the names of their islands.
 */
export async function prepareReact( page: Document ): Promise< Payloads > {
	const payloads = getReactPayloads( page );
	const data = page.getElementById( 'wp-react-data' );
	if ( data ) {
		if ( page !== document ) {
			await loadScripts( page, JSON.parse( data.textContent! ).scripts );
		}
		( await getReact()!.readPage( page ) ).forEach( ( payload, name ) =>
			payloads.set( name, payload )
		);
	}
	return payloads;
}

/**
 * Updates the React components that are not a part of a router region.
 *
 * @param url      The URL of the page.
 * @param payloads What `prepareReact()` returned.
 */
export const showReact = ( url: string, payloads: Payloads ) =>
	getReact()?.showPage( url, payloads );
