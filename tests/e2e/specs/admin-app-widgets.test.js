/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const widget = ( page, title ) =>
	getApp( page ).getByRole( 'region', {
		name: `Tea of the day: ${ title }`,
		exact: true,
	} );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const run = async ( page, title, name ) => {
	await widget( page, title )
		.getByRole( 'button', { name: /^Options for/ } )
		.click();
	await page.getByRole( 'menuitem', { name, exact: true } ).click();
};

/**
 * Returns the titles of the widgets in the three areas.
 *
 * @param {Object} page The page.
 */
const getPlaces = ( page ) =>
	getApp( page )
		.locator( '.widgets-sortables' )
		.evaluateAll( ( areas ) =>
			areas.map( ( area ) =>
				Array.from(
					area.querySelectorAll( '[data-widget]' ),
					( element ) =>
						element
							.getAttribute( 'aria-label' )
							.replace( /^Tea of the day(: )?/, '' )
				)
			)
		);

test.use( { extraHTTPHeaders: {} } );

test.describe(
	'The classic widgets in the admin app',
	{ lock: [ 'classic-widgets' ] },
	() => {
		let errors;

		const expectPlaces = async ( page, places ) => {
			await expect.poll( () => getPlaces( page ) ).toEqual( places );
			await expect( page.locator( '.admin-app__progress' ) ).toHaveCount(
				0
			);
			await page.reload();
			expect( await getPlaces( page ) ).toEqual( places );
		};

		test.beforeEach( async ( { admin, muPlugin, page } ) => {
			errors = [];
			page.on( 'pageerror', ( { message } ) => errors.push( message ) );
			const plugin = await readFile(
				'tests/e2e/assets/classic-widgets.php',
				'utf8'
			);
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_classic_widgets',
				plugin.replace( '<?php', '' )
			);
			await admin.visitAdminPage( 'index.php', 'e2e-reset=1' );
			await admin.visitAdminPage( 'widgets.php' );
			await expect( getApp( page ) ).toContainText( 'Above the menu.' );
		} );

		test.afterEach( () => {
			expect( errors ).toEqual( [] );
		} );

		test( 'saves the settings of a widget, and asks before they are lost', async ( {
			page,
		} ) => {
			await expect( getApp( page ) ).toContainText( 'From a plugin' );
			await widget( page, 'Sencha' )
				.getByRole( 'button', { name: /Sencha/ } )
				.first()
				.click();
			const save = getApp( page ).getByRole( 'button', {
				name: 'Save',
				exact: true,
			} );
			await expect( save ).toHaveCount( 0 );
			const title = widget( page, 'Sencha' ).getByLabel( 'Title' );
			await title.fill( 'gyokuro' );
			await expect( save ).toBeEnabled();

			const question = page.waitForEvent( 'dialog' );
			await page
				.locator( '#adminmenu' )
				.getByRole( 'link', { name: 'Themes', exact: true } )
				.click( { noWaitAfter: true } );
			await ( await question ).dismiss();
			await expect( title ).toHaveValue( 'gyokuro' );

			await save.click();
			await expect( page.locator( '#a11y-speak-polite' ) ).toContainText( 'Widget saved.' );
			await expect( snackbar( page, 'Widget saved.' ) ).toHaveCount( 0 );
			// The widget changes what someone writes.
			await expect(
				widget( page, 'Gyokuro' ).getByLabel( 'Title' )
			).toHaveValue( 'Gyokuro' );
			expect( await page.evaluate( () => window.e2eWidgets ) ).toEqual( [
				'widget-updated e2e_tea-2',
			] );
			await expectPlaces( page, [
				[ 'Gyokuro', 'Oolong' ],
				[],
				[ 'Assam' ],
			] );
		} );

		test( 'adds a widget, and deletes it', async ( { page } ) => {
			await getApp( page )
				.getByRole( 'button', { name: 'Add a widget to Bottom' } )
				.click();
			const dialog = page.getByRole( 'dialog' );
			await dialog
				.getByRole( 'searchbox', { name: 'Search widgets' } )
				.fill( 'shows tea' );
			await dialog
				.getByRole( 'button', { name: /^Tea of the day/ } )
				.click();
			const title = getApp( page )
				.locator( '#e2e-bottom' )
				.getByLabel( 'Title' );
			await expect( title ).toBeFocused();
			expect( await page.evaluate( () => window.e2eWidgets ) ).toEqual( [
				'widget-added e2e_tea-5',
			] );
			await title.fill( 'Matcha' );
			await getApp( page )
				.getByRole( 'button', { name: 'Save', exact: true } )
				.click();
			await expect( widget( page, 'Matcha' ) ).toBeVisible();
			await expectPlaces( page, [
				[ 'Sencha', 'Oolong' ],
				[ 'Matcha' ],
				[ 'Assam' ],
			] );

			await run( page, 'Matcha', 'Delete' );
			await page
				.getByRole( 'dialog' )
				.getByRole( 'button', { name: 'Delete' } )
				.click();
			await expectPlaces( page, [
				[ 'Sencha', 'Oolong' ],
				[],
				[ 'Assam' ],
			] );
		} );

		test( 'moves widgets with the menu, and takes back a deactivation', async ( {
			page,
		} ) => {
			await run( page, 'Oolong', 'Move up' );
			await run( page, 'Sencha', 'Bottom' );
			await expect
				.poll( () => getPlaces( page ) )
				.toEqual( [ [ 'Oolong' ], [ 'Sencha' ], [ 'Assam' ] ] );
			await run( page, 'Oolong', 'Deactivate' );
			await expect
				.poll( () => getPlaces( page ) )
				.toEqual( [ [], [ 'Sencha' ], [ 'Oolong', 'Assam' ] ] );
			await snackbar( page, 'Deactivated' )
				.getByRole( 'button', { name: 'Undo' } )
				.click();
			await expectPlaces( page, [
				[ 'Oolong' ],
				[ 'Sencha' ],
				[ 'Assam' ],
			] );
		} );

		test( 'moves a widget to another area with the pointer, with what someone typed', async ( {
			page,
		} ) => {
			await widget( page, 'Assam' )
				.getByRole( 'button', { name: /Assam/ } )
				.first()
				.click();
			await widget( page, 'Assam' ).getByLabel( 'Title' ).fill( 'Ceylon' );
			const from = await widget( page, 'Assam' )
				.locator( '.admin-app__widget-handle' )
				.boundingBox();
			const to = await widget( page, 'Oolong' ).boundingBox();
			await page.mouse.move( from.x + 10, from.y + 10 );
			await page.mouse.down();
			await page.mouse.move( from.x + 20, from.y - 20, { steps: 3 } );
			await page.mouse.move( to.x + 40, to.y + 2, { steps: 5 } );
			await page.mouse.up();
			await expect
				.poll( () => getPlaces( page ) )
				.toEqual( [ [ 'Sencha', 'Assam', 'Oolong' ], [], [] ] );
			await expect(
				widget( page, 'Assam' ).getByLabel( 'Title' )
			).toHaveValue( 'Ceylon' );
			page.on( 'dialog', ( dialog ) => dialog.accept() );
			await expectPlaces( page, [
				[ 'Sencha', 'Assam', 'Oolong' ],
				[],
				[],
			] );
		} );

		test( 'goes back when the server can not save the order', async ( {
			page,
		} ) => {
			await page.route( '**/admin-ajax.php', ( route ) =>
				route.fulfill( { status: 403, body: '-1' } )
			);
			await run( page, 'Oolong', 'Move up' );
			await expect( snackbar( page, 'out of date' ) ).toBeVisible();
			expect( await getPlaces( page ) ).toEqual( [
				[ 'Sencha', 'Oolong' ],
				[],
				[ 'Assam' ],
			] );
		} );
	}
);
