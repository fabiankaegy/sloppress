/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { waitForReact } from '../utils/admin-app';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const titles = ( page ) =>
	getApp( page ).locator( '.dataviews-view-table .dataviews-title-field' );

const handle = ( page, name ) =>
	getApp( page ).getByRole( 'button', {
		name: `Move “${ name }” with the arrow keys`,
	} );

const expectOrder = ( page, names ) =>
	expect( titles( page ) ).toHaveText(
		names.map( ( name ) => new RegExp( `Shelf ${ name }$` ) )
	);

test.use( { extraHTTPHeaders: {} } );

/*
 * Plugins make the rows of the classic table sortable. The app has handles of its own, and
 * tells the script of the plugin about each move.
 */
test.describe( 'Lists that a plugin sorts in the admin app', () => {
	let errors;

	test.beforeEach( async ( { admin, page, muPlugin } ) => {
		errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		const plugin = await readFile(
			'tests/e2e/assets/sorted-terms.php',
			'utf8'
		);
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_sorted_terms',
			plugin.replace( '<?php', '' )
		);
		await admin.visitAdminPage( 'index.php' );
		await page.evaluate( () =>
			fetch( 'admin-ajax.php?action=e2e_shelves' )
		);
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=acme_shelf' );
		await expectOrder( page, [ 'Tea', 'Green', 'Black', 'Teaware', 'Other' ] );
		await waitForReact( page );
	} );

	test.afterEach( () => {
		expect( errors ).toEqual( [] );
	} );

	test( 'moves a row with the pointer, and what is below it', async ( {
		page,
	} ) => {
		// The form that adds a term is still there.
		await expect(
			getApp( page ).getByRole( 'button', { name: 'Add Shelf' } )
		).toBeVisible();

		const { x, y } = await handle( page, 'Shelf Tea' ).boundingBox();
		const { height } = await getApp( page )
			.locator( '.dataviews-view-table tbody tr' )
			.first()
			.boundingBox();
		const saved = page.waitForResponse( '**/admin-ajax.php' );
		await page.mouse.move( x + 8, y + 8 );
		await page.mouse.down();
		// The row has two below it, so this is over the next one with the same parent.
		await page.mouse.move( x + 8, y + 8 + height, { steps: 8 } );
		await page.mouse.up();
		const order = [ 'Teaware', 'Tea', 'Green', 'Black', 'Other' ];
		await expectOrder( page, order );
		expect( ( await saved ).request().postData() ).toContain(
			'action=acme_sort'
		);
		await page.reload();
		await expectOrder( page, order );
	} );

	test( 'moves a row with the keyboard, among those with the same parent', async ( {
		page,
	} ) => {
		await handle( page, 'Shelf Black' ).focus();
		await page.keyboard.press( 'ArrowDown' );
		await expectOrder( page, [ 'Tea', 'Green', 'Black', 'Teaware', 'Other' ] );

		const saved = page.waitForResponse( '**/admin-ajax.php' );
		await page.keyboard.press( 'ArrowUp' );
		const order = [ 'Tea', 'Black', 'Green', 'Teaware', 'Other' ];
		await expectOrder( page, order );
		await expect( handle( page, 'Shelf Black' ) ).toBeFocused();
		await saved;
		await page.reload();
		await expectOrder( page, order );
	} );

	test( 'puts the row back when the plugin could not save it', async ( {
		page,
	} ) => {
		await page.route( '**/admin-ajax.php', ( route ) =>
			( route.request().postData() ?? '' ).includes( 'acme_sort' )
				? route.fulfill( { status: 403, body: '-1' } )
				: route.fallback()
		);
		await handle( page, 'Shelf Other' ).focus();
		await page.keyboard.press( 'ArrowUp' );
		await expect(
			page
				.getByTestId( 'snackbar' )
				.filter( { hasText: 'The order is as it was before.' } )
		).toBeVisible();
		await expectOrder( page, [ 'Tea', 'Green', 'Black', 'Teaware', 'Other' ] );
	} );

	test( 'has no handles in another order', async ( { page } ) => {
		await page.goto(
			'/wp-admin/edit-tags.php?taxonomy=acme_shelf&orderby=slug&order=desc'
		);
		await expect( titles( page ) ).toHaveCount( 5 );
		await expect( handle( page, 'Shelf Tea' ) ).toHaveCount( 0 );
	} );
} );
