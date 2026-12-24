/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';

// The other tests are for the classic screens.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'Selecting in the lists of the admin app', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		for ( const title of [ 'Tea', 'Milk', 'Cake' ] ) {
			await requestUtils.createPost( { title, status: 'publish' } );
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'works with a click anywhere, and opens nothing until it ends', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php', 'posts_list=app' );
		const url = page.url();
		const list = page.locator( '#wp-admin-app' );
		const row = ( title ) =>
			list.getByRole( 'row' ).filter( { hasText: title } );
		const checkbox = ( title ) => row( title ).getByRole( 'checkbox' );
		const link = ( title ) =>
			row( title ).getByRole( 'link', { name: title } );
		const getTops = () =>
			list
				.locator( 'tbody tr' )
				.evaluateAll( ( rows ) =>
					rows.map( ( { offsetTop, offsetHeight } ) => [
						offsetTop,
						offsetHeight,
					] )
				);
		const tops = await getTops();

		await checkbox( 'Tea' ).click();
		await expect(
			list.getByRole( 'button', { name: '1 item selected' } )
		).toBeVisible();
		expect( await getTops() ).toEqual( tops );

		await link( 'Milk' ).click();
		await expect( checkbox( 'Milk' ) ).toBeChecked();
		await expect( checkbox( 'Milk' ) ).toBeFocused();
		await expect(
			list.getByRole( 'button', { name: '2 items selected' } )
		).toBeVisible();
		expect( page.url() ).toBe( url );

		await page.keyboard.press( 'Escape' );
		await expect( checkbox( 'Tea' ) ).not.toBeChecked();
		await expect( checkbox( 'Milk' ) ).not.toBeChecked();

		await link( 'Milk' ).click();
		await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );
	} );
} );
