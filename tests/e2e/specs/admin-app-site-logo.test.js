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
				await dialog
					.getByRole( 'tab', { name: 'Media Library' } )
					.click();
				await dialog
					.getByRole( 'checkbox', { name, exact: true } )
					.click();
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

	test( 'loads the media library when someone needs it, with what plugins add to it', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_media_later',
			`add_action( 'wp_enqueue_media', function () {
				wp_register_script( 'e2e-media', false, array( 'media-views' ), null, true );
				wp_enqueue_script( 'e2e-media' );
				wp_add_inline_script( 'e2e-media', 'window.e2eMedia = ( window.e2eMedia ?? 0 ) + ( wp.media.view.MediaFrame ? 1 : 100 );' );
			} );`
		);
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		const app = page.locator( '#wp-admin-app' );
		const chooseIcon = app.getByRole( 'button', {
			name: 'Choose a Site Icon',
		} );
		const dialog = page.getByRole( 'dialog', {
			name: 'Choose a Site Icon',
		} );

		await admin.visitAdminPage( 'options-general.php' );
		await expect( chooseIcon ).toBeVisible();
		await page.waitForFunction( () => window.wp.coreCommands );
		expect(
			await page.evaluate( () => [ !! window.wp.media, window.e2eMedia ] )
		).toEqual( [ false, undefined ] );

		// The first key opens it, and the icon is cropped.
		await chooseIcon.focus();
		await page.keyboard.press( 'Enter' );
		await dialog.getByRole( 'tab', { name: 'Media Library' } ).click();
		await dialog.getByRole( 'checkbox', { name: 'canola' } ).click();
		await dialog
			.getByRole( 'button', { name: 'Set as Site Icon' } )
			.click();
		await page.getByRole( 'button', { name: 'Crop Image' } ).click();
		await expect( dialog ).toBeHidden();
		await expect( app.locator( '#app-icon-preview' ) ).toHaveAttribute(
			'src',
			/cropped-canola/
		);
		expect( await page.evaluate( () => window.e2eMedia ) ).toBe( 1 );

		// The same when the screen opens on another page of the admin.
		await admin.visitAdminPage( 'users.php' );
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Settings', exact: true } )
			.click();
		await expect( chooseIcon ).toBeVisible();
		await page.waitForFunction( () => window.wp.coreCommands );
		expect( await page.evaluate( () => !! window.wp.media ) ).toBe( false );
		await chooseIcon.click();
		await expect( dialog ).toBeVisible();
		expect( await page.evaluate( () => window.e2eMedia ) ).toBe( 1 );
		expect( errors ).toEqual( [] );
	} );
} );
