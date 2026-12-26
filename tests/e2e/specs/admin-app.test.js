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
import { addPagePlugin } from '../fixtures/page-plugin';
import { markPage } from '../utils/admin-app';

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

const heading = ( page, name ) =>
	page.getByRole( 'heading', { level: 1, name, exact: true } );

/** Creates posts, because a short list has no filters. */
const fillList = async ( postFactory ) => {
	for ( let i = 0; i < 10; i++ ) {
		await postFactory.create( {
			title: postFactory.uniqueTitle( 'App other' ),
			status: 'draft',
		} );
	}
};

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
		await markPage( page );
		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		await menu.getByRole( 'link', { name: 'Pages', exact: true } ).click();

		await expect( heading( page, 'Pages' ) ).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: child.title.raw } )
		).toBeVisible();
		await expect( page ).toHaveURL( /\/edit\.php\?post_type=page$/ );
		await expect( page ).toHaveTitle( /^Pages/ );
		// The first page of the section, which opens next to the menu.
		await expect(
			menu.locator( '.wp-submenu [aria-current="page"]' )
		).toHaveText( 'All pages' );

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
		await addPagePlugin(
			page,
			muPlugin,
			'app-types',
			`add_action( 'init', function () {
				register_post_type( 'app_story', array( 'labels' => array( 'name' => 'Stories', 'all_items' => 'All Stories' ), 'public' => true, 'show_in_rest' => true, 'supports' => array( 'title', 'editor', 'author' ) ) );
				register_post_type( 'app_note', array( 'label' => 'Notes', 'public' => true, 'show_in_rest' => true, 'supports' => array( 'editor', 'excerpt' ) ) );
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
		await markPage( page );

		await page.locator( '#menu-posts-app_story > a' ).click();
		await expect( heading( page, 'Stories' ) ).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: 'All 2' } )
		).toBeVisible();
		const idea = page.getByRole( 'link', { name: 'An idea' } );
		await expect( idea ).toBeVisible();
		await page.getByRole( 'link', { name: 'Published 1' } ).click();
		await expect( idea ).toBeHidden();
		await page.getByRole( 'link', { name: 'Pitch 1' } ).click();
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
		await page.getByRole( 'menuitem', { name: 'Move to trash' } ).click();
		await page.getByRole( 'link', { name: 'Trash 1' } ).click();
		await page.getByRole( 'button', { name: 'Empty Trash' } ).click();
		await page
			.getByRole( 'dialog', { name: 'Empty trash?' } )
			.getByRole( 'button', { name: 'Empty trash' } )
			.click();
		await expect( page.locator( '#wp-admin-app' ) ).toContainText(
			'1 post permanently deleted.'
		);

		// This plugin draws its own table, without the title column. The app shows that.
		await page.locator( '#menu-posts-app_ware > a' ).click();
		await expect( heading( page, 'Wares' ) ).toBeVisible();
		await expect(
			page.locator( '#wp-admin-app .wp-list-table thead' )
		).toContainText( 'Name of the ware' );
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
		// The button is over the end of the row, and the column has only room for the menu.
		const { width } = await page
			.getByRole( 'columnheader', { name: 'Actions' } )
			.boundingBox();
		expect( width ).toBeLessThan( 120 );
		await row.hover();
		await row.getByRole( 'button', { name: 'Quick edit' } ).click();
		const dialog = page.getByRole( 'dialog' );
		await dialog
			.getByRole( 'textbox', { name: 'Title' } )
			.fill( `${ title } renamed` );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toBeHidden();
		await expect(
			page.getByRole( 'link', { name: `${ title } renamed` } )
		).toBeVisible();

		await row.hover();
		await row.getByRole( 'button', { name: 'Actions' } ).click();
		await page.getByRole( 'menuitem', { name: 'Move to trash' } ).click();
		await expect( row ).toHaveCount( 0 );
		await expect(
			page.getByRole( 'link', { name: /^Trash \d+$/ } )
		).toBeVisible();
		// The list shows it before the server has done it.
		await expect(
			page
				.getByTestId( 'snackbar' )
				.filter( { hasText: 'moved to the trash' } )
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
		await addPagePlugin(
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

		await row.getByRole( 'checkbox' ).click();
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
		const file = await addPagePlugin(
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
		await markPage( page );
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
		await addPagePlugin(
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
			page.getByRole( 'menuitem', { name: 'View', exact: true } )
		).toBeVisible();
		await expect(
			page.getByRole( 'menuitem', { name: 'Move to trash' } )
		).toHaveCount( 0 );
		// Before the menu has the focus, it does not get the key.
		await expect(
			page.getByRole( 'menu', { name: 'Actions' } )
		).toBeFocused();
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

		// Only the plugin knows what its view shows, so the app shows the classic table.
		await page.getByRole( 'link', { name: 'Long reads 2' } ).click();
		await expect(
			page.locator( '#wp-admin-app #the-list > tr' ).first()
		).toBeAttached();
		await expect( page ).toHaveURL( /length=long/ );
		await admin.visitAdminPage( 'edit.php' );
		await expect(
			page.getByRole( 'button', { name: 'Options', exact: true } )
		).toBeVisible();
	} );

	test( 'opens a screen with the scripts and notices of its plugins', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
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
		await markPage( page );

		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		await menu.getByRole( 'link', { name: 'Pages', exact: true } ).click();
		await expect( heading( page, 'Pages' ) ).toBeVisible();
		// The notices of plugins are in the tray.
		await expect( page.locator( '#wp-admin-notifications' ) ).toContainText(
			'A notice about pages'
		);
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
		await addPagePlugin(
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
		await markPage( page );

		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		await menu.getByRole( 'link', { name: 'Pages', exact: true } ).click();
		await expect( heading( page, 'Pages' ) ).toBeVisible();
		await page.evaluate( async () => {
			// The scripts of a screen run after it shows.
			await window.wpAdminAppPage.scripts;
			window.wp.media( { title: 'Pick an image' } ).open();
		} );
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

	test( 'loads the page for a script that waits for it', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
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

		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		await menu.getByRole( 'link', { name: 'Pages', exact: true } ).click();
		await expect( page.locator( 'body' ) ).toContainText( 'Loaded' );
		await expect( heading( page, 'Pages' ) ).toBeVisible();
	} );

	test( 'loads the page when a script has filled a column', async ( {
		admin,
		page,
		muPlugin,
		postFactory,
	} ) => {
		await postFactory.create( {
			title: postFactory.uniqueTitle( 'App cells' ),
			status: 'publish',
		} );
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_cells',
			`
			add_filter( 'manage_posts_columns', fn( $columns ) => $columns + array( 'e2e_score' => 'Score' ) );
			add_action( 'manage_posts_custom_column', function ( $column ) {
				if ( 'e2e_score' === $column ) {
					echo '<i class="e2e-score">Loading</i>';
				}
			} );
			// Like many plugins, the script needs what this hook prepares.
			add_action( 'admin_enqueue_scripts', function () {
				wp_register_script( 'e2e-cells', false, array(), '1', true );
				wp_enqueue_script( 'e2e-cells' );
				wp_add_inline_script( 'e2e-cells', 'document.querySelectorAll( ".e2e-score" ).forEach( ( score ) => { score.textContent = "Good"; } );' );
			} );`
		);
		await visitList( admin );
		const scores = page.locator( '.e2e-score' );
		await expect( scores.first() ).toHaveText( 'Good' );

		await page.getByRole( 'link', { name: /^Published/ } ).click();
		await page.waitForURL( /post_status=publish/ );
		await expect( scores.first() ).toHaveText( 'Good' );
		await expect( scores.filter( { hasText: 'Loading' } ) ).toHaveCount(
			0
		);
	} );

	test( 'opens the classic list when the app can not start', async ( {
		admin,
		browser,
		page,
		postFactory,
	} ) => {
		const { title } = await postFactory.create( {
			title: postFactory.uniqueTitle( 'App server' ),
			status: 'publish',
		} );
		await visitList( admin );
		const { baseURL } = test.info().project.use;

		// Without the script of the app, the classic list works.
		await page.route( '**/js/dist/admin-app*.js*', ( route ) =>
			route.abort()
		);
		await page.goto( '/wp-admin/edit.php' );
		await expect( page.locator( '#the-list' ) ).toContainText( title.raw );
		await page.unrouteAll();

		// It also does without JavaScript.
		const context = await browser.newContext( {
			baseURL,
			javaScriptEnabled: false,
			storageState: await page.context().storageState(),
		} );
		const plainPage = await context.newPage();
		await plainPage.goto( '/wp-admin/edit.php' );
		await expect( plainPage.locator( '#the-list' ) ).toContainText(
			title.raw
		);
		await context.close();

		// That is not a choice of the user, so the app still shows in other browsers.
		await page.goto( '/wp-admin/edit.php' );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
	} );

	test( 'shows the posts before the scripts of plugins at the end of the page', async ( {
		page,
		muPlugin,
		postFactory,
	} ) => {
		const title = postFactory.uniqueTitle( 'App early' );
		await postFactory.create( { title, status: 'draft' } );
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_slow_script',
			`add_action( 'admin_enqueue_scripts', function () {
				wp_enqueue_script( 'e2e-slow', home_url( '/e2e-slow.js' ), array(), '1', true );
			} );`
		);
		let release;
		const wait = new Promise( ( resolve ) => ( release = resolve ) );
		await page.route( /e2e-slow\.js/, async ( route ) => {
			await wait;
			await route.fulfill( {
				contentType: 'text/javascript',
				body: 'window.e2eSlow = true;',
			} );
		} );
		await page.goto( '/wp-admin/edit.php?posts_list=app', {
			waitUntil: 'commit',
		} );
		await expect( page.getByRole( 'link', { name: title } ) ).toBeVisible();
		expect(
			await page.evaluate( () => [ document.readyState, window.e2eSlow ] )
		).toEqual( [ 'loading', undefined ] );
		release();
		await page.waitForFunction( () => window.e2eSlow );
	} );

	test( 'pages, sorts and searches without a page load', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		const name = postFactory.uniqueTitle( 'App many' );
		for ( const letter of [ 'B', 'A', 'C' ] ) {
			await postFactory.create( {
				title: `${ name } ${ letter }`,
				status: 'draft',
			} );
		}
		await visitList( admin, { post_status: 'draft' } );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await markPage( page );

		await page.getByRole( 'searchbox', { name: 'Search' } ).fill( name );
		const links = page
			.getByRole( 'table' )
			.getByRole( 'link', { name: new RegExp( name ) } );
		await expect( links ).toHaveCount( 3 );
		await expect( page ).toHaveURL( /[?&]s=App\+many/ );

		await page.getByRole( 'button', { name: 'Title' } ).click();
		await page
			.getByRole( 'menuitemradio', { name: 'Sort ascending' } )
			.click();
		await expect( links ).toHaveText( [
			`${ name } A`,
			`${ name } B`,
			`${ name } C`,
		] );
		await page.keyboard.press( 'Escape' );

		await page
			.getByRole( 'button', { name: 'View options', exact: true } )
			.click();
		await page.getByRole( 'button', { name: 'Reset view' } ).click();
		await expect( links ).toHaveCount( 3 );
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
	} );

	test( 'does not ask for the values of a filter again', async ( {
		admin,
		page,
		requestUtils,
		postFactory,
	} ) => {
		const name = postFactory.uniqueTitle( 'App filtered' );
		const category = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/categories',
			data: { name },
		} );
		for ( const drink of [ 'Coffee', 'Tea' ] ) {
			await postFactory.create( {
				title: `${ name } ${ drink }`,
				status: 'draft',
				categories: [ category.id ],
			} );
		}
		await fillList( postFactory );
		const asked = [];
		page.on( 'request', ( request ) => {
			if (
				request.headers()[ 'x-wp-admin-app-function' ] ===
				'posts/get-field-elements'
			) {
				asked.push( request.postData() );
			}
		} );

		// The authors come with the page.
		await visitList( admin );
		await page.getByRole( 'button', { name: 'Author' } ).first().click();
		await expect(
			page.getByRole( 'option', { name: 'admin', exact: true } )
		).toBeVisible();
		expect( asked ).toEqual( [] );

		// The categories can be many, so the first use of the filter asks.
		await page.keyboard.press( 'Escape' );
		await page.getByRole( 'button', { name: 'Add filter' } ).click();
		await page.getByRole( 'menuitem', { name: 'Categories' } ).click();
		await page.getByRole( 'option', { name } ).click();
		await page.keyboard.press( 'Escape' );
		const links = page
			.getByRole( 'table' )
			.getByRole( 'link', { name: new RegExp( name ) } );
		await expect( links ).toHaveCount( 2 );
		await page
			.getByRole( 'searchbox', { name: 'Search' } )
			.fill( `${ name } Tea` );
		await expect( links ).toHaveCount( 1 );
		await expect(
			page.getByRole( 'button', { name: `in ${ name }` } )
		).toBeVisible();
		expect( asked ).toHaveLength( 1 );

		// WordPress keeps the filter for the next visit.
		const saved = page.waitForResponse(
			( response ) =>
				response.request().headers()[ 'x-wp-admin-app-function' ] ===
				'posts/save-view'
		);
		await page
			.getByRole( 'button', { name: 'Reset', exact: true } )
			.click();
		await saved;
	} );

	test( 'keeps the last filter when the answer to an older one takes longer', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const isSave = ( request ) =>
			request.headers()[ 'x-wp-admin-app-function' ] ===
			'posts/save-view';
		await fillList( postFactory );
		await visitList( admin );

		let answers = 0;
		page.on( 'response', ( response ) => {
			answers += isSave( response.request() ) ? 1 : 0;
		} );
		let isFirst = true;
		await page.route( '**/wp-admin/**', async ( route ) => {
			if ( ! isSave( route.request() ) || ! isFirst ) {
				await route.fallback();
				return;
			}
			isFirst = false;
			const response = await route.fetch();
			await page.waitForTimeout( 1500 );
			await route.fulfill( { response } );
		} );
		await page.getByRole( 'button', { name: 'Author' } ).first().click();
		await page
			.getByRole( 'option', { name: 'admin', exact: true } )
			.click();
		// The list of values keeps the focus, so Escape closes it.
		await page.keyboard.press( 'Escape' );
		await page.getByRole( 'button', { name: 'Status' } ).first().click();
		await page
			.getByRole( 'option', { name: 'Draft', exact: true } )
			.click();
		await page.keyboard.press( 'Escape' );
		await expect.poll( () => answers ).toBe( 2 );
		// The list has the last answer by then.
		await page.waitForLoadState( 'networkidle' );

		await expect(
			page.getByRole( 'button', { name: 'by admin' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'that are drafts' } )
		).toBeVisible();
		// WordPress keeps the filters, and the next test needs all posts.
		await requestUtils.resetPreferences();
	} );

	test( 'searches the terms of a large taxonomy in its filter', async ( {
		admin,
		page,
		muPlugin,
		postFactory,
		requestUtils,
	} ) => {
		// As if the site had thousands of categories, of which the first answer only has some.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_large_taxonomy',
			`add_filter( 'terms_pre_query', fn( $terms, $query ) => 'count' === $query->query_vars['fields'] && in_array( 'category', $query->query_vars['taxonomy'], true ) ? '5000' : $terms, 10, 2 );
			add_filter( 'rest_category_query', fn( $args ) => array( 'number' => 1 ) + $args );`
		);
		const id = randomUUID();
		const [ tea, milk ] = await Promise.all(
			[ 'Tea', 'Milk' ].map( ( name ) =>
				requestUtils.rest( {
					method: 'POST',
					path: '/wp/v2/categories',
					data: { name: `${ name } ${ id }` },
				} )
			)
		);
		for ( const { id: categoryId, name } of [ tea, milk ] ) {
			await postFactory.create( {
				title: `About ${ name }`,
				status: 'draft',
				categories: [ categoryId ],
			} );
		}
		await fillList( postFactory );
		await visitList( admin );
		await page.getByRole( 'button', { name: 'Add filter' } ).click();
		await page.getByRole( 'menuitem', { name: 'Categories' } ).click();
		const input = page.getByRole( 'combobox', { name: 'Add item' } );
		const link = ( { name } ) =>
			page
				.getByRole( 'table' )
				.getByRole( 'link', { name: `About ${ name }` } );
		await input.fill( `Tea ${ id.slice( 0, 12 ) }` );
		await page.getByRole( 'option', { name: tea.name } ).click();
		await expect( link( tea ) ).toBeVisible();
		await expect( link( milk ) ).toBeHidden();
		// The control stays while the list changes, so another one can follow.
		await input.fill( `Milk ${ id.slice( 0, 12 ) }` );
		await page.getByRole( 'option', { name: milk.name } ).click();
		await expect( link( milk ) ).toBeVisible();
		// The condition goes into the sentence when its control closes.
		await heading( page, 'Posts' ).click();
		const filter = page.getByRole( 'button', {
			name: `in ${ tea.name } or ${ milk.name }`,
		} );
		await expect( filter ).toBeVisible();

		// The names come with the page.
		await page.reload();
		await expect( filter ).toBeVisible();
		await expect( link( tea ) ).toBeVisible();

		const saved = page.waitForResponse(
			( response ) =>
				response.request().headers()[ 'x-wp-admin-app-function' ] ===
				'posts/save-view'
		);
		await page
			.getByRole( 'button', { name: 'Reset', exact: true } )
			.click();
		await saved;
		for ( const category of [ tea, milk ] ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/categories/${ category.id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'edits several posts at once', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const name = postFactory.uniqueTitle( 'App bulk' );
		const posts = [];
		for ( const letter of [ 'A', 'B' ] ) {
			posts.push(
				await postFactory.create( {
					title: `${ name } ${ letter }`,
					status: 'draft',
				} )
			);
		}
		await visitList( admin, { s: name } );
		await page
			.getByRole( 'table' )
			.getByRole( 'checkbox', { name: 'Select all' } )
			.click();
		await page.getByRole( 'button', { name: 'Bulk edit' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Edit 2 items' } );
		await dialog
			.getByRole( 'combobox', { name: 'Status' } )
			.selectOption( 'pending' );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toBeHidden();
		await expect(
			page.locator( '.components-snackbar', {
				hasText: '2 items updated.',
			} )
		).toBeVisible();
		for ( const { id } of posts ) {
			const saved = await requestUtils.rest( {
				path: `/wp/v2/posts/${ id }`,
				params: { context: 'edit' },
			} );
			expect( saved.status ).toBe( 'pending' );
		}
	} );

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
