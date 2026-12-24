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

	test( 'moves all that match to the trash, from the last page, and takes it back', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// More than the server gets at once.
		await requestUtils.batchRest(
			Array.from( { length: 52 }, ( _, index ) => ( {
				method: 'POST',
				path: '/wp/v2/posts',
				body: { title: `Biscuit ${ index }`, status: 'private' },
			} ) )
		);
		const getCount = async ( status ) =>
			(
				await requestUtils.rest( {
					path: '/wp/v2/posts',
					params: { status, search: 'Biscuit', per_page: 100 },
				} )
			).length;
		await admin.visitAdminPage(
			'edit.php',
			'posts_list=app&s=Biscuit&paged=3'
		);
		await page.evaluate( () => ( window.isSamePage = true ) );
		const list = page.locator( '#wp-admin-app' );
		const snackbar = ( text ) =>
			page.getByTestId( 'snackbar' ).filter( { hasText: text } );

		await list.locator( 'tbody' ).getByRole( 'checkbox' ).first().click();
		await list.getByRole( 'button', { name: '1 item selected' } ).click();
		await page
			.getByRole( 'menuitem', { name: 'Select all 52 items' } )
			.click();
		await expect(
			list.getByRole( 'button', { name: '52 items selected' } )
		).toBeVisible();

		await list.getByRole( 'button', { name: 'Trash', exact: true } ).click();
		const dialog = page.getByRole( 'dialog' );
		await expect( dialog ).toContainText( 'move 52 items to the trash?' );
		await expect( dialog ).toContainText( 'on all pages' );
		await dialog.getByRole( 'button', { name: 'Trash' } ).click();
		await expect(
			snackbar( '52 items moved to the trash.' )
		).toBeVisible( { timeout: 20_000 } );
		expect( await getCount( 'trash' ) ).toBe( 52 );

		await snackbar( 'moved to the trash' )
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect( snackbar( '52 items restored' ) ).toBeVisible( {
			timeout: 20_000,
		} );
		expect( await getCount( 'private' ) ).toBe( 52 );
		await expect( list.getByRole( 'row' ).nth( 1 ) ).toContainText(
			'Biscuit'
		);
		expect( await page.evaluate( () => window.isSamePage ) ).toBe( true );
	} );
} );
