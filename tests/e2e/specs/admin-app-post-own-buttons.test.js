/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

test.use( { extraHTTPHeaders: {} } );

const getTitle = ( page, isClassic ) =>
	isClassic
		? page.locator( '#title' )
		: page.getByRole( 'textbox', { name: 'Title', exact: true } );

const getButton = ( page, name ) =>
	page.getByRole( 'button', { name, exact: true } );

/** What someone does on both screens, the button that saves it, and what the form says then. */
const STEPS = {
	e2e_repair: [
		{
			async run( page, title ) {
				await title.fill( 'Bike "red" \\ 2' );
				await page.getByLabel( 'Parts' ).fill( 'Cable' );
			},
			button: 'Create',
			message: 'Repair saved.',
		},
		{
			// The button has a name of its own, and the box its own status.
			run: ( page ) =>
				page.getByLabel( 'Progress' ).selectOption( 'Ready' ),
			button: 'Save and call',
			message: 'Repair saved.',
		},
		{
			run: ( page, title ) => title.fill( 'Bike' ),
			button: 'Update',
			message: 'Repair saved.',
		},
	],
	e2e_estimate: [
		{
			run: ( page, title ) => title.fill( 'Two wheels' ),
			button: 'Keep',
			message: 'Draft saved.',
		},
		{
			run: ( page ) => page.locator( '#content' ).fill( 'New ones.' ),
			button: 'Send',
			message: 'Estimate sent.',
		},
		{
			run: ( page, title ) => title.fill( 'Two new wheels' ),
			button: 'Update',
			message: 'Post updated.',
		},
	],
};

const openNew = async ( page, type ) => {
	await page.goto( `/wp-admin/post-new.php?post_type=${ type }` );
	if ( type === 'e2e_estimate' ) {
		await page.locator( '#content-html' ).click();
	}
	return page.locator( '#post_ID' ).inputValue();
};

test.describe( 'A plugin with its own buttons to save', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		const read = ( name ) =>
			readFile( join( __dirname, '../assets', name ), 'utf8' );
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_repairs',
			( await read( 'repairs.php' ) ).replace( '<?php', '' )
		);
		await muPlugin.write( 'post-rows.php', await read( 'post-rows.php' ) );
	} );

	for ( const [ type, steps ] of Object.entries( STEPS ) ) {
		test( `saves the same rows in the form as on the classic screen: ${ type }`, async ( {
			page,
			requestUtils,
		} ) => {
			test.slow();
			const run = async ( isClassic ) => {
				await page.setExtraHTTPHeaders(
					isClassic ? { 'X-E2E-Classic-Screens': '1' } : {}
				);
				const id = await openNew( page, type );
				const results = [];
				for ( const { run: change, button, message } of steps ) {
					await change( page, getTitle( page, isClassic ) );
					if ( isClassic ) {
						// This screen ignores the button when an autosave starts.
						await expect( async () => {
							await getButton( page, button ).click();
							await expect(
								page.locator( '#message' )
							).toBeVisible( { timeout: 3000 } );
						} ).toPass();
					} else {
						await getButton( page, button ).click();
						await expect(
							page.getByTestId( 'snackbar' )
						).toContainText( [ message ] );
						await page
							.getByTestId( 'snackbar' )
							.getByRole( 'button', { name: 'Dismiss' } )
							.or( page.getByTestId( 'snackbar' ) )
							.first()
							.click();
					}
					results.push(
						await requestUtils.rest( {
							path: `/e2e/v1/post-rows/${ id }`,
						} )
					);
				}
				return results;
			};

			const classic = await run( true );
			const form = await run( false );
			expect( form ).toEqual( classic );
			// The form does not have a second place for what is in the box.
			for ( const name of [ 'Publish', 'Save', 'Edit Status' ] ) {
				await expect( getButton( page, name ) ).toHaveCount( 0 );
			}
		} );
	}

	test( 'keeps its button after a save, and gets the fields of the form', async ( {
		page,
		requestUtils,
	} ) => {
		const id = await openNew( page, 'e2e_repair' );
		await getTitle( page ).fill( 'Lamp' );
		await page.getByLabel( 'Item' ).fill( 'Switch' );
		await getButton( page, 'Create' ).click();
		await expect( getButton( page, 'Update' ) ).toBeVisible();
		await expect( page ).toHaveURL( new RegExp( `post=${ id }` ) );

		let loads = 0;
		page.on( 'load', () => loads++ );
		await getButton( page, 'Save and call' ).click();
		await expect( page.locator( '#repair-calls' ) ).toHaveText( '1' );
		// The shortcut saves, and does not call again.
		await page.getByLabel( 'Item' ).fill( 'Plug' );
		await Promise.all( [
			page.waitForResponse( /admin-app=1/ ),
			page.keyboard.press( 'ControlOrMeta+s' ),
		] );
		await expect
			.poll(
				async () =>
					(
						await requestUtils.rest( {
							path: `/e2e/v1/post-rows/${ id }`,
						} )
					).meta
			)
			.toEqual( [
				{ meta_key: '_calls', meta_value: '1' },
				{ meta_key: '_parts', meta_value: '' },
				{ meta_key: 'item', meta_value: 'Plug' },
			] );
		expect( loads ).toBe( 0 );
	} );

	test( 'has a preview', async ( { page, context } ) => {
		const id = await openNew( page, 'e2e_estimate' );
		await getTitle( page ).fill( 'Two wheels' );
		const preview = async () => {
			const [ tab ] = await Promise.all( [
				context.waitForEvent( 'page' ),
				page.getByRole( 'link', { name: 'Look at it' } ).click(),
			] );
			return tab;
		};
		let tab = await preview();
		await expect( tab ).toHaveTitle( /Two wheels/ );
		await tab.close();

		await getButton( page, 'Send' ).click();
		await expect( page.locator( '#estimate-status' ) ).toHaveText( 'Sent' );
		// Visitors do not see this change, so it is only in an autosave.
		await getTitle( page ).fill( 'Three wheels' );
		tab = await preview();
		await expect( tab ).toHaveTitle( /Three wheels/ );
		await tab.goto( `/?post_type=e2e_estimate&p=${ id }` );
		await expect( tab ).toHaveTitle( /Two wheels/ );
	} );
} );
