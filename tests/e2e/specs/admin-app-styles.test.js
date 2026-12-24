/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { BLOCK_THEME, useBlockTheme } from '../fixtures/block-theme';

const getFrame = ( page ) =>
	page.locator( '.admin-app__canvas > iframe' ).contentFrame();

const getSave = ( page ) =>
	page.getByRole( 'button', { name: 'Save', exact: true } );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Styles in the admin app', () => {
	test.describe( 'with a block theme', () => {
		test.beforeEach( async ( { page, muPlugin } ) => {
			await useBlockTheme( page, muPlugin );
		} );

		// The site has another theme, so only this browser gets the styles of this one.
		test.afterEach( async ( { page } ) => {
			page.on( 'dialog', ( dialog ) => dialog.accept() );
			await page.goto( '/wp-admin/themes.php?page=styles' );
			await page.waitForFunction( () => window.wpStylesControls );
			await page.evaluate( async () => {
				const { data, apiFetch } = window.wp;
				const id = await data
					.resolveSelect( 'core' )
					.__experimentalGetCurrentGlobalStylesId();
				await apiFetch( {
					path: `/wp/v2/global-styles/${ id }`,
					method: 'POST',
					data: { styles: {}, settings: {} },
				} );
			} );
		} );

		test( 'changes the site in the preview, saves, and goes back to a revision', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'users.php' );
			await page.evaluate( () => ( window.isSamePage = true ) );
			await page.locator( '#menu-appearance > a' ).hover();
			await page
				.locator( '#menu-appearance .wp-submenu' )
				.getByRole( 'link', { name: 'Styles' } )
				.click();
			await page.getByRole( 'button', { name: 'Browse styles' } ).click();
			// The keyboard goes on in the section.
			await expect(
				page.getByRole( 'button', { name: 'Back', exact: true } )
			).toBeFocused();
			expect( await page.evaluate( () => window.isSamePage ) ).toBe(
				true
			);

			const body = getFrame( page ).locator( 'body' );
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(255, 255, 255)'
			);
			await page.getByRole( 'button', { name: 'Evening' } ).first().click();
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(27, 27, 27)'
			);

			await getSave( page ).click();
			await expect(
				page.locator( '.components-snackbar' )
			).toHaveText( 'Styles saved.' );
			await expect( getSave( page ) ).toBeDisabled();
			await page.reload();
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(27, 27, 27)'
			);

			// The first entry is the last one that was saved, and the last one is the theme.
			await page.goto( '/wp-admin/themes.php?page=styles' );
			await page.getByRole( 'button', { name: 'Revisions' } ).click();
			await page
				.getByRole( 'option', { name: 'Reset the styles to the theme defaults' } )
				.click();
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(255, 255, 255)'
			);
			await expect( getSave( page ) ).toBeDisabled();
			await page.getByRole( 'button', { name: 'Reset' } ).click();
			await expect( getSave( page ) ).toBeEnabled();
		} );

		test( 'asks before changes are lost, and undoes them', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage(
				'themes.php',
				'page=styles&section=/variations'
			);
			await page.getByRole( 'button', { name: 'Evening' } ).first().click();
			await expect( getSave( page ) ).toBeEnabled();

			const messages = [];
			page.once( 'dialog', ( dialog ) => {
				messages.push( dialog.message() );
				return dialog.dismiss();
			} );
			await page
				.locator( '#menu-appearance .wp-submenu' )
				.getByRole( 'link', { name: 'Templates' } )
				.click();
			await expect.poll( () => messages ).toHaveLength( 1 );
			await expect( page ).toHaveURL( /page=styles/ );

			await page.keyboard.press( 'ControlOrMeta+z' );
			await expect( getSave( page ) ).toBeDisabled();
			await expect( getFrame( page ).locator( 'body' ) ).toHaveCSS(
				'background-color',
				'rgb(255, 255, 255)'
			);
		} );

		test( 'opens the styles of a block from the Style Book', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage(
				'themes.php',
				'page=styles&section=/blocks'
			);
			await page.getByRole( 'radio', { name: 'Style Book' } ).click();
			await page
				.frameLocator( 'iframe[name="style-book-canvas"]' )
				.getByRole( 'button', { name: /Open Image styles/ } )
				.click();
			await expect(
				page.getByRole( 'heading', { name: 'Image', exact: true } )
			).toBeVisible();
			await expect( page ).toHaveURL(
				/section=%2Fblocks%2Fcore%252Fimage&preview=stylebook/
			);
		} );

		test( 'has the sections and the site before any script runs', async ( {
			browser,
			baseURL,
			page,
		} ) => {
			const context = await browser.newContext( {
				baseURL,
				javaScriptEnabled: false,
				storageState: await page.context().storageState(),
			} );
			const plain = await context.newPage();
			await plain.goto( '/wp-admin/themes.php?page=styles' );
			await expect(
				plain.getByRole( 'button', { name: 'Typography' } )
			).toBeVisible();
			await expect(
				getFrame( plain ).locator( '.wp-site-blocks' )
			).toBeVisible();
			await expect(
				getFrame( plain ).locator( '#wpadminbar' )
			).toHaveCount( 0 );
			await context.close();
		} );
	} );

	test( 'shows a theme before it is active', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'themes.php', `theme=${ BLOCK_THEME }` );
		await page.getByRole( 'link', { name: 'Live Preview' } ).last().click();

		await expect(
			page.getByRole( 'heading', { name: /^Previewing / } )
		).toBeVisible();
		await expect(
			getFrame( page ).locator( '.wp-site-blocks' )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Activate', exact: true } )
		).toBeEnabled();
		await page.getByRole( 'button', { name: 'Close preview' } ).click();
		await expect( page ).toHaveURL( /\/themes\.php/ );
		await expect( page ).not.toHaveURL( /page=styles/ );
	} );

	test( 'has the Style Book for a classic theme', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'themes.php', 'page=styles' );
		await expect(
			page.getByRole( 'heading', { name: 'Style Book', level: 1 } )
		).toBeVisible();
		await expect(
			page
				.frameLocator( 'iframe[name="style-book-canvas"]' )
				.getByText( 'Typography' )
				.first()
		).toBeVisible();
	} );
} );
