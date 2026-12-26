/**
 * The screen Settings → App permissions: what apps and AIs may do for the people of the site.
 *
 * The rules are tested in `tests/phpunit/tests/abilities-api/wpAbilityAccess.php`. This is about the screen, and that a
 * choice there counts for an app.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const URL = 'options-general.php';
const APP = 'App of a test';

test.describe( 'Admin app: App permissions', () => {
	let password;

	test.beforeAll( async ( { requestUtils } ) => {
		password = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users/me/application-passwords',
			data: { name: APP },
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/users/me/application-passwords/${ password.uuid }`,
		} );
	} );

	test( 'limits an app, says why, and takes the limit back', async ( {
		admin,
		page,
		playwright,
		baseURL,
	} ) => {
		const app = await playwright.request.newContext( {
			baseURL,
			// An app has no cookies.
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${ Buffer.from(
					`admin:${ password.password }`
				).toString( 'base64' ) }`,
			},
		} );
		const createTerm = ( name ) =>
			app.post(
				'/index.php?rest_route=/wp-abilities/v1/abilities/core/term-create/run',
				{ data: { input: { data: { taxonomy: 'post_tag', name } } } }
			);
		expect( ( await createTerm( `Before ${ Date.now() }` ) ).status() ).toBe(
			200
		);

		await admin.visitAdminPage( URL, 'page=app-permissions' );
		await page
			.locator( '.admin-app__list' )
			.getByRole( 'button', { name: APP } )
			.click();
		const panel = page.locator( '.admin-app__panel' ).last();
		const save = panel.getByRole( 'button', { name: 'Save', exact: true } );
		await expect( save ).toBeDisabled();

		await panel.getByRole( 'combobox', { name: 'Content' } ).click();
		await page.getByRole( 'option', { name: 'Only read' } ).click();
		await expect(
			panel.getByRole( 'combobox', { name: 'Content' } )
		).toHaveText( 'Only read' );
		await save.click();
		await expect(
			panel.getByRole( 'button', { name: 'Saved' } )
		).toBeVisible();

		const refused = await createTerm( 'After' );
		expect( refused.status() ).toBe( 403 );
		expect( ( await refused.json() ).message ).toContain( APP );

		// The answer names who decided it, and only asks the server once.
		let requests = 0;
		page.on( 'request', ( request ) => {
			requests += request.method() === 'POST' ? 1 : 0;
		} );
		await panel
			.getByRole( 'combobox', { name: 'Why can an app do this, or not?' } )
			.fill( 'Create Term' );
		await page.getByRole( 'option', { name: 'Create Term' } ).click();
		await expect(
			panel.getByText( `This is the limit for the app “${ APP }”.` )
		).toBeVisible();
		await page.waitForTimeout( 500 );
		expect( requests ).toBeLessThanOrEqual( 2 );

		await panel.getByRole( 'combobox', { name: 'Content' } ).click();
		await page
			.getByRole( 'option', { name: 'As the role of the person' } )
			.click();
		await save.click();
		await expect(
			panel.getByRole( 'button', { name: 'Saved' } )
		).toBeVisible();
		expect( ( await createTerm( `Again ${ Date.now() }` ) ).status() ).toBe(
			200
		);
		await app.dispose();
	} );

	test( 'shows what a role can not do in WordPress', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( URL, 'page=app-permissions&who=roles:subscriber' );
		await expect(
			page.getByText( 'This role has no rights for it in WordPress.' )
		).not.toHaveCount( 0 );
		await expect(
			page.getByText( 'Only read. This role has no rights to change it' )
		).not.toHaveCount( 0 );
	} );

	test( 'does not show the limits of everyone for an app that is gone', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( URL, 'page=app-permissions&who=apps:gone' );
		await expect( page.getByText( 'Not connected anymore' ) ).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Save' } )
		).toHaveCount( 0 );
	} );
} );
