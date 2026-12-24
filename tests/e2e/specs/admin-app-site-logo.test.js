/**
 * External dependencies
 */
import path from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

test.use( { extraHTTPHeaders: {} } );

const IMAGES = [ 'canola.jpg', 'test-image.png' ];

test.describe( 'The logo in the general settings', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllMedia();
		for ( const name of IMAGES ) {
			await requestUtils.uploadMedia(
				path.join( process.cwd(), 'tests/phpunit/data/images', name )
			);
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
		await requestUtils.deleteAllMedia();
		await requestUtils.deleteAllPages();
	} );

	for ( const [ kind, theme ] of [
		[ 'classic', 'twentytwentyone' ],
		[ 'block', 'twentytwentyfive' ],
	] ) {
		test( `can be set, replaced and removed in a ${ kind } theme`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await requestUtils.activateTheme( theme );
			const { link } = await requestUtils.createPage( {
				title: 'Logo',
				content: '<!-- wp:site-logo /-->',
				status: 'publish',
			} );
			const expectLogo = async ( name ) => {
				const html = await ( await page.request.get( link ) ).text();
				const logos = html.match( /<img[^>]*custom-logo[^>]*>/g ) ?? [];
				if ( name ) {
					expect( logos.length ).toBeGreaterThan( 0 );
				}
				for ( const logo of logos ) {
					expect( logo ).toContain( name ?? 'no logo' );
				}
			};
			const app = page.locator( '#wp-admin-app' );
			const button = ( name ) =>
				app.getByRole( 'button', { name, exact: true } );
			const preview = app.getByRole( 'img', {
				name: 'The current logo',
			} );
			const save = async () => {
				await button( 'Save' ).click();
				await expect( button( 'Saved' ) ).toBeVisible();
			};
			const choose = async ( label, name ) => {
				await button( label ).click();
				const dialog = page.getByRole( 'dialog', {
					name: 'Choose a site logo',
				} );
				await dialog.getByRole( 'option', { name } ).click();
				await dialog
					.getByRole( 'button', { name: 'Set as site logo' } )
					.click();
				await expect( preview ).toHaveAttribute(
					'src',
					new RegExp( name )
				);
			};

			await admin.visitAdminPage( 'options-general.php' );
			await expect( preview ).toBeHidden();
			await choose( 'Choose a site logo', 'canola' );
			await save();
			await expectLogo( 'canola' );

			await page.reload();
			await expect( preview ).toBeVisible();
			await choose( 'Change site logo', 'test-image' );
			await save();
			await expectLogo( 'test-image' );

			await button( 'Remove site logo' ).click();
			await expect( preview ).toBeHidden();
			await expect( button( 'Choose a site logo' ) ).toBeFocused();
			await save();
			await expectLogo( null );
		} );
	}

	test( 'loads the media library when someone gets close, and says when that fails', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-general.php' );
		expect(
			await page.evaluate( () => [
				typeof window.wp.media,
				typeof window.wp.mediaUtils,
			] )
		).toEqual( [ 'undefined', 'undefined' ] );

		const app = page.locator( '#wp-admin-app' );
		const button = app.getByRole( 'button', {
			name: /^(Choose a|Change) site logo$/i,
		} );
		await page.route( /action=media-frames/, ( route ) => route.abort() );
		await button.click();
		await expect( app.getByRole( 'alert' ) ).toHaveText(
			'The media library could not be loaded. Please try again.'
		);

		await page.unroute( /action=media-frames/ );
		await page.mouse.move( 0, 0 );
		await button.hover();
		await page.waitForFunction( () => window.wp.mediaUtils?.chooseImage );
		await button.click();
		await expect(
			page.getByRole( 'dialog', { name: 'Choose a Site Logo' } )
		).toBeVisible();
		await expect( app.getByRole( 'alert' ) ).toBeHidden();
		await page.keyboard.press( 'Escape' );
		await expect( button ).toBeFocused();
	} );

	test( 'has the dialog from before when a plugin changes it', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'media-folders',
			"add_filter( 'use_media_picker', '__return_false' );"
		);
		await admin.visitAdminPage( 'options-general.php' );
		await page
			.getByRole( 'button', { name: /^(Choose a|Change) site logo$/i } )
			.click();
		await expect( page.locator( '.media-modal' ) ).toBeVisible();
	} );
} );

test.describe( 'The icon in the general settings', () => {
	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.updateSiteSettings( { site_icon: 0 } );
		await requestUtils.deleteAllMedia();
	} );

	test( 'is a square that someone crops from an image', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const image = await requestUtils.uploadMedia(
			path.join( process.cwd(), 'tests/phpunit/data/images/33772.jpg' )
		);
		await admin.visitAdminPage( 'options-general.php' );
		const app = page.locator( '#wp-admin-app' );
		await app.getByRole( 'button', { name: 'Choose a Site Icon' } ).click();

		const library = page.getByRole( 'dialog', {
			name: 'Choose a Site Icon',
		} );
		const crop = page.getByRole( 'dialog', { name: 'Crop image' } );
		const choose = async () => {
			await library.getByRole( 'option' ).first().click();
			await library
				.getByRole( 'button', { name: 'Set as Site Icon' } )
				.click();
		};
		await choose();
		await crop
			.getByRole( 'button', { name: 'Choose another image' } )
			.click();
		await choose();
		await crop.getByRole( 'button', { name: 'Crop image' } ).click();

		await expect( crop ).toBeHidden();
		await expect(
			app.getByRole( 'button', { name: 'Change Site Icon' } )
		).toBeFocused();
		await app.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			app.getByRole( 'button', { name: 'Saved' } )
		).toBeVisible();

		const { site_icon: id } = await requestUtils.getSiteSettings();
		expect( id ).not.toBe( image.id );
		const { media_details: details } = await requestUtils.rest( {
			path: `/wp/v2/media/${ id }`,
		} );
		expect( details ).toMatchObject( { width: 512, height: 512 } );
		expect( Object.keys( details.sizes ) ).toContain( 'site_icon-180' );
	} );
} );
