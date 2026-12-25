/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const THEME = `<?php
add_filter( 'wp_theme_json_data_theme', static fn( $data ) => $data->update_with( array(
	'version'  => 3,
	'settings' => array( 'viewport' => array(
		'mobile'   => '480px',
		'foldable' => array( 'label' => 'Open foldable', 'max' => '720px' ),
		'tablet'   => '1024px',
		'wide'     => array( 'label' => 'Extra large', 'min' => '1600px' ),
	) ),
) ) );`;

test.describe( 'Screen sizes of the theme', () => {
	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'are in the preview menu, and have styles of their own', async ( { admin, editor, muPlugin, page } ) => {
		await addPagePlugin( page, muPlugin, 'screen-sizes', THEME );
		await admin.createNewPost( { title: 'Sizes' } );
		await editor.insertBlock( {
			name: 'core/group',
			attributes: { layout: { type: 'grid', columnCount: 2 } },
			innerBlocks: [ 'One', 'Two', 'Three' ].map( ( content ) => ( { name: 'core/paragraph', attributes: { content } } ) ),
		} );
		await editor.openDocumentSettingsSidebar();
		await editor.selectBlocks( editor.canvas.locator( '[data-type="core/group"]' ) );

		const pickSize = async ( name ) => {
			await page.getByRole( 'button', { name: 'View', exact: true } ).click();
			await page.getByRole( 'menuitemradio', { name } ).click();
			await page.keyboard.press( 'Escape' );
		};
		await page.getByRole( 'button', { name: 'View', exact: true } ).click();
		await expect( page.getByRole( 'menuitemradio' ) ).toHaveText( [ /^Extra large/, /^Desktop/, /^Tablet/, /^Open foldable/, /^Mobile/ ] );
		await page.getByRole( 'menuitemcheckbox', { name: 'Responsive styles' } ).click();
		await page.keyboard.press( 'Escape' );

		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		const setColumns = async ( size, columns ) => {
			await pickSize( size );
			await expect( settings.getByText( size, { exact: true } ) ).toBeVisible();
			await settings.getByRole( 'spinbutton', { name: 'Columns' } ).fill( String( columns ) );
		};
		const getColumns = ( locator ) =>
			locator.evaluate( ( element ) => getComputedStyle( element ).gridTemplateColumns.split( ' ' ).length );
		const group = editor.canvas.locator( '[data-type="core/group"]' );

		await setColumns( 'Extra large', 3 );
		// The window is smaller than that, so the canvas shows it at a smaller scale.
		await expect.poll( () => getColumns( group ) ).toBe( 3 );
		expect( await group.evaluate( ( element ) => element.ownerDocument.defaultView.innerWidth ) ).toBeGreaterThan( 1600 );
		await setColumns( 'Open foldable', 1 );
		await expect.poll( () => getColumns( group ) ).toBe( 1 );
		await pickSize( 'Desktop' );
		await expect.poll( () => getColumns( group ) ).toBe( 2 );

		const [ { attributes } ] = await editor.getBlocks();
		expect( Object.keys( attributes.style ).sort() ).toEqual( [ '@foldable', '@wide' ] );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		for ( const [ width, columns ] of [ [ 400, 2 ], [ 700, 1 ], [ 900, 2 ], [ 1300, 2 ], [ 1700, 3 ] ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await expect.poll( () => getColumns( page.locator( '.wp-block-group.is-layout-grid' ) ) ).toBe( columns );
		}
	} );
} );
