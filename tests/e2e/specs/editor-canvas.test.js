/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { cleanUp, compareCanvas, createPosts } from '../utils/editor-canvas';

// A block theme, and a classic theme. More are in `editor-canvas-themes.test.js`, so that CI can run both files at the same
// time. Each theme needs something in the canvas that the others do not.
test.describe( 'The canvas of the editor from the server', () => {
	let posts;

	test.beforeAll( async ( { requestUtils } ) => {
		posts = await createPosts( requestUtils );
	} );

	test.afterAll( ( { requestUtils } ) => cleanUp( requestUtils ) );

	for ( const theme of [ 'twentytwentyfive', 'twentytwenty' ] ) {
		test( `has everything in the same place as the editor in ${ theme }`, ( {
			admin,
			context,
			page,
			requestUtils,
		} ) =>
			compareCanvas(
				{ admin, context, page, requestUtils },
				theme,
				posts
			) );
	}

	test( 'has no scripts, and another page can read it', async ( {
		page,
	} ) => {
		const response = await page.goto(
			`/wp-admin/post.php?post=${ posts[ 0 ].id }&action=canvas`
		);
		const headers = response.headers();

		expect( headers[ 'content-security-policy' ] ).toBe(
			"script-src 'none'; frame-ancestors 'self'"
		);
		expect( headers ).not.toHaveProperty( 'document-isolation-policy' );
	} );

	test( 'does not lock the post', async ( { page, requestUtils } ) => {
		const { id } = await requestUtils.createPost( {
			title: 'Nobody edits this',
			status: 'draft',
		} );
		await page.goto( `/wp-admin/post.php?post=${ id }&action=canvas` );
		await page.goto( '/wp-admin/edit.php?admin_app=off' );

		await expect( page.locator( `#post-${ id }` ) ).toBeVisible();
		await expect( page.locator( `#post-${ id }` ) ).not.toHaveClass(
			/wp-locked/
		);
	} );
} );
