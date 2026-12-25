/**
 * Builds a Storybook that needs no PHP, for a review by link: each story is there as PHP rendered it.
 *
 * Storybook builds its own part. Then a browser opens every story once, and this keeps what it loads from WordPress.
 */

const { createHash } = require( 'crypto' );
const fs = require( 'fs' );
const path = require( 'path' );
const playwright = require( 'playwright' );

const BASE = '/wordpress/';
/** Files that a page only loads later, such as another size of an image or a module, are in its code. */
const ADDRESS = /(?:https?:(?:\/\/|\\\/\\\/)localhost:\d+)?(?:\/|\\\/)wordpress(?:\/|\\\/)(?:wp-content|wp-includes|wp-admin)(?:\/|\\\/)[^"'\s)<>?#&,]+/g;
const RELATIVE = /(?:from|import|import\()\s*["'](\.{1,2}\/[^"']+)["']|url\(\s*["']?(?!data:|https?:|\/|#)([^"')?#]+)/g;

/** `getKey()` in `frames.jsx` does the same. */
const getKey = ( text ) => createHash( 'sha256' ).update( text ).digest( 'hex' ).slice( 0, 16 );

const EXTENSIONS = { markup: '.json', site: '.html', styles: '.css' };

/**
 * @param {string}  url             The Storybook that runs on this computer.
 * @param {string}  directory       The one that Storybook has built.
 * @param {Object}  options
 * @param {boolean} options.hasVariations Whether to have the stories in each style variation of the theme.
 */
async function saveStories( url, directory, { hasVariations } ) {
	const files = new Map();
	const { entries } = await ( await fetch( `${ url }/index.json` ) ).json();
	const stories = Object.values( entries ).filter( ( { type } ) => type === 'story' );
	const { variations } = await ( await fetch( `${ url }${ BASE }@story/catalog`, { method: 'POST', body: '{}' } ) ).json();
	const queue = [ '', ...( hasVariations ? Object.keys( variations ) : [] ) ].flatMap( ( variation ) => stories.map( ( { id } ) => ( { id, variation } ) ) );
	const count = queue.length;

	const load = async ( address ) => {
		const [ name ] = address.split( /[?#]/ );
		if ( files.has( name ) || ! /\.\w+$/.test( name ) ) {
			return;
		}
		files.set( name, null );
		const response = await fetch( url + name );
		if ( ! response.ok ) {
			return;
		}
		const content = Buffer.from( await response.arrayBuffer() );
		files.set( name, content );
		if ( /\.(css|m?js)$/.test( name ) ) {
			await Promise.all( [ ...content.toString().matchAll( RELATIVE ) ].map( ( [ , module, asset ] ) => load( path.posix.join( path.posix.dirname( name ), module ?? asset ) ) ) );
		}
	};
	const loadFrom = ( html ) => Promise.all( ( html.match( ADDRESS ) ?? [] ).map( ( address ) => load( address.replaceAll( '\\', '' ).replace( /^https?:\/\/localhost:\d+/, '' ) ) ) );
	/** WordPress writes complete addresses, and this can be in any folder. */
	const makeRelative = ( html ) => html.replace( /(?:https?:(?:\/\/|\\\/\\\/)localhost:\d+)?(\/|\\\/)wordpress(?=\/|\\\/)/g, ( _, slash ) => `..${ slash }..` );

	const browser = await playwright.chromium.launch();
	const work = async () => {
		const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
		const pending = [];
		page.on( 'response', ( response ) => {
			const { pathname } = new URL( response.url() );
			const request = response.request();
			const [ , view, id ] = pathname.match( /\/@story\/(\w+)(?:\/(\w+))?$/ ) ?? [];
			if ( ! EXTENSIONS[ view ] || ! response.ok() ) {
				return;
			}
			const key = id ?? getKey( request.postData() );
			pending.push(
				// The browser forgets an answer when it opens the next story, which can happen first on a slow computer.
				fetch( response.url(), { method: request.method(), body: request.postData() ?? undefined } ).then( async ( answer ) => {
					const text = await answer.text();
					files.set( `${ BASE }@story/${ view }/${ key }${ EXTENSIONS[ view ] }`, Buffer.from( view === 'markup' ? text : makeRelative( text ) ) );
					await loadFrom( text );
				} )
			);
		} );
		while ( queue.length ) {
			const { id, variation } = queue.shift();
			await page.goto( `${ url }/iframe.html?id=${ id }&viewMode=story&globals=view:static;variation:${ variation }` );
			await page.waitForFunction( () => document.querySelector( '.wordpress-frame iframe[data-ready], .wordpress-errors, body.sb-show-errordisplay' ) || ( ! document.querySelector( '.wordpress-story' ) && document.querySelector( 'link[href*="/@story/styles/"]' )?.sheet ), null, { timeout: 60000 } );
			await Promise.all( pending.splice( 0 ) );
			// PHP wrote only a comment for some blocks, and the browser the rest.
			for ( const { blocks, markup } of await page.evaluate( () => window.wordpressMarkup ?? [] ) ) {
				files.set( `${ BASE }@story/markup/${ getKey( JSON.stringify( { blocks } ) ) }.json`, Buffer.from( JSON.stringify( { markup } ) ) );
			}
		}
		await Promise.all( pending );
	};
	try {
		await Promise.all( Array.from( { length: 4 }, work ) );
	} finally {
		await browser.close();
	}

	let size = 0;
	for ( const [ name, content ] of files ) {
		if ( content ) {
			const file = path.join( directory, name );
			fs.mkdirSync( path.dirname( file ), { recursive: true } );
			fs.writeFileSync( file, content );
			size += content.length;
		}
	}
	return { count, size };
}

module.exports = { saveStories };
