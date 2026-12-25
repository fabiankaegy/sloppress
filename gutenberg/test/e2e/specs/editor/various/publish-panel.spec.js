const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Adds something of a plugin to the panel after publishing. Without that, it closes.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
const addPostPublishPanel = ( page ) =>
	page.evaluate( () => {
		const { editor, element, plugins } = window.wp;
		plugins.registerPlugin( 'test-post-publish', {
			render: () =>
				element.createElement(
					editor.PluginPostPublishPanel,
					null,
					'Share it'
				),
		} );
	} );

test.describe( 'Post publish panel', () => {
	test.beforeEach( async ( { admin } ) => {
		await admin.createNewPost();
	} );

	test( 'should move focus back to the Publish panel toggle button when canceling', async ( {
		editor,
		page,
	} ) => {
		// Add a paragraph block.
		await editor.insertBlock( {
			name: 'core/paragraph',
			attributes: { content: 'Dummy text' },
		} );

		// Find and click the Publish panel toggle button.
		const publishPanelToggleButton = page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Publish', exact: true } );
		await publishPanelToggleButton.click();

		// Click the Cancel button.
		const cancelButton = page
			.getByRole( 'region', { name: 'Editor publish' } )
			.getByRole( 'button', { name: 'Cancel' } );
		await expect( cancelButton ).toBeEnabled();
		await cancelButton.click();

		// Wait for the close transition before checking focus return.
		await expect( publishPanelToggleButton ).toHaveAttribute(
			'aria-expanded',
			'false'
		);

		await expect( publishPanelToggleButton ).toBeFocused();
	} );

	test( 'should move focus back to the Publish panel toggle button after publishing', async ( {
		editor,
		page,
	} ) => {
		// Insert a paragraph block.
		await editor.insertBlock( {
			name: 'core/paragraph',
			attributes: { content: 'Dummy text' },
		} );

		await editor.publishPost();

		// The panel closes on its own. A message has what it showed.
		await expect(
			page
				.getByTestId( 'snackbar' )
				.getByRole( 'link', { name: 'View Post' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Close panel' } )
		).toBeHidden();

		// Test focus is moved back to the Publish panel toggle button.
		await expect(
			page
				.getByRole( 'region', { name: 'Editor top bar' } )
				.getByRole( 'button', { name: 'Save' } )
		).toBeFocused();
	} );

	test( 'should move focus to the cancel button in the panel', async ( {
		editor,
		page,
	} ) => {
		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( 'Test Post' );
		await page
			.getByRole( 'region', 'Editor top bar' )
			.getByRole( 'button', { name: 'Publish', exact: true } )
			.click();

		await expect(
			page
				.getByRole( 'region', { name: 'Editor publish' } )
				.locator( ':focus' )
		).toHaveText( 'Cancel' );
	} );

	test( 'should focus on the link to the post after publishing when a plugin uses the panel', async ( {
		editor,
		page,
	} ) => {
		await addPostPublishPanel( page );
		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( 'Test Post' );
		await editor.publishPost();

		await expect(
			page
				.getByRole( 'region', { name: 'Editor publish' } )
				.locator( ':focus' )
		).toContainText( 'Test Post' );
	} );

	test( 'should retain focus within the panel', async ( {
		editor,
		page,
		pageUtils,
	} ) => {
		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( 'Test Post' );
		await page
			.getByRole( 'region', 'Editor top bar' )
			.getByRole( 'button', { name: 'Publish', exact: true } )
			.click();
		await pageUtils.pressKeys( 'shift+Tab' );

		await expect(
			page.getByRole( 'checkbox', {
				name: 'Always show pre-publish checks.',
			} )
		).toBeFocused();
	} );

	test( 'should auto-collapse the publish panel after publishing when the user makes an edit', async ( {
		editor,
		page,
	} ) => {
		await addPostPublishPanel( page );
		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( 'Test Post' );
		await editor.publishPost();

		const prePublishChecksToggle = page.getByRole( 'checkbox', {
			name: 'Always show pre-publish checks.',
		} );
		await expect( prePublishChecksToggle ).toBeVisible();

		// Make an edit after publishing.
		await editor.insertBlock( {
			name: 'core/paragraph',
			attributes: { content: 'Edit after publish' },
		} );

		await expect( prePublishChecksToggle ).toBeHidden();
	} );
} );
