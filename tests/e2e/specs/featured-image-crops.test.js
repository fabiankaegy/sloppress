/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const THEME = `<?php
add_filter( 'wp_theme_json_data_theme', static fn( $data ) => $data->update_with( array(
	'version'  => 3,
	'settings' => array( 'featuredImageCrops' => array(
		array( 'slug' => 'square', 'name' => 'Square cards', 'aspectRatio' => '1' ),
		array( 'slug' => 'tall', 'name' => 'Tall cards', 'aspectRatio' => '1/2' ),
	) ),
) ) );`;

test.describe( 'Crops of the featured image', () => {
	const images = [];

	test.beforeEach( async ( { muPlugin, page, requestUtils } ) => {
		await addPagePlugin( page, muPlugin, 'featured-image-crops', THEME );
		images.length = 0;
		for ( const name of [ 'canola.jpg', 'test-image-large.jpg' ] ) {
			images.push( await requestUtils.uploadMedia( join( __dirname, `../../phpunit/data/images/${ name }` ) ) );
		}
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllMedia();
	} );

	test( 'has one focal point for all cards, and another one or another picture for some', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			title: 'Fields',
			status: 'publish',
			featured_media: images[ 0 ].id,
			content: [ '"crop":"square"', '"crop":"tall"', '"style":{"@mobile":{"crop":"tall"}}' ]
				.map( ( crop ) => `<!-- wp:post-featured-image {${ crop }} /-->` )
				.join( '' ),
		} );
		await admin.editPost( post.id );
		await editor.openDocumentSettingsSidebar();
		const pictures = editor.canvas.locator( '[data-type="core/post-featured-image"] img' );
		const crops = page.getByRole( 'group', { name: 'Crops' } );
		const left = page.getByRole( 'spinbutton', { name: 'Left' } );
		await expect( pictures.first() ).toHaveCSS( 'aspect-ratio', '1 / 1' );

		// The previews and the cards change together. All of it works with the keyboard.
		await crops.getByRole( 'button', { name: 'Focal point' } ).press( 'Enter' );
		await left.fill( '20' );
		for ( const list of [ pictures, crops.locator( 'img' ) ] ) {
			await expect( list.nth( 0 ) ).toHaveCSS( 'object-position', '20% 50%' );
			await expect( list.nth( 1 ) ).toHaveCSS( 'object-position', '20% 50%' );
		}
		await page.keyboard.press( 'Escape' );
		await expect( crops.getByText( 'after you save' ) ).toBeVisible();

		// One for this crop only, and back.
		const square = crops.getByRole( 'button', { name: 'Square cards' } );
		await expect( crops.getByRole( 'button', { name: 'Focal point' } ) ).toBeFocused();
		await square.press( 'Enter' );
		await left.fill( '90' );
		await expect( pictures.nth( 0 ) ).toHaveCSS( 'object-position', '90% 50%' );
		await expect( pictures.nth( 1 ) ).toHaveCSS( 'object-position', '20% 50%' );
		await page.getByRole( 'button', { name: 'Use the focal point of all crops' } ).click();
		await expect( pictures.nth( 0 ) ).toHaveCSS( 'object-position', '20% 50%' );
		await page.keyboard.press( 'Escape' );

		// Another picture for the tall cards.
		await crops.getByRole( 'button', { name: 'Tall cards' } ).click();
		await page.getByRole( 'button', { name: 'Use another picture' } ).click();
		await page.getByRole( 'dialog' ).getByRole( 'option', { name: 'test-image-large' } ).dblclick();
		await expect( pictures.nth( 1 ) ).toHaveAttribute( 'src', /test-image-large/ );
		await expect( pictures.nth( 0 ) ).toHaveAttribute( 'src', /canola/ );

		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect( page.getByRole( 'button', { name: 'Dismiss this notice' } ).first() ).toBeVisible();
		await expect( crops.getByText( 'after you save' ) ).toBeHidden();
		await page.reload();
		await expect( pictures.nth( 1 ) ).toHaveAttribute( 'src', /test-image-large/ );

		// The site has the same, and a phone loads only the other file.
		await page.goto( post.link );
		const shown = page.locator( '.wp-block-post-featured-image img' );
		await expect( shown.nth( 0 ) ).toHaveCSS( 'object-position', '20% 50%' );
		const getFile = () => shown.nth( 2 ).evaluate( ( image ) => image.currentSrc );
		await shown.nth( 2 ).scrollIntoViewIfNeeded();
		await expect.poll( getFile ).toContain( 'canola' );
		await page.setViewportSize( { width: 390, height: 800 } );
		await expect.poll( getFile ).toContain( 'test-image-large' );
		await expect( shown.nth( 2 ) ).toHaveCSS( 'aspect-ratio', '1 / 2' );
	} );

	test( 'lets a block and a size of the screen choose a crop', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Fields' } );
		await page.evaluate( ( id ) => window.wp.data.dispatch( 'core/editor' ).editPost( { featured_media: id } ), images[ 0 ].id );
		await editor.insertBlock( { name: 'core/post-featured-image', attributes: { aspectRatio: '3/2' } } );
		await editor.openDocumentSettingsSidebar();
		const picture = editor.canvas.locator( '[data-type="core/post-featured-image"] img' );
		await editor.selectBlocks( editor.canvas.locator( '[data-type="core/post-featured-image"]' ) );
		await page.getByRole( 'tab', { name: 'Styles' } ).click();
		const crop = page.getByRole( 'region', { name: 'Editor settings' } ).getByRole( 'combobox', { name: 'Crop' } );
		await crop.click();
		await page.getByRole( 'option', { name: 'Square cards' } ).click();
		await expect( picture ).toHaveCSS( 'aspect-ratio', '1 / 1' );

		await page.getByRole( 'button', { name: 'View', exact: true } ).click();
		await page.getByRole( 'menuitemcheckbox', { name: 'Responsive styles' } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Mobile' } ).click();
		await page.keyboard.press( 'Escape' );
		await crop.click();
		await page.getByRole( 'option', { name: 'Tall cards' } ).click();
		await expect( picture ).toHaveCSS( 'aspect-ratio', '1 / 2' );

		const [ { attributes } ] = await editor.getBlocks();
		expect( attributes ).toMatchObject( { crop: 'square', style: { '@mobile': { crop: 'tall' } } } );
		expect( attributes.aspectRatio ).toBeUndefined();
	} );
} );
