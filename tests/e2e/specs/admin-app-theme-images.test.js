/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { signIn } from '../fixtures/user';
import { markPage } from '../utils/admin-app';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

// The preview of the header has the title of the site.
const title = ( page ) =>
	getApp( page ).getByRole( 'heading', { level: 1 } ).first();

test.use( { extraHTTPHeaders: {} } );

test.describe( 'The background and the header of a theme in the admin app', () => {
	let page;
	let errors;

	test.beforeEach( async ( { loggedOutPage, muPlugin, userFactory } ) => {
		page = loggedOutPage;
		errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		await page.setViewportSize( { width: 1440, height: 1000 } );
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_theme_images',
			`add_action(
				'after_setup_theme',
				static function () {
					add_theme_support( 'custom-background' );
					add_theme_support( 'custom-header', array( 'width' => 600, 'height' => 100, 'uploads' => true ) );
				},
				99
			);`
		);
		const { username, password } = await userFactory.create( {
			roles: [ 'administrator' ],
		} );
		await signIn( page, username, password );
		await expect( title( page ) ).toHaveText( 'Dashboard' );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllMedia();
		expect( errors ).toEqual( [] );
	} );

	test( 'saves a background, and shows it before that', async () => {
		// The menu leads to the Customizer when there is JavaScript.
		await page.goto( '/wp-admin/themes.php?page=custom-background' );
		const checkPage = await markPage( page );
		await expect( title( page ) ).toHaveText( 'Custom background' );
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Background Image' } )
		).toBeVisible();

		await page
			.locator( '#upload' )
			.setInputFiles( 'tests/e2e/assets/test-image.jpg' );
		await getApp( page ).getByRole( 'button', { name: 'Upload' } ).click();
		const preview = page.locator( '#custom-background-image' );
		await expect( preview ).toHaveAttribute( 'style', /test-image/ );

		const size = getApp( page ).getByRole( 'combobox', {
			name: 'Image Size',
		} );
		const save = getApp( page ).locator( '[data-admin-app-save]' );
		await expect( save ).toHaveAttribute( 'aria-disabled', 'true' );
		const other =
			( await size.inputValue() ) === 'cover' ? 'contain' : 'cover';
		await size.selectOption( other );
		await expect( preview ).toHaveCSS( 'background-size', other );
		await save.click();
		await expect(
			page
				.getByTestId( 'snackbar' )
				.filter( { hasText: 'Background updated.' } )
				.last()
		).toHaveText( /^Background updated\.\s*Visit your site$/ );
		await expect( save ).toHaveValue( 'Saved' );
		await expect( size ).toHaveValue( other );

		await getApp( page )
			.getByRole( 'button', { name: 'Remove Background Image' } )
			.click();
		await expect( preview ).not.toHaveAttribute( 'style', /test-image/ );
		await checkPage();
	} );

	test( 'crops a header, and leaves nothing of that on the page', async () => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await page.goto( '/wp-admin/themes.php?page=custom-header' );
		const checkPage = await markPage( page );
		await page
			.locator( '#upload' )
			.setInputFiles( 'tests/e2e/assets/test-image.jpg' );
		await getApp( page ).getByRole( 'button', { name: 'Upload' } ).click();
		await expect( title( page ) ).toHaveText( 'Crop Header Image' );
		// The image fits, and what the form sends is about its real size.
		const image = page.locator( '#crop_image > img' );
		const selection = page.locator( '.imgareaselect-selection' );
		await expect( selection ).toBeVisible();
		const { x, y, width } = await image.boundingBox();
		expect( width ).toBeLessThan( 400 );
		expect( ( await selection.boundingBox() ).width ).toBeCloseTo( width, 0 );
		await expect( page.locator( '#width' ) ).toHaveValue( '600' );
		await page.mouse.move( x + width / 2, y + 25 );
		await page.mouse.down();
		await page.mouse.move( 200, 2000, { steps: 5 } );
		await page.mouse.up();
		await expect( page.locator( '#y1' ) ).toHaveValue( /^3\d\d$/ );
		await getApp( page )
			.getByRole( 'button', { name: 'Crop and Publish' } )
			.click();

		await expect( title( page ) ).toHaveText( 'Custom header' );
		await expect( page.locator( '#headimg' ) ).toHaveAttribute(
			'style',
			/cropped-test-image/
		);
		await expect( selection ).toHaveCount( 0 );
		await getApp( page )
			.getByRole( 'button', { name: 'Remove Header Image' } )
			.click();
		await expect( page.locator( '#headimg' ) ).not.toHaveAttribute(
			'style',
			/cropped-test-image/
		);
		await checkPage();
	} );
} );
