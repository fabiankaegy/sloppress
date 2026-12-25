/**
 * The screen Dashboard → Proposals: an agent proposes a change to a published page, and a person decides.
 *
 * What a proposal can hold, and who can decide, is in `tests/phpunit/tests/abilities-api/wpProposals.php`.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const RUN = '/index.php?rest_route=/wp-abilities/v1/abilities/core/content-update/run';

test.describe( 'Admin app: Proposals', () => {
	let password, app;

	test.beforeAll( async ( { requestUtils, playwright, baseURL } ) => {
		password = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users/me/application-passwords',
			data: { name: 'Proposing agent' },
		} );
		app = await playwright.request.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${ Buffer.from(
					`admin:${ password.password }`
				).toString( 'base64' ) }`,
			},
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await app.dispose();
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/users/me/application-passwords/${ password.uuid }`,
		} );
		await requestUtils.deleteAllPages();
	} );

	const propose = ( id, title ) =>
		app.fetch( RUN, {
			method: 'POST',
			data: { input: { where: { type: 'page', id }, data: { title } } },
		} );

	test( 'an agent proposes, and a person publishes or declines', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPage( {
			title: 'Opening hours',
			content: 'From nine to five.',
			status: 'publish',
		} );
		const getTitle = async () =>
			( await requestUtils.rest( { path: `/wp/v2/pages/${ id }` } ) ).title
				.rendered;

		// Someone allows only proposals for this app.
		await admin.visitAdminPage(
			'options-general.php',
			`page=agents&who=apps:${ password.uuid }`
		);
		const panel = page.locator( '.admin-app__panel' ).last();
		await panel.getByRole( 'combobox', { name: 'Content' } ).click();
		await page.getByRole( 'option', { name: /propose changes/ } ).click();
		await panel.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			panel.getByRole( 'button', { name: 'Saved' } )
		).toBeVisible();

		const answer = await propose( id, 'New hours' );
		expect( answer.status() ).toBe( 202 );
		const { code, data } = await answer.json();
		expect( code ).toBe( 'proposal_saved' );
		expect( await getTitle() ).toBe( 'Opening hours' );

		await page.goto( data.url );
		await expect( panel.getByText( 'New hours' ) ).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: 'Proposals' } )
		).toBeVisible();

		// Somebody else changes the page while this one is open.
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ id }`,
			data: { title: 'By hand' },
		} );
		const publish = panel.getByRole( 'button', { name: 'Publish change' } );
		await publish.click();
		await expect(
			panel.getByText( 'This has changed while you were looking at it.' )
		).toBeVisible();
		expect( await getTitle() ).toBe( 'By hand' );
		await expect(
			panel.getByText( 'What changed since the proposal' )
		).toBeVisible();

		await publish.click();
		await expect(
			page.getByText( 'The change to “By hand” is published.' ).first()
		).toBeVisible();
		expect( await getTitle() ).toBe( 'New hours' );

		const second = await ( await propose( id, 'No' ) ).json();
		await page.goto( second.data.url );
		await panel.getByRole( 'button', { name: 'Decline' } ).click();
		await expect(
			page.getByText( 'Proposal declined.' ).first()
		).toBeVisible();
		expect( await getTitle() ).toBe( 'New hours' );

		await page.goto( second.data.url );
		await expect( page.getByText( 'This proposal is gone' ) ).toBeVisible();
	} );
} );
