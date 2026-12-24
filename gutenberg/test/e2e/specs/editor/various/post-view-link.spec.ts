import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'Post view link (@firefox, @webkit)', () => {
	let postId: number;
	let postLink: string;

	test.beforeAll( async ( { requestUtils } ) => {
		const post = await requestUtils.createPost( {
			title: 'Named window',
			status: 'publish',
			date_gmt: new Date().toISOString(),
		} );
		postId = post.id;
		postLink = post.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	// See https://github.com/WordPress/gutenberg/issues/28479.
	test( 'reuses one tab for the post, from every link to it', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.editPost( postId );

		const view = async () => {
			await page
				.getByRole( 'region', { name: 'Editor top bar' } )
				.getByRole( 'button', { name: 'Document menu' } )
				.click();
			await page
				.getByRole( 'menuitem', { name: 'View', exact: true } )
				.click();
		};

		const [ viewTab ] = await Promise.all( [
			page.context().waitForEvent( 'page' ),
			view(),
		] );
		await viewTab.waitForLoadState();

		// Waiting for this navigation fails if another tab opened instead.
		await Promise.all( [
			viewTab.waitForEvent( 'domcontentloaded' ),
			view(),
		] );
		expect( page.context().pages() ).toHaveLength( 2 );
		await expect( viewTab ).toHaveURL( postLink );

		// The permalink in the sidebar comes from another copy of the helper,
		// in `@wordpress/core-fields`, and has to name the same window.
		await editor.openDocumentSettingsSidebar();
		await page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'button', { name: 'Edit Slug' } )
			.click();

		await Promise.all( [
			viewTab.waitForEvent( 'domcontentloaded' ),
			page
				.locator( '.components-popover' )
				.getByRole( 'link', { name: postLink } )
				.click(),
		] );
		expect( page.context().pages() ).toHaveLength( 2 );
		await expect( viewTab ).toHaveURL( postLink );
	} );
} );
