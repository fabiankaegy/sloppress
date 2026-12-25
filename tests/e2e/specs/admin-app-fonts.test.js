/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { openWithoutRequests } from '../utils/admin-app';

const FONT_FILES = [ 'Exo2-Regular.woff', 'Exo2-SemiBoldItalic.woff2' ].map(
	( name ) => join( __dirname, '../../../gutenberg/test/e2e/assets', name )
);

const FACE = `array( 'fontFamily' => 'Lantern', 'fontStyle' => 'normal', 'fontWeight' => '400', 'src' => includes_url( 'fonts/dashicons.woff2' ) )`;

const PLUGIN = `
	add_action( 'init', function () {
		$fonts = array();
		foreach ( range( 1, 30 ) as $number ) {
			$fonts[] = array(
				'font_family_settings' => array( 'name' => "Lantern $number", 'slug' => "lantern-$number", 'fontFamily' => "Lantern $number", 'fontFace' => array( ${ FACE }, array( 'fontWeight' => '700' ) + ${ FACE } ) ),
				'categories'           => array( $number % 2 ? 'serif' : 'display' ),
			);
		}
		wp_register_font_collection( 'e2e-fonts', array( 'name' => 'Harbour fonts', 'font_families' => $fonts, 'categories' => array( array( 'name' => 'Serif', 'slug' => 'serif' ), array( 'name' => 'Display', 'slug' => 'display' ) ) ) );
	} );`;

const getFont = ( page, name ) =>
	page.locator( '.dataviews-view-list [role="row"]' ).filter( {
		has: page.getByText( name, { exact: true } ),
	} );

async function deleteFonts( requestUtils ) {
	const fonts = await requestUtils.rest( {
		path: '/wp/v2/font-families?per_page=100',
	} );
	for ( const { id } of fonts ) {
		await requestUtils.rest( {
			path: `/wp/v2/font-families/${ id }?force=true`,
			method: 'DELETE',
		} );
	}
}

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Fonts in the admin app', () => {
	test.beforeEach( async ( { admin, page, muPlugin, requestUtils } ) => {
		// Each change is a revision of the styles of the theme, and other tests count those of the default one.
		await requestUtils.activateTheme( 'twentytwentyfour' );
		await deleteFonts( requestUtils );
		await addPagePlugin( page, muPlugin, 'e2e-fonts', PLUGIN );
		await admin.visitAdminPage( 'font-library.php' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await deleteFonts( requestUtils );
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test( 'has the fonts without a request', async ( { page } ) => {
		await openWithoutRequests( page, page.url(), async () => {
			await expect(
				page.getByRole( 'heading', { name: 'Fonts', level: 1 } )
			).toBeVisible();
			await expect( getFont( page, 'Inter' ) ).toBeVisible();
		} );
	} );

	test( 'says that it is saved when another screen is open by then', async ( { page } ) => {
		await getFont( page, 'Cardo' ).click();
		const bold = page
			.getByRole( 'group', { name: 'Styles of Cardo' } )
			.getByRole( 'checkbox', { name: 'Bold' } );
		await bold.uncheck();
		let answer;
		const isSlow = new Promise( ( resolve ) => ( answer = resolve ) );
		await page.route( /font-library\.php/, async ( route ) => {
			if ( route.request().method() === 'POST' ) {
				await isSlow;
			}
			await route.continue();
		} );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Themes', exact: true } )
			.click();
		// It opens after the change.
		answer();
		await expect(
			page.getByRole( 'heading', { name: 'Themes', level: 1 } )
		).toBeVisible();
		await expect(
			page.getByTestId( 'snackbar' ).getByText( 'Fonts saved.' )
		).toBeVisible();

		// As it was, for the other tests.
		await page.goBack();
		await getFont( page, 'Cardo' ).click();
		await bold.check();
		const save = page.getByRole( 'button', { name: /^Saved?$/ } );
		await save.click();
		await expect( save ).toHaveText( 'Saved' );
	} );

	test( 'turns styles of a font off and on', async ( { page } ) => {
		const save = page.getByRole( 'button', { name: /^Saved?$/ } );
		await getFont( page, 'Cardo' ).click();
		await expect( save ).toBeDisabled();

		await page
			.getByRole( 'group', { name: 'Styles of Cardo' } )
			.getByRole( 'checkbox', { name: 'Bold' } )
			.uncheck();
		await expect( getFont( page, 'Cardo' ) ).toContainText( '2 of 3' );
		await save.click();
		await expect( save ).toHaveText( 'Saved' );
		await expect( page.getByTestId( 'snackbar' ) ).toHaveCount( 0 );

		await page.reload();
		await expect( getFont( page, 'Cardo' ) ).toContainText( '2 of 3' );
		await page
			.getByRole( 'group', { name: 'Styles of Cardo' } )
			.getByRole( 'checkbox', { name: 'Bold' } )
			.check();
		await save.click();
		await expect( save ).toBeDisabled();
		await expect( getFont( page, 'Cardo' ) ).toContainText( '3 of 3' );
	} );

	test( 'uploads files as one font, and deletes it', async ( { page } ) => {
		const chooser = page.waitForEvent( 'filechooser' );
		await page.getByRole( 'button', { name: 'Upload fonts' } ).click();
		await ( await chooser ).setFiles( FONT_FILES );

		const styles = page.getByRole( 'group', { name: 'Styles of Exo 2' } );
		await expect(
			styles.getByRole( 'checkbox', { name: 'Regular' } )
		).toBeChecked();
		await expect(
			styles.getByRole( 'checkbox', { name: 'Semi bold italic' } )
		).toBeChecked();
		expect(
			await page.evaluate(
				async () =>
					( await document.fonts.load( '16px "Exo 2"' ) ).length
			)
		).toBeGreaterThan( 0 );

		await getFont( page, 'Exo 2' ).hover();
		await getFont( page, 'Exo 2' )
			.getByRole( 'button', { name: 'Actions' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Delete' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Delete' } )
			.click();
		await expect( getFont( page, 'Exo 2' ) ).toBeHidden();
	} );

	test( 'says when a file is not a font', async ( { page } ) => {
		const chooser = page.waitForEvent( 'filechooser' );
		await page.getByRole( 'button', { name: 'Upload fonts' } ).click();
		await (
			await chooser
		).setFiles( {
			name: 'letter.ttf',
			mimeType: 'font/ttf',
			buffer: Buffer.from( 'Dear Ada' ),
		} );
		await expect(
			page
				.getByTestId( 'snackbar' )
				.getByText( '“letter.ttf” is not a font.' )
		).toBeVisible();
	} );

	test( 'installs fonts from a collection', async ( { page } ) => {
		await page.getByRole( 'link', { name: 'Harbour fonts' } ).click();
		await expect( page ).toHaveURL( /collection=e2e-fonts/ );
		await expect(
			page.getByText( 'Showing 20 of 30 fonts' ).first()
		).toBeVisible();

		await page
			.getByRole( 'searchbox', { name: 'Search fonts' } )
			.fill( 'lantern 28' );
		await expect( page.getByText( '1 font' ).first() ).toBeVisible();
		await getFont( page, 'Lantern 28' ).click();

		const install = page.getByRole( 'button', { name: 'Install' } );
		await expect( install ).toBeDisabled();
		await page
			.getByRole( 'group', { name: 'Styles of Lantern 28' } )
			.getByRole( 'checkbox', { name: 'Bold' } )
			.check();
		await install.click();
		await expect(
			page.getByRole( 'checkbox', { name: 'Bold' } )
		).toBeDisabled();

		await page.getByTestId( 'snackbar' ).getByText( 'View' ).click();
		await expect( getFont( page, 'Lantern 28' ) ).toContainText( '1 of 1' );
	} );

	test( 'asks before the browser connects to Google', async ( { page } ) => {
		await page
			.getByRole( 'link', { name: /Google Fonts|Install fonts/ } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Allow access to Google Fonts' } )
		).toBeVisible();
	} );
} );
