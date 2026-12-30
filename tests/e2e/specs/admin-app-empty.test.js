/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Lists of the admin app without items', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'say how to start, and have a way back from a search', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		const app = page.locator( '#wp-admin-app' );
		const search = app.getByRole( 'searchbox' );
		await expect(
			app.getByRole( 'heading', { name: 'No posts found' } )
		).toBeVisible();
		await expect( search ).toBeHidden();
		// One is in the header, and one below the message.
		await expect(
			app.getByRole( 'link', { name: 'Add post' } )
		).toHaveCount( 2 );

		await requestUtils.createPost( { title: 'Tea', status: 'publish' } );
		await page.reload();
		await expect( app.getByRole( 'link', { name: 'Tea' } ) ).toBeVisible();
		// There is nothing to filter yet.
		await expect(
			app.getByRole( 'button', { name: 'Add filter' } )
		).toBeHidden();

		await search.fill( 'coffee' );
		await expect(
			app.getByText( 'Nothing matches “coffee”.' )
		).toBeVisible();
		await expect( page.locator( '#a11y-speak-polite' ) ).toContainText(
			'No posts found'
		);

		await app
			.getByRole( 'button', { name: 'Clear search', exact: true } )
			// The first one is the icon in the field.
			.last()
			.click();
		await expect( app.getByRole( 'link', { name: 'Tea' } ) ).toBeVisible();
		await expect( search ).toBeFocused();
		await expect( page ).not.toHaveURL( /s=coffee/ );
	} );

	test( 'keep the link of WordPress to the plugin directory', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'plugins.php', 's=coffee-machine' );
		const app = page.locator( '#wp-admin-app' );
		await expect(
			app.getByRole( 'heading', { name: /^No plugins found/ } )
		).toBeVisible();
		await expect(
			app.getByRole( 'link', { name: /WordPress Plugin Directory/ } )
		).toHaveAttribute( 'href', /plugin-install\.php\?.*s=coffee-machine/ );
	} );
} );
