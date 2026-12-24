/**
 * External dependencies
 */
import path from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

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
} );
