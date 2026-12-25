/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Other crops for other sizes', () => {
	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllMedia();
	} );

	test( 'shows another crop on a phone', async ( { admin, editor, page, requestUtils } ) => {
		const image = await requestUtils.uploadMedia( join( __dirname, '../assets/test-image.jpg' ) );
		await admin.createNewPost( { title: 'Picture' } );
		await editor.insertBlock( {
			name: 'core/image',
			attributes: { id: image.id, url: image.source_url, alt: 'A field', aspectRatio: '16/9', scale: 'cover' },
		} );
		await editor.openDocumentSettingsSidebar();
		await editor.selectBlocks( editor.canvas.locator( '[data-type="core/image"]' ) );
		await page.getByRole( 'button', { name: 'View', exact: true } ).click();
		await page.getByRole( 'menuitemcheckbox', { name: 'Responsive styles' } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Mobile' } ).click();
		await page.keyboard.press( 'Escape' );

		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'spinbutton', { name: 'Left' } ).fill( '20' );
		await expect( editor.canvas.locator( '[data-type="core/image"] img' ) ).toHaveCSS( 'object-position', '20% 50%' );

		const [ { attributes } ] = await editor.getBlocks();
		expect( attributes.style ).toMatchObject( { '@mobile': { focalPoint: { x: 0.2, y: 0.5 } } } );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		const picture = page.getByRole( 'img', { name: 'A field' } );
		for ( const [ width, position ] of [ [ 390, '20% 50%' ], [ 1200, '50% 50%' ] ] ) {
			await page.setViewportSize( { width, height: 800 } );
			await expect( picture ).toHaveCSS( 'object-position', position );
		}
	} );
} );
