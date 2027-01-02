import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'Start page options', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin(
			'gutenberg-test-starter-page-patterns'
		);
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deactivatePlugin(
			'gutenberg-test-starter-page-patterns'
		);
	} );

	test( 'opens the pattern library at the page start patterns', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );

		const modal = page.getByRole( 'dialog', { name: 'Choose a pattern' } );
		await expect( modal ).toBeVisible();
		await expect(
			modal.getByRole( 'tab', { name: 'Pages' } )
		).toHaveAttribute( 'aria-selected', 'true' );

		// All page start patterns are shown; the post-only pattern is not.
		const getPattern = ( name: string ) =>
			modal.getByRole( 'option', { name, exact: true } );
		await expect( getPattern( 'About page' ) ).toBeVisible();
		await expect( getPattern( 'Services page' ) ).toBeVisible();
		await expect( getPattern( 'Plain page' ) ).toBeVisible();
		await expect( getPattern( 'Post call to action' ) ).toBeHidden();

		// Search filters the patterns.
		const searchBox = modal.getByRole( 'searchbox', {
			name: 'Search patterns',
		} );
		await searchBox.fill( 'Services page' );
		await expect( getPattern( 'Services page' ) ).toBeVisible();
		await expect( getPattern( 'About page' ) ).toBeHidden();

		// A message is displayed when the search matches no patterns.
		await searchBox.fill( 'qqqqqq' );
		await expect( modal.getByText( 'No results found.' ) ).toBeVisible();
		await searchBox.clear();

		// Choosing a pattern applies it to the page content.
		await modal.getByRole( 'option', { name: 'About page' } ).click();
		await expect( modal ).toBeHidden();
		await expect.poll( editor.getBlocks ).toMatchObject( [
			{ name: 'core/heading', attributes: { content: 'About us' } },
			{
				name: 'core/paragraph',
				attributes: { content: 'We build websites.' },
			},
		] );
	} );

	test( 'waits for the welcome guide to be dismissed before opening', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// Turn the guide on before the editor loads, as it is for a first-time
		// user. `createNewPost` only turns it on once the editor has loaded, by
		// which time the pattern modal may already be open. The guide then opens
		// as a second modal and dismisses the pattern modal for good.
		await requestUtils.setPreferences( 'core/edit-post', {
			welcomeGuide: true,
		} );
		await admin.createNewPost( {
			postType: 'page',
			showWelcomeGuide: true,
		} );

		const welcomeGuide = page.getByRole( 'dialog', {
			name: 'Welcome to the editor',
		} );
		// Include hidden dialogs: if the pattern modal opened on top of the
		// guide, the guide would hide it from the accessibility tree.
		const modal = page.getByRole( 'dialog', {
			name: 'Choose a pattern',
			includeHidden: true,
		} );

		await expect( welcomeGuide ).toBeVisible();

		// The pattern modal renders only once the patterns have loaded, so
		// load them before checking that it stays closed.
		await page.evaluate( () =>
			window.wp.data.resolveSelect( 'core' ).getBlockPatterns()
		);
		await expect( modal ).toBeHidden();

		await welcomeGuide.getByRole( 'button', { name: 'Close' } ).click();

		await expect( welcomeGuide ).toBeHidden();
		await expect( modal ).toBeVisible();
	} );

	test( 'only offers the start patterns matching the post type', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost();

		const modal = page.getByRole( 'dialog', { name: 'Choose a pattern' } );
		await expect( modal ).toBeVisible();

		const getPattern = ( name: string ) =>
			modal.getByRole( 'option', { name, exact: true } );
		await expect( getPattern( 'Post call to action' ) ).toBeVisible();
		await expect( getPattern( 'About page' ) ).toBeHidden();
		await expect( getPattern( 'Services page' ) ).toBeHidden();
		await expect( getPattern( 'Plain page' ) ).toBeHidden();
	} );
} );
