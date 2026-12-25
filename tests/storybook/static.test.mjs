/** `wp-storybook build`: a copy for a review by link, on a server that only has files. */

import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { cpSync, existsSync, mkdtempSync, readFileSync, realpathSync } from 'node:fs';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { removeProject } from './start.mjs';

const root = fileURLToPath( new URL( '../..', import.meta.url ) );
const { chromium } = createRequire( `${ root }gutenberg/storybook/package.json` )( 'playwright' );
const TYPES = { '.html': 'text/html', '.js': 'text/javascript', '.mjs': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.svg': 'image/svg+xml' };

let project, server, browser, url;
const missing = [];

before( async () => {
	project = realpathSync( mkdtempSync( path.join( tmpdir(), 'storybook-static-' ) ) );
	cpSync( fileURLToPath( new URL( './project', import.meta.url ) ), project, { recursive: true } );
	execFileSync( process.execPath, [ `${ root }tools/slopfork/storybook/cli.js`, 'build' ], { cwd: project, stdio: [ 'ignore', 'pipe', 'pipe' ] } );
	server = createServer( ( request, response ) => {
		const { pathname } = new URL( request.url, 'http://localhost' );
		const file = path.join( project, 'storybook-static', pathname.replace( /^\/review\//, '/' ) );
		if ( ! pathname.startsWith( '/review/' ) || ! path.extname( file ) || ! existsSync( file ) ) {
			missing.push( pathname );
			response.writeHead( 404 ).end();
			return;
		}
		response.writeHead( 200, { 'Content-Type': TYPES[ path.extname( file ) ] ?? 'application/octet-stream' } ).end( readFileSync( file ) );
	} );
	await new Promise( ( resolve ) => server.listen( 0, resolve ) );
	url = `http://localhost:${ server.address().port }/review`;
	browser = await chromium.launch();
} );

after( async () => {
	await browser?.close();
	server?.close();
	removeProject( project );
} );

for ( const [ id, text ] of Object.entries( {
	'bay-blocks-components-rendered--variation-many': 'Boats: 5',
	'bay-blocks-components-saved--default': 'A short text that says what this is about',
	'bay-patterns-visit--default': 'Visit us',
	'bay-template-parts-footer--default': 'Harbor Street 1',
} ) ) {
	test( `${ id } needs no PHP`, async () => {
		const page = await browser.newPage();
		await page.goto( `${ url }/iframe.html?id=${ id }` );
		await page.frameLocator( 'iframe[title="Site"][data-ready]' ).getByText( text ).waitFor();
		assert.equal( await page.locator( 'iframe[title="Editor"]' ).count(), 0 );
		await page.close();
	} );
}

test( 'a component that is not a block has the colors of the theme', async () => {
	const page = await browser.newPage();
	await page.goto( `${ url }/iframe.html?id=bay-blocks-components-label--default` );
	const label = page.getByText( 'New' );
	await label.waitFor();
	await page.waitForFunction( ( element ) => getComputedStyle( element ).color === 'rgb(29, 92, 107)', await label.elementHandle() );
	await page.close();
} );

test( 'a component that imports what is not installed only stops its own story', async () => {
	const page = await browser.newPage();
	await page.goto( `${ url }/iframe.html?id=bay-blocks-components-buoy--default` );
	await page.getByText( 'The package @wordpress/element is not installed.' ).first().waitFor();
	await page.close();
} );

test( 'no file is missing, and everything is in the folder', () => {
	assert.deepEqual( missing.filter( ( name ) => name !== '/favicon.ico' ), [] );
} );
