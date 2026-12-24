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
