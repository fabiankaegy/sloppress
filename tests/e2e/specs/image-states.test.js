/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Other images for other sizes', () => {
	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllMedia();
	} );

	test( 'shows another picture and crop on a phone, and loads only one', async ( { admin, browser, editor, page, requestUtils } ) => {
		const image = await requestUtils.uploadMedia( join( __dirname, '../assets/test-image.jpg' ) );
		const other = await requestUtils.uploadMedia( join( __dirname, '../../phpunit/data/images/canola.jpg' ) );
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
		await settings.getByRole( 'button', { name: 'Use another picture' } ).click();
		const library = page.getByRole( 'dialog' );
		await library.getByRole( 'option', { name: /canola/ } ).first().dblclick();
		await expect( settings.getByRole( 'button', { name: 'Replace picture' } ) ).toBeVisible();
		await settings.getByRole( 'spinbutton', { name: 'Left' } ).fill( '20' );
		await expect( editor.canvas.locator( '[data-type="core/image"] img' ) ).toHaveCSS( 'object-position', '20% 50%' );

		const [ { attributes } ] = await editor.getBlocks();
		expect( attributes.style ).toMatchObject( { '@mobile': { image: { id: other.id }, focalPoint: { x: 0.2, y: 0.5 } } } );
		expect( attributes.id ).toBe( image.id );

		const id = await editor.publishPost();
		for ( const [ width, file, position ] of [ [ 390, 'canola', '20% 50%' ], [ 1200, 'test-image', '50% 50%' ] ] ) {
			const visitor = await browser.newPage( { viewport: { width, height: 800 } } );
			const files = [];
			visitor.on( 'request', ( request ) => request.url().includes( '/uploads/' ) && files.push( request.url() ) );
			await visitor.goto( new URL( `/?p=${ id }`, page.url() ).href );
			const picture = visitor.getByRole( 'img', { name: 'A field' } );
			await expect.poll( () => picture.evaluate( ( element ) => element.currentSrc ) ).toContain( file );
			await expect( picture ).toHaveCSS( 'object-position', position );
			expect( files ).toHaveLength( 1 );
			await visitor.close();
		}
	} );
} );
