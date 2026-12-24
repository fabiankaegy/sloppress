/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import { readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * Opens the list of the admin app. The user may have chosen the classic list before.
 *
 * @param {Object} admin The admin fixture.
 * @param {Object} query The query arguments.
 * @return {Promise<void>}
 */
const visitList = ( admin, query = {} ) =>
	admin.visitAdminPage(
		'edit.php',
		new URLSearchParams( { posts_list: 'app', ...query } ).toString()
	);

/**
 * Adds a plugin that only works in this browser, because other tests share the site.
 *
 * @param {Object} page     The page.
 * @param {Object} muPlugin The fixture for plugins.
 * @param {string} name     The name of the plugin.
 * @param {string} code     The code.
 * @return {Promise<string>} The path of its file.
 */
const addPlugin = async ( page, muPlugin, name, code ) => {
	await page
		.context()
		.addCookies( [
			{ name, value: '1', url: test.info().project.use.baseURL },
		] );
	return muPlugin.write(
		`${ name }.php`,
		`<?php
		if ( ! isset( $_COOKIE['${ name }'] ) ) {
			return;
		}
		${ code }`
	);
};

const heading = ( page, name ) =>
	page.getByRole( 'heading', { level: 1, name, exact: true } );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Admin app', () => {
	test( 'opens the pages from the posts without a page load', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'App post' ),
			status: 'publish',
		} );
		const child = await postFactory.createPage( {
			// The list is in alphabetical order, and other tests add pages too.
			title: postFactory.uniqueTitle( '0 App page' ),
			status: 'publish',
		} );
		await visitList( admin );
		await expect(
			page.getByRole( 'link', { name: post.title.raw } )
		).toBeVisible();

		// A page load would remove this.
		await page.evaluate( () => ( window.isSameDocument = true ) );
		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		await menu.getByRole( 'link', { name: 'Pages', exact: true } ).click();

		await expect( heading( page, 'Pages' ) ).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: child.title.raw } )
		).toBeVisible();
		await expect( page ).toHaveURL( /\/edit\.php\?post_type=page$/ );
		await expect( page ).toHaveTitle( /^Pages/ );
		await expect(
			menu.getByRole( 'link', { name: 'All Pages', exact: true } )
		).toHaveAttribute( 'aria-current', 'page' );

		await page.goBack();
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: post.title.raw } )
		).toBeVisible();
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
	} );

	test( 'lists the post types of plugins, with their statuses', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		const run = randomUUID();
		await addPlugin(
			page,
			muPlugin,
			'app-types',
			`add_action( 'init', function () {
				register_post_type( 'app_story', array( 'labels' => array( 'name' => 'Stories', 'all_items' => 'All Stories' ), 'public' => true, 'show_in_rest' => true, 'supports' => array( 'title', 'editor', 'author' ) ) );
				register_post_type( 'app_note', array( 'label' => 'Notes', 'public' => true, 'show_in_rest' => true, 'supports' => array( 'excerpt' ) ) );
				register_post_type( 'app_ware', array( 'label' => 'Wares', 'public' => true, 'show_in_rest' => true ) );
				register_post_status( 'app_pitch', array( 'label' => 'Pitch', 'protected' => true ) );
				// The posts of an earlier run may still be there.
				if ( '${ run }' !== get_option( 'app_types_run' ) ) {
					update_option( 'app_types_run', '${ run }' );
					foreach ( get_posts( array( 'post_type' => array( 'app_story', 'app_note' ), 'post_status' => array_keys( get_post_stati() ), 'numberposts' => -1 ) ) as $post ) {
						wp_delete_post( $post->ID, true );
					}
					wp_insert_post( array( 'post_type' => 'app_story', 'post_title' => 'A published story', 'post_status' => 'publish' ) );
					wp_insert_post( array( 'post_type' => 'app_story', 'post_title' => 'An idea', 'post_status' => 'app_pitch' ) );
					wp_insert_post( array( 'post_type' => 'app_note', 'post_excerpt' => 'Milk', 'post_status' => 'publish' ) );
				}
			} );
			add_filter( 'manage_app_ware_posts_columns', function () {
				return array( 'cb' => '', 'name' => 'Name of the ware' );
			} );`
		);
		await visitList( admin );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await page.evaluate( () => ( window.isSameDocument = true ) );

		await page.locator( '#menu-posts-app_story > a' ).click();
		await expect( heading( page, 'Stories' ) ).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: 'All Stories (2)' } )
		).toBeVisible();
		const idea = page.getByRole( 'link', { name: 'An idea' } );
		await expect( idea ).toBeVisible();
		await page.getByRole( 'link', { name: 'Published (1)' } ).click();
		await expect( idea ).toBeHidden();
		await page.getByRole( 'link', { name: 'Pitch (1)' } ).click();
		await expect( idea ).toBeVisible();

		await page.locator( '#menu-posts-app_note > a' ).click();
		await expect(
			page.getByRole( 'link', { name: '(no title)' } )
		).toHaveAttribute( 'href', /post\.php\?post=\d+&action=edit/ );
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);

		// Only this test uses the post type, so it can empty the Trash.
		await page.goto(
			'/wp-admin/edit.php?post_type=app_story&post_status=app_pitch'
		);
		await page
			.getByRole( 'row' )
			.filter( { hasText: 'An idea' } )
			.getByRole( 'button', { name: 'Actions', exact: true } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Trash' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Trash' } )
			.click();
		await page.getByRole( 'link', { name: 'Trash (1)' } ).click();
		await page.getByRole( 'button', { name: 'Empty Trash' } ).click();
		await page
			.getByRole( 'dialog', { name: 'Empty Trash' } )
			.getByRole( 'button', { name: 'Delete permanently' } )
			.click();
		await expect(
			page.locator( '#admin-app-wp-admin-app' )
		).toContainText( '1 post permanently deleted.' );

		// This plugin draws its own list, without the title column.
		await page.locator( '#menu-posts-app_ware > a' ).click();
		await expect(
			page
				.locator( '.wp-list-table thead' )
				.getByText( 'Name of the ware' )
		).toBeVisible();
	} );

	test( 'renames a post, and moves it to the Trash', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const title = postFactory.uniqueTitle( 'App draft' );
		const post = await postFactory.create( { title, status: 'draft' } );
		await visitList( admin, { post_status: 'draft', s: title } );

		const row = page.getByRole( 'row' ).filter( { hasText: title } );
		await row.hover();
		await row.getByRole( 'button', { name: 'Quick edit' } ).click();
		const dialog = page.getByRole( 'dialog' );
		await dialog
			.getByRole( 'textbox', { name: 'Title' } )
			.fill( `${ title } renamed` );
		await dialog.getByRole( 'button', { name: 'Done' } ).click();
		await expect( dialog ).toBeHidden();
		await expect(
			page.getByRole( 'link', { name: `${ title } renamed` } )
		).toBeVisible();

		await row.hover();
		await row.getByRole( 'button', { name: 'Actions' } ).click();
		await page.getByRole( 'menuitem', { name: 'Trash' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Trash' } )
			.click();
		await expect( row ).toHaveCount( 0 );
		await expect(
			page.getByRole( 'link', { name: /^Trash \(\d+\)$/ } )
		).toBeVisible();

		const saved = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }`,
			params: { context: 'edit' },
		} );
		expect( saved.status ).toBe( 'trash' );
		expect( saved.title.raw ).toBe( `${ title } renamed` );
	} );

	test( 'shows what plugins add to the list', async ( {
		admin,
		page,
		postFactory,
		muPlugin,
	} ) => {
		await addPlugin(
			page,
			muPlugin,
			'e2e_admin_app',
			`
			add_filter( 'manage_posts_columns', fn( $columns ) => $columns + array( 'color' => 'Color' ) );
			add_action( 'manage_posts_custom_column', function ( $column, $id ) {
				if ( 'color' === $column ) {
					echo 'Green ' . $id;
				}
			}, 10, 2 );
			add_filter( 'post_row_actions', fn( $actions, $post ) => $actions + array(
				'paint' => '<a href="' . esc_url( admin_url( 'index.php?paint=' . $post->ID ) ) . '">Paint</a>',
			), 10, 2 );
			add_filter( 'bulk_actions-edit-post', fn( $actions ) => $actions + array( 'dry' => 'Dry' ) );
			add_filter( 'handle_bulk_actions-edit-post', fn( $url, $action, $ids ) => 'dry' === $action
				? add_query_arg( 'dried', implode( '-', $ids ), $url )
				: $url, 10, 3 );
			add_action( 'admin_notices', function () {
				if ( isset( $_GET['dried'] ) ) {
					wp_admin_notice( 'Dried ' . sanitize_key( $_GET['dried'] ), array( 'type' => 'success' ) );
				}
			} );`
		);
		const title = postFactory.uniqueTitle( 'App plugin' );
		const post = await postFactory.create( { title, status: 'publish' } );
		await visitList( admin, { s: title } );

		const row = page.getByRole( 'row' ).filter( { hasText: title } );
		await expect(
			page.getByRole( 'columnheader', { name: 'Color' } )
		).toBeVisible();
		await expect(
			row.getByRole( 'cell', { name: `Green ${ post.id }` } )
		).toBeVisible();

		await row.getByRole( 'checkbox' ).check();
		await page.getByRole( 'button', { name: 'Dry', exact: true } ).click();
		await expect(
			page.getByText( `Dried ${ post.id }`, { exact: true } )
		).toBeVisible();

		await visitList( admin, { s: title } );
		await row.hover();
		await row.getByRole( 'button', { name: 'Actions' } ).click();
		await page.getByRole( 'menuitem', { name: 'Paint' } ).click();
		await expect( page ).toHaveURL( new RegExp( `paint=${ post.id }$` ) );
	} );

	test( 'shows what plugins register by name', async ( {
		admin,
		page,
		postFactory,
		muPlugin,
		requestUtils,
	} ) => {
		const asset = join( __dirname, '../assets/admin-app-extension' );
		const php = await readFile( `${ asset }.php`, 'utf8' );
		const file = await addPlugin(
			page,
			muPlugin,
			'e2e_admin_app_extension',
			php.replace( '<?php', '' )
		);
		await writeFile(
			file.replace( /php$/, 'js' ),
			await readFile( `${ asset }.js` )
		);

		const title = postFactory.uniqueTitle( '0 App words' );
		const newPage = await postFactory.createPage( {
			title,
			content: 'Three short words',
			status: 'publish',
			comment_status: 'open',
		} );
		const oldPage = await postFactory.createPage( {
			title: postFactory.uniqueTitle( '0 App old' ),
			status: 'publish',
			date: '2019-05-05T12:00:00',
		} );

		// The plugin only extends the pages. They open without a page load.
		await visitList( admin );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await page.evaluate( () => ( window.isSameDocument = true ) );
		await page
			.getByRole( 'navigation', { name: 'Main menu' } )
			.getByRole( 'link', { name: 'Pages', exact: true } )
			.click();
		await expect( heading( page, 'Pages' ) ).toBeVisible();

		// The fields. One of them fails.
		const row = page.getByRole( 'row' ).filter( { hasText: title } );
		await expect(
			page.getByRole( 'columnheader', { name: 'Broken' } )
		).toBeVisible();
		await expect(
			row.getByRole( 'cell', { name: '3 words', exact: true } )
		).toBeVisible();

		// The action on the row.
		await row.hover();
		const closeComments = row.getByRole( 'button', {
			name: 'Close comments',
		} );
		await closeComments.click();
		await expect( closeComments ).toHaveCount( 0 );
		const saved = await requestUtils.rest( {
			path: `/wp/v2/pages/${ newPage.id }`,
		} );
		expect( saved.comment_status ).toBe( 'closed' );

		// The actions in the header.
		await page
			.getByRole( 'button', { name: 'Report', exact: true } )
			.click();
		const report = page.getByRole( 'dialog', { name: 'Report' } );
		await expect(
			report.getByText( 'Every page has an owner.' )
		).toBeVisible();
		await report.getByRole( 'button', { name: 'Close report' } ).click();
		await expect( report ).toBeHidden();
		await page
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Tidy up' } ).click();
		await expect(
			page.locator( '.components-snackbar' ).getByText( 'All tidy.' )
		).toBeVisible();

		// The view.
		const view = page.getByRole( 'link', { name: 'Before 2020' } );
		await view.click();
		await expect( view ).toHaveAttribute( 'aria-current', 'page' );
		await expect(
			page.getByRole( 'link', { name: oldPage.title.raw } )
		).toBeVisible();
		await expect( row ).toHaveCount( 0 );
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
		await page.reload();
		await expect( view ).toHaveAttribute( 'aria-current', 'page' );
		await expect(
			page.getByRole( 'link', { name: oldPage.title.raw } )
		).toBeVisible();
		await expect( row ).toHaveCount( 0 );
	} );

	test( 'leaves out what plugins remove from the classic list', async ( {
		admin,
		page,
		postFactory,
		muPlugin,
	} ) => {
		await addPlugin(
			page,
			muPlugin,
			'e2e_admin_app_removed',
			`
			add_filter( 'manage_posts_columns', fn( $columns ) => array_diff_key( $columns, array( 'author' => 1 ) ) );
			add_filter( 'post_row_actions', fn( $actions ) => array_diff_key( $actions, array( 'trash' => 1 ) ) );
			add_filter( 'bulk_actions-edit-post', fn( $actions ) => array_diff_key( $actions, array( 'trash' => 1 ) ) );
			add_filter( 'quick_edit_enabled_for_post_type', '__return_false' );
			add_filter( 'views_edit-post', fn( $views ) => array_diff_key( $views, array( 'publish' => 1 ) )
				+ array( 'long' => '<a href="edit.php?post_type=post&amp;length=long">Long reads <span class="count">(2)</span></a>' ) );`
		);
		const title = postFactory.uniqueTitle( 'App removed' );
		await postFactory.create( { title, status: 'publish' } );
		await visitList( admin, { s: title } );

		const row = page.getByRole( 'row' ).filter( { hasText: title } );
		await row.hover();
		await row.getByRole( 'button', { name: 'Actions' } ).click();
		await expect(
			page.getByRole( 'menuitem', { name: 'View' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'menuitem', { name: 'Trash' } )
		).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );
		await expect(
			row.getByRole( 'button', { name: 'Quick edit' } )
		).toHaveCount( 0 );
		await expect(
			page.getByRole( 'columnheader', { name: 'Date' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'columnheader', { name: 'Author' } )
		).toHaveCount( 0 );
		await expect(
			page.getByRole( 'link', { name: /^Published/ } )
		).toHaveCount( 0 );

		// Only the plugin knows what its view shows, so it opens the classic list.
		await page.getByRole( 'link', { name: 'Long reads (2)' } ).click();
		await expect( page.locator( '#the-list' ) ).toBeVisible();
		await expect( page ).toHaveURL( /length=long/ );
		await admin.visitAdminPage( 'edit.php' );
		await expect(
			page.getByRole( 'button', { name: 'Options', exact: true } )
		).toBeVisible();
	} );

	test( 'only loads the page of the screen that needs it', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		// The app can not run a script like this again.
		await addPlugin(
			page,
			muPlugin,
			'e2e_admin_app_inline',
			`
			add_action( 'admin_footer', function () {
				if ( 'edit-page' === get_current_screen()->id ) {
					echo '<script>window.isInlineScriptDone = true;</script>';
				}
			} );`
		);
		const markPage = () =>
			page.evaluate( () => ( window.isSameDocument = true ) );
		const isSamePage = () =>
			page.evaluate( () => window.isSameDocument === true );
		const open = async ( name ) => {
			await page
				.getByRole( 'navigation', { name: 'Main menu' } )
				.getByRole( 'link', { name, exact: true } )
				.click();
			await expect( heading( page, name ) ).toBeVisible();
		};
		await visitList( admin );
		await expect( heading( page, 'Posts' ) ).toBeVisible();

		await markPage();
		await open( 'Pages' );
		await expect.poll( isSamePage ).toBe( false );
		await expect( heading( page, 'Pages' ) ).toBeVisible();
		expect( await page.evaluate( () => window.isInlineScriptDone ) ).toBe(
			true
		);

		await markPage();
		await open( 'Posts' );
		expect( await isSamePage() ).toBe( true );

		await open( 'Pages' );
		await expect.poll( isSamePage ).toBe( false );
	} );

	test( 'opens a screen with the scripts and notices of its plugins', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPlugin(
			page,
			muPlugin,
			'e2e_admin_app_scripts',
			`
			add_action( 'admin_enqueue_scripts', function () {
				$is_pages = 'edit-page' === get_current_screen()->id;
				wp_register_script( 'e2e-app', false, array(), '1', true );
				wp_enqueue_script( 'e2e-app' );
				wp_localize_script( 'e2e-app', 'e2eApp', array( 'screen' => get_current_screen()->id ) );
				if ( $is_pages ) {
					wp_register_script( 'e2e-app-pages', false, array( 'e2e-app' ), '1', true );
					wp_enqueue_script( 'e2e-app-pages' );
					wp_add_inline_script( 'e2e-app-pages', 'document.querySelector( "#e2e-app-box" ).append( e2eApp.screen );' );
				}
			} );
			add_action( 'admin_notices', function () {
				if ( 'edit-page' === get_current_screen()->id ) {
					wp_admin_notice( 'A notice about pages' );
				}
			} );
			add_action( 'admin_footer', function () {
				if ( 'edit-page' === get_current_screen()->id ) {
					echo '<div id="e2e-app-box">Box </div>';
				}
			} );`
		);
		await visitList( admin );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await page.evaluate( () => ( window.isSameDocument = true ) );

		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		await menu.getByRole( 'link', { name: 'Pages', exact: true } ).click();
		await expect( heading( page, 'Pages' ) ).toBeVisible();
		await expect(
			page.getByText( 'A notice about pages', { exact: true } )
		).toBeVisible();
		await expect( page.locator( '#e2e-app-box' ) ).toHaveText(
			'Box edit-page'
		);
		await expect( page.locator( 'body' ) ).toHaveClass( /post-type-page/ );

		await page.goBack();
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await expect( page.locator( '#e2e-app-box' ) ).toHaveCount( 0 );
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
	} );

	test( 'opens the media library that only one screen has', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPlugin(
			page,
			muPlugin,
			'e2e_admin_app_media',
			`
			add_action( 'admin_enqueue_scripts', function () {
				if ( 'edit-page' === get_current_screen()->id ) {
					wp_enqueue_media();
				}
			} );`
		);
		await visitList( admin );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await page.evaluate( () => ( window.isSameDocument = true ) );

		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		await menu.getByRole( 'link', { name: 'Pages', exact: true } ).click();
		await expect( heading( page, 'Pages' ) ).toBeVisible();
		await page.evaluate( () =>
			window.wp.media( { title: 'Pick an image' } ).open()
		);
		const library = page.getByRole( 'dialog' );
		await expect(
			library.getByRole( 'heading', { name: 'Pick an image' } )
		).toBeVisible();
		await library.getByRole( 'tab', { name: 'Upload files' } ).click();
		await expect(
			library.getByRole( 'button', { name: 'Select Files' } )
		).toBeVisible();
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
	} );

	test( 'starts a script that waits for the page to load', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPlugin(
			page,
			muPlugin,
			'e2e_admin_app_load',
			`
			add_action( 'admin_enqueue_scripts', function () {
				if ( 'edit-page' === get_current_screen()->id ) {
					wp_register_script( 'e2e-load', false, array(), '1', true );
					wp_enqueue_script( 'e2e-load' );
					wp_add_inline_script( 'e2e-load', 'document.addEventListener( "DOMContentLoaded", () => document.body.append( "Loaded" ) );' );
				}
			} );`
		);
		await visitList( admin );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await page.evaluate( () => ( window.isSameDocument = true ) );

		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		await menu.getByRole( 'link', { name: 'Pages', exact: true } ).click();
		await expect( page.locator( 'body' ) ).toContainText( 'Loaded' );
		await expect( heading( page, 'Pages' ) ).toBeVisible();
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
	} );

	test( 'shows a copy of the screen while it loads, until logging out', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		const { title } = await postFactory.create( {
			title: postFactory.uniqueTitle( 'App copy' ),
			status: 'publish',
		} );
		const getCopies = () =>
			page.evaluate( () =>
				Object.entries( localStorage )
					.filter( ( [ key ] ) =>
						key.startsWith( 'wpAdminAppSnapshot:' )
					)
					.map( ( [ , value ] ) => value )
					.join()
			);
		await visitList( admin );
		await admin.visitAdminPage( 'edit.php' );
		await expect.poll( getCopies ).toContain( title.raw );

		// Without its scripts, the app itself never shows.
		const isModule = /\/boot\/index(\.min)?\.js/;
		await page.route( isModule, ( route ) => route.abort() );
		await admin.visitAdminPage( 'edit.php' );
		await expect(
			page.locator( '#wp-admin-app-snapshot' ).getByText( title.raw )
		).toBeVisible();
		await page.unroute( isModule );

		// Opening the screen from another one shows the copy until the screen is there.
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );
		await expect( heading( page, 'Pages' ) ).toBeVisible();
		let respond;
		await page.route( /\/edit\.php$/, async ( route ) => {
			await new Promise( ( resolve ) => ( respond = resolve ) );
			await route.continue();
		} );
		await page
			.getByRole( 'navigation', { name: 'Main menu' } )
			.getByRole( 'link', { name: 'Posts', exact: true } )
			.click();
		const copy = page.locator( '#wp-admin-app-snapshot' );
		await expect( copy.getByText( title.raw ) ).toBeVisible();
		respond();
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await expect( copy ).toHaveCount( 0 );
		await page
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		await expect(
			page.getByRole( 'menuitem', { name: 'Switch to the classic list' } )
		).toBeVisible();

		// Only the browser of this test logs out, but its session is shared.
		await page.context().clearCookies();
		await page.goto( '/wp-login.php' );
		expect( await getCopies() ).toBe( '' );
	} );

	// After `:has()`, a selector that ends without a class, an ID, an attribute or a
	// type, such as `.a:has( .b ) > *`, makes Chrome style the whole page again for
	// each element that a script adds.
	for ( const path of [ '/edit.php', '/upload.php', '/plugin-editor.php' ] ) {
		test( `has no style rule that makes ${ path } slow`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( path );
			await expect(
				page.locator( '.boot-layout-container h1' ).first()
			).toBeVisible();
			const selectors = await page.evaluate( () => {
				// Splits at characters that are not in brackets.
				const split = ( text, characters ) => {
					const parts = [ '' ];
					let depth = 0;
					for ( const character of text ) {
						if ( '(['.includes( character ) ) {
							depth++;
						} else if ( ')]'.includes( character ) ) {
							depth--;
						}
						if ( ! depth && characters.includes( character ) ) {
							parts.push( '' );
						} else {
							parts[ parts.length - 1 ] += character;
						}
					}
					return parts.map( ( part ) => part.trim() ).filter( Boolean );
				};
				const getSelectors = ( { cssRules } ) =>
					Array.from( cssRules ).flatMap( ( rule ) => {
						if ( rule.selectorText ) {
							return split( rule.selectorText, ',' );
						}
						return rule.cssRules &&
							( ! rule.media ||
								window.matchMedia( rule.media.mediaText ).matches )
							? getSelectors( rule )
							: [];
					} );
				return Array.from( document.styleSheets )
					.flatMap( getSelectors )
					.filter( ( selector ) => {
						const compounds = split( selector, ' >+~' );
						const subject = compounds.pop();
						return (
							compounds.join( ' ' ).includes( ':has(' ) &&
							/^[*:]/.test( subject ) &&
							! /^:(where|is)\(/.test( subject )
						);
					} );
			} );
			expect( selectors ).toEqual( [] );
		} );
	}

	test( 'remembers the choice of the classic list', async ( {
		admin,
		page,
	} ) => {
		await visitList( admin );
		const options = page.getByRole( 'button', {
			name: 'Options',
			exact: true,
		} );
		await options.click();
		await page
			.getByRole( 'menuitem', { name: 'Switch to the classic list' } )
			.click();
		await expect( page.locator( '#the-list' ) ).toBeVisible();

		await admin.visitAdminPage( 'edit.php', 'post_type=page' );
		await expect( page.locator( '#the-list' ) ).toBeVisible();

		await page
			.getByRole( 'link', { name: 'Switch to the new list' } )
			.click();
		await expect( options ).toBeVisible();
		await expect( heading( page, 'Pages' ) ).toBeVisible();
	} );
} );
