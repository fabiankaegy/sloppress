/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { signIn } from '../fixtures/user';

const PLUGIN = `
	add_action( 'enqueue_block_editor_assets', function () {
		wp_add_inline_script( 'wp-edit-post', "wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );" );
	} );
	add_filter( 'should_load_remote_block_patterns', '__return_false' );
	add_action( 'init', function () {
		register_block_pattern_category( 'e2e-stories', array( 'label' => 'Stories' ) );
		register_block_pattern( 'e2e/hero', array(
			'title'       => 'Harbour hero',
			'synced'      => true,
			'description' => 'The start of a page.',
			'content'     => '<!-- wp:group {"metadata":{"name":"Cards","options":{"color":{"label":"Background","choices":[{"value":"plain","label":"Plain","attributes":{"style":{"color":{"background":"#ffffff"}}}},{"value":"dark","label":"Dark","attributes":{"style":{"color":{"background":"#101010"}}}}]}},"slot":{"type":"free","allowedBlocks":["core/image"]}}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Lanterns at low tide</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
		) );
		register_block_pattern( 'e2e/about', array(
			'title'      => 'About the crew',
			'categories' => array( 'e2e-stories' ),
			'content'    => '<!-- wp:heading --><h2 class="wp-block-heading">Who we are</h2><!-- /wp:heading -->',
		) );
	} );`;

const getCard = ( page, title ) =>
	page.locator( '.dataviews-view-grid__card' ).filter( {
		has: page.getByText( title, { exact: true } ),
	} );

const getTitles = ( page ) =>
	page.locator( '.dataviews-view-grid__card .admin-post-list__title-text' );

const getPanelFrame = ( page ) =>
	page.locator( '.admin-app__canvas > iframe' ).contentFrame();

const runAction = async ( page, title, action ) => {
	await getCard( page, title ).hover();
	await getCard( page, title )
		.getByRole( 'button', { name: 'Actions' } )
		.click();
	// One that opens a dialog has an ellipsis.
	await page
		.getByRole( 'menuitem', { name: new RegExp( `^${ action }…?$` ) } )
		.click();
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Patterns in the admin app', () => {
	test.beforeEach( async ( { page, muPlugin, requestUtils } ) => {
		await requestUtils.deleteAllBlocks();
		await addPagePlugin( page, muPlugin, 'e2e-patterns', PLUGIN );
	} );

	test( 'finds a pattern, and shows it with its options', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'users.php' );
		await page.evaluate( () => ( window.isSamePage = true ) );
		await page.locator( '#menu-appearance > a' ).hover();
		await page
			.locator( '#menu-appearance .wp-submenu' )
			.getByRole( 'link', { name: 'Patterns' } )
			.last()
			.click();
		await expect( getCard( page, 'Harbour hero' ) ).toBeVisible();
		expect( await page.evaluate( () => window.isSamePage ) ).toBe( true );

		// A word of its text.
		await page.getByRole( 'searchbox' ).fill( 'lanterns' );
		await expect( getTitles( page ) ).toHaveText( [ 'Harbour hero' ] );
		await expect( page ).toHaveURL( /&s=lanterns$/ );

		await runAction( page, 'Harbour hero', 'Preview' );
		const text = getPanelFrame( page ).getByText( 'Lanterns at low tide' );
		await expect( text ).toBeVisible();
		await expect( page.getByText( 'In “Cards”' ) ).toBeVisible();
		await page
			.locator( '.admin-app__panel' )
			.getByRole( 'radio', { name: 'Dark' } )
			.last()
			.check();
		await expect(
			getPanelFrame( page ).locator( '.wp-block-group.has-background' )
		).toHaveCSS( 'background-color', 'rgb(16, 16, 16)' );
		await page.getByRole( 'button', { name: 'Close', exact: true } ).click();
		await expect( text ).toBeHidden();
	} );

	test( 'keeps the previews when something else changes', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'themes.php', 'page=patterns&s=crew' );
		const card = getCard( page, 'About the crew' );
		await expect(
			card.frameLocator( 'iframe' ).getByText( 'Who we are' )
		).toBeVisible();

		// Each preview is a page of the site.
		const previews = [];
		page.on( 'request', ( request ) => {
			if ( request.url().includes( 'wp-pattern-preview=' ) ) {
				previews.push( request.url() );
			}
		} );
		await card.hover();
		const heart = card.getByRole( 'button', { name: 'Favorite' } );
		await heart.click();
		await expect( heart ).toHaveAttribute( 'aria-pressed', 'true' );
		await heart.click();
		await expect( heart ).toHaveAttribute( 'aria-pressed', 'false' );
		expect( previews ).toEqual( [] );

		await page.getByRole( 'link', { name: 'About the crew' } ).click();
		await expect(
			getPanelFrame( page ).getByText( 'Who we are' )
		).toBeVisible();
		await page.getByRole( 'button', { name: 'Close', exact: true } ).click();
		await expect( getPanelFrame( page ).locator( 'body' ) ).toHaveCount( 0 );
		expect( previews ).toHaveLength( 1 );
	} );

	test( 'opens what can be edited, and shows the rest', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.visitAdminPage( 'themes.php', 'page=patterns' );
		await page.getByRole( 'link', { name: 'About the crew' } ).click();
		// The first page of the site can take a while. When it fails, this says what the frame shows.
		await expect( getPanelFrame( page ).locator( 'body' ) ).toContainText(
			'Who we are',
			{ timeout: 15_000 }
		);

		// A synced pattern from code opens by its name, and only saving creates a post.
		await page.getByRole( 'link', { name: 'Harbour hero' } ).click();
		await expect( page ).toHaveURL(
			/post\.php\?post_type=wp_block&template=e2e%2Fhero&action=edit/
		);
		const paragraph = editor.canvas.getByText( 'Lanterns at low tide' );
		await paragraph.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' again' );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			page.locator( '.components-snackbar' ).first()
		).toBeVisible();

		await admin.visitAdminPage( 'themes.php', 'page=patterns' );
		const card = getCard( page, 'Harbour hero' );
		await expect( card.getByText( 'Customized' ) ).toBeVisible();
		await runAction( page, 'Harbour hero', 'Reset' );
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Reset' } )
			.click();
		await expect( card.getByText( 'Customized' ) ).toBeHidden();
		await page
			.locator( '.components-snackbar' )
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect( card.getByText( 'Customized' ) ).toBeVisible();
	} );

	test( 'copies, renames, categorizes and deletes a pattern', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'themes.php', 'page=patterns' );
		await runAction( page, 'About the crew', 'Duplicate' );
		const dialog = page.getByRole( 'dialog' );
		await dialog.getByLabel( 'Name' ).fill( 'Crew of the year' );
		await dialog.getByRole( 'button', { name: 'Duplicate' } ).click();
		await expect( getCard( page, 'Crew of the year' ) ).toBeVisible();

		await runAction( page, 'Crew of the year', 'Rename' );
		await dialog.getByLabel( 'Name' ).fill( 'Crew' );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( getCard( page, 'Crew' ) ).toBeVisible();

		await runAction( page, 'Crew', 'Add to category' );
		await dialog.getByLabel( 'Categories' ).fill( 'People' );
		await page.keyboard.press( 'Enter' );
		await dialog.getByRole( 'button', { name: 'Add' } ).click();
		await expect(
			page.getByText( 'Pattern categories updated.' ).first()
		).toBeVisible();

		// It has a list, and people can rename and delete a category that they created.
		await admin.visitAdminPage(
			'themes.php',
			'page=patterns&category=people'
		);
		await expect( getTitles( page ) ).toHaveText( [ 'Crew' ] );
		await page.getByRole( 'button', { name: 'Options', exact: true } ).click();
		await page.getByRole( 'menuitem', { name: 'Delete “People”' } ).click();
		await dialog.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( getCard( page, 'About the crew' ) ).toBeVisible();

		await runAction( page, 'Crew', 'Delete' );
<<<<<<< HEAD
		await dialog.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( getCard( page, 'Crew' ) ).toHaveCount( 0 );
=======
		// The card is gone before the server answers.
		const deleted = page.waitForResponse(
			( response ) => response.request().method() === 'POST'
		);
		await dialog.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( getCard( page, 'Crew' ) ).toHaveCount( 0 );
		await deleted;
>>>>>>> origin/feature/site-screens-browser
		await page.reload();
		await expect( getCard( page, 'About the crew' ) ).toBeVisible();
		await expect( getCard( page, 'Crew' ) ).toHaveCount( 0 );
	} );

	test( 'exports a pattern, and imports it', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createBlock( {
			title: 'Night watch',
			status: 'publish',
			content:
				'<!-- wp:paragraph --><p>Until dawn</p><!-- /wp:paragraph -->',
		} );
		await admin.visitAdminPage( 'themes.php', 'page=patterns' );
		const download = page.waitForEvent( 'download' );
		await runAction( page, 'Night watch', 'Export as JSON' );
		const path = await ( await download ).path();
		expect( JSON.parse( await readFile( path, 'utf8' ) ) ).toMatchObject( {
			title: 'Night watch',
		} );

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/blocks/${ id }`,
			params: { force: true },
		} );
		await page.reload();
		await expect( getCard( page, 'Night watch' ) ).toHaveCount( 0 );
		const chooser = page.waitForEvent( 'filechooser' );
		await page.getByRole( 'button', { name: 'Options', exact: true } ).click();
		await page
			.getByRole( 'menuitem', { name: 'Import from JSON' } )
			.click();
		await ( await chooser ).setFiles( path );
		await expect( getCard( page, 'Night watch' ) ).toBeVisible();
	} );

	test( 'keeps favorites', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'themes.php', 'page=patterns' );
		const heart = getCard( page, 'About the crew' ).getByRole( 'button', {
			name: 'Favorite',
		} );
		await getCard( page, 'About the crew' ).hover();
		await heart.click();
		await expect( heart ).toHaveAttribute( 'aria-pressed', 'true' );
		await page.getByRole( 'link', { name: /^Favorites/ } ).click();
		await expect( getTitles( page ) ).toHaveText( [ 'About the crew' ] );
		await getCard( page, 'About the crew' ).hover();
		await heart.click();
		await expect( page.getByText( 'No favorites yet.' ) ).toBeVisible();
	} );

	test( 'opens for links to the classic list', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=wp_block&s=crew' );
		await expect( page ).toHaveURL( /themes\.php\?page=patterns&s=crew/ );
		await expect( getTitles( page ) ).toHaveText( [ 'About the crew' ] );

		await admin.visitAdminPage(
			'edit.php',
			'post_type=wp_block&posts_list=classic'
		);
		await expect( page.locator( '.wp-list-table' ) ).toBeVisible();
<<<<<<< HEAD
=======
		// WordPress remembers that for all lists, and other tests need the ones of the app.
		await admin.visitAdminPage( 'edit.php', 'posts_list=app' );
>>>>>>> origin/feature/site-screens-browser
	} );

	test( 'is there for people who edit posts, without the rest of the theme', async ( {
		browser,
		baseURL,
		page,
		userFactory,
	} ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		const context = await browser.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		await context.addCookies(
			( await page.context().cookies() ).filter( ( { name } ) =>
				name.startsWith( 'e2e-' )
			)
		);
		const editorPage = await context.newPage();
		await signIn( editorPage, username, password );
		await expect( editorPage ).toHaveURL( /wp-admin/ );
		await editorPage.locator( '#menu-appearance > a' ).first().click();
		await expect( getCard( editorPage, 'Harbour hero' ) ).toBeVisible();
		await expect(
			editorPage.locator( '#menu-appearance .wp-submenu a' )
		).toHaveText( [ 'Patterns' ] );
		await editorPage.goto( '/wp-admin/themes.php?page=styles' );
		await expect(
			editorPage.getByText( 'Sorry, you are not allowed' )
		).toBeVisible();
		await context.close();
	} );
} );
