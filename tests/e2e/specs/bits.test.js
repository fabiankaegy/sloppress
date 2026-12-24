/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Bits', () => {
	test( 'inserts a live value into a sentence and renders it', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const title = postFactory.uniqueTitle( 'Bits' );
		const post = await postFactory.create( {
			title,
			status: 'publish',
			content:
				'<!-- wp:paragraph -->\n<p>You read</p>\n<!-- /wp:paragraph -->',
		} );
		await admin.editPost( post.id );

		const paragraph = editor.canvas.getByRole( 'document', {
			name: 'Block: Paragraph',
		} );
		await paragraph.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' //title' );
		await page.getByRole( 'option', { name: /^Title/ } ).click();
		await page.keyboard.type( ' now' );
		await expect( paragraph ).toContainText( `You read ${ title } now` );

		// The value follows changes that are not saved.
		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( `${ title } 2` );
		await expect( paragraph ).toContainText( `You read ${ title } 2 now` );

		// A second click on a bit keeps it selected, with its settings open.
		const bit = paragraph.locator( '.wp-bit' );
		const convert = page.getByRole( 'button', { name: 'Convert to text' } );
		await bit.click();
		await expect( convert ).toBeVisible();
		await bit.click();
		await expect( convert ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( convert ).toBeHidden();

		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).filter( {
				hasText: 'Post updated',
			} )
		).toBeVisible();

		await page.goto( post.link );
		await expect(
			page.getByText( `You read ${ title } 2 now` )
		).toBeVisible();
		await expect( page.locator( 'data.wp-bit' ) ).toHaveCount( 0 );
	} );
} );
