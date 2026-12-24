/**
 * External dependencies
 */
import { execFileSync, spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const rootDir = path.resolve( __dirname, '../../..' );
const demo = path.join( rootDir, 'tests/react/demo' );
const image = path.join( rootDir, 'tests/e2e/assets/test-image.jpg' );
const plugin = path.join( process.env.REACT_DEMO_PLUGINS ?? path.join( rootDir, 'src/wp-content/plugins' ), 'react-demo' );

/** Fails the test if React reports a difference between the HTML of the server and the browser. */
function watchErrors( page ) {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'console', ( message ) => message.type() === 'error' && errors.push( message.text() ) );
	return errors;
}

// The header for the classic screens would also go to the server of `watch.js`, which does not allow it.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'React on the server', () => {
	let post, block;

	test.beforeAll( async ( { requestUtils } ) => {
		for ( const [ app, entry ] of Object.entries( { blocks: 'blocks', core: 'core', journal: 'journal/app.jsx', poll: 'poll/app.jsx' } ) ) {
			execFileSync( process.execPath, [ 'tools/slopfork/react/build.js', `${ demo }/src/${ entry }`, '--out', `${ demo }/build/${ app }`, '--name', `react-demo/${ app }` ], { cwd: rootDir } );
		}
		fs.cpSync( demo, plugin, { recursive: true } );
		// The list of plugins that `requestUtils` has can be older.
		await requestUtils.rest( { path: '/wp/v2/plugins/react-demo/react-demo', method: 'PUT', data: { status: 'active' } } );
		post = await requestUtils.createPost( { title: 'Goats & walls', content: '<!-- wp:paragraph --><p>They heard us.</p><!-- /wp:paragraph -->', status: 'publish' } );
		// The texts have what `wptexturize()` and others would replace.
		const poll = { question: 'Early -- or (tm) late?', answers: [ 'Before 9x9...', "It's [gallery] :)" ] };
		block = await requestUtils.createPage( { title: 'Poll', content: `<!-- wp:react-demo/poll ${ JSON.stringify( poll ).replaceAll( '--', '\\u002d\\u002d' ) } /-->`, status: 'publish' } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { path: '/wp/v2/plugins/react-demo/react-demo', method: 'PUT', data: { status: 'inactive' } } );
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllPages();
		await requestUtils.deleteAllMedia();
		fs.rmSync( plugin, { recursive: true, force: true } );
	} );

	test( 'hydrates a document and calls server functions', async ( { page } ) => {
		const errors = watchErrors( page );
		await page.goto( '/?journal' );
		await expect( page ).toHaveTitle( /./ );
		await expect( page.getByRole( 'heading', { name: 'Goats & walls' } ) ).toBeVisible();
		await page.waitForLoadState( 'networkidle' );

		const like = page.locator( '.entry', { hasText: 'Goats' } ).getByRole( 'button' );
		await expect( like ).toHaveText( '♥ 0 likes' );
		// The button shows the like before the server has it.
		const saved = page.waitForResponse( ( response ) => response.request().method() === 'POST' );
		await like.click();
		await expect( like ).toHaveText( '♥ 1 like' );
		await ( await saved ).finished();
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

	test( 'shows the parts of a stream when they arrive', async ( { page } ) => {
		const errors = watchErrors( page );
		await page.goto( `/?journal=${ post.id }` );
		await page.evaluate( () => {
			window.texts = [];
			new MutationObserver( () => window.texts.push( document.querySelector( '.summary p' )?.textContent ) ).observe( document.querySelector( '.summary' ), { childList: true, characterData: true, subtree: true } );
		} );
		await page.getByRole( 'button', { name: 'Summarize' } ).click();
		await expect( page.getByRole( 'button', { name: 'Summarizing…' } ) ).toBeDisabled();
		await expect( page.getByRole( 'button', { name: 'Summarize' } ) ).toBeEnabled();
		await expect( page.locator( '.summary p' ) ).toHaveText( 'They heard us.' );
		expect( [ ...new Set( await page.evaluate( () => window.texts ) ) ] ).toEqual( [ '', 'They ', 'They heard ', 'They heard us. ' ] );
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

	test( 'formats numbers in the language of the site, and not of the browser', async ( { browser, baseURL, requestUtils } ) => {
		const { link } = await requestUtils.createPost( { title: 'Popular', content: '<!-- wp:react-demo/likes /-->', status: 'publish', meta: { react_demo_likes: 5014 } } );
		const context = await browser.newContext( { baseURL, locale: 'de-DE' } );
		const page = await context.newPage();
		const errors = watchErrors( page );
		await page.goto( link );
		const like = page.getByRole( 'button', { name: '5,014 likes' } );
		await expect( like ).toBeVisible();
		await like.click();
		await expect( page.getByRole( 'button', { name: '5,015 likes' } ) ).toBeVisible();
		expect( errors ).toEqual( [] );
		await context.close();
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
		// What a component needs that only the server function returns comes with it.
		expect( await page.evaluate( () => Boolean( window.wp.components ) ) ).toBe( false );
		await like.click();
		await expect( like ).toHaveText( '♥ 1 like' );
		const message = page.locator( '.components-snackbar' ).filter( { hasText: 'Thank you' } );
		await expect( message ).toHaveCSS( 'cursor', 'pointer' );
		// The message is in a portal, but the server function still updates the app that it belongs to.
		await message.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( like ).toHaveText( '♥ 0 likes' );
		await expect( message ).toBeHidden();
		await expect( panels.nth( 1 ) ).toBeVisible();
		await page.getByRole( 'tab', { name: 'One' } ).click();
		await expect( details ).toHaveAttribute( 'open' );
		expect( errors ).toEqual( [] );
	} );

	test( 'edits a block with the component that renders it on the site', async ( { admin, editor, page, pageUtils } ) => {
		const errors = watchErrors( page );
		await admin.createNewPost( { title: 'Primitives' } );
		await editor.insertBlock( { name: 'react-demo/card' } );
		const card = editor.canvas.locator( '.wp-block-react-demo-card' );
		await card.getByRole( 'textbox', { name: 'Title' } ).click();
		await page.keyboard.type( 'Goats ' );
		await pageUtils.pressKeys( 'primary+b' );
		await page.keyboard.type( 'climb' );
		// The first block in the card, which is where the component has its `children`.
		await card.getByRole( 'document', { name: 'Add default block' } ).click();
		await page.keyboard.type( 'Up the wall' );

		// The toolbar has the controls of WordPress, with the levels of this block.
		await editor.selectBlocks( card );
		await editor.clickBlockToolbarButton( 'Change level' );
		await expect( page.getByRole( 'menuitemradio' ) ).toHaveText( [ 'Heading 2', 'Heading 3', 'Heading 4' ] );
		await page.getByRole( 'menuitemradio', { name: 'Heading 4' } ).click();
		await expect( card.locator( 'h4' ) ).toHaveText( 'Goats climb' );
		await editor.clickBlockToolbarButton( 'Align text' );
		await page.getByRole( 'menuitemradio', { name: 'Align text center' } ).click();
		await expect( card ).toHaveClass( /has-text-align-center/ );

		// PHP renders the same HTML, and there is nothing to do for the browser.
		const title = '<h4 class="react-demo-card__title">Goats <strong>climb</strong></h4>';
		const scripts = [];
		page.on( 'request', ( request ) => request.resourceType() === 'script' && scripts.push( request.url() ) );
		const id = await editor.publishPost();
		scripts.length = 0;
		await page.goto( `/?p=${ id }` );
		await expect( page.locator( '.wp-block-react-demo-card' ) ).toHaveClass( /has-text-align-center/ );
		expect( await page.locator( '.wp-block-react-demo-card' ).innerHTML() ).toBe( `${ title }<p class="wp-block-paragraph">Up the wall</p>` );
		expect( scripts.filter( ( url ) => /react|block-editor|components|\/blocks/.test( url ) ) ).toEqual( [] );

		await admin.editPost( id );
		await expect( card.locator( 'h4 strong' ) ).toHaveText( 'climb' );
		expect( errors ).toEqual( [] );
	} );

	test( 'keeps a component interactive in the editor', async ( { admin, editor, page } ) => {
		const errors = watchErrors( page );
		await admin.createNewPost( { title: 'Tabs' } );
		await editor.insertBlock( { name: 'react-demo/tabs' } );
		const tabs = editor.canvas.locator( '.wp-block-react-demo-tabs' );
		const panels = tabs.locator( '[role="tabpanel"]' );
		await expect( panels ).toHaveCount( 2 );

		// The titles are attributes of the inner blocks.
		await tabs.getByRole( 'tab' ).nth( 1 ).getByRole( 'textbox' ).click();
		await expect( panels.nth( 1 ) ).toBeVisible();
		await expect( panels.nth( 0 ) ).toBeHidden();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' & last tab' );
		await panels.nth( 1 ).getByRole( 'document', { name: 'Add default block' } ).click();
		await page.keyboard.type( 'In the second' );
		await expect.poll( editor.getBlocks ).toMatchObject( [
			{
				name: 'react-demo/tabs',
				innerBlocks: [
					{ attributes: { title: 'First' }, innerBlocks: [] },
					{ attributes: { title: 'Second &amp; last tab' }, innerBlocks: [ { attributes: { content: 'In the second' } } ] },
				],
			},
		] );

		// People cannot add blocks to a component that has no place for them.
		const canInsert = await page.evaluate( () => {
			const { createBlock } = window.wp.blocks;
			const { getBlocks, canInsertBlockType } = window.wp.data.select( 'core/block-editor' );
			const tab = getBlocks()[ 0 ].innerBlocks[ 1 ];
			const button = createBlock( 'react-demo/next-tab' );
			window.wp.data.dispatch( 'core/block-editor' ).insertBlock( button, 1, tab.clientId );
			return new Promise( ( resolve ) => setTimeout( () => resolve( [ tab.clientId, button.clientId ].map( ( id ) => canInsertBlockType( 'core/paragraph', id ) ) ), 500 ) );
		} );
		expect( canInsert ).toEqual( [ true, false ] );
		// The context of the tabs also works in the editor.
		await tabs.getByRole( 'document', { name: 'Block: Next React tab' } ).click();
		await expect( panels.nth( 0 ) ).toBeVisible();

		const scripts = [];
		const id = await editor.publishPost();
		page.on( 'request', ( request ) => request.resourceType() === 'script' && scripts.push( request.url() ) );
		await page.goto( `/?p=${ id }` );
		await page.waitForLoadState( 'networkidle' );
		await page.getByRole( 'tab', { name: 'Second & last tab' } ).click();
		await expect( page.getByText( 'In the second' ) ).toBeVisible();
		expect( scripts.some( ( url ) => url.includes( 'react-server' ) ) ).toBe( true );
		expect( scripts.filter( ( url ) => /editor|components|\/blocks\.|\/data\./.test( url ) ) ).toEqual( [] );
		expect( errors ).toEqual( [] );
	} );

	test( 'shows what PHP renders in the editor', async ( { admin, editor } ) => {
		await admin.createNewPost( { title: 'Likes' } );
		await editor.insertBlock( { name: 'react-demo/likes' } );
		await expect( editor.canvas.locator( 'button[data-type="react-demo/likes"]' ) ).toHaveText( '♥ 0 likes' );
	} );

	test( 'renders components with PHP functions inside of a block that people edit', async ( { admin, editor, page, requestUtils } ) => {
		const errors = watchErrors( page );
		await requestUtils.createPost( { title: 'The newest', status: 'publish' } );
		await admin.createNewPost( { title: 'Parts' } );
		await editor.insertBlock( { name: 'react-demo/posts', attributes: { query: { perPage: 1 } } } );
		const posts = editor.canvas.locator( '.wp-block-react-demo-posts' );
		const list = posts.locator( '.react-demo-posts__list' );
		await expect( list.getByRole( 'link' ) ).toHaveText( [ 'The newest' ] );

		// The text is an element that PHP only knows as a slot.
		const requests = [];
		page.on( 'request', ( request ) => request.url().includes( 'wp-react' ) && requests.push( request ) );
		await list.getByRole( 'textbox', { name: 'Add a note…' } ).click();
		await page.keyboard.type( 'All of them' );
		await posts.getByRole( 'textbox', { name: 'Title' } ).click();
		await page.keyboard.type( 'Read on' );
		expect( requests ).toEqual( [] );

		// The attribute has the controls of a query. What PHP renders again does not reset the text.
		const rendered = page.waitForResponse( ( response ) => response.url().includes( 'wp-react' ) );
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'spinbutton', { name: 'Number of items' } ).fill( '2' );
		expect( ( await rendered ).request().postDataJSON() ).toMatchObject( { props: { query: { perPage: 2 } }, nodes: { children: { slot: 'children' } } } );
		await list.getByRole( 'textbox' ).click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( '!' );
		await expect.poll( editor.getBlocks ).toMatchObject( [ { attributes: { title: 'Read on', note: 'All of them!', query: { perPage: 2 } } } ] );
		await expect( list.getByRole( 'link' ) ).toHaveCount( 2 );

		const id = await editor.publishPost();
		const scripts = [];
		page.on( 'request', ( request ) => request.resourceType() === 'script' && scripts.push( request.url() ) );
		await page.goto( `/?p=${ id }` );
		await expect( page.locator( '.wp-block-react-demo-posts > h3' ) ).toHaveText( 'Read on' );
		await expect( page.locator( '.react-demo-posts__list > p' ) ).toHaveText( 'All of them!' );
		await expect( page.locator( '.react-demo-posts__list a' ) ).toHaveCount( 2 );
		expect( scripts.filter( ( url ) => /react|block-editor|components/.test( url ) ) ).toEqual( [] );
		expect( errors ).toEqual( [] );
	} );

	test( 'edits a list in place, with icons and dates', async ( { admin, editor, page } ) => {
		const errors = watchErrors( page );
		await admin.createNewPost( { title: 'Agenda' } );
		await editor.insertBlock( { name: 'react-demo/agenda' } );
		const agenda = editor.canvas.locator( '.wp-block-react-demo-agenda' );
		const getItems = async () => ( await editor.getBlocks() )[ 0 ].attributes.items;

		// Enter adds an item, and Backspace removes an empty one. The cursor is where people type next.
		await agenda.getByRole( 'textbox', { name: 'Title' } ).click();
		await page.keyboard.type( 'Opening' );
		await page.keyboard.press( 'Enter' );
		await expect( agenda.getByRole( 'listitem' ) ).toHaveCount( 2 );
		await page.keyboard.type( 'Lunch' );
		await page.keyboard.press( 'Enter' );
		await expect( agenda.getByRole( 'listitem' ) ).toHaveCount( 3 );
		await page.keyboard.press( 'Backspace' );
		await expect( agenda.getByRole( 'listitem' ) ).toHaveCount( 2 );
		await page.keyboard.type( '!' );
		await expect.poll( getItems ).toEqual( [ { title: 'Opening' }, { title: 'Lunch!' } ] );

		// The toolbar is about the item with the cursor, and stays with it.
		const pick = async ( name ) => {
			await editor.clickBlockToolbarButton( 'Event options' );
			await page.getByRole( 'menuitem', { name } ).click();
		};
		await pick( 'Move up' );
		await expect.poll( getItems ).toEqual( [ { title: 'Lunch!' }, { title: 'Opening' } ] );
		await editor.clickBlockToolbarButton( 'Choose icon' );
		await page.getByRole( 'dialog' ).getByRole( 'button', { name: 'Bell', exact: true } ).click();
		await editor.clickBlockToolbarButton( 'Change date' );
		await page.getByRole( 'spinbutton', { name: 'Year' } ).fill( '2027' );
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Escape' );
		await expect.poll( getItems ).toEqual( [ { title: 'Lunch!', icon: 'core/bell', date: expect.stringMatching( /^2027-/ ) }, { title: 'Opening' } ] );
		await pick( 'Duplicate' );
		await expect( agenda.locator( 'svg' ) ).toHaveCount( 2 );
		await pick( 'Delete' );
		await expect.poll( async () => ( await getItems() ).length ).toBe( 2 );

		// An item can have settings, and numbers stay numbers.
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'combobox', { name: 'Icon size' } ).selectOption( '24' );
		await expect.poll( async () => ( await getItems() )[ 0 ].size ).toBe( 24 );

		// Colors and spaces are in the panels where all blocks have them, and save the preset of the theme.
		await page.getByRole( 'tab', { name: 'Styles' } ).click();
		await page.getByRole( 'button', { name: 'Accent' } ).click();
		await page.getByRole( 'option' ).first().click();
		await expect.poll( async () => ( await editor.getBlocks() )[ 0 ].attributes.accent ).toMatch( /^var\(--wp--preset--color--/ );

		const id = await editor.publishPost();
		const scripts = [];
		page.on( 'request', ( request ) => request.resourceType() === 'script' && scripts.push( request.url() ) );
		await page.goto( `/?p=${ id }` );
		const items = page.locator( '.wp-block-react-demo-agenda > li' );
		await expect( items ).toHaveCount( 2 );
		await expect( items.first().locator( 'svg' ) ).toHaveAttribute( 'width', '24' );
		await expect( items.first().locator( 'time' ) ).toContainText( '2027' );
		await expect( items.first().locator( '.react-demo-agenda__icon' ) ).toHaveAttribute( 'style', /^color:\s?var\(--wp--preset--color--/ );
		// What is empty is not on the page.
		await expect( items.last() ).toHaveText( 'Opening' );
		await expect( items.last().locator( 'svg, time, p' ) ).toHaveCount( 0 );
		expect( scripts.filter( ( url ) => /react|block-editor|components/.test( url ) ) ).toEqual( [] );
		expect( errors ).toEqual( [] );
	} );

	test( 'has pickers for posts and terms', async ( { admin, editor, page, requestUtils } ) => {
		const errors = watchErrors( page );
		const { id: about } = await requestUtils.createPage( { title: 'About us', status: 'publish' } );
		const [ walls, goats ] = await Promise.all( [ 'Walls & more', 'Goats' ].map( ( name ) => requestUtils.rest( { path: '/wp/v2/categories', method: 'POST', data: { name } } ) ) );
		await admin.createNewPost( { title: 'Pickers' } );
		await editor.insertBlock( { name: 'react-demo/posts' } );
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'combobox', { name: 'More on this page' } ).fill( 'About' );
		await page.getByRole( 'option', { name: 'About us' } ).click();
		for ( const name of [ 'Walls & more', 'Goats' ] ) {
			await page.getByRole( 'combobox', { name: 'Topics' } ).fill( name );
			await page.getByRole( 'option', { name } ).click();
		}
		await expect.poll( editor.getBlocks ).toMatchObject( [ { attributes: { page: about, topics: [ walls.id, goats.id ] } } ] );
		const list = editor.canvas.locator( '.react-demo-posts__list' );
		await expect( list.getByRole( 'link', { name: 'About us' } ) ).toBeVisible();
		await expect( list.getByRole( 'link', { name: 'Walls & more' } ) ).toBeVisible();
		await Promise.all( [ walls, goats ].map( ( { id } ) => requestUtils.rest( { path: `/wp/v2/categories/${ id }`, method: 'DELETE', params: { force: true } } ) ) );
		expect( errors ).toEqual( [] );
	} );

	test( 'edits an image and a link in place', async ( { admin, editor, page, pageUtils, requestUtils } ) => {
		const errors = watchErrors( page );
		// The editor remembers for each user if the advanced settings of a link are open, also from a run before.
		await requestUtils.resetPreferences();
		await admin.createNewPost( { title: 'Story' } );
		await editor.insertBlock( { name: 'react-demo/story' } );
		const story = editor.canvas.locator( '.wp-block-react-demo-story' );

		// The placeholder of WordPress uploads the image, and the sidebar has its alternative text.
		// The upload ends after people wrote that, and reports the image again.
		let endUpload;
		const isWritten = new Promise( ( resolve ) => ( endUpload = resolve ) );
		await page.route( /\/finalize/, async ( route ) => {
			await isWritten;
			await route.continue();
		} );
		const chooser = page.waitForEvent( 'filechooser' );
		await story.getByRole( 'button', { name: 'Upload' } ).click();
		await ( await chooser ).setFiles( image );
		await expect( story.locator( 'img:not([aria-busy])' ) ).toHaveAttribute( 'src', /\/test-image.*\.jpg$/ );
		await editor.selectBlocks( story );
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'textbox', { name: 'Alternative text' } ).fill( 'A wall & a goat' );
		const upload = page.waitForResponse( /\/finalize/ );
		endUpload();
		await ( await upload ).finished();
		await expect.poll( () => page.evaluate( () => window.wp.data.select( 'core/upload-media' ).isUploading() ) ).toBeFalsy();
		await expect( story.getByRole( 'img', { name: 'A wall & a goat' } ) ).toBeVisible();

		// A theme can stretch the link over the whole block. People still reach the text in it, and what is below.
		await story.evaluate( ( element ) => {
			const style = element.ownerDocument.createElement( 'style' );
			style.textContent = '.wp-block-react-demo-story { position: relative; } .wp-block-react-demo-story a::after { content: ""; position: absolute; inset: 0; }';
			element.ownerDocument.head.append( style );
		} );
		await story.getByRole( 'textbox', { name: 'Title' } ).click();

		// The shortcut for links in text is for the link around it. A pasted link becomes text.
		await story.getByRole( 'textbox', { name: 'Add text…' } ).click();
		await page.keyboard.type( 'Read ' );
		pageUtils.setClipboardData( { html: '<a href="https://example.com">on</a>', plainText: 'on' } );
		await pageUtils.pressKeys( 'primary+v' );
		await pageUtils.pressKeys( 'primary+k' );
		await page.getByRole( 'combobox', { name: 'Search or type URL' } ).fill( 'https://example.org/goats' );
		await page.keyboard.press( 'Enter' );
		await page.getByRole( 'button', { name: 'Edit link' } ).click();
		await page.getByRole( 'button', { name: 'Advanced' } ).click();
		await page.getByRole( 'checkbox', { name: 'Open in new tab' } ).check();
		await page.getByRole( 'button', { name: 'Apply' } ).click();
		await expect.poll( editor.getBlocks ).toMatchObject( [ { attributes: { photo: { id: expect.any( Number ), alt: 'A wall & a goat' }, link: { url: 'https://example.org/goats', opensInNewTab: true }, linkText: 'Read on' } } ] );

		// WordPress adds the other sizes of the image.
		const id = await editor.publishPost();
		const scripts = [];
		page.on( 'request', ( request ) => request.resourceType() === 'script' && scripts.push( request.url() ) );
		await page.goto( `/?p=${ id }` );
		const article = page.locator( '.wp-block-react-demo-story' );
		await expect( article.getByRole( 'img', { name: 'A wall & a goat' } ) ).toHaveAttribute( 'srcset', /300w/ );
		await expect( article.locator( '> div' ) ).toHaveJSProperty( 'innerHTML', '<a href="https://example.org/goats" target="_blank" rel="noopener" class="react-demo-story__link wp-element-button"><span>Read on</span></a>' );
		expect( scripts.filter( ( url ) => /react|block-editor|components/.test( url ) ) ).toEqual( [] );

		// Without the image and the text, there is nothing left of them.
		await admin.editPost( id );
		await editor.selectBlocks( story );
		await editor.clickBlockToolbarButton( 'Replace' );
		await page.getByRole( 'menuitem', { name: 'Reset' } ).click();
		await expect( story.getByRole( 'button', { name: 'Upload' } ) ).toBeVisible();
		await story.getByRole( 'textbox', { name: 'Add text…' } ).click();
		await pageUtils.pressKeys( 'primary+a' );
		await page.keyboard.press( 'Backspace' );
		await page.evaluate( () => window.wp.data.dispatch( 'core/editor' ).savePost() );
		await page.goto( `/?p=${ id }` );
		await expect( article ).toHaveJSProperty( 'innerHTML', '<div></div>' );
		expect( errors ).toEqual( [] );
	} );

	test( 'marks a live value in a sentence, but not one that is all of a text', async ( { admin, editor } ) => {
		const title = '<data class="wp-bit" value="core/post-data" data-field="title">Title</data>';
		await admin.createNewPost( { title: 'Goats' } );
		await editor.insertBlock( { name: 'react-demo/story', attributes: { title, linkText: `Read ${ title }` } } );
		const values = editor.canvas.locator( '.wp-block-react-demo-story data' );
		await expect( values ).toHaveText( [ 'Goats', 'Goats' ] );
		await expect( values.first() ).toHaveCSS( 'background-color', 'rgba(0, 0, 0, 0)' );
		await expect( values.last() ).not.toHaveCSS( 'background-color', 'rgba(0, 0, 0, 0)' );

		// It is marked while the pointer is on it, so that people see what it is.
		await values.first().hover();
		await expect( values.first() ).not.toHaveCSS( 'background-color', 'rgba(0, 0, 0, 0)' );
	} );

	test( 'shows the featured image and the excerpt of the post', async ( { admin, editor, page, requestUtils } ) => {
		const errors = watchErrors( page );
		const first = await requestUtils.uploadMedia( image );
		await requestUtils.rest( { path: `/wp/v2/media/${ first.id }`, method: 'POST', data: { alt_text: 'A goat' } } );
		await admin.createNewPost( { title: 'Goats', excerpt: 'They climb.' } );
		await editor.insertBlock( { name: 'react-demo/story', attributes: { title: '<data class="wp-bit" value="core/post-data" data-field="excerpt">Excerpt</data>' } } );
		const story = editor.canvas.locator( '.wp-block-react-demo-story' );
		await expect( story.getByRole( 'textbox', { name: 'Title' } ) ).toHaveText( 'They climb.' );

		// The post has no image yet. Then it follows the post, before that is saved.
		await story.getByRole( 'button', { name: 'Use featured image' } ).click();
		await expect( story.getByRole( 'button', { name: 'Upload' } ) ).toBeHidden();
		await page.evaluate( ( id ) => window.wp.data.dispatch( 'core/editor' ).editPost( { featured_media: id } ), first.id );
		await expect( story.getByRole( 'img', { name: 'A goat' } ) ).toHaveAttribute( 'src', /test-image/ );
		await expect.poll( editor.getBlocks ).toMatchObject( [ { attributes: { photo: { url: '#wp-bit=core/post-data&field=image' } } } ] );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		const article = page.locator( '.wp-block-react-demo-story' );
		await expect( article.getByRole( 'img', { name: 'A goat' } ) ).toHaveClass( new RegExp( `wp-image-${ first.id }` ) );
		await expect( article.getByRole( 'heading' ) ).toHaveText( 'They climb.' );

		// The same button gives the block an image of its own again.
		await admin.editPost( id );
		await editor.selectBlocks( story );
		await editor.clickBlockToolbarButton( 'Replace' );
		await page.getByRole( 'menuitem', { name: 'Use featured image' } ).click();
		await expect( story.getByRole( 'button', { name: 'Upload' } ) ).toBeVisible();
		expect( errors ).toEqual( [] );
	} );

	test( 'keeps what a block does not know anymore', async ( { admin, context, editor, page, pageUtils, requestUtils } ) => {
		await context.grantPermissions( [ 'clipboard-read', 'clipboard-write' ] );
		const errors = watchErrors( page );
		// An older version of the block had a `headline`, `notes`, a `size`, and other levels.
		const unknown = { headline: 'Goats <strong>climb</strong>', notes: [ { text: 'Up the wall' } ], size: 'large', level: 'big' };
		const { id } = await requestUtils.createPost( { title: 'Kept', content: `<!-- wp:react-demo/story ${ JSON.stringify( { title: 'Now', ...unknown } ) } /-->`, status: 'draft' } );
		/** Saves the post, and returns the attributes of each story in it. */
		const save = async () => {
			await editor.saveDraft();
			const { content } = await requestUtils.rest( { path: `/wp/v2/posts/${ id }`, params: { context: 'edit' } } );
			return [ ...content.raw.matchAll( /<!-- wp:react-demo\/story (\{.*?\}) \/?-->/g ) ].map( ( [ , json ] ) => JSON.parse( json ) );
		};
		await admin.editPost( id );
		const stories = editor.canvas.locator( '.wp-block-react-demo-story' );

		await stories.getByRole( 'textbox', { name: 'Title' } ).fill( 'Later' );
		expect( await save() ).toEqual( [ { title: 'Later', ...unknown } ] );

		// Copies have it too, also in a group.
		await editor.selectBlocks( stories );
		await stories.focus();
		await pageUtils.pressKeys( 'primary+c' );
		// Pasting over a block replaces it.
		const replaced = await stories.getAttribute( 'data-block' );
		await pageUtils.pressKeys( 'primary+v' );
		await expect( stories ).not.toHaveAttribute( 'data-block', replaced );
		await editor.clickBlockOptionsMenuItem( 'Duplicate' );
		await expect( stories ).toHaveCount( 2 );
		await editor.clickBlockOptionsMenuItem( 'Group' );
		await expect( editor.canvas.locator( '.wp-block-group .wp-block-react-demo-story' ) ).toHaveCount( 1 );
		expect( await save() ).toEqual( Array( 2 ).fill( { title: 'Later', ...unknown } ) );

		// The sidebar has the texts, and what is not a text stays without a word.
		await editor.selectBlocks( stories.first() );
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await expect( settings.getByText( '2 texts have no place anymore' ) ).toBeVisible();
		await expect( settings.locator( 'blockquote' ) ).toHaveText( [ 'Goats climb', 'Up the wall' ] );
		await settings.getByRole( 'button', { name: 'Copy texts' } ).click();
		expect( await page.evaluate( () => navigator.clipboard.readText() ) ).toBe( 'Goats climb\n\nUp the wall' );
		await settings.getByRole( 'button', { name: 'Delete', exact: true } ).click();
		await expect( settings.locator( 'blockquote' ) ).toHaveCount( 0 );
		expect( ( await save() )[ 0 ] ).toEqual( { title: 'Later', size: 'large', level: 'big' } );
		await page.getByRole( 'button', { name: 'Undo', exact: true } ).click();
		expect( ( await save() )[ 0 ] ).toEqual( { title: 'Later', ...unknown } );
		expect( errors ).toEqual( [] );
	} );

	test( 'lets agents change components like the editor does', async ( { admin, editor, page, requestUtils } ) => {
		const errors = watchErrors( page );
		const run = ( name, input, method = 'POST' ) =>
			requestUtils.rest( { path: `/wp-abilities/v1/abilities/core/${ name }/run`, method, ...( method === 'GET' ? { params: input } : { data: { input } } ) } );
		const { items } = await run( 'block-types-query', { 'input[where][names][0]': 'react-demo/story', 'input[where][names][1]': 'react-demo/agenda' }, 'GET' );
		const { story, agenda } = Object.fromEntries( items.map( ( item ) => [ item.name.slice( 11 ), item ] ) );
		expect( story ).toMatchObject( { can_create: true, accepts_inner_blocks: true, attributes: { title: { type: 'rich-text' }, level: { enum: [ 2, 3, 4 ] }, link: { properties: { url: { type: 'string' } } } } } );
		expect( agenda ).toMatchObject( { accepts_inner_blocks: false, attributes: { items: { items: { properties: { title: { type: 'rich-text' }, size: { enum: [ 16, 24, 32 ] } } } } } } );

		const featured = '#wp-bit=core/post-data&field=image';
		expect( story.attributes.photo.properties.url.description ).toContain( featured );

		const { id: media } = await requestUtils.uploadMedia( image );
		const { id } = await requestUtils.createPost( { title: 'Agents', status: 'publish', featured_media: media, content: '<!-- wp:react-demo/story {"title":"Now","headline":"Goats climb"} /-->\n\n<!-- wp:react-demo/agenda {"items":[{"title":"One"}]} /-->' } );
		const where = { type: 'post', id };
		const { blocks } = await run( 'content-blocks-get', { 'input[where][type]': 'post', 'input[where][id]': id }, 'GET' );
		expect( blocks.map( ( { text } ) => text ) ).toEqual( [ 'Now', 'One' ] );

		const change = ( attributes, block = blocks[ 0 ] ) => ( { action: 'update', ref: block.ref, attributes } );
		await expect( run( 'content-blocks-update', { where, edits: [ change( { level: 7 } ) ] } ) ).rejects.toMatchObject( { message: expect.stringContaining( '"level" of React story cannot be 7. It can be: 2, 3, 4.' ) } );
		const bit = '<data class="wp-bit" value="core/post-data" data-field="title">Title</data>';
		await run( 'content-blocks-update', {
			where,
			edits: [
				change( { title: `About ${ bit }`, level: 2, link: { url: 'https://example.org/' }, linkText: 'Read <em>on</em>', photo: { url: featured } } ),
				{ action: 'insert', to: blocks[ 0 ].ref, position: 'end', blocks: [ { name: 'core/paragraph', attributes: { content: 'Inside' } } ] },
				change( { items: [ { title: 'One', size: 16 }, { title: 'Two' } ] }, blocks[ 1 ] ),
				{ action: 'insert', position: 'end', blocks: [ { name: 'react-demo/card', attributes: { title: 'New' } } ] },
			],
		} );

		await page.goto( `/?p=${ id }` );
		const article = page.locator( '.wp-block-react-demo-story' );
		await expect( article.getByRole( 'heading', { level: 2 } ) ).toHaveText( 'About Agents' );
		await expect( article ).toContainText( 'Inside' );
		await expect( article.locator( 'img' ) ).toHaveClass( new RegExp( `wp-image-${ media }` ) );
		await expect( article.getByRole( 'link', { name: 'Read on' } ) ).toHaveAttribute( 'href', 'https://example.org/' );
		await expect( page.locator( '.wp-block-react-demo-agenda > li' ) ).toHaveCount( 2 );
		await expect( page.locator( '.wp-block-react-demo-card' ) ).toContainText( 'New' );

		// The editor would save exactly the same.
		await admin.editPost( id );
		await expect( editor.canvas.locator( '.wp-block-react-demo-card' ) ).toBeVisible();
		await expect( editor.canvas.locator( '.wp-block-react-demo-story img' ) ).toHaveAttribute( 'src', /test-image/ );
		const { content } = await requestUtils.rest( { path: `/wp/v2/posts/${ id }`, params: { context: 'edit' } } );
		expect( content.raw ).toContain( '"headline":"Goats climb"' );
		expect( await page.evaluate( ( raw ) => window.wp.blocks.serialize( window.wp.blocks.parse( raw ) ), content.raw ) ).toBe( content.raw );
		expect( errors ).toEqual( [] );
	} );

	test( 'has media in components that run in the browser', async ( { admin, editor, page, requestUtils } ) => {
		const errors = watchErrors( page );
		const { id: media, source_url: url } = await requestUtils.uploadMedia( image );
		await admin.createNewPost( { title: 'Compare' } );
		await editor.insertBlock( { name: 'react-demo/compare', attributes: { before: { id: media, url, alt: 'Before', width: 640, height: 480 } } } );
		const compare = editor.canvas.locator( '.wp-block-react-demo-compare' );
		await compare.getByRole( 'button', { name: 'Insert from URL' } ).click();
		await page.getByRole( 'textbox', { name: 'URL' } ).fill( url );
		await page.keyboard.press( 'Enter' );
		await expect( compare.locator( 'img' ) ).toHaveCount( 2 );

		// Each image has its own controls.
		await editor.selectBlocks( compare );
		await editor.showBlockToolbar();
		const toolbar = page.getByRole( 'toolbar', { name: 'Block tools' } );
		await expect( toolbar.getByRole( 'button', { name: 'Before', exact: true } ) ).toBeVisible();
		await expect( toolbar.getByRole( 'button', { name: 'After', exact: true } ) ).toBeVisible();

		await editor.insertBlock( { name: 'react-demo/clip' } );
		const clip = editor.canvas.locator( '.wp-block-react-demo-clip' );
		for ( const [ index, file ] of [ 'wall.mp4', 'wall.mp3' ].entries() ) {
			await clip.getByRole( 'button', { name: 'Insert from URL' } ).first().click();
			await page.getByRole( 'textbox', { name: 'URL' } ).fill( `${ url }?${ file }` );
			await page.keyboard.press( 'Enter' );
			await expect( clip.locator( 'video, audio' ) ).toHaveCount( index + 1 );
		}

		// What WordPress adds to the image is no problem for React.
		const post = await editor.publishPost();
		await page.goto( `/?p=${ post }` );
		await page.waitForLoadState( 'networkidle' );
		await expect( page.locator( '.wp-block-react-demo-compare' ).getByRole( 'img', { name: 'Before' } ) ).toHaveAttribute( 'srcset', /300w/ );
		await page.locator( '.wp-block-react-demo-compare' ).getByRole( 'slider' ).fill( '30' );
		await expect( page.locator( '.wp-block-react-demo-compare' ).locator( 'img' ).nth( 1 ) ).toHaveCSS( 'clip-path', 'inset(0px 0px 0px 30%)' );
		await expect( page.locator( '.wp-block-react-demo-clip' ).locator( 'video' ) ).toHaveAttribute( 'src', `${ url }?wall.mp4` );
		await expect( page.locator( '.wp-block-react-demo-clip' ).locator( 'audio' ) ).toHaveAttribute( 'src', `${ url }?wall.mp3` );
		expect( errors ).toEqual( [] );
	} );

	test( 'replaces the editor of a block of WordPress, but not what it saves', async ( { admin, editor, page, requestUtils } ) => {
		const errors = watchErrors( page );
		const saved = ( summary, open = '' ) => `<details class="wp-block-details"${ open }><summary>${ summary }</summary><!-- wp:paragraph -->\n<p>Very</p>\n<!-- /wp:paragraph --></details>\n<!-- /wp:details -->`;
		const { id } = await requestUtils.createPost( { title: 'Details', content: `<!-- wp:details -->\n${ saved( 'How <em>steep</em>?' ) }`, status: 'publish' } );
		await admin.editPost( id );
		const details = editor.canvas.locator( '.wp-block-details' );
		await expect( details.locator( 'summary' ) ).toContainText( 'How steep? (Open)' );
		await details.getByRole( 'textbox', { name: 'Summary' } ).click();
		await expect( details ).toHaveAttribute( 'open' );
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' Is it' );
		// The spaces do not click the summary.
		await expect( details ).toHaveAttribute( 'open' );
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'checkbox', { name: 'Open by default' } ).click();
		expect( await editor.getEditedPostContent() ).toBe( `<!-- wp:details {"showContent":true} -->\n${ saved( 'How <em>steep</em>? Is it', ' open' ) }` );
		expect( errors ).toEqual( [] );
	} );

	const isView = /blocks\/assets\/c\d+_view-/;

	test( 'keeps what is on the page when a component does not load', async ( { page, requestUtils } ) => {
		const content = `
<!-- wp:details --><details class="wp-block-details"><summary>A question</summary><!-- wp:paragraph --><p>The answer</p><!-- /wp:paragraph --></details><!-- /wp:details -->
<!-- wp:react-demo/likes /-->`;
		const { link } = await requestUtils.createPost( { title: 'Offline', content, status: 'publish' } );
		await page.route( isView, ( route ) => route.abort() );
		await page.goto( link );
		await page.getByRole( 'button', { name: '♥ 0 likes' } ).click();
		await expect( page.getByRole( 'button', { name: '♥ 1 like' } ) ).toBeVisible();
		// The browser opens it without React.
		await page.locator( 'summary', { hasText: 'A question' } ).click();
		await expect( page.getByText( 'The answer' ) ).toBeVisible();

		// It fails while the server sends something new for the component.
		await page.route( /_thanks-/, ( route ) => route.abort() );
		await page.goto( link );
		await page.waitForLoadState( 'networkidle' );
		const failure = page.waitForEvent( 'console', ( message ) => message.text().includes( 'error boundary you provided' ) );
		await page.getByRole( 'button', { name: '♥ 1 like' } ).click();
		await failure;
		await expect( page.getByRole( 'button', { name: /♥/ } ) ).toBeVisible();
	} );

	test( 'only stops the block that fails', async ( { page, requestUtils } ) => {
		const details = ( question ) => `<!-- wp:details --><details class="wp-block-details"><summary>${ question }</summary><!-- wp:paragraph --><p>${ question } answer</p><!-- /wp:paragraph --></details><!-- /wp:details -->`;
		const content = `<!-- wp:react-demo/tabs -->
<!-- wp:react-demo/tab {"title":"One"} -->${ details( 'First' ) }<!-- wp:react-demo/likes /--><!-- wp:react-demo/window /--><!-- /wp:react-demo/tab -->
<!-- wp:react-demo/tab {"title":"Two"} -->${ details( 'Second' ) }<!-- /wp:react-demo/tab -->
<!-- /wp:react-demo/tabs -->`;
		const { link } = await requestUtils.createPost( { title: 'Nested', content, status: 'publish' } );
		const likes = page.getByRole( 'button', { name: /♥/ } );
		const isWindowReady = () => expect( page.locator( '.wp-block-react-demo-window' ) ).toHaveText( `This window is ${ page.viewportSize().width } pixels wide.` );

		// PHP cannot render one of the blocks, and renders the others.
		expect( await ( await page.request.get( link ) ).text() ).toContain( 'First answer' );
		const errors = watchErrors( page );
		await page.route( isView, async ( route ) => {
			const response = await route.fetch();
			// This text is only necessary for blocks that are open.
			await route.fulfill( { response, body: ( await response.text() ).replace( /(["'`])Close\1/, 'window.missing.text' ) } );
		} );
		await page.goto( link );
		await isWindowReady();
		expect( errors ).toEqual( [] );

		// One fails later. The other one of its kind is in a tab that was not open yet.
		const failure = page.waitForEvent( 'console', ( message ) => message.text().includes( 'error boundary you provided' ) );
		await page.getByText( 'First' ).first().click();
		await failure;
		await expect( page.getByText( 'First answer' ) ).toBeVisible();
		await page.getByText( 'First' ).first().click();
		await expect( page.getByText( 'First answer' ) ).toBeHidden();
		await likes.click();
		await expect( likes ).toHaveText( '♥ 1 like' );
		await page.getByRole( 'tab', { name: 'Two' } ).click();
		await expect( page.getByText( 'Second', { exact: true } ) ).toBeVisible();
		await expect( page.getByText( 'First', { exact: true } ) ).toBeHidden();

		// The answer of the server needs code that does not load.
		await page.route( /_thanks-/, ( route ) => route.abort() );
		await page.goto( link );
		await isWindowReady();
		const nextFailure = page.waitForEvent( 'console', ( message ) => message.text().includes( 'error boundary you provided' ) );
		await likes.click();
		await nextFailure;
		await expect( likes ).toBeVisible();
		await isWindowReady();

		// Its code does not load.
		await page.route( isView, async ( route ) => {
			const response = await route.fetch();
			await ( ( await response.text() ).includes( 'Close' ) ? route.abort() : route.fulfill( { response } ) );
		} );
		await page.goto( link );
		await page.waitForLoadState( 'networkidle' );
		await page.getByText( 'First' ).first().click();
		await expect( page.getByText( 'First answer' ) ).toBeVisible();
		await page.getByRole( 'tab', { name: 'Two' } ).click();
		await expect( page.getByText( 'Second', { exact: true } ) ).toBeVisible();
	} );

	/** Holds the code of all components back, until the returned function runs. */
	async function holdCode( page ) {
		let release;
		const isReleased = new Promise( ( resolve ) => ( release = resolve ) );
		await page.route( /react-demo\/build\/.*\/assets\/.*\.js/, async ( route ) => {
			await isReleased;
			await route.continue();
		} );
		return release;
	}

	test( 'keeps what people do before React is ready', async ( { page, requestUtils } ) => {
		const content = `<!-- wp:react-demo/likes /-->
<!-- wp:react-demo/tabs --><!-- wp:react-demo/tab {"title":"One"} --><!-- wp:details --><details class="wp-block-details"><summary>Question</summary><!-- wp:paragraph --><p>Answer</p><!-- /wp:paragraph --></details><!-- /wp:details --><!-- /wp:react-demo/tab --><!-- wp:react-demo/tab {"title":"Two"} /--><!-- /wp:react-demo/tabs -->
<!-- wp:react-demo/archive /-->`;
		const { link } = await requestUtils.createPage( { title: 'Early', content, status: 'publish' } );
		const errors = watchErrors( page );
		const release = await holdCode( page );
		await page.goto( link, { waitUntil: 'commit' } );
		const likes = page.getByRole( 'button', { name: '♥' } );
		const search = page.getByRole( 'searchbox', { name: 'Search posts' } ); // Themes can have another one.
		await likes.click();
		await page.locator( 'summary' ).click();
		await expect( page.getByText( 'Answer' ) ).toBeVisible();
		await page.getByRole( 'tab', { name: 'Two' } ).click();
		await search.pressSequentially( 'No such' );
		await page.waitForLoadState( 'domcontentloaded' );
		await search.pressSequentially( ' post' );
		await expect( likes ).toHaveText( '♥ 0 likes' );

		release();
		await expect( likes ).toHaveText( '♥ 1 like' );
		await expect( page.locator( 'summary' ) ).toHaveText( 'Question (Close)' );
		await expect( page.getByRole( 'tab', { name: 'Two' } ) ).toHaveAttribute( 'aria-selected', 'true' );
		await expect( page ).toHaveURL( /posts-search=No\+such\+post$/ );
		await expect( search ).toHaveValue( 'No such post' );
		// Each one has its effect only once.
		await page.waitForLoadState( 'networkidle' );
		await expect( likes ).toHaveText( '♥ 1 like' );
		await likes.click();
		await expect( likes ).toHaveText( '♥ 2 likes' );
		// The server function brought this with it. A navigation does not turn off its styles.
		await expect( page.locator( '.components-snackbar' ).last() ).toHaveCSS( 'cursor', 'pointer' );
		expect( errors.filter( ( error ) => ! error.includes( 'hydrat' ) ) ).toEqual( [] );
	} );

	test( 'keeps what people write before a document is ready', async ( { page } ) => {
		const errors = watchErrors( page );
		const release = await holdCode( page );
		await page.goto( '/?journal', { waitUntil: 'commit' } );
		await page.getByRole( 'searchbox' ).fill( 'no such entry' );
		release();
		await expect( page.getByText( 'No entry matches.' ) ).toBeVisible();
		await expect( page.getByRole( 'searchbox' ) ).toHaveValue( 'no such entry' );
		expect( errors ).toEqual( [] );
	} );

	test( 'turns off what does not work, and tells people who can edit', async ( { page, browser, baseURL, requestUtils } ) => {
		const content = '<!-- wp:react-demo/tabs --><!-- wp:react-demo/tab {"title":"One"} --><!-- wp:react-demo/likes /--><!-- /wp:react-demo/tab --><!-- /wp:react-demo/tabs --><!-- wp:react-demo/broken /-->';
		const { link } = await requestUtils.createPage( { title: 'Broken', content, status: 'publish' } );
		const context = await browser.newContext( { baseURL, storageState: undefined } );
		const visitor = await context.newPage();
		for ( const reader of [ page, visitor ] ) {
			await reader.route( /blocks\/assets\/c\d+_button-/, ( route ) => route.abort() );
			await reader.goto( link );
			// The text stays, and everyone sees that the button does nothing.
			await expect( reader.getByRole( 'button', { name: '♥ 0 likes' } ) ).toBeDisabled();
			await expect( reader.getByRole( 'tab', { name: 'One' } ) ).toBeEnabled();
		}
		const notes = page.getByRole( 'note' );
		await expect( notes ).toHaveCount( 2 );
		await expect( notes.first() ).toContainText( 'React likes does not work.' );
		await expect( notes.first() ).toContainText( 'react-demo/likes: ' );
		await expect( notes.last() ).toContainText( 'react-demo/broken: Error: Nobody can render this.' );
		await expect( notes.last().getByRole( 'link', { name: 'Edit' } ) ).toHaveAttribute( 'href', /action=edit/ );
		await expect( visitor.getByRole( 'note' ) ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'renders components that PHP cannot render', async ( { page, requestUtils } ) => {
		const { link } = await requestUtils.createPost( { title: 'Window', content: '<!-- wp:react-demo/window /--><!-- wp:react-demo/likes /-->', status: 'publish' } );
		const errors = watchErrors( page );
		await page.goto( link );
		await expect( page.locator( '.wp-block-react-demo-window' ) ).toHaveText( `This window is ${ page.viewportSize().width } pixels wide.` );
		await expect( page.getByRole( 'button', { name: '♥ 0 likes' } ) ).toBeVisible();
		expect( errors ).toEqual( [] );
	} );

	test.describe( 'Client navigation', () => {
		const query = ( inner, after = '' ) => `<!-- wp:query {"queryId":7,"query":{"perPage":2,"postType":"post","inherit":false,"search":"Walk","orderBy":"title","order":"asc"},"enhancedPagination":true} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /-->${ inner }<!-- /wp:post-template -->${ after }</div><!-- /wp:query -->`;
		const pagination = '<!-- wp:query-pagination --><!-- wp:query-pagination-next /--><!-- /wp:query-pagination -->';
		const details = ( content = '' ) => `<!-- wp:details --><details class="wp-block-details"><summary>React</summary>${ content }</details><!-- /wp:details -->`;
		const tabs = ( content ) => `<!-- wp:react-demo/tabs --><!-- wp:react-demo/tab {"title":"One"} /--><!-- wp:react-demo/tab {"title":"Two"} -->${ content }<!-- /wp:react-demo/tab --><!-- /wp:react-demo/tabs -->`;

		test.beforeAll( async ( { requestUtils } ) => {
			for ( const number of [ 1, 2, 3, 4, 5, 6 ] ) {
				await requestUtils.createPost( { title: `Walk ${ number }`, content: `Summary ${ number }`, excerpt: `Summary ${ number }`, status: 'publish' } );
			}
		} );

		/** Opens a page, and returns a function that tells whether it is still the same document. */
		async function open( { page, requestUtils }, content ) {
			const { link } = await requestUtils.createPage( { title: 'Navigation', content, status: 'publish' } );
			await page.goto( link );
			await page.waitForLoadState( 'networkidle' );
			await page.evaluate( () => ( window.isSame = true ) );
			return () => page.evaluate( () => Boolean( window.isSame ) );
		}

		test( 'updates components in a query', async ( { page, requestUtils } ) => {
			const errors = watchErrors( page );
			const isSame = await open( { page, requestUtils }, query( details() ) + query( '', details( pagination ) ).replaceAll( '"queryId":7', '"queryId":8' ) );
			const first = page.locator( '.wp-block-query' ).first();
			const second = page.locator( '.wp-block-query' ).last();
			const summary = second.locator( 'summary' );
			await first.locator( 'summary' ).first().click();
			await expect( first.locator( 'summary' ) ).toHaveText( [ 'React (Close)', 'React (Open)' ] );

			// The link is in a component, but belongs to the query around it.
			await summary.click();
			await second.getByRole( 'link', { name: 'Next Page' } ).click();
			await expect( second.locator( '.wp-block-post-title' ) ).toHaveText( [ 'Walk 3', 'Walk 4' ] );
			await expect( summary ).toHaveText( 'React (Close)' );
			// The posts of the other query are the same as before.
			await expect( first.locator( 'summary' ) ).toHaveText( [ 'React (Close)', 'React (Open)' ] );
			expect( await isSame() ).toBe( true );
			expect( errors ).toEqual( [] );
		} );

		test( 'replaces components in a query, and brings them back', async ( { page, requestUtils } ) => {
			const errors = watchErrors( page );
			const isSame = await open( { page, requestUtils }, query( details(), pagination ) );
			const titles = page.locator( '.wp-block-query .wp-block-post-title' );
			const summaries = page.locator( '.wp-block-query summary' );
			await summaries.first().click();
			await page.getByRole( 'link', { name: 'Next Page' } ).click();
			await expect( titles ).toHaveText( [ 'Walk 3', 'Walk 4' ] );
			await expect( summaries ).toHaveText( [ 'React (Open)', 'React (Open)' ] );
			await summaries.last().click();
			await expect( summaries ).toHaveText( [ 'React (Open)', 'React (Close)' ] );
			await page.goBack();
			await expect( titles ).toHaveText( [ 'Walk 1', 'Walk 2' ] );
			await summaries.last().click();
			await expect( summaries ).toHaveText( [ 'React (Open)', 'React (Close)' ] );
			expect( await isSame() ).toBe( true );
			expect( errors ).toEqual( [] );
		} );

		test( 'updates a query in a component', async ( { page, requestUtils } ) => {
			const errors = watchErrors( page );
			const isSame = await open( { page, requestUtils }, tabs( `${ query( details(), pagination ) }<!-- wp:react-demo/likes /-->` ) );
			await page.getByRole( 'tab', { name: 'Two' } ).click();
			const next = page.getByRole( 'link', { name: 'Next Page' } );
			const titles = page.locator( '.wp-block-query .wp-block-post-title' );
			const summaries = page.locator( '.wp-block-query summary' );
			await next.click();
			// The panel with the query is still open.
			await expect( titles ).toHaveText( [ 'Walk 3', 'Walk 4' ] );
			await expect( next ).toBeVisible();
			await summaries.first().click();
			await expect( summaries ).toHaveText( [ 'React (Close)', 'React (Open)' ] );

			// The server renders the page that is there now, and the link still works.
			await page.getByRole( 'button', { name: '♥ 0 likes' } ).click();
			await expect( page.getByRole( 'button', { name: '♥ 1 like' } ) ).toBeVisible();
			await expect( titles ).toHaveText( [ 'Walk 3', 'Walk 4' ] );
			await expect( summaries ).toHaveText( [ 'React (Close)', 'React (Open)' ] );
			await next.click();
			await expect( titles ).toHaveText( [ 'Walk 5', 'Walk 6' ] );
			await page.goBack();
			await expect( titles ).toHaveText( [ 'Walk 3', 'Walk 4' ] );
			expect( await isSame() ).toBe( true );
			expect( errors ).toEqual( [] );
		} );

		test( 'lets components navigate', async ( { page, requestUtils } ) => {
			const errors = watchErrors( page );
			const isSame = await open( { page, requestUtils }, '<!-- wp:react-demo/archive /-->' );
			const posts = page.locator( '.wp-block-react-demo-archive' );
			const links = posts.locator( 'li a' );
			const search = posts.getByRole( 'searchbox' );
			await expect( links ).toHaveCount( 3 );

			// The server prints the styles of components, and the browser does not add them again.
			const styles = () => page.evaluate( () => Array.from( document.querySelectorAll( 'style[data-wp-hash]' ), ( { dataset, sheet } ) => `${ dataset.wpHash } ${ sheet.disabled }` ).sort() );
			const html = await ( await page.request.get( page.url() ) ).text();
			const hashes = Array.from( html.split( '</head>' )[ 0 ].matchAll( /<style data-wp-hash="(\w+)"/g ), ( match ) => `${ match[ 1 ] } false` ).sort();
			expect( hashes ).not.toEqual( [] );
			expect( await styles() ).toEqual( hashes );

			await search.pressSequentially( 'Walk' );
			await expect( links ).toHaveText( [ /Walk/, /Walk/, /Walk/ ] );
			await expect( page ).toHaveURL( /posts-search=Walk$/ );
			const titles = await links.allTextContents();
			await posts.getByRole( 'button', { name: 'More' } ).first().click();
			await posts.getByRole( 'link', { name: 'Older' } ).click();
			await expect( links ).not.toHaveText( titles );
			await expect( links ).toHaveCount( 3 );
			await expect( posts.getByText( /Summary/ ).first() ).toBeHidden();
			await expect( search ).toHaveValue( 'Walk' );
			expect( await styles() ).toEqual( hashes );
			await page.goBack();
			await expect( links ).toHaveText( titles );
			expect( await styles() ).toEqual( hashes );

			// A post that is in the list before and after a search keeps its state.
			await posts.getByRole( 'button', { name: 'More' } ).first().click();
			await search.fill( titles[ 0 ] );
			await expect( links ).toHaveText( [ titles[ 0 ] ] );
			await expect( posts.getByText( /Summary/ ) ).toBeVisible();
			expect( await isSame() ).toBe( true );

			// The address has everything.
			await page.reload();
			await expect( links ).toHaveText( [ titles[ 0 ] ] );
			await expect( search ).toHaveValue( titles[ 0 ] );
			expect( errors ).toEqual( [] );
		} );
	} );

	test( 'lets plugins change blocks', async ( { page, requestUtils } ) => {
		// Browsers have different rules for who can read the clipboard.
		await page.addInitScript( () => ( navigator.clipboard.writeText = async ( text ) => void ( window.copied = text ) ) );
		await requestUtils.createPost( { title: 'Badge', excerpt: 'Badge text', status: 'publish' } );
		const code = '<!-- wp:code --><pre class="wp-block-code"><code>npm "install"</code></pre><!-- /wp:code -->';
		const { link } = await requestUtils.createPage( { title: 'Filters', content: `<!-- wp:react-demo/archive {"perPage":1} /-->${ code }`, status: 'publish' } );
		const errors = watchErrors( page );
		await page.goto( link );
		await page.waitForLoadState( 'networkidle' );

		// A filter in PHP adds this to a list that React renders. It stays when React renders the list again.
		const posts = page.locator( '.wp-block-react-demo-archive' );
		await expect( posts.locator( 'li time mark' ) ).toHaveText( 'New' );
		await posts.getByRole( 'button', { name: 'More' } ).click();
		await expect( posts.getByText( 'Badge text' ) ).toBeVisible();
		await posts.getByRole( 'searchbox' ).fill( 'Badge' );
		await expect( page ).toHaveURL( /posts-search=Badge$/ );
		await expect( posts.locator( 'li time mark' ) ).toHaveText( 'New' );
		await expect( posts.getByText( 'Badge text' ) ).toBeVisible();

		// A component goes around a block of WordPress.
		await expect( page.locator( '.react-demo-code > pre.wp-block-code' ) ).toHaveText( 'npm "install"' );
		await page.getByRole( 'button', { name: 'Copy' } ).click();
		await expect( page.getByRole( 'button', { name: 'Copied' } ) ).toBeVisible();
		expect( await page.evaluate( () => window.copied ) ).toBe( 'npm "install"' );
		expect( errors ).toEqual( [] );
	} );

	test( 'resizes and edits an image', async ( { admin, editor, page, requestUtils } ) => {
		const errors = watchErrors( page );
		const { id: file, source_url: url } = await requestUtils.uploadMedia( image );
		await admin.createNewPost( { title: 'Image' } );
		await editor.insertBlock( { name: 'react-core/image', attributes: { image: { id: file, url, alt: 'A wall' } } } );
		const img = editor.canvas.getByRole( 'img', { name: 'A wall' } );
		const { width } = await img.boundingBox();
		const handle = await editor.canvas.locator( '.components-resizable-box__handle-right' ).boundingBox();
		const x = handle.x + handle.width / 2;
		const y = handle.y + handle.height / 2;
		await page.mouse.move( x, y );
		await page.mouse.down();
		await page.mouse.move( x - width / 2, y, { steps: 5 } );
		await page.mouse.up();
		const getWidth = async () => ( await editor.getBlocks() )[ 0 ].attributes.style?.dimensions?.width;
		await expect.poll( getWidth ).toMatch( /^\d+px$/ );
		const resized = await getWidth();
		expect( Math.abs( parseInt( resized, 10 ) - width / 2 ) ).toBeLessThan( 5 );

		// There is always a field for it, also without a mouse.
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'tab', { name: 'Styles' } ).click();
		await expect( page.getByRole( 'spinbutton', { name: 'Width' } ) ).toHaveValue( String( parseInt( resized, 10 ) ) );

		// The media editor saves another image, which keeps the alternative text of the block.
		await editor.clickBlockToolbarButton( 'Edit image' );
		const dialog = page.getByRole( 'dialog', { name: 'Edit media' } );
		await dialog.getByRole( 'button', { name: 'Rotate 90° clockwise' } ).click();
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toBeHidden();
		const getImage = async () => ( await editor.getBlocks() )[ 0 ].attributes.image;
		await expect.poll( async () => ( await getImage() ).id ).not.toBe( file );
		const { width: newWidth, height: newHeight, alt } = await getImage();
		expect( newHeight ).toBeGreaterThan( newWidth );
		expect( alt ).toBe( 'A wall' );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		await expect( page.getByRole( 'img', { name: 'A wall' } ) ).toHaveCSS( 'width', resized );
		expect( errors ).toEqual( [] );
	} );

	test( 'has the keys of other blocks at the end of a text and in an empty one', async ( { admin, editor, page } ) => {
		const errors = watchErrors( page );
		await admin.createNewPost( { title: 'Keyboard' } );
		// After the last text, there is a new block.
		await editor.insertBlock( { name: 'react-core/quote', innerBlocks: [ { name: 'core/paragraph', attributes: { content: 'Text' } } ] } );
		await editor.canvas.getByRole( 'textbox', { name: 'Add citation' } ).click();
		await page.keyboard.type( 'Goat' );
		await page.keyboard.press( 'Shift+Enter' );
		await page.keyboard.type( 'Alps' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( 'After' );
		await expect.poll( editor.getBlocks ).toMatchObject( [ { attributes: { citation: 'Goat<br>Alps' }, innerBlocks: [ {} ] }, { name: 'core/paragraph', attributes: { content: 'After' } } ] );

		// Inner blocks come next, if there are any.
		await editor.setContent( '' );
		await editor.insertBlock( { name: 'react-core/details', innerBlocks: [ { name: 'core/paragraph', attributes: { content: 'Text' } } ] } );
		const summary = editor.canvas.getByRole( 'textbox', { name: 'Write summary' } );
		await summary.click();
		await page.keyboard.type( 'More' );
		// Another click only moves the cursor.
		await summary.click();
		await expect( editor.canvas.getByText( 'Text', { exact: true } ) ).toBeVisible();
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( 'New ' );
		await expect.poll( editor.getBlocks ).toMatchObject( [ { attributes: { summary: 'More' }, innerBlocks: [ { attributes: { content: 'New Text' } } ] } ] );

		// An empty block goes away.
		await editor.setContent( '' );
		await editor.insertBlock( { name: 'react-core/buttons' } );
		await editor.canvas.getByRole( 'textbox', { name: 'Add text…' } ).click();
		await page.keyboard.type( 'A' );
		await page.keyboard.press( 'Backspace' );
		expect( await editor.getBlocks() ).toHaveLength( 1 );
		await page.keyboard.press( 'Backspace' );
		await expect.poll( editor.getBlocks ).toEqual( [] );
		expect( errors ).toEqual( [] );
	} );

	test( 'has the keys of the buttons block in a group of buttons', async ( { admin, editor, page } ) => {
		const errors = watchErrors( page );
		await admin.createNewPost( { title: 'Buttons' } );
		await editor.insertBlock( { name: 'react-core/buttons', innerBlocks: [ { name: 'react-core/button', attributes: { text: 'Sign up', backgroundColor: 'black', link: { url: 'https://example.org' } } } ] } );
		const button = ( text, attributes ) => ( { name: 'react-core/button', attributes: { text, backgroundColor: 'black', ...attributes } } );
		const group = ( ...innerBlocks ) => ( { name: 'react-core/buttons', innerBlocks } );
		await editor.canvas.getByRole( 'textbox', { name: 'Add text…' } ).click();
		await page.keyboard.press( 'End' );

		// Another button looks the same, but does not have the same link.
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( 'All dates' );
		await expect.poll( editor.getBlocks ).toMatchObject( [ group( button( 'Sign up' ), button( 'All dates' ) ) ] );
		expect( ( await editor.getBlocks() )[ 0 ].innerBlocks[ 1 ].attributes.link ).toBeUndefined();
		// Enter in the middle makes two, and Backspace puts them together again.
		await page.keyboard.press( 'ArrowLeft' );
		await page.keyboard.press( 'Enter' );
		await expect.poll( editor.getBlocks ).toMatchObject( [ group( button( 'Sign up' ), button( 'All date' ), button( 's' ) ) ] );
		await page.keyboard.press( 'Backspace' );
		await expect.poll( editor.getBlocks ).toMatchObject( [ group( button( 'Sign up' ), button( 'All dates' ) ) ] );
		// The arrows go from one to the next.
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.press( 'ArrowLeft' );
		await page.keyboard.type( '!' );
		await page.keyboard.press( 'ArrowRight' );
		// Enter in an empty one goes on after the group.
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( 'After' );
		await expect.poll( editor.getBlocks ).toMatchObject( [ group( button( 'Sign up' ), button( 'All dates!' ) ), { name: 'core/paragraph', attributes: { content: 'After' } } ] );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		await expect( page.locator( '.wp-block-react-core-buttons > .wp-block-button' ) ).toHaveText( [ 'Sign up', 'All dates!' ] );
		expect( errors ).toEqual( [] );
	} );

	test( 'uploads several images into a gallery', async ( { admin, editor, page } ) => {
		const errors = watchErrors( page );
		await admin.createNewPost( { title: 'Gallery' } );
		await editor.insertBlock( { name: 'react-core/gallery' } );
		const gallery = editor.canvas.locator( '.wp-block-gallery' );
		const chooser = page.waitForEvent( 'filechooser' );
		await gallery.getByRole( 'button', { name: 'Upload' } ).click();
		await ( await chooser ).setFiles( [ image, image, image ] );
		// People can write while the files upload.
		await gallery.getByRole( 'textbox', { name: 'Write gallery caption…' } ).click();
		await page.keyboard.type( 'Three walls' );
		await expect( gallery.locator( 'img:not([aria-busy])' ) ).toHaveCount( 3 );
		const [ { attributes } ] = await editor.getBlocks();
		expect( new Set( attributes.images.map( ( item ) => item.image.id ) ).size ).toBe( 3 );
		expect( attributes.caption ).toBe( 'Three walls' );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		await expect( page.locator( '.wp-block-gallery img[srcset]' ) ).toHaveCount( 3 );
		expect( errors ).toEqual( [] );
	} );

	test( 'edits a menu with submenus', async ( { admin, editor, page, pageUtils, requestUtils } ) => {
		const errors = watchErrors( page );
		await requestUtils.createPage( { title: 'Archive & more', status: 'publish' } );
		await admin.createNewPost( { title: 'Menu' } );
		await editor.insertBlock( { name: 'react-core/navigation', attributes: { overlay: true } } );
		const menu = editor.canvas.locator( '.wp-block-navigation' );
		await menu.getByRole( 'textbox' ).first().click();
		await page.keyboard.type( 'Home' );
		await page.keyboard.press( 'Enter' );
		await expect( menu.getByRole( 'listitem' ) ).toHaveCount( 2 );
		await page.keyboard.type( 'Work' );
		await editor.clickBlockToolbarButton( 'Add Submenu link' );
		await expect( menu.getByRole( 'listitem' ) ).toHaveCount( 3 );
		await page.keyboard.type( 'Clients' );
		await page.keyboard.press( 'Enter' );
		await expect( menu.getByRole( 'listitem' ) ).toHaveCount( 4 );
		// Without a text, the link gets the title of the page.
		await pageUtils.pressKeys( 'primary+k' );
		await page.getByRole( 'combobox', { name: 'Search or type URL' } ).fill( 'Archive' );
		await page.getByRole( 'option', { name: /Archive & more/ } ).click();
		await expect.poll( editor.getBlocks ).toMatchObject( [ { attributes: { items: [ { text: 'Home' }, { text: 'Work', items: [ { text: 'Clients' }, { text: 'Archive &amp; more', link: { url: expect.stringContaining( 'archive' ) } } ] } ] } } ] );

		const id = await editor.publishPost();
		await page.setViewportSize( { width: 400, height: 800 } );
		await page.goto( `/?p=${ id }` );
		await page.waitForLoadState( 'networkidle' );
		const nav = page.locator( '.wp-block-post-content .wp-block-navigation, .entry-content .wp-block-navigation' ).first();
		await nav.getByRole( 'button' ).first().click();
		await expect( nav.getByText( 'Work' ) ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( nav.getByText( 'Work' ) ).toBeHidden();
		await expect( nav.getByRole( 'button' ).first() ).toBeFocused();
		expect( errors ).toEqual( [] );
	} );

	test( 'edits the blocks of each post of a query', async ( { admin, editor, page, requestUtils } ) => {
		const errors = watchErrors( page );
		for ( const title of [ 'Ibex', 'Marmot' ] ) {
			await requestUtils.createPage( { title, status: 'publish' } );
		}
		await admin.createNewPost( { title: 'Query' } );
		await editor.insertBlock( { name: 'react-core/query', attributes: { query: { postType: 'page', perPage: 2, orderBy: 'date' } }, innerBlocks: [ { name: 'core/post-title', attributes: { level: 3 } } ] } );
		const items = editor.canvas.locator( '.wp-block-react-core-query li' );
		await expect( items ).toHaveCount( 2 );
		// The preview of another post becomes what people edit.
		const title = await items.nth( 1 ).textContent();
		await items.nth( 1 ).getByRole( 'button', { name: 'Edit the blocks of this post' } ).click();
		await expect( items.nth( 1 ).getByRole( 'textbox' ).or( items.nth( 1 ).getByRole( 'document' ) ).first() ).toHaveText( title );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		await expect( page.locator( '.wp-block-react-core-query h3' ) ).toHaveCount( 2 );
		expect( errors ).toEqual( [] );
	} );

	test( 'has links to the other pages of a query', async ( { admin, browser, editor, page, requestUtils } ) => {
		const errors = watchErrors( page );
		for ( const title of [ 'Heron 1', 'Heron 2', 'Heron 3' ] ) {
			await requestUtils.createPage( { title, status: 'publish' } );
		}
		await admin.createNewPost( { title: 'Herons' } );
		const attributes = { query: { postType: 'page', perPage: 1, search: 'Heron', orderBy: 'title', order: 'asc' } };
		await editor.insertBlock( { name: 'react-core/query', attributes, innerBlocks: [ { name: 'core/post-title', attributes: { level: 3, isLink: true } } ] } );
		const next = editor.canvas.getByRole( 'textbox', { name: 'Next page link' } );
		await next.click();
		await page.keyboard.type( 'x' );
		// There is always a link, so Backspace in an empty one does not remove the block.
		await page.keyboard.press( 'Backspace' );
		await page.keyboard.press( 'Backspace' );
		await page.keyboard.type( 'More & more' );
		await expect.poll( editor.getBlocks ).toMatchObject( [ { name: 'react-core/query', attributes: { next: 'More &amp; more' } } ] );
		const id = await editor.publishPost();

		// Without JavaScript, these are links like all others.
		const context = await browser.newContext( { javaScriptEnabled: false } );
		const plain = await context.newPage();
		await plain.goto( `/?p=${ id }` );
		const title = ( where ) => where.locator( '.wp-block-react-core-query h3' );
		const pages = ( where ) => where.getByRole( 'navigation', { name: 'Pagination' } );
		await expect( title( plain ) ).toHaveText( 'Heron 1' );
		await expect( pages( plain ).getByRole( 'link' ) ).toHaveText( [ '2', '3', 'More & more' ] );
		await pages( plain ).getByRole( 'link', { name: 'More & more' } ).click();
		await expect( title( plain ) ).toHaveText( 'Heron 2' );
		await pages( plain ).getByRole( 'link', { name: 'Previous Page' } ).click();
		await expect( title( plain ) ).toHaveText( 'Heron 1' );
		await context.close();

		// The Interactivity API only replaces the block, if people want that.
		await requestUtils.rest( { path: `/wp/v2/posts/${ id }`, method: 'PUT', data: { content: `<!-- wp:react-core/query ${ JSON.stringify( { ...attributes, clientNavigation: true } ) } --><!-- wp:post-title {"isLink":true,"level":3} /--><!-- /wp:react-core/query -->` } } );
		await page.goto( `/?p=${ id }` );
		await page.waitForLoadState( 'networkidle' );
		await page.evaluate( () => ( window.isSamePage = true ) );
		await pages( page ).getByRole( 'link', { name: '3' } ).click();
		await expect( title( page ) ).toHaveText( 'Heron 3' );
		await expect( title( page ).getByRole( 'link' ) ).toBeFocused();
		await expect( pages( page ).getByText( '3' ) ).toHaveAttribute( 'aria-current', 'page' );
		await page.goBack();
		await expect( title( page ) ).toHaveText( 'Heron 1' );
		expect( await page.evaluate( () => window.isSamePage ) ).toBe( true );

		// The URL is that of the page.
		await page.goForward();
		await expect( title( page ) ).toHaveText( 'Heron 3' );
		await page.reload();
		await expect( title( page ) ).toHaveText( 'Heron 3' );
		expect( errors ).toEqual( [] );
	} );

	test( 'only loads what the blocks on a page need', async ( { page, requestUtils } ) => {
		const paragraph = '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->';
		const block = ( name, attributes = {}, inner = '' ) => `<!-- wp:${ name } ${ JSON.stringify( attributes ) } -->${ inner }<!-- /wp:${ name } -->`;
		const load = async ( content ) => {
			const { link } = await requestUtils.createPost( { title: 'Assets', content, status: 'publish' } );
			const scripts = [];
			const onRequest = ( request ) => request.resourceType() === 'script' && scripts.push( new URL( request.url() ).pathname );
			page.on( 'request', onRequest );
			await page.goto( link );
			await page.waitForLoadState( 'networkidle' );
			page.off( 'request', onRequest );
			// Also none that are inline, or that the page only announces.
			const tags = await page.locator( 'script, link[rel="modulepreload"], link[as="script"]' ).evaluateAll( ( all ) => all.map( ( tag ) => tag.outerHTML ) );
			return { scripts: scripts.filter( ( url ) => /react|blocks|build/.test( url ) ), tags: tags.filter( ( tag ) => /react/i.test( tag ) ) };
		};

		const link = { url: 'https://example.org' };
		const items = [ { icon: 'core/bell', title: 'Item', text: 'Item', link, image: { url: '/wall.jpg' }, date: '2026-01-01T10:00:00' } ];
		const content = [
			block( 'react-demo/card', { title: 'Card' }, paragraph ),
			block( 'react-demo/story', { photo: { url: '/wall.jpg' }, link, linkText: 'Read on' } ),
			block( 'react-demo/clip', { video: { url: '/wall.mp4' }, audio: { url: '/wall.mp3' } } ),
			block( 'react-demo/agenda', { items } ),
			block( 'react-demo/posts', { title: 'Posts', query: { perPage: 1 } } ),
			block( 'react-core/buttons', {}, block( 'react-core/button', { text: 'Button', link } ) ),
			block( 'react-core/image', { image: { url: '/wall.jpg' }, caption: 'Wall' } ),
			block( 'react-core/cover', { image: { url: '/wall.jpg' } }, paragraph ),
			block( 'react-core/quote', { citation: 'Someone' }, paragraph ),
			block( 'react-core/details', { summary: 'More' }, paragraph ),
			block( 'react-core/social-links', { links: items } ),
			block( 'react-core/gallery', { images: items } ),
			block( 'react-core/query', { query: { perPage: 1 } }, paragraph ),
			block( 'react-core/navigation', { items, overlay: false } ),
		];
		const all = await load( content.join( '' ) );
		await expect( page.locator( content.map( ( item ) => `.wp-block-${ item.match( /wp:(\S+)/ )[ 1 ].replace( '/', '-' ) }` ).join() ) ).toHaveCount( content.length );
		expect( all ).toEqual( { scripts: [], tags: [] } );

		// A component for the browser brings React and its own file, but not those of the others.
		const interactive = await load( block( 'react-core/accordion', {}, block( 'react-core/accordion-item', { title: 'Item' }, paragraph ) ) );
		expect( interactive.scripts.some( ( url ) => url.includes( 'react-dom' ) ) ).toBe( true );
		expect( interactive.scripts.filter( ( url ) => url.includes( '/assets/' ) && ! url.includes( 'chunk-' ) ).map( ( url ) => url.match( /c\d+_(\w+)/ )[ 1 ] ) ).toEqual( [ 'view', 'view' ] );
	} );

	test( 'shows changes to a new block without loading the page again', async ( { admin, editor, page, requestUtils } ) => {
		const goats = path.join( path.dirname( plugin ), 'e2e-goats' );
		const change = ( file, from, to ) => fs.writeFileSync( path.join( goats, 'blocks/card', file ), fs.readFileSync( path.join( goats, 'blocks/card', file ), 'utf8' ).replace( from, to ) );
		// The plugin is newer than the list of plugins that `requestUtils` has.
		const setStatus = ( status ) => requestUtils.rest( { path: '/wp/v2/plugins/e2e-goats/e2e-goats', method: 'PUT', data: { status } } );
		fs.rmSync( goats, { recursive: true, force: true } );
		execFileSync( process.execPath, [ 'tools/slopfork/react/create.js', 'e2e-goats/card', '--dir', goats ], { cwd: rootDir } );
		const watcher = spawn( 'npm', [ 'start' ], { cwd: goats, detached: true, stdio: [ 'ignore', 'pipe', 'inherit' ] } );
		try {
			await new Promise( ( resolve ) => watcher.stdout.on( 'data', ( data ) => String( data ).includes( 'Built' ) && resolve() ) );
			await setStatus( 'active' );
			await admin.createNewPost();
			await editor.insertBlock( { name: 'e2e-goats/card' } );
			const card = editor.canvas.locator( '.wp-block-e2e-goats-card' );
			await card.getByRole( 'textbox', { name: 'Title' } ).click();
			await page.keyboard.type( 'Gerda' );

			change( 'view.tsx', '{ children }', '<em>A goat</em>{ children }' );
			await expect( card.locator( 'em' ) ).toHaveText( 'A goat' );
			change( 'style.css', '1px solid', '7px solid' );
			await expect( card ).toHaveCSS( 'border-top-width', '7px' );
			change( 'view.tsx', 'attribute="title"', 'attribute="titel"' );
			await expect( page.getByText( 'view.tsx:8: The block e2e-goats/card has no attribute "titel". Did you mean "title"?' ) ).toBeVisible();
			change( 'view.tsx', 'attribute="titel"', 'attribute="title"' );
			await expect( page.getByText( 'has no attribute' ) ).toBeHidden();
			// The definition of the block comes with the page, but not at the expense of the text.
			change( 'block.json', '"Card"', '"Goat"' );
			await expect( page.getByText( 'To see this change, save the post' ) ).toBeVisible();
			await expect( card.getByRole( 'textbox', { name: 'Title' } ) ).toHaveText( 'Gerda' );

			const id = await editor.publishPost();
			await page.goto( `/?p=${ id }` );
			await expect( page.locator( '.wp-block-e2e-goats-card h2' ) ).toHaveText( 'Gerda' );
			change( 'view.tsx', 'A goat', 'The oldest goat' );
			await expect( page.getByText( 'The oldest goat' ) ).toBeVisible();
			// Only people who can activate plugins get anything of this.
			const visitor = await page.context().browser().newContext( { storageState: { cookies: [], origins: [] } } );
			const response = await visitor.request.get( page.url() );
			expect( await response.text() ).toContain( 'The oldest goat' );
			expect( await response.text() ).not.toContain( 'reload.js' );
			await visitor.close();
		} finally {
			// Like Ctrl+C in a terminal, this also reaches the processes that npm started. On Linux, the shell between npm and them does not pass it on.
			const closed = new Promise( ( resolve ) => watcher.once( 'close', resolve ) );
			process.kill( -watcher.pid, 'SIGINT' );
			await closed;
			await setStatus( 'inactive' );
		}
		expect( fs.readFileSync( path.join( goats, 'build/index.php' ), 'utf8' ) ).not.toContain( 'reload.js' );
		fs.rmSync( goats, { recursive: true, force: true } );
	} );

	test( 'sends files to server functions, and gets bytes back', async ( { page, requestUtils } ) => {
		const errors = watchErrors( page );
		const { link } = await requestUtils.createPage( { title: 'Recording', content: '<!-- wp:react-demo/waveform /-->', status: 'publish' } );
		// The page has the bytes as Base64, and React starts with the same ones.
		const html = await ( await page.goto( link ) ).text();
		expect( html.match( /<rect/g ) ).toHaveLength( 72 );
		expect( html ).toContain( '"rows":["' );

		// The first half of the recording is loud, and the second one is silent.
		const samples = Int16Array.from( { length: 16000 }, ( _, index ) => ( index < 8000 ? -32768 : 0 ) );
		const head = Buffer.alloc( 44 );
		head.write( 'RIFF....WAVEfmt ' );
		[ 16, 0x10001, 8000, 16000, 0x100002 ].forEach( ( value, index ) => head.writeUInt32LE( value, 16 + 4 * index ) );
		head.write( 'data', 36 );
		head.writeUInt32LE( samples.byteLength, 40 );
		const block = page.locator( '.wp-block-react-demo-waveform' );
		const heights = () => block.locator( 'rect' ).evaluateAll( ( bars ) => [ bars[ 0 ], bars[ 35 ], bars[ 36 ], bars[ 71 ] ].map( ( bar ) => bar.getAttribute( 'height' ) ) );
		const send = ( name, buffer ) => block.getByLabel( 'Choose a WAV file' ).setInputFiles( { name, mimeType: 'audio/wav', buffer } );
		await send( 'loud.wav', Buffer.concat( [ head, Buffer.from( samples.buffer ) ] ) );
		await expect( block.getByText( 'loud.wav, 2.0 seconds' ) ).toBeVisible();
		expect( await heights() ).toEqual( [ '62', '62', '2', '2' ] );

		await send( 'text.wav', Buffer.from( 'This is text.' ) );
		await expect( block.getByRole( 'alert' ) ).toHaveText( 'Choose a WAV file with 16 bits per sample.' );
		// The browser sent the bytes of the first one back, and got them again.
		await expect( block.getByText( 'loud.wav, 2.0 seconds' ) ).toBeVisible();
		expect( await heights() ).toEqual( [ '62', '62', '2', '2' ] );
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
