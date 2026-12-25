/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const getInput = ( page ) =>
	page.getByRole( 'combobox', { name: 'Search commands and settings' } );

const getOption = ( page, name ) => page.getByRole( 'option', { name } );

/** The texts of the results, from top to bottom. */
const getOptions = ( page ) => page.getByRole( 'option' ).allInnerTexts();

const open = async ( page, search ) => {
	await page.keyboard.press( 'ControlOrMeta+k' );
	await expect( getInput( page ) ).toBeFocused();
	if ( search ) {
		await getInput( page ).fill( search );
	}
};

/** Tells whether the page is still the same one, and did not load again. */
const watchPageLoad = async ( page ) => {
	await page.evaluate( () => ( window.isSamePage = true ) );
	return () => page.evaluate( () => window.isSamePage === true );
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Command palette', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllPages();
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllPages();
	} );

	test( 'opens a setting and marks it, without a page load', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		const isSamePage = await watchPageLoad( page );

		await open( page, 'time zone' );
		await expect( getOption( page, /^Timezone/ ) ).toHaveAttribute(
			'aria-selected',
			'true'
		);
		await page.keyboard.press( 'Enter' );

		const control = page.locator( '#timezone_string' );
		await expect( control ).toBeFocused();
		await expect(
			page
				.locator( '.commands-marked-setting' )
				.filter( { has: control } )
		).toBeVisible();
		expect( await isSamePage() ).toBe( true );
	} );

	test( 'opens when someone was faster than its scripts', async ( {
		admin,
		page,
	} ) => {
		let load;
		const isLate = new Promise( ( resolve ) => {
			load = resolve;
		} );
		await page.route( /js\/dist\/core-commands/, async ( route ) => {
			await isLate;
			await route.continue();
		} );
		await admin.page.goto( '/wp-admin/index.php', { waitUntil: 'commit' } );
		await page
			.getByRole( 'menuitem', { name: /command palette/i } )
			.waitFor();
		await page.keyboard.press( 'ControlOrMeta+k' );
		await page.keyboard.type( 'time zonx' );
		await page.keyboard.press( 'Backspace' );
		load();
		await expect( getInput( page ) ).toBeFocused();
		await page.keyboard.type( 'e' );
		await expect( getInput( page ) ).toHaveValue( 'time zone' );
		await expect( getOption( page, /^Timezone/ ) ).toBeVisible();

		// Only the first time.
		await page.keyboard.press( 'Escape' );
		await page.keyboard.press( 'ControlOrMeta+k' );
		await expect( getInput( page ) ).toHaveValue( '' );
	} );

	test( 'loads its index once, and waits for it without losing a letter', async ( {
		admin,
		page,
	} ) => {
		let answer;
		const isAsked = new Promise( ( resolve ) => {
			answer = resolve;
		} );
		const requests = [];
		await page.route( /action=wp-command-index/, async ( route ) => {
			requests.push( route.request().url() );
			await isAsked;
			await route.continue();
		} );
		await admin.visitAdminPage( 'index.php' );
		await page.keyboard.press( 'ControlOrMeta+k' );
		await page.keyboard.type( 'posts' );
		await expect( getInput( page ) ).toHaveValue( 'posts' );
		const palette = page.locator( '.commands-command-menu' );
		const size = await palette.boundingBox();
		await expect( page.getByRole( 'option' ) ).toHaveCount( 0 );
		answer();
		await expect( getOption( page, /^Posts/ ).first() ).toHaveAttribute(
			'aria-selected',
			'true'
		);
		expect( await palette.boundingBox() ).toEqual( size );

		// The other screens have it from this session, with or without a page load.
		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL( /edit\.php$/ );
		await admin.visitAdminPage( 'users.php' );
		await open( page, 'time zone' );
		await expect( getOption( page, /^Timezone/ ) ).toBeVisible();
		expect( requests ).toHaveLength( 1 );
	} );

	test( 'leads to the setting that shows another one', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// The page for the posts only shows for a static homepage.
		await requestUtils.createPage( { title: 'Home', status: 'publish' } );
		await admin.visitAdminPage( 'options-reading.php' );
		await open( page, 'blog page' );
		await getOption( page, /^Posts page/ ).click();
		await expect(
			page.locator( '[name="show_on_front"]:focus' )
		).toHaveCount( 1 );
	} );

	test( 'finds content, and nothing moves when it arrives', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.createPost( {
			title: 'Discussion about the harbour',
			status: 'draft',
		} );
		let answer;
		const isAsked = new Promise( ( resolve ) => {
			answer = resolve;
		} );
		await page.route( /admin-search/, async ( route ) => {
			await isAsked;
			await route.continue();
		} );
		await admin.visitAdminPage( 'index.php' );
		await open( page, 'discussion' );

		await expect( getOption( page, /^Discussion/ ).first() ).toBeVisible();
		await expect( page.getByRole( 'status' ) ).not.toContainText(
			'results'
		);
		const first = await getOptions( page );
		answer();

		const post = getOption( page, /^Discussion about the harbour/ );
		await expect( post ).toContainText( 'Post, Draft' );
		await expect( page.getByRole( 'status' ) ).toContainText( 'results' );
		expect( ( await getOptions( page ) ).slice( 0, first.length ) ).toEqual(
			first
		);

		await post.click();
		await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );
	} );

	test( 'is the same on every screen', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPage( {
			title: 'Boathouse',
			status: 'publish',
		} );
		const dialog = page.getByRole( 'dialog', { name: 'Command palette' } );
		const groups = dialog.getByRole( 'group' );
		const getRows = ( name ) =>
			dialog.getByRole( 'group', { name } ).getByRole( 'option' );

		await admin.visitAdminPage( 'edit.php' );
		await open( page );
		await expect( getRows( 'Posts' ) ).toHaveText( [
			'Add Post',
			'Categories',
			'Tags',
		] );
		await expect( getRows( 'Posts' ).first() ).toHaveAttribute(
			'aria-selected',
			'true'
		);
		const place = await dialog.boundingBox();

		await admin.visitAdminPage( 'options-general.php' );
		await open( page );
		await expect( groups.first() ).toHaveAccessibleName( 'Settings' );
		await expect( getRows( 'Settings' ) ).toContainText( [
			'Writing',
			'Reading',
		] );
		expect( await dialog.boundingBox() ).toEqual( place );

		await admin.editPost( id );
		await open( page );
		await expect( groups.first() ).toHaveAccessibleName( 'Boathouse' );
		await expect( groups.last() ).toHaveAccessibleName( 'Go to' );
		await expect( getRows( 'Boathouse' ).last() ).toHaveText( 'Trash' );
		expect( await dialog.boundingBox() ).toEqual( place );
	} );

	test( 'selects nothing when someone opens it with the mouse', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		await page
			.getByRole( 'navigation', { name: 'Toolbar' } )
			.getByRole( 'menuitem', { name: /command palette/i } )
			.click();
		await expect( getOption( page, 'Add Post' ) ).toBeVisible();
		await expect(
			page.getByRole( 'option', { selected: true } )
		).toHaveCount( 0 );
		await page.keyboard.press( 'Enter' );
		await expect( getInput( page ) ).toBeFocused();
		await page.keyboard.press( 'ArrowDown' );
		await expect( getOption( page, 'Add Post' ) ).toHaveAttribute(
			'aria-selected',
			'true'
		);
	} );

	test( 'covers the page, so that a click there only closes it', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		const toolbar = page.getByRole( 'navigation', { name: 'Toolbar' } );
		const menu = page.locator( '#adminmenu' );
		const url = page.url();
		for ( const target of [
			toolbar.getByRole( 'menuitem', { name: 'New', exact: true } ),
			menu.getByRole( 'link', { name: 'Comments' } ),
		] ) {
			const { x, y } = await target.boundingBox();
			await page.locator( '#wp-admin-app a' ).first().focus();
			await open( page );
			await page.mouse.click( x + 10, y + 10 );
			await expect( getInput( page ) ).toBeHidden();
			await expect(
				page.locator( '#wp-admin-app a' ).first()
			).toBeFocused();
			expect( page.url() ).toBe( url );
		}
	} );

	test( 'has a screen of the menu only once', async ( {
		admin,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await addPagePlugin(
			page,
			muPlugin,
			'palette_templates',
			`add_action( 'admin_menu', function () {
				add_theme_page( 'Templates', 'Templates', 'edit_theme_options', 'templates', '__return_null' );
			} );`
		);
		await admin.visitAdminPage( 'index.php' );
		await open( page, 'templ' );
		await expect( getOption( page, /^Template Parts/ ) ).toBeVisible();
		await expect( getOption( page, /^Templates/ ) ).toHaveText( [
			'TemplatesAppearance',
		] );
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test( 'opens a result in a new tab', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );
		await open( page, 'permalinks' );
		await expect( getOption( page, /^Permalinks/ ) ).toBeVisible();
		const newPage = page.context().waitForEvent( 'page' );
		await page.keyboard.press( 'ControlOrMeta+Enter' );
		await expect( await newPage ).toHaveURL( /options-permalink\.php/ );
		await expect( page ).toHaveURL( /index\.php/ );
	} );

	test( 'shows what was open last, and learns what someone picks', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'index.php' );
		await open( page, 'com' );
		await expect( getOption( page, /^Comments/ ).first() ).toBeVisible();
		const [ best ] = await getOptions( page );
		const other = page.getByRole( 'option' ).nth( 1 );
		const text = await other.innerText();
		expect( text ).not.toBe( best );
		await other.click();
		await page.waitForURL(
			( { pathname } ) => ! pathname.endsWith( '/index.php' )
		);
		await expect( getInput( page ) ).toBeHidden();

		await admin.visitAdminPage( 'index.php' );
		await open( page );
		await expect(
			page.getByRole( 'group', { name: 'Recent' } ).getByRole( 'option' )
		).toContainText( [ text.split( '\n' )[ 0 ] ] );
		await getInput( page ).fill( 'com' );
		await expect( page.getByRole( 'option' ).first() ).toHaveText(
			text.replace( /\n/g, '' )
		);
	} );

	test( 'has the actions of the selected posts', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.createPost( { title: 'Pier', status: 'publish' } );
		await requestUtils.createPost( { title: 'Quay', status: 'publish' } );
		await admin.visitAdminPage( 'edit.php' );
		const app = page.locator( '#wp-admin-app' );

		await open( page, 'trash' );
		await expect( getOption( page, /selected|Pier/ ) ).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );
		await expect( getInput( page ) ).toBeHidden();

		await app.getByRole( 'checkbox', { name: 'Pier' } ).click();
		await open( page );
		await expect( getOption( page, 'Rename Pier' ) ).toBeVisible();
		await page.keyboard.press( 'Escape' );

		await app.getByRole( 'checkbox', { name: 'Quay' } ).click();
		await open( page );
		await expect( getOption( page, /^Rename/ ) ).toHaveCount( 0 );
		await getOption( page, 'Trash 2 selected' ).click();
		await expect( app.getByRole( 'row', { name: /Pier/ } ) ).toHaveCount(
			0
		);
		await expect( app.getByRole( 'row', { name: /Quay/ } ) ).toHaveCount(
			0
		);
	} );

	test( 'asks first, like the list', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.createPost( { title: 'Jetty', status: 'publish' } );
		await admin.visitAdminPage( 'edit.php' );
		await page.getByRole( 'checkbox', { name: 'Jetty' } ).click();
		await open( page, 'rename' );
		await page.keyboard.press( 'Enter' );
		const dialog = page.getByRole( 'dialog', { name: 'Rename' } );
		await dialog.getByRole( 'textbox', { name: 'Name' } ).fill( 'Dock' );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toBeHidden();
		await expect( page.getByRole( 'row', { name: /Dock/ } ) ).toBeVisible();
	} );

	test( 'adds a page with the title that nothing has, and publishes it', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.visitAdminPage( 'index.php' );
		await open( page, 'Zzyzx festival' );
		await getOption( page, 'Add Page “Zzyzx festival”' ).click();
		await page.waitForURL( /post-new\.php/ );
		// The editor is in a frame over the screen, and has the page for itself after this.
		await page.goto( page.url() );
		await page.waitForFunction( () =>
			window.wp?.data?.dispatch( 'core/preferences' )
		);
		await editor.setPreferences( 'core/edit-post', {
			welcomeGuide: false,
		} );
		await expect(
			editor.canvas.getByRole( 'textbox', { name: 'Add title' } )
		).toHaveText( 'Zzyzx festival' );
		await page.keyboard.press( 'Escape' );

		await open( page, 'publish' );
		await getOption( page, 'Publish… Zzyzx festival' ).click();
		await page
			.getByRole( 'region', { name: 'Editor publish' } )
			.getByRole( 'button', { name: 'Publish', exact: true } )
			.click();
		await expect(
			page.getByTestId( 'snackbar' ).filter( { hasText: 'published' } )
		).toBeVisible();

		await open( page );
		await expect( getOption( page, /^(Publish…|Save)/ ) ).toHaveCount( 0 );
		await getOption( page, 'Trash' ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: /trash/i } )
			.click();
		await expect( page ).toHaveURL( /edit\.php\?.*post_type=page/ );
	} );

	test( 'has what plugins add in PHP and in JavaScript', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		// The browser has an index without the plugin.
		await admin.visitAdminPage( 'index.php' );
		await open( page, 'csv' );
		await expect( getOption( page, /^Add Page/ ) ).toBeVisible();
		await expect( getOption( page, /^Export orders/ ) ).toHaveCount( 0 );

		await addPagePlugin(
			page,
			muPlugin,
			'palette_plugin',
			`add_action( 'admin_init', function () {
				wp_register_command( 'acme/export', array(
					'label'    => 'Export orders',
					'url'      => admin_url( 'tools.php' ),
					'path'     => 'Acme',
					'keywords' => array( 'csv' ),
				) );
				add_settings_field( 'acme_days', 'Days to return', function () {
					echo '<input name="acme_days" id="acme_days">';
				}, 'reading', 'default' );
			} );
			add_action( 'admin_enqueue_scripts', function () {
				wp_enqueue_script( 'wp-core-commands' );
				wp_add_inline_script( 'wp-core-commands', "wp.data.dispatch( wp.commands.store ).registerCommand( { name: 'acme/hello', label: 'Say hello', callback: ( { close } ) => { close(); window.hello = true; } } );", 'before' );
			} );`
		);
		await admin.visitAdminPage( 'index.php' );

		await open( page, 'say hello' );
		await getOption( page, 'Say hello' ).click();
		expect( await page.evaluate( () => window.hello ) ).toBe( true );

		await open( page, 'csv' );
		await expect( getOption( page, 'Export orders Acme' ) ).toBeVisible();

		await getInput( page ).fill( 'days to return' );
		await getOption( page, /^Days to return/ ).click();
		await expect( page.locator( '#acme_days' ) ).toBeFocused();
	} );

	test( 'comes after the page, but gives the scripts of plugins what they need', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		// Each file only runs once, no matter which screen needs it first.
		const files = [];
		page.on( 'request', ( request ) => {
			if (
				request.resourceType() === 'script' &&
				request.url().includes( '/js/dist/' )
			) {
				files.push( request.url() );
			}
		} );
		const register = ( name ) =>
			`wp.data.dispatch( 'core/commands' ).registerCommand( { name: 'acme/${ name }', label: 'Acme ${ name }', callback() {} } );`;
		await addPagePlugin(
			page,
			muPlugin,
			'palette_scripts',
			`add_action( 'admin_enqueue_scripts', function ( $screen ) {
				// Without a dependency, it comes with the palette.
				wp_add_inline_script( 'wp-commands', "${ register( 'inline' ) }" );
				if ( 'users.php' === $screen ) {
					wp_register_script( 'acme', false, array( 'wp-commands', 'wp-core-data' ), null, true );
					wp_enqueue_script( 'acme' );
					wp_add_inline_script( 'acme', "window.acme = !! wp.commands.store && !! wp.coreData.store; ${ register( 'script' ) }" );
				}
			} );`
		);

		// The screen has it when it opens, and the palette comes later.
		await page.addInitScript( () => {
			window.addEventListener( 'DOMContentLoaded', () => {
				window.early = {
					commands: !! window.wp?.commands,
					palette: !! window.wp?.coreCommands,
				};
			} );
		} );
		await admin.visitAdminPage( 'users.php' );
		expect(
			await page.evaluate( () => [ window.early, window.acme ] )
		).toEqual( [ { commands: true, palette: false }, true ] );
		await open( page, 'acme' );
		await expect( getOption( page, 'Acme script' ) ).toBeVisible();
		await expect( getOption( page, 'Acme inline' ) ).toBeVisible();

		await admin.visitAdminPage( 'tools.php' );
		expect( await page.evaluate( () => window.early ) ).toEqual( {
			commands: false,
			palette: false,
		} );
		await page.evaluate( () => window.wpCommandPalette.ready );
		await open( page, 'acme' );
		await expect( getOption( page, 'Acme inline' ) ).toBeVisible();
		await expect( getOption( page, 'Acme script' ) ).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );

		// The next screen opens on the same page, and its script needs what the palette has loaded,
		// or what it has not loaded yet.
		for ( const isLoaded of [ true, false ] ) {
			if ( ! isLoaded ) {
				await page.addInitScript( () => {
					window.requestIdleCallback = () => {};
				} );
				await admin.visitAdminPage( 'tools.php' );
			}
			const isSamePage = await watchPageLoad( page );
			files.length = 0;
			await page
				.locator( '#adminmenu' )
				.getByRole( 'link', { name: 'Users', exact: true } )
				.click();
			await page.waitForFunction( () => window.acme );
			await open( page, 'acme' );
			await expect( getOption( page, 'Acme script' ) ).toBeVisible();
			await expect( getOption( page, 'Acme inline' ) ).toBeVisible();
			expect( await isSamePage() ).toBe( true );
			expect(
				await page.evaluate( () => {
					const ids = Array.from(
						document.querySelectorAll( 'script[id]' ),
						( { id } ) => id
					);
					return ids.filter( ( id, i ) => ids.indexOf( id ) !== i );
				} )
			).toEqual( [] );
			await page.keyboard.press( 'Escape' );
		}
		expect( new Set( files ).size ).toBe( files.length );
		expect( errors ).toEqual( [] );
	} );

	test( 'works on a phone', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 390, height: 780 } );
		await admin.visitAdminPage( 'index.php' );
		await page
			.getByRole( 'navigation', { name: 'Toolbar' } )
			.getByRole( 'menuitem', { name: /command palette/i } )
			.click();
		const dialog = page.getByRole( 'dialog', { name: 'Command palette' } );
		await expect( getInput( page ) ).toBeFocused();
		await expect( dialog.getByText( 'Open in a new tab' ) ).toBeHidden();
		const { width } = await dialog.boundingBox();
		expect( width ).toBeGreaterThan( 340 );
		await dialog.getByRole( 'button', { name: 'Close' } ).click();
		await expect( dialog ).toBeHidden();
	} );
} );
