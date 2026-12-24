/**
 * External dependencies
 */
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/*
 * What a screen of the admin may load. These numbers do not depend on how busy a computer
 * is, so there are no times. When a screen needs more, change its number in the file, and
 * say in the pull request why it is worth it. When it needs less, lower the number.
 */
const FILE = 'tools/slopfork/admin/budget.json';
const budget = JSON.parse( readFileSync( FILE, 'utf8' ) );

const SCREENS = {
	Dashboard: 'index.php',
	Posts: 'edit.php',
	Media: 'upload.php',
	Comments: 'edit-comments.php',
	Categories: 'edit-tags.php?taxonomy=category',
	Plugins: 'plugins.php',
	Users: 'users.php',
	Settings: 'options-general.php',
};

const UNITS = {
	js: 'KB of JavaScript',
	css: 'KB of CSS',
	html: 'KB of HTML',
	files: 'JavaScript and CSS files',
	queries: 'queries',
	styled: 'thousand elements whose styles the browser calculates',
};

const sizes = new Map();

/**
 * Returns the size of a file for visitors: minified, if there is such a file, and compressed.
 *
 * @param {Object} request The request context.
 * @param {string} url     The URL.
 * @return {Promise<number>} The size in KB.
 */
async function getSize( request, url ) {
	if ( ! sizes.has( url ) ) {
		const minified = await request.get(
			url.replace( /(?<!\.min)\.(js|css)(?=\?|$)/, '.min.$1' )
		);
		const file =
			minified.ok() &&
			! /html/.test( minified.headers()[ 'content-type' ] )
				? minified
				: await request.get( url );
		sizes.set( url, gzipSync( await file.body() ).length / 1000 );
	}
	return sizes.get( url );
}

/**
 * Counts how many elements get styles during something. An element counts each time, so
 * a rule that makes the browser calculate the whole page again shows up here.
 *
 * @param {Object}   page     The page.
 * @param {Function} callback What to watch, such as loading the page.
 * @return {Promise<number>} The number.
 */
async function countStyled( page, callback ) {
	const client = await page.context().newCDPSession( page );
	let count = 0;
	client.on( 'Tracing.dataCollected', ( { value } ) => {
		for ( const { name, args } of value ) {
			if ( name === 'UpdateLayoutTree' ) {
				count += args.elementCount ?? 0;
			}
		}
	} );
	await client.send( 'Tracing.start', {
		traceConfig: { includedCategories: [ 'devtools.timeline' ] },
	} );
	await callback();
	const complete = new Promise( ( resolve ) =>
		client.once( 'Tracing.tracingComplete', resolve )
	);
	await client.send( 'Tracing.end' );
	await complete;
	await client.detach();
	return count;
}

test.use( { extraHTTPHeaders: { 'X-E2E-Count-Queries': '1' } } );

test.describe( 'The budget of the admin', () => {
	test.beforeEach( async ( { muPlugin } ) => {
		await muPlugin.write(
			'count-queries.php',
			readFileSync( 'tests/e2e/assets/count-queries.php', 'utf8' )
		);
	} );

	for ( const [ name, path ] of Object.entries( SCREENS ) ) {
		test( `is enough for the screen ${ name }`, async ( {
			admin,
			page,
		} ) => {
			const urls = new Set();
			page.on( 'response', ( response ) => {
				if (
					response.url().startsWith( 'http' ) &&
					[ 'script', 'stylesheet' ].includes(
						response.request().resourceType()
					)
				) {
					urls.add( response.url() );
				}
			} );
			await admin.visitAdminPage( path );
			await page.waitForLoadState( 'networkidle' );
			const styled = await countStyled( page, async () => {
				await page.reload();
				await page.waitForLoadState( 'networkidle' );
			} );

			const added = await countStyled( page, () =>
				page.evaluate( async () => {
					document.body.append( document.createElement( 'div' ) );
					await new Promise( ( resolve ) =>
						requestAnimationFrame( () => setTimeout( resolve ) )
					);
				} )
			);
			// A class on a row, such as when the pointer is there.
			const changed = await countStyled( page, () =>
				page.evaluate( async () => {
					document
						.querySelector( '#wp-admin-app :is(tr, h2, h1)' )
						.classList.add( 'is-changed' );
					await new Promise( ( resolve ) =>
						requestAnimationFrame( () => setTimeout( resolve ) )
					);
				} )
			);
			expect(
				changed,
				'A class makes the browser calculate the styles of the rest again. Is there a new rule with an attribute in :has()?'
			).toBeLessThan( 200 );
			expect(
				added,
				'Something new on the page makes the browser calculate the styles of the rest again. Is there a new rule with body:has()?'
			).toBeLessThan( 100 );

			const files = {};
			const used = {
				js: 0,
				css: 0,
				html: 0,
				files: urls.size,
				queries: Infinity,
				styled: Math.round( styled / 1000 ),
			};
			for ( const url of urls ) {
				const size = await getSize( page.request, url );
				used[ /\.css(\?|$)/.test( url ) ? 'css' : 'js' ] += size;
				// Without the hash of the build.
				const file = new URL( url ).pathname
					.replace( /^.*\/(?=wp-(includes|admin|content)\/)/, '' )
					.replace( /\.min(?=\.\w+$)|-[\w-]{8,}(?=\.\w+$)/g, '' );
				files[ file ] = ( files[ file ] ?? 0 ) + size;
			}
			used.js = Math.round( used.js );
			used.css = Math.round( used.css );
			// The first visits fill caches in the database.
			for ( let i = 0; i < 4; i++ ) {
				const html = await (
					await page.request.get( page.url(), {
						headers: {
							'User-Agent': 'Mozilla/5.0',
							'X-E2E-Count-Queries': '1',
						},
					} )
				).text();
				used.html = Math.round(
					gzipSync( Buffer.from( html ) ).length / 1000
				);
				used.queries = Math.min(
					used.queries,
					Number( html.match( /<!-- queries: (\d+) -->/ )[ 1 ] )
				);
			}

			// The numbers come from CI, because it checks them.
			expect(
				budget.screens[ name ],
				`${ name } has no budget in ${ FILE } yet. It needs ${ JSON.stringify(
					{
						used,
						files: Object.fromEntries(
							Object.entries( files )
								.filter( ( [ , size ] ) => size >= 5 )
								.map( ( [ file, size ] ) => [
									file,
									Math.round( size ),
								] )
						),
					}
				) }`
			).toBeDefined();

			const grown = Object.entries( files )
				.map( ( [ file, size ] ) => [
					file,
					Math.round( size ),
					Math.round( size ) - ( budget.files[ file ] ?? 0 ),
				] )
				.filter( ( [ file, size, more ] ) =>
					file in budget.files ? more > 1 : size >= 5
				)
				.sort( ( a, b ) => b[ 2 ] - a[ 2 ] )
				.map( ( [ file, size, more ] ) =>
					more === size
						? `${ file } is new (${ size } KB)`
						: `${ file } grew by ${ more } KB`
				);
			const problems = Object.keys( UNITS )
				.filter(
					( key ) =>
						used[ key ] >
						budget.screens[ name ][ key ] + budget.tolerance[ key ]
				)
				.map(
					( key ) =>
						`${ name } needs ${ used[ key ] } ${
							UNITS[ key ]
						}, and its budget is ${
							budget.screens[ name ][ key ]
						}.${
							[ 'js', 'css' ].includes( key ) && grown.length
								? ` ${ grown.slice( 0, 4 ).join( ', ' ) }.`
								: ''
						} If it is worth that, change "${ key }" of "${ name }" in ${ FILE }, and say why.`
				);
			expect( problems ).toEqual( [] );
		} );
	}
} );
