/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const PHONE = { width: 390, height: 844 };
const DESKTOP = { width: 1440, height: 900 };

test.describe( 'The settings sidebar of the editor', () => {
	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'should be the same on desktop after someone used a phone', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
		} );
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		const settings = page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Settings', exact: true } );
		const post = sidebar.getByRole( 'tab', { name: 'Post' } );

		await page.setViewportSize( DESKTOP );
		await admin.editPost( id );
		await editor.openDocumentSettingsSidebar();
		await settings.click();
		await expect( post ).toBeHidden();

		// A sidebar that is closed on desktop stays closed there when someone opens it on a phone.
		await page.setViewportSize( PHONE );
		await admin.editPost( id );
		await settings.click();
		await expect( post ).toBeVisible();
		await page.setViewportSize( DESKTOP );
		await admin.editPost( id );
		await expect( settings ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( post ).toBeHidden();

		// The other way around. This comes last, because the choice is there for the tests after this one.
		await settings.click();
		await expect( post ).toBeVisible();
		await page.setViewportSize( PHONE );
		await admin.editPost( id );
		await expect( settings ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( post ).toBeHidden();
		await settings.click();
		await expect( post ).toBeVisible();
		await sidebar.getByRole( 'button', { name: 'Close Settings' } ).click();
		await expect( post ).toBeHidden();
		await page.setViewportSize( DESKTOP );
		await admin.editPost( id );
		await expect( settings ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( post ).toBeVisible();
	} );
} );
