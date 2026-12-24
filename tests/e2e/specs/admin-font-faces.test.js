/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * Returns whether the page has a font of the Twenty Twenty-Five theme.
 *
 * @param {import('@playwright/test').Page} page
 */
function hasThemeFont( page ) {
	return page.evaluate( () =>
		[ ...document.fonts ].some( ( { family } ) =>
			family.includes( 'Manrope' )
		)
	);
}

test.describe( 'Fonts of the theme in the admin', () => {
	test.beforeAll( ( { requestUtils } ) =>
		requestUtils.activateTheme( 'twentytwentyfive' )
	);

	test.afterAll( ( { requestUtils } ) =>
		requestUtils.activateTheme( 'twentytwentyone' )
	);

	test( 'are not on screens that do not show them', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'users.php' );
		expect( await hasThemeFont( page ) ).toBe( false );
	} );

	test( 'are on the screens that show them', async ( { admin, page } ) => {
		for ( const [ path, query ] of [
			[ 'post-new.php' ],
			[ 'site-editor.php', 'p=/styles' ],
			[ 'font-library.php' ],
		] ) {
			await admin.visitAdminPage( path, query );
			expect( await hasThemeFont( page ), path ).toBe( true );
		}
	} );
} );
