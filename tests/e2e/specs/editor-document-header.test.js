/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const getTopBar = ( page ) =>
	page.getByRole( 'region', { name: 'Editor top bar' } );

const getPalette = ( page ) =>
	page.getByRole( 'dialog', { name: 'Command palette' } );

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

	test( 'should have space for the name on a phone', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPost( {
			title: 'A house by the sea',
			status: 'draft',
		} );
		await admin.editPost( id );
		await page.setViewportSize( { width: 390, height: 800 } );
		const topBar = getTopBar( page );
		const field = topBar.locator( '.editor-document-field' );
		await expect
			.poll( async () => ( await field.boundingBox() ).width )
			.toBeGreaterThan( 120 );

		// What the name takes the place of.
		await topBar.getByRole( 'button', { name: 'Options' } ).click();
		await expect(
			page.getByRole( 'menuitem', { name: 'Preview' } )
		).toBeVisible();
		await page
			.getByRole( 'menuitem', { name: 'Document Overview' } )
			.click();
		await expect(
			page.getByRole( 'region', { name: 'Document Overview' } )
		).toBeVisible();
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
		const actions = page.getByRole( 'group', { name: 'Harbour' } );
		await topBar.getByRole( 'button', { name: 'Harbour Post' } ).click();
		await expect( actions.getByRole( 'option' ) ).toHaveText( [
			'View',
			'Copy link',
			'Rename',
			'Trash',
		] );
		await actions.getByRole( 'option', { name: 'Rename' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Rename' } );
		await dialog.getByRole( 'textbox', { name: 'Name' } ).fill( 'Pier' );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();

		await topBar.getByRole( 'button', { name: 'Pier Post' } ).click();
		await page.getByRole( 'option', { name: 'Trash' } ).click();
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
			name: 'Harbour Post',
		} );
		await button.click();
		await expect( getPalette( page ) ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( getPalette( page ) ).toBeHidden();
		await expect( button ).toBeFocused();

		await button.press( 'Enter' );
		await expect(
			getPalette( page ).getByRole( 'combobox' )
		).toBeFocused();
		await page.keyboard.type( 'lighth' );
		await expect(
			page.getByRole( 'option', { name: 'Lighthouse' } )
		).toHaveAttribute( 'aria-selected', 'true' );
		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL(
			new RegExp( `post\\.php\\?post=${ second.id }&action=edit` )
		);
		await expect(
			getTopBar( page ).getByRole( 'button', { name: 'Lighthouse Page' } )
			// The page loads, with all of the editor.
		).toBeVisible( { timeout: 20_000 } );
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
		const parents = topBar.getByRole( 'button', { name: /^Back to/ } );
		const used = page.getByRole( 'group', { name: 'Used on this page' } );
		await heading.click();
		await used.getByRole( 'option', { name: /Template$/ } ).click();
		await expect( heading ).toContainText( 'Template' );
		await expect( parents ).toHaveText( [ 'Harbour' ] );

		await heading.click();
		await used.getByRole( 'option', { name: /^Header/ } ).click();
		await expect( heading ).toContainText( 'Header' );
		await expect( parents ).toHaveText( [ 'Harbour', /./ ] );
		// The focus stays on the name, so that people hear what is open.
		await expect(
			topBar.getByRole( 'button', { name: 'Header', exact: true } )
		).toBeFocused();

		// The first row is the way back.
		await page.keyboard.press( 'ControlOrMeta+k' );
		const first = getPalette( page ).getByRole( 'option' ).first();
		await expect( first ).toHaveText( /^Back to/ );
		await expect( first ).toHaveAttribute( 'aria-selected', 'true' );
		await page.keyboard.press( 'Enter' );
		await expect( parents ).toHaveText( [ 'Harbour' ] );
		await parents.click();
		await expect( heading ).toHaveText( 'HarbourPost' );
		await expect( parents ).toHaveCount( 0 );
	} );

	test( 'should keep the actions of the post while a block is selected', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Harbour' } );
		await editor.insertBlock( {
			name: 'core/paragraph',
			attributes: { content: 'Boats' },
		} );
		await page.keyboard.press( 'ControlOrMeta+k' );
		await expect(
			page
				.getByRole( 'group', { name: 'Harbour' } )
				.getByRole( 'option', { name: 'Rename' } )
		).toBeVisible();
		await expect(
			page
				.getByRole( 'group', { name: 'Selected block' } )
				.getByRole( 'option', { name: 'Duplicate' } )
		).toBeVisible();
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
		await message.getByRole( 'button', { name: 'Copy link' } ).click();
		await expect(
			page.getByTestId( 'snackbar' ).filter( { hasText: 'Copied' } )
		).toBeVisible();
		expect(
			await page.evaluate( () => navigator.clipboard.readText() )
		).toBe( address );
	} );
} );
