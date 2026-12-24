/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Registered inspector controls', () => {
	const assets = join( __dirname, '../assets' );

	test( 'should add a control to the Filters panel of the Query Loop', async ( {
		admin,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await muPlugin.write(
			'query-featured-image.php',
			await readFile( join( assets, 'query-featured-image.php' ), 'utf8' )
		);

		const search = `inspector${ Date.now() }`;
		const media = await requestUtils.uploadMedia(
			join( assets, 'test-image.jpg' )
		);
		await requestUtils.createPost( {
			title: `${ search } with image`,
			status: 'publish',
			featured_media: media.id,
		} );
		await requestUtils.createPost( {
			title: `${ search } without image`,
			status: 'publish',
		} );

		await admin.createNewPost( { title: 'Query Loop' } );
		await editor.insertBlock( {
			name: 'core/query',
			attributes: {
				query: { inherit: false, postType: 'post', perPage: 10, search },
			},
			innerBlocks: [
				{
					name: 'core/post-template',
					innerBlocks: [ { name: 'core/post-title' } ],
				},
			],
		} );
		await editor.selectBlocks(
			editor.canvas.locator( '[data-type="core/query"]' )
		);
		await editor.openDocumentSettingsSidebar();

		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		const options = settings.getByRole( 'button', {
			name: 'Filters options',
		} );
		const toggle = settings.getByRole( 'checkbox', {
			name: 'Only posts with a featured image',
		} );
		// The editor shows a preview next to the hidden blocks of the active post.
		const withImage = editor.canvas
			.getByText( `${ search } with image` )
			.filter( { visible: true } );
		const withoutImage = editor.canvas
			.getByText( `${ search } without image` )
			.filter( { visible: true } );

		await test.step( 'show the control from the menu of the panel', async () => {
			await expect( withImage ).toBeVisible();
			await expect( withoutImage ).toBeVisible();
			await expect( options ).toHaveCount( 1 );
			await expect( toggle ).toBeHidden();
			await options.click();
			await page
				.getByRole( 'menuitemcheckbox', { name: 'Featured image' } )
				.click();
			await page.keyboard.press( 'Escape' );
			await expect( toggle ).toBeVisible();
		} );

		await test.step( 'filter the preview', async () => {
			await toggle.check();
			await expect( withoutImage ).toBeHidden();
			await expect( withImage ).toBeVisible();
		} );

		await test.step( 'reset it with the filters of the block, in one undo step', async () => {
			await options.click();
			await page.getByRole( 'menuitem', { name: 'Reset all' } ).click();
			await page.keyboard.press( 'Escape' );
			await expect( toggle ).toBeHidden();

			const getQuery = async () =>
				( await editor.getBlocks() )[ 0 ].attributes.query;
			expect( await getQuery() ).toMatchObject( { search: '' } );
			expect( ( await getQuery() ).hasFeaturedImage ).toBeUndefined();

			await page
				.getByRole( 'region', { name: 'Editor top bar' } )
				.getByRole( 'button', { name: 'Undo' } )
				.click();
			expect( await getQuery() ).toMatchObject( {
				search,
				hasFeaturedImage: true,
			} );
		} );

		await test.step( 'leave other blocks alone', async () => {
			await editor.insertBlock( { name: 'core/latest-posts' } );
			await expect( toggle ).toBeHidden();
		} );

		await test.step( 'filter the posts on the site', async () => {
			const postId = await editor.publishPost();
			await page.goto( `/?p=${ postId }` );
			const query = page.locator( '.wp-block-query' );
			await expect( query.getByText( `${ search } with image` ) ).toBeVisible();
			await expect(
				query.getByText( `${ search } without image` )
			).toBeHidden();
		} );
	} );
} );
