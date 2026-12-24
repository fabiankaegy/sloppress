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
		for ( const [ app, entry ] of Object.entries( { blocks: 'blocks', journal: 'journal/app.jsx', poll: 'poll/app.jsx' } ) ) {
			execFileSync( process.execPath, [ 'tools/slopfork/react/build.js', `${ demo }/src/${ entry }`, '--out', `${ demo }/build/${ app }`, '--name', `react-demo/${ app }` ], { cwd: rootDir } );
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

	test( 'renders nested blocks as one tree', async ( { page, requestUtils } ) => {
		const content = `
<!-- wp:react-demo/tabs -->
<!-- wp:react-demo/tab {"title":"One"} -->
<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">
<!-- wp:details --><details class="wp-block-details"><summary>A <em>question</em></summary><!-- wp:paragraph --><p>The "answer"</p><!-- /wp:paragraph --></details><!-- /wp:details -->
<!-- wp:react-demo/next-tab /--></div><!-- /wp:group -->
<!-- /wp:react-demo/tab -->
<!-- wp:react-demo/tab {"title":"Two"} --><!-- wp:react-demo/likes /--><!-- /wp:react-demo/tab -->
<!-- /wp:react-demo/tabs -->`;
		const { link } = await requestUtils.createPost( { title: 'Blocks', content, status: 'publish' } );
		const errors = watchErrors( page );
		await page.goto( link );
		await page.waitForLoadState( 'networkidle' );
		const panels = page.locator( '[role="tabpanel"]' );
		await expect( panels.nth( 0 ) ).toBeVisible();
		await expect( panels.nth( 1 ) ).toBeHidden();
		// There is no element around the blocks that themes do not expect.
		await expect( page.locator( '.entry-content > .wp-block-react-demo-tabs' ) ).toHaveCount( 1 );

		// The component of the details block replaces the one of WordPress.
		const details = page.locator( 'details.wp-block-details' );
		await expect( details.locator( 'summary' ) ).toHaveText( 'A question (Open)' );
		await details.locator( 'summary' ).click();
		await expect( details.locator( 'summary' ) ).toHaveText( 'A question (Close)' );
		await expect( details.getByText( 'The “answer”' ) ).toBeVisible();

		// This block uses the context of the tabs, although there is a group from PHP in between.
		await page.getByRole( 'button', { name: 'Next' } ).click();
		await expect( panels.nth( 1 ) ).toBeVisible();

		// The server renders the blocks again, and what happened in the browser stays.
		const like = page.getByRole( 'button', { name: '♥' } );
		await expect( like ).toHaveText( '♥ 0 likes' );
		await like.click();
		await expect( like ).toHaveText( '♥ 1 like' );
		await expect( panels.nth( 1 ) ).toBeVisible();
		await page.getByRole( 'tab', { name: 'One' } ).click();
		await expect( details ).toHaveAttribute( 'open' );
		expect( errors ).toEqual( [] );
	} );

	test( 'works inside of blocks with the Interactivity API', async ( { page, requestUtils } ) => {
		const item = ( title, content ) => `<!-- wp:accordion-item --><div class="wp-block-accordion-item"><!-- wp:accordion-heading --><h3 class="wp-block-accordion-heading"><button type="button" class="wp-block-accordion-heading__toggle"><span class="wp-block-accordion-heading__toggle-title">${ title }</span><span class="wp-block-accordion-heading__toggle-icon" aria-hidden="true">+</span></button></h3><!-- /wp:accordion-heading --><!-- wp:accordion-panel --><div role="region" class="wp-block-accordion-panel">${ content }</div><!-- /wp:accordion-panel --></div><!-- /wp:accordion-item -->`;
		const accordion = ( ...items ) => `<!-- wp:accordion --><div role="group" class="wp-block-accordion">${ items.join( '' ) }</div><!-- /wp:accordion -->`;
		const text = '<!-- wp:paragraph --><p>Innermost</p><!-- /wp:paragraph -->';
		const details = `<!-- wp:details --><details class="wp-block-details"><summary>React</summary>${ accordion( item( 'Inner', text ) ) }</details><!-- /wp:details -->`;
		const { link } = await requestUtils.createPost( { title: 'Interactive', content: accordion( item( 'Outer', details ) ), status: 'publish' } );
		const errors = watchErrors( page );
		await page.goto( link );
		await page.waitForLoadState( 'networkidle' );
		const summary = page.locator( 'summary' );
		await expect( summary ).toBeHidden();
		await page.getByRole( 'button', { name: 'Outer' } ).click();
		await summary.click();
		await expect( summary ).toHaveText( 'React (Close)' );
		await expect( page.getByText( 'Innermost' ) ).toBeHidden();
		await page.getByRole( 'button', { name: 'Inner' } ).click();
		await expect( page.getByText( 'Innermost' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Outer' } ).click();
		await expect( summary ).toBeHidden();
		expect( errors ).toEqual( [] );
	} );
} );
