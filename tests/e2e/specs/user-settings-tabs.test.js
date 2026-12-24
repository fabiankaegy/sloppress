/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

// A script saves the folded menu in a cookie, and the server saves the view of the comments in the
// database. The newest change counts, no matter which of them made it.
test.describe( 'Settings of a user in two tabs', () => {
	const isFolded = ( page ) =>
		page.evaluate( () => document.body.classList.contains( 'folded' ) );
	const toggleMenu = ( page ) =>
		page
			.getByRole( 'button', { name: /^(Collapse|Expand) Main menu$/i } )
			.click();

	// The other way around brings the setting of the user back.
	for ( const step of [ 'folds', 'unfolds' ] ) {
		test( `${ step } the menu for good after another tab saved a setting`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'index.php' );
			if ( ( await isFolded( page ) ) !== ( step === 'unfolds' ) ) {
				await toggleMenu( page );
				await admin.visitAdminPage( 'index.php' );
			}
			expect( await isFolded( page ) ).toBe( step === 'unfolds' );

			// The server compares whole seconds.
			await page.waitForTimeout( 1100 );
			const other = await page.context().newPage();
			await other.goto( '/wp-admin/edit-comments.php?mode=list' );
			await other.close();

			await toggleMenu( page );
			await page.reload();
			expect( await isFolded( page ) ).toBe( step === 'folds' );
		} );
	}

	test( 'keeps a setting that the server saves right after one in the browser', async ( {
		admin,
		page,
	} ) => {
		const getMode = () =>
			page.evaluate( () => window.getUserSetting( 'posts_list_mode' ) );
		for ( const mode of [ 'excerpt', 'list' ] ) {
			await admin.visitAdminPage( 'index.php' );
			const wasFolded = await isFolded( page );
			await toggleMenu( page );
			await admin.visitAdminPage( 'edit-comments.php', `mode=${ mode }` );
			await admin.visitAdminPage( 'index.php' );
			expect( await isFolded( page ) ).toBe( ! wasFolded );
			expect( await getMode() ).toBe( mode );
		}
	} );
} );
