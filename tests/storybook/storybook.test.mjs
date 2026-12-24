/**
 * Starts Storybook for the theme in this folder, and uses it in a browser.
 *
 *     npm run test:storybook
 *
 * Needs the build of WordPress in `src/`, and PHP 8.4, or its command in `PHP`.
 */

import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import http from 'node:http';
import net from 'node:net';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath( new URL( '../..', import.meta.url ) );
const theme = fileURLToPath( new URL( './theme', import.meta.url ) );
const { chromium } = createRequire( `${ root }gutenberg/storybook/package.json` )( 'playwright' );

const port = await new Promise( ( resolve ) => {
	const server = net.createServer().listen( 0, () => {
		const { port: free } = server.address();
		server.close( () => resolve( free ) );
	} );
} );
const url = `http://localhost:${ port }`;
let storybook, browser, entries;

before( async () => {
	storybook = spawn( process.execPath, [ `${ root }tools/slopfork/storybook/cli.js`, 'dev', '-p', port, '--ci' ], { cwd: theme, stdio: [ 'ignore', 'pipe', 'pipe' ] } );
	let output = '';
	storybook.stdout.on( 'data', ( part ) => ( output += part ) );
	storybook.stderr.on( 'data', ( part ) => ( output += part ) );
	for ( let attempt = 0; ! entries; attempt++ ) {
		assert.ok( attempt < 300 && storybook.exitCode === null, `Storybook does not start:\n${ output }` );
		await new Promise( ( resolve ) => setTimeout( resolve, 200 ) );
		entries = await fetch( `${ url }/index.json` ).then( async ( response ) => Object.values( ( await response.json() ).entries ).filter( ( { type } ) => type === 'story' ), () => null );
	}
	browser = await chromium.launch();
} );

after( async () => {
	await browser?.close();
	storybook?.kill();
} );

/** Opens a story, with the site and the editor next to each other. */
async function open( id, globals = '' ) {
	const page = await browser.newPage();
	await page.goto( `${ url }/iframe.html?id=components-${ id }&globals=view:both${ globals }` );
	const site = page.frameLocator( 'iframe[title="Site"][data-ready]' );
	const editor = page.frameLocator( 'iframe[title="Editor"]' ).frameLocator( 'iframe[name="editor-canvas"]' );
	await page.locator( '[data-differences]' ).waitFor();
	/** Waits until the comparison has a result, because it runs again whenever something moves. */
	const expectDifferences = async ( expected ) => {
		let found;
		for ( let attempt = 0; attempt < 40; attempt++ ) {
			found = JSON.parse( await page.locator( '[data-differences]' ).getAttribute( 'data-differences' ) ).map( ( { property, reason } ) => ( reason ? `${ property }: ${ reason }` : property ) );
			if ( JSON.stringify( found ) === JSON.stringify( expected ) ) {
				return;
			}
			await page.waitForTimeout( 200 );
		}
		assert.deepEqual( found, expected );
	};
	return { page, site, editor, expectDifferences };
}

test( 'components have stories that nobody wrote', () => {
	const names = ( title ) => entries.filter( ( entry ) => entry.title === `Components/${ title }` ).map( ( { name } ) => name );
	assert.deepEqual( names( 'Note' ).sort(), [ 'Default', 'Empty', 'Moved in the editor', 'Nested', 'New', 'Size: large', 'Style: Quiet', 'Too much' ] );
	assert.deepEqual( names( 'Banner' ).sort(), [ 'Background: Dark', 'Default', 'Empty', 'Too much', 'Without actions' ] );
} );

test( 'a component looks the same on the site and in the editor', async () => {
	const { page, site, expectDifferences } = await open( 'note--default' );
	await site.locator( 'section.wp-block-storybook-test-note h2' ).waitFor();
	assert.match( await site.locator( 'h2' ).evaluate( ( element ) => getComputedStyle( element ).fontFamily ), /Manrope/, 'It has the font of the theme.' );
	await expectDifferences( [] );
	await page.close();
} );

test( 'hints for missing content are no difference', async () => {
	const { page, editor, expectDifferences } = await open( 'note--empty' );
	await editor.getByRole( 'button', { name: 'Upload' } ).waitFor();
	await expectDifferences( [] );
	await page.close();
} );

test( 'a mistake is a difference, and an intended one has its reason', async () => {
	const { page, expectDifferences } = await open( 'note--moved-in-the-editor' );
	await expectDifferences( [ 'color: It is red, so that everybody sees it.', 'Left' ] );
	await page.close();
} );

test( 'what people write in the editor is on the site', async () => {
	const { page, site, editor } = await open( 'note--default' );
	await editor.locator( 'h2' ).click();
	await page.keyboard.press( 'End' );
	await page.keyboard.type( ' and more' );
	await site.locator( 'h2', { hasText: 'and more' } ).waitFor();
	await page.close();
} );

test( 'components in a story can be inside of each other, and work', async () => {
	const { page, site } = await open( 'note--nested' );
	await site.locator( 'section section p', { hasText: 'A paragraph' } ).waitFor();
	// The story clicks once.
	await site.getByRole( 'button', { name: 'Clicked 1 times' } ).waitFor();
	await page.close();
} );

test( 'a synced pattern has its options, and the styles that the toolbar chose', async () => {
	const { page, site, editor, expectDifferences } = await open( 'banner--background-dark', ';variation:evening' );
	const getColors = ( frame ) => frame.locator( '.wp-block-group' ).first().evaluate( ( element ) => [ getComputedStyle( element ).backgroundColor, getComputedStyle( element.ownerDocument.body ).backgroundColor ] );
	const colors = await getColors( site );
	assert.notEqual( colors[ 0 ], 'rgba(0, 0, 0, 0)' );
	assert.deepEqual( colors, await getColors( editor ) );
	await expectDifferences( [] );
	await page.close();
} );

test( 'agents get the components in the format of Storybook', async () => {
	const { components } = await ( await fetch( `${ url }/manifests/components.json` ) ).json();
	assert.deepEqual( Object.keys( components ), [ 'components-banner', 'components-note' ] );
	const { reactComponentMeta, stories } = components[ 'components-note' ];
	assert.deepEqual( reactComponentMeta.props.size, { required: false, type: { name: '"small" | "large"' }, description: 'Size', defaultValue: { value: '"small"' } } );
	assert.ok( stories.every( ( { id } ) => entries.some( ( entry ) => entry.id === id ) ) );
} );

test( 'other websites cannot use the server, which is an administrator', async () => {
	const getStatus = ( headers ) => new Promise( ( resolve ) => http.get( `${ url }/wordpress/wp-json/wp/v2/users/me`, { headers }, ( response ) => resolve( response.resume().statusCode ) ) );
	assert.equal( await getStatus( {} ), 200 );
	assert.equal( await getStatus( { 'sec-fetch-site': 'same-origin' } ), 200 );
	assert.equal( await getStatus( { 'sec-fetch-site': 'cross-site' } ), 403 );
	assert.equal( await getStatus( { host: 'example.org' } ), 403 );
} );

test( 'a change to a file shows up on both sides', async () => {
	const file = `${ theme }/blocks/note/view.jsx`;
	const code = readFileSync( file, 'utf8' );
	const { page, site, editor } = await open( 'note--default' );
	try {
		writeFileSync( file, code.replace( '{ children }', '{ children }<p>Just added</p>' ) );
		await Promise.all( [ site, editor ].map( ( frame ) => frame.getByText( 'Just added' ).waitFor() ) );
		writeFileSync( file, code.replace( '{ children }', '{ children' ) );
		await page.getByRole( 'alert' ).filter( { hasText: 'view.jsx' } ).waitFor();
	} finally {
		writeFileSync( file, code );
	}
	await page.close();
} );
