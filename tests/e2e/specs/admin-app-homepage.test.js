/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';

// The other tests are for the classic screens.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'The homepage in the list of pages', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.updateSiteSettings( { show_on_front: 'posts' } );
		await requestUtils.deleteAllPages();
		for ( const title of [ 'About', 'Welcome' ] ) {
			await requestUtils.createPage( { title, status: 'publish' } );
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.updateSiteSettings( {
			show_on_front: 'posts',
			page_on_front: 0,
			page_for_posts: 0,
		} );
		await requestUtils.deleteAllPages();
	} );

	test( 'is the first row, and has its settings', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage(
			'edit.php',
			'post_type=page&posts_list=app'
		);
		const titles = page.locator(
			'#wp-admin-app tbody .admin-post-list__title'
		);
		const first = page.locator( '#wp-admin-app tbody tr' ).first();
		const choose = async ( name ) => {
			await first.hover();
			await first.getByRole( 'button', { name: 'Actions' } ).click();
			await page.getByRole( 'menuitem', { name } ).click();
		};
		const dialog = page.getByRole( 'dialog' );
		await expect( titles ).toHaveText( [
			'HomepageLatest posts',
			'About',
			'Welcome',
		] );
		// Nothing can be done with it and other pages at once.
		await expect( first.getByRole( 'checkbox' ) ).toBeDisabled();

		// The focus is at the first choice, and comes back to the row.
		await choose( 'Homepage settings…' );
		await expect(
			dialog.getByRole( 'radio', { name: 'Your latest posts' } )
		).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await expect(
			first.getByRole( 'button', { name: 'Actions' } )
		).toBeFocused();

		await choose( 'Homepage settings…' );
		await dialog.getByRole( 'radio', { name: 'A page' } ).click();
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toContainText(
			'Choose the page that visitors see first.'
		);
		await dialog
			.getByRole( 'combobox', { name: 'Homepage' } )
			.fill( 'welc' );
		await dialog.getByRole( 'option', { name: 'Welcome' } ).click();
		await dialog
			.getByRole( 'combobox', { name: 'Posts page' } )
			.fill( 'Blog' );
		await dialog
			.getByRole( 'option', { name: 'Create the page “Blog”' } )
			.click();
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toBeHidden();
		await expect( titles ).toHaveText( [
			'WelcomeHomepage',
			'BlogPosts page',
			'About',
		] );

		// The trash says what happens, and Undo brings all of it back.
		await choose( 'Move to trash' );
		await expect( dialog ).toHaveAccessibleName(
			'Move “Welcome” to the trash?'
		);
		await expect( dialog ).toContainText( 'This is your homepage.' );
		await dialog.getByRole( 'button', { name: 'Move to trash' } ).click();
		await expect( titles.first() ).toHaveText( 'HomepageLatest posts' );
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( titles.first() ).toHaveText( 'WelcomeHomepage' );
		// The list shows it before the server is done. Without waiting, the last
		// write can come after the ones of `afterAll()`, and the next test then has
		// a site whose homepage is a page that nobody chose.
		await expect
			.poll( async () => {
				const settings = await requestUtils.getSiteSettings();
				return (
					settings.show_on_front === 'page' && settings.page_on_front > 0
				);
			} )
			.toBe( true );
	} );
} );
