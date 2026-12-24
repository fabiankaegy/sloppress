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

	test( 'links to a live address', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'Bits' ),
			status: 'publish',
			content:
				'<!-- wp:paragraph -->\n<p>Home</p>\n<!-- /wp:paragraph -->',
		} );
		await admin.editPost( post.id );

		await editor.canvas
			.getByRole( 'document', { name: 'Block: Paragraph' } )
			.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Shift+Home' );
		await page.keyboard.press( 'ControlOrMeta+k' );
		await page
			.getByRole( 'combobox', { name: 'Search or type URL' } )
			.fill( 'site address' );
		await page.getByRole( 'option', { name: /^Site address/ } ).click();
		await expect(
			page
				.getByRole( 'group', { name: 'Manage link' } )
				.getByRole( 'link', { name: /^Site address/ } )
		).toBeVisible();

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
			page
				.getByRole( 'paragraph' )
				.getByRole( 'link', { name: 'Home', exact: true } )
		).toHaveAttribute( 'href', new URL( '/', post.link ).href );
	} );

	test( 'keeps a relative date current on an open page', async ( {
		page,
		postFactory,
	} ) => {
		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'Bits' ),
			status: 'publish',
			content:
				'<!-- wp:paragraph -->\n<p>Published <data class="wp-bit" value="core/post-data" data-field="date" data-format="human-diff">today</data>.</p>\n<!-- /wp:paragraph -->',
		} );
		await page.addInitScript( () => {
			const getTime = Date.now;
			window.elapsed = 0;
			Date.now = () => getTime() + window.elapsed;
		} );
		await page.goto( post.link );
		await expect(
			page.getByText( /^Published \d+ seconds? ago\.$/ )
		).toBeVisible();

		await page.evaluate( () => {
			window.elapsed = 3 * 60 * 60 * 1000;
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		await expect(
			page.getByText( 'Published 3 hours ago.', { exact: true } )
		).toBeVisible();
	} );
} );
