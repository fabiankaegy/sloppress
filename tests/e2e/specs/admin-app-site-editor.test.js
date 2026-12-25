/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { useBlockTheme } from '../fixtures/block-theme';
import { signIn } from '../fixtures/user';

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Screens instead of the Site Editor', () => {
	test( 'has every part in the menu, and leads old addresses there', async ( {
		admin,
		editor,
		muPlugin,
		page,
	} ) => {
		await useBlockTheme( page, muPlugin );
		await admin.visitAdminPage( 'site-editor.php' );
		await expect( page ).toHaveURL( /themes\.php\?page=templates$/ );
		const menu = page.locator( '#menu-appearance .wp-submenu a' );
		await expect( menu.filter( { hasText: /^Editor$/ } ) ).toHaveCount( 0 );
		for ( const name of [
			'Styles',
			'Templates',
			'Patterns',
			'Navigation',
			'Fonts',
		] ) {
			await expect(
				menu.filter( { hasText: new RegExp( `^${ name }$` ) } )
			).toHaveCount( 1 );
		}

		// A link from a plugin or a bookmark.
		await admin.visitAdminPage(
			'site-editor.php',
			'postType=wp_template&postId=twentytwentyfive//index&canvas=edit'
		);
		await expect( page ).toHaveURL(
			/post\.php\?post_type=wp_template&template=twentytwentyfive/
		);
		await expect(
			editor.canvas.locator( '.is-root-container' )
		).toBeVisible();

		await admin.visitAdminPage(
			'site-editor.php',
			'p=%2Fstyles&section=%2Fcss'
		);
		await expect(
			page.getByRole( 'textbox', { name: 'Additional CSS' } )
		).toBeVisible();
	} );

	test( 'opens the screens from the command palette', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		await useBlockTheme( page, muPlugin );
		const run = async ( name, url ) => {
			await admin.visitAdminPage( 'users.php' );
			const requests = [];
			page.on( 'request', ( request ) => requests.push( request.url() ) );
			await page.keyboard.press( 'ControlOrMeta+k' );
			await page
				.getByRole( 'combobox', { name: /command|search/i } )
				.fill( name );
			await page.getByRole( 'option', { name } ).first().click();
			await expect( page ).toHaveURL( url );
			// Nobody waits for a redirect.
			expect(
				requests.some( ( request ) =>
					request.includes( 'site-editor.php' )
				)
			).toBe( false );
		};
		await run( 'Go to: Templates', /page=templates/ );
		await run( 'Go to: Patterns', /page=patterns/ );
	} );

	test( 'is as closed as before', async ( {
		baseURL,
		browser,
		userFactory,
	} ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		const context = await browser.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		const page = await context.newPage();
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /wp-admin/ );
		for ( const url of [
			'site-editor.php',
			'site-editor.php?p=/styles',
			'themes.php?page=templates',
		] ) {
			const response = await page.goto( `/wp-admin/${ url }` );
			expect( response.ok(), url ).toBe( false );
			expect( decodeURIComponent( page.url() ) ).toContain( url );
		}
		await context.close();
	} );
} );
