/**
 * External dependencies
 */
import { readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Fields in the admin app', () => {
	test( 'loads the controls that need the editor when someone uses them', async ( {
		page,
		muPlugin,
		attachments,
		postFactory,
	} ) => {
		const asset = join( __dirname, '../assets/admin-app-fields' );
		const php = await readFile( `${ asset }.php`, 'utf8' );
		const file = await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_fields',
			php.replace( '<?php', '' )
		);
		await writeFile(
			file.replace( /php$/, 'js' ),
			await readFile( `${ asset }.js` )
		);
		const image = await attachments.upload(
			join( __dirname, '../assets/test-image.jpg' )
		);
		const venue = await postFactory.createPage( {
			title: postFactory.uniqueTitle( 'Old barn' ),
			status: 'publish',
		} );
		const title = postFactory.uniqueTitle( 'Winter concert' );

		await page.goto( '/wp-admin/edit.php?post_type=concert' );
		// Only this page has the plugin.
		const concert = await page.evaluate(
			async ( data ) => {
				const nonce = await (
					await fetch( 'admin-ajax.php?action=rest-nonce' )
				).text();
				const response = await fetch( '/?rest_route=/wp/v2/concert', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': nonce,
					},
					body: JSON.stringify( data ),
				} );
				return response.json();
			},
			{
				title,
				status: 'publish',
				meta: {
					poster: image.id,
					venue: venue.id,
					intro: 'Quiet <strong>songs</strong>',
					tickets: 'https://example.org/tickets',
					rating: 2,
					bands: [ { name: 'Low Tide', photo: image.id } ],
				},
			}
		);
		expect( concert.id ).toBeTruthy();

		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'console', ( message ) => {
			// The import map comes after the app.
			if ( message.text().includes( 'module specifier' ) ) {
				errors.push( message.text() );
			}
		} );
		// The JavaScript of the plugin comes while someone edits a field.
		let sendPluginScript;
		const isTyping = new Promise( ( resolve ) => {
			sendPluginScript = resolve;
		} );
		await page.route( '**/*e2e_admin_app_fields.js*', async ( route ) => {
			await isTyping;
			await route.continue();
		} );
		await page.reload();

		const open = async () => {
			await page
				.getByRole( 'row' )
				.filter( { hasText: title } )
				.getByRole( 'button', { name: 'Actions', exact: true } )
				.click();
			await page.getByRole( 'menuitem', { name: 'Quick edit' } ).click();
			const dialog = page.getByRole( 'dialog', { name: 'Quick edit' } );
			await expect( dialog ).toBeVisible();
			return dialog;
		};
		const dialog = await open();
		// The server knows the names and the previews.
		await expect(
			dialog.getByRole( 'combobox', { name: 'Venue' } )
		).toHaveValue( venue.title.raw );
		await expect( dialog.getByText( 'Quiet songs' ) ).toBeVisible();
		await expect( dialog.getByText( 'Low Tide' ) ).toBeVisible();
		await expect( dialog.locator( 'img[src*="test-image"]' ) ).toHaveCount(
			2
		);

		const intro = dialog.getByRole( 'textbox', { name: 'Introduction' } );
		await intro.click();
		// The real control is there, with the focus.
		await expect( intro ).toHaveAttribute( 'contenteditable', 'true' );
		await expect( intro ).toBeFocused();
		await page.keyboard.press( 'ControlOrMeta+A' );
		await page.keyboard.type( 'Loud ' );
		const pluginScript = page.waitForResponse(
			'**/*e2e_admin_app_fields.js*'
		);
		sendPluginScript();
		await pluginScript;
		await page.keyboard.type( 'songs' );
		await expect( dialog.getByText( 'Loud songs' ) ).toBeVisible();

		await dialog.getByRole( 'button', { name: 'Low Tide' } ).click();
		await dialog
			.getByRole( 'textbox', { name: 'Name' } )
			.fill( 'High Tide' );
		await expect( dialog.getByText( 'High Tide' ) ).toBeVisible();

		// The pointer is enough to get the real control.
		const poster = dialog.locator( '.media-edit__expanded-item' ).first();
		await poster.hover();
		await poster.getByRole( 'button', { name: /^Remove/ } ).click();

		// The control of the plugin.
		await dialog.getByRole( 'slider', { name: 'Stars' } ).fill( '5' );

		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toBeHidden();
		await open();
		await expect( dialog.getByText( 'Loud songs' ) ).toBeVisible();
		await expect( dialog.getByText( 'High Tide' ) ).toBeVisible();
		await expect(
			dialog.getByRole( 'combobox', { name: 'Venue' } )
		).toHaveValue( venue.title.raw );
		await expect( dialog.locator( 'img[src*="test-image"]' ) ).toHaveCount(
			1
		);
		await expect(
			dialog.getByRole( 'slider', { name: 'Stars' } )
		).toHaveValue( '5' );
		expect( errors ).toEqual( [] );
	} );
} );
