/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const THEME = `<?php
add_filter( 'wp_theme_json_data_theme', static fn( $data ) => $data->update_with( array(
	'version'  => 3,
	'settings' => array( 'color' => array( 'palette' => array(
		array( 'slug' => 'base', 'name' => 'Base', 'color' => '#ffffff', 'dark' => '#101010' ),
		array( 'slug' => 'contrast', 'name' => 'Contrast', 'color' => '#202020', 'dark' => '#f0f0f0' ),
	) ) ),
	'styles'   => array( 'color' => array(
		'background' => 'var:preset|color|base',
		'text'       => 'var:preset|color|contrast',
	) ),
) ) );`;

const LIGHT = [ 'rgb(255, 255, 255)', 'rgb(32, 32, 32)' ];
const DARK = [ 'rgb(16, 16, 16)', 'rgb(240, 240, 240)' ];

const getColors = ( locator ) =>
	locator.evaluate( ( element ) => {
		const { backgroundColor, color } = getComputedStyle( element );
		return [ backgroundColor, color ];
	} );

test.describe( 'Colors for dark mode', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test.beforeEach( async ( { muPlugin, page } ) => {
		await addPagePlugin( page, muPlugin, 'dark-colors', THEME );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'follow the device, and a section can be dark on its own', async ( { page, requestUtils } ) => {
		const { link } = await requestUtils.createPost( {
			title: 'Dark',
			status: 'publish',
			content:
				'<!-- wp:group {"className":"night","backgroundColor":"base","textColor":"contrast","style":{"css":"color-scheme: dark;"}} --><div class="wp-block-group night has-contrast-color has-base-background-color has-text-color has-background has-custom-css"><!-- wp:paragraph --><p class="wp-block-paragraph">Night</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
		} );
		await page.emulateMedia( { colorScheme: 'light' } );
		await page.goto( link );
		expect( await getColors( page.locator( 'body' ) ) ).toEqual( LIGHT );
		expect( await getColors( page.locator( '.night' ) ) ).toEqual( DARK );

		await page.emulateMedia( { colorScheme: 'dark' } );
		expect( await getColors( page.locator( 'body' ) ) ).toEqual( DARK );

		// A theme with a switch only changes this one property.
		await page.addStyleTag( { content: ':root { color-scheme: light; }' } );
		expect( await getColors( page.locator( 'body' ) ) ).toEqual( LIGHT );
	} );

	test( 'can be seen in the editor', async ( { admin, editor, page } ) => {
		await page.emulateMedia( { colorScheme: 'light' } );
		await admin.createNewPost( { title: 'Dark' } );
		const canvas = editor.canvas.locator( 'body' );
		await expect.poll( () => getColors( canvas ) ).toEqual( LIGHT );

		await page.getByRole( 'button', { name: 'View', exact: true } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Dark' } ).click();
		await expect.poll( () => getColors( canvas ) ).toEqual( DARK );
		await page.getByRole( 'menuitemradio', { name: 'Colors of this device' } ).click();
		await expect.poll( () => getColors( canvas ) ).toEqual( LIGHT );

		// The admin has no dark mode.
		await page.emulateMedia( { colorScheme: 'dark' } );
		await expect.poll( () => getColors( canvas ) ).toEqual( DARK );
		expect( await page.evaluate( () => getComputedStyle( document.documentElement ).colorScheme ) ).toBe( 'normal' );
	} );
} );
