/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const NAME = 'e2e_setting';

/**
 * Changes the setting, to a value that no other test has.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
async function change( page ) {
	const value = randomUUID();
	await page.evaluate(
		( [ name, next ] ) => window.setUserSetting( name, next ),
		[ NAME, value ]
	);
	return value;
}

const load = async ( admin, page ) => {
	await admin.visitAdminPage( 'index.php' );
	return page.evaluate( ( name ) => window.getUserSetting( name ), NAME );
};

// The browser and the server both save them, and the newest ones count.
test.describe( 'Settings that scripts change', () => {
	test( 'stay when the page itself saved one while it loaded', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php', 'posts_list=classic' );
		const value = await change( page );
		expect( await load( admin, page ) ).toBe( value );
	} );

	test( 'stay when another tab saved one in the meantime', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'index.php' );
		// The server compares whole seconds.
		await page.waitForTimeout( 1100 );
		const other = await page.context().newPage();
		await other.goto( '/wp-admin/edit.php?posts_list=classic' );
		await other.close();
		const value = await change( page );
		expect( await load( admin, page ) ).toBe( value );
	} );

	test( 'do not replace one that the server saves right after', async ( {
		admin,
		page,
	} ) => {
		const getList = () =>
			page.evaluate( () => window.getUserSetting( 'posts_list' ) );
		for ( const list of [ 'app', 'classic' ] ) {
			await admin.visitAdminPage( 'index.php' );
			const value = await change( page );
			await admin.visitAdminPage( 'edit.php', `posts_list=${ list }` );
			expect( await load( admin, page ) ).toBe( value );
			expect( await getList() ).toBe( list );
		}
	} );
} );
