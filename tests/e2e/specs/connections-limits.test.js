/**
 * What apps and AIs may do for the people of the site, in Settings → Connections.
 *
 * The rules are tested in `tests/phpunit/tests/abilities-api/wpAbilityAccess.php`. This is about the screen, and that a
 * choice there counts for an app.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const URL = 'options-connectors.php';
const APP = 'App of a test';

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Limits in Settings → Connections', () => {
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

		await admin.visitAdminPage( URL );
		const change = page.getByRole( 'button', {
			name: 'Change what every app may do at most',
		} );
		if ( ! ( await change.isVisible() ) ) {
			// Apps are off, and there is none. The limits still count for one with a password.
			await admin.visitAdminPage( URL, 'open=everyone' );
		} else {
			await change.click();
		}
		const panel = page.locator( '.admin-app__panel.can-close' );
		await panel.getByRole( 'button', { name: APP } ).click();
		const content = panel.getByRole( 'button', { name: /^Content: / } );
		const choose = async ( name ) => {
			const saved = page.waitForResponse(
				( response ) => response.request().method() === 'POST'
			);
			await content.click();
			await page.getByRole( 'menuitemradio', { name } ).click();
			await saved;
		};
		await choose( 'Only read' );
		await expect( content ).toHaveText( 'Only read' );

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

		await choose( 'As the role of the person' );
		expect( ( await createTerm( `Again ${ Date.now() }` ) ).status() ).toBe(
			200
		);
		await app.dispose();
	} );

	test( 'shows what a role can not do in WordPress', async ( {
		admin,
		page,
	} ) => {
		// The address from before leads here.
		await admin.visitAdminPage(
			'options-general.php',
			'page=app-permissions&who=roles:subscriber'
		);
		await expect( page ).toHaveURL(
			/options-connectors\.php\?open=roles%3Asubscriber$/
		);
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
		await admin.visitAdminPage( URL, 'open=apps:gone' );
		await expect( page.getByText( 'Not connected anymore' ) ).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: /^Content: / } )
		).toHaveCount( 0 );
	} );
} );
