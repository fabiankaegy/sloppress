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

const heading = ( page, name ) =>
	page.getByRole( 'heading', { level: 1, name, exact: true } );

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
			title: postFactory.uniqueTitle( 'App page' ),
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
		// Other tests share the site, so the plugin only works in this browser.
		await page.context().addCookies( [
			{
				name: 'e2e_admin_app',
				value: '1',
				url: test.info().project.use.baseURL,
			},
		] );
		await muPlugin.write(
			'admin-app-list.php',
			`<?php
			if ( ! isset( $_COOKIE['e2e_admin_app'] ) ) {
				return;
			}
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
