/**
 * External dependencies
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const rootDir = path.resolve( __dirname, '../../..' );
const demo = path.join( rootDir, 'tests/react/demo' );
const plugin = path.join( process.env.REACT_DEMO_PLUGINS ?? path.join( rootDir, 'src/wp-content/plugins' ), 'react-demo' );

/** Fails the test if React reports a difference between the HTML of the server and the browser. */
function watchErrors( page ) {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'console', ( message ) => message.type() === 'error' && errors.push( message.text() ) );
	return errors;
}

test.describe( 'React on the server', () => {
	let post, block;

	test.beforeAll( async ( { requestUtils } ) => {
		for ( const app of [ 'journal', 'poll' ] ) {
			execFileSync( process.execPath, [ 'tools/slopfork/react/build.js', `${ demo }/src/${ app }/app.jsx`, '--out', `${ demo }/build/${ app }`, '--name', `react-demo/${ app }` ], { cwd: rootDir } );
		}
		fs.cpSync( demo, plugin, { recursive: true } );
		await requestUtils.activatePlugin( 'react-demo' );
		post = await requestUtils.createPost( { title: 'Goats & walls', content: '<!-- wp:paragraph --><p>They heard us.</p><!-- /wp:paragraph -->', status: 'publish' } );
		// The texts have what `wptexturize()` and others would replace.
		const poll = { question: 'Early -- or (tm) late?', answers: [ 'Before 9x9...', "It's [gallery] :)" ] };
		block = await requestUtils.createPage( { title: 'Poll', content: `<!-- wp:react-demo/poll ${ JSON.stringify( poll ).replaceAll( '--', '\\u002d\\u002d' ) } /-->`, status: 'publish' } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deactivatePlugin( 'react-demo' );
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllPages();
		fs.rmSync( plugin, { recursive: true, force: true } );
	} );

	test( 'hydrates a document and calls server functions', async ( { page } ) => {
		const errors = watchErrors( page );
		await page.goto( '/?journal' );
		await expect( page ).toHaveTitle( /./ );
		await expect( page.getByRole( 'heading', { name: 'Goats & walls' } ) ).toBeVisible();

		const like = page.locator( '.entry', { hasText: 'Goats' } ).getByRole( 'button' );
		await expect( like ).toHaveText( '♥ 0 likes' );
		await like.click();
		await expect( like ).toHaveText( '♥ 1 like' );
		// The search is a client component around entries from the server.
		await page.getByRole( 'searchbox' ).fill( 'no such entry' );
		await expect( page.getByText( 'No entry matches.' ) ).toBeVisible();

		await page.reload();
		await expect( like ).toHaveText( '♥ 1 like' );
		expect( errors ).toEqual( [] );
	} );

	test( 'streams what is in a Suspense, and keeps the state of forms', async ( { page } ) => {
		const errors = watchErrors( page );
		await page.goto( `/?journal=${ post.id }`, { waitUntil: 'commit' } );
		await expect( page.getByText( 'Nobody replied yet.' ) ).toBeVisible();
		await expect( page.getByText( 'Loading replies…' ) ).toBeHidden();

		await page.getByLabel( 'Name' ).fill( 'Ada' );
		await page.getByRole( 'button', { name: 'Send reply' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText( 'Please write your name and a reply.' );
		await expect( page.getByLabel( 'Name' ) ).toHaveValue( 'Ada' );
		await page.getByLabel( 'Reply' ).fill( 'With JavaScript' );
		await page.getByRole( 'button', { name: 'Send reply' } ).click();
		await expect( page.getByRole( 'listitem' ).filter( { hasText: 'With JavaScript' } ) ).toBeVisible();
		expect( errors ).toEqual( [] );
	} );

	test( 'runs forms without JavaScript', async ( { browser, baseURL } ) => {
		const context = await browser.newContext( { javaScriptEnabled: false, baseURL } );
		const page = await context.newPage();
		await page.goto( `/?journal=${ post.id }` );
		await page.getByLabel( 'Name' ).fill( 'Grace' );
		await page.getByRole( 'button', { name: 'Send reply' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText( 'Please write your name and a reply.' );
		await expect( page.getByLabel( 'Name' ) ).toHaveValue( 'Grace' );
		await page.getByLabel( 'Reply' ).fill( 'Without JavaScript' );
		await page.getByRole( 'button', { name: 'Send reply' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText( 'Thank you for your reply.' );
		// There is no script that would show what comes later.
		await expect( page.getByRole( 'listitem' ).filter( { hasText: 'Without JavaScript' } ) ).toBeVisible();
		await context.close();
	} );

	test( 'hydrates a block in a page of the theme', async ( { page } ) => {
		const errors = watchErrors( page );
		await page.goto( block.link );
		await expect( page.getByRole( 'heading', { name: 'Early -- or (tm) late?' } ) ).toBeVisible();
		await page.getByRole( 'button', { name: "It's [gallery] :)" } ).click();
		await expect( page.getByText( '100% (1)' ) ).toBeVisible();
		await page.reload();
		await expect( page.getByText( '100% (1)' ) ).toBeVisible();
		expect( errors ).toEqual( [] );
	} );

	test( 'refuses calls from other sites, and what it does not know', async ( { request, baseURL } ) => {
		const call = ( headers, data = '[1]' ) =>
			request.post( '/?journal', { data, headers: { 'Content-Type': 'text/plain', Origin: new URL( baseURL ).origin, 'X-WP-React-Function': 'react-demo/journal/actions#like', ...headers } } );
		expect( ( await call( { Origin: 'https://example.org' } ) ).status() ).toBe( 403 );
		expect( ( await call( { Origin: 'null' } ) ).status() ).toBe( 403 );
		expect( ( await call( { 'X-WP-React-Function': 'system' } ) ).status() ).toBe( 400 );
		expect( ( await call( { 'X-WP-React-App': 'WyJ4Il0=.0' } ) ).status() ).toBe( 400 );
		expect( ( await call( {}, '{"length":1}' ) ).status() ).toBe( 400 );
		expect( ( await request.post( '/?journal', { multipart: { 'names[]': '1' }, headers: { Origin: new URL( baseURL ).origin, 'X-WP-React-Function': 'react-demo/journal/actions#like' } } ) ).status() ).toBe( 400 );
		// The message of an error is only for the log.
		const response = await call( {}, '[999999]' );
		expect( response.status() ).toBe( 200 );
		expect( await response.text() ).not.toContain( 'There is no such entry' );
	} );
} );
