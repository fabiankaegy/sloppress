/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const getTopBar = ( page ) =>
	page.getByRole( 'region', { name: 'Editor top bar' } );

test.describe( 'The document in the header of the editor', () => {
	test.beforeEach( async ( { page, requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await page.setViewportSize( { width: 1440, height: 900 } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllPages();
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test( 'should have the actions of the post', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'publish',
		} );
		await admin.editPost( id );
		const topBar = getTopBar( page );
		await expect( topBar.getByRole( 'heading', { level: 1 } ) ).toHaveText(
			'Harbour· Post'
		);

		await topBar.getByRole( 'button', { name: 'Document menu' } ).click();
		await expect(
			page.getByRole( 'menuitem', { name: 'View', exact: true } )
		).toBeVisible();
		await page.getByRole( 'menuitem', { name: 'Rename' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Rename' } );
		await dialog.getByRole( 'textbox', { name: 'Name' } ).fill( 'Pier' );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( topBar.getByRole( 'heading', { level: 1 } ) ).toHaveText(
			'Pier· Post'
		);

		await topBar.getByRole( 'button', { name: 'Document menu' } ).click();
		await page.getByRole( 'menuitem', { name: 'Trash' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Trash' } )
			.click();
		await expect( page ).toHaveURL( /edit\.php/ );
	} );

	test( 'should open another page', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const [ first, second ] = await Promise.all( [
			requestUtils.createPost( { title: 'Harbour', status: 'publish' } ),
			requestUtils.createPage( { title: 'Lighthouse', status: 'draft' } ),
		] );
		await admin.editPost( first.id );
		const button = getTopBar( page ).getByRole( 'button', {
			name: 'Harbour',
		} );
		await button.click();
		const switcher = page.getByRole( 'dialog', {
			name: 'Open another page',
		} );
		const recent = switcher.getByRole( 'list', {
			name: 'Recently edited',
		} );
		await expect(
			recent.getByRole( 'link', { name: 'Lighthouse' } )
		).toBeVisible();
		await expect(
			recent.getByRole( 'link', { name: 'Harbour' } )
		).toBeHidden();

		await page.keyboard.press( 'Escape' );
		await expect( switcher ).toBeHidden();
		await expect( button ).toBeFocused();

		await button.press( 'Enter' );
		await expect( switcher.getByRole( 'searchbox' ) ).toBeFocused();
		await page.keyboard.type( 'light' );
		await expect( recent ).toBeHidden();
		await expect( switcher.getByRole( 'link' ) ).toHaveCount( 1 );
		await page.keyboard.press( 'ArrowDown' );
		await expect(
			switcher.getByRole( 'link', { name: 'Lighthouse' } )
		).toBeFocused();
		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL(
			new RegExp( `post\\.php\\?post=${ second.id }&action=edit` )
		);
		await expect(
			getTopBar( page ).getByRole( 'heading', { level: 1 } )
		).toHaveText( 'Lighthouse· Page' );
	} );

	test( 'should show the path to a template and to what is in it', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'publish',
		} );
		await admin.editPost( id );
		await editor.setPreferences( 'core/edit-post', {
			welcomeGuideTemplate: false,
		} );
		const topBar = getTopBar( page );
		const heading = topBar.getByRole( 'heading', { level: 1 } );
		await topBar.getByRole( 'button', { name: 'Harbour' } ).click();
		const templates = page.getByRole( 'list', { name: 'Templates' } );
		// The one of the post is the first.
		await expect( templates.getByRole( 'listitem' ).first() ).toContainText(
			'Used here'
		);
		await templates.getByRole( 'button', { name: 'Page: 404' } ).click();
		await expect( heading ).toContainText( '404' );

		// Another template replaces it, because it is not inside of it.
		await heading.click();
		await page
			.getByRole( 'list', { name: 'Templates' } )
			.getByRole( 'button', { name: 'Index' } )
			.click();
		await expect( heading ).toContainText( 'Index' );
		await expect(
			topBar.getByRole( 'button', { name: /^Back to/ } )
		).toHaveText( [ 'Harbour' ] );

		await page.evaluate( () =>
			window.wp.data
				.select( 'core/editor' )
				.getEditorSettings()
				.onNavigateToEntityRecord( {
					postId: 'twentytwentyfive//header',
					postType: 'wp_template_part',
				} )
		);
		await expect( heading ).toContainText( 'Header' );
		const parents = topBar.getByRole( 'button', { name: /^Back to/ } );
		await expect( parents ).toHaveText( [ 'Harbour', 'Index' ] );
		await parents.first().click();
		await expect( heading ).toHaveText( 'Harbour· Post' );
		await expect( parents ).toHaveCount( 0 );
	} );

	test( 'should leave a message after publishing, and no panel', async ( {
		admin,
		context,
		editor,
		page,
	} ) => {
		await context.grantPermissions( [
			'clipboard-read',
			'clipboard-write',
		] );
		await admin.createNewPost( { title: 'Harbour' } );
		await editor.publishPost();
		await expect(
			page.getByRole( 'button', { name: 'Close panel' } )
		).toBeHidden();
		const message = page
			.getByTestId( 'snackbar' )
			.filter( { hasText: 'published' } );
		const link = message.getByRole( 'link', { name: 'View Post' } );
		const address = await link.getAttribute( 'href' );
		await message.getByRole( 'button', { name: 'Copy address' } ).click();
		await expect(
			page.getByTestId( 'snackbar' ).filter( { hasText: 'Copied' } )
		).toBeVisible();
		expect(
			await page.evaluate( () => navigator.clipboard.readText() )
		).toBe( address );
	} );
} );
