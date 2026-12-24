/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const asset = ( name ) => join( __dirname, '../assets', name );

test.describe( 'Data that a plugin generates for an image', () => {
	test( 'should follow the image', async ( {
		admin,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		const getDetails = async ( id ) =>
			( await requestUtils.rest( { path: `/wp/v2/media/${ id }` } ) )
				.media_details;

		// Uploaded before the plugin was there.
		const { id } = await requestUtils.uploadMedia(
			asset( 'test-image.jpg' )
		);
		expect( ( await getDetails( id ) ).placeholder_color ).toBeUndefined();
		await muPlugin.write(
			'placeholder-color.php',
			await readFile( asset( 'placeholder-color.php' ), 'utf8' )
		);

		// The server creates what is missing, which is only the color.
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/media/${ id }/post-process`,
			data: { action: 'create-image-subsizes' },
		} );
		const original = await getDetails( id );
		expect( original.placeholder_color ).toMatch( /^#[0-9a-f]{6}$/ );

		// Cropping the image generates the color again.
		await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
		await page.getByRole( 'button', { name: 'Edit Image' } ).click();
		await page.getByRole( 'button', { name: 'Crop' } ).first().click();
		await page
			.getByRole( 'spinbutton', { name: 'selection width' } )
			.fill( '20' );
		await page
			.getByRole( 'spinbutton', { name: 'selection height' } )
			.fill( '20' );
		await page.getByRole( 'button', { name: 'Apply Crop' } ).click();
		await page.getByRole( 'button', { name: 'Save Edits' } ).click();
		await expect
			.poll( async () => ( await getDetails( id ) ).file )
			.not.toBe( original.file );
		const edited = await getDetails( id );
		expect( edited.placeholder_color ).not.toBe(
			original.placeholder_color
		);

		// A post shows it behind the image.
		const post = await requestUtils.createPost( {
			title: 'With an image',
			status: 'publish',
			featured_media: id,
		} );
		await page.goto( post.link );
		await expect(
			page.locator( 'img.wp-post-image' ).first()
		).toHaveAttribute(
			'style',
			new RegExp( `background-color:${ edited.placeholder_color };` )
		);
	} );
} );
