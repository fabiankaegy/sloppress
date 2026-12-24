/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const site = ( page, name ) =>
	getApp( page )
		.locator( '.admin-app__sites > li' )
		.filter( { has: page.getByRole( 'heading', { name, exact: true } ) } );

/** What a screen reader reads out when the screen shows the result already. */
const status = ( page, text ) =>
	page.locator( '.admin-app [role="status"]' ).filter( { hasText: text } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const open = async ( page, path ) => {
	await page.goto( path );
	await page.waitForFunction( () =>
		Object.keys( document.querySelector( '#wp-admin-app h1' ) ).some(
			( key ) => key.startsWith( '__reactFiber' )
		)
	);
};

test.use( { extraHTTPHeaders: {} } );

// These screens only exist in a network. Run it on one, because the site of the tests is none.
test.describe( 'Sites of a user in the admin app', () => {
	let errors;

	test.beforeEach( async ( { page, muPlugin } ) => {
		errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		await page.setViewportSize( { width: 1440, height: 1000 } );
		const plugin = await readFile(
			'tests/e2e/assets/admin-app-sites.php',
			'utf8'
		);
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_sites',
			plugin.replace( '<?php', '' )
		);
		await page.goto( '/wp-admin/index.php' );
		const ids = await page.evaluate( async () =>
			( await fetch( 'admin-ajax.php?action=e2e_sites' ) ).json()
		);
		test.skip( ! ids, 'The site is not a network.' );
	} );

	test.afterEach( () => {
		expect( errors ).toEqual( [] );
	} );

	test( 'lists the sites, with what plugins add', async ( { page } ) => {
		const html = await (
			await page.request.get( '/wp-admin/my-sites.php' )
		).text();
		const app = html.slice( html.indexOf( 'id="wp-admin-app"' ) );
		expect( app ).toContain( 'Depot' );
		expect( app ).toContain( 'Acme writes to you once a week.' );

		await open( page, '/wp-admin/index.php' );
		await page.evaluate( () => ( window.isSameDocument = true ) );
		await page
			.locator( '#wp-admin-section' )
			.getByRole( 'link', { name: 'My Sites' } )
			.click();
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'My Sites' } )
		).toBeVisible();
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
		await expect( getApp( page ).getByText( /^\d+ sites$/ ) ).toBeVisible();
		await expect(
			site( page, 'Depot' ).getByRole( 'link', { name: /Shop/ } )
		).toHaveAttribute( 'href', /\/e2e-depot\/shop\/$/ );
		await expect(
			site( page, 'Depot' ).getByRole( 'link', { name: /Dashboard/ } )
		).toHaveAttribute( 'href', /\/e2e-depot\/wp-admin\/$/ );

		// The settings of plugins save with the button.
		const news = site( page, 'Stops' ).getByRole( 'checkbox', {
			name: 'News from Acme',
		} );
		const save = getApp( page ).getByRole( 'button', { name: 'Save' } );
		await expect( save ).toBeDisabled();
		await news.check();
		await save.click();
		await expect( status( page, 'Settings saved.' ) ).toHaveCount( 1 );
		await expect( news ).toBeChecked();
		await page.reload();
		await expect( news ).toBeChecked();
		await expect(
			site( page, 'Depot' ).getByRole( 'checkbox', {
				name: 'News from Acme',
			} )
		).not.toBeChecked();
	} );

	test( 'changes the primary site right away, and back when that does not work', async ( {
		page,
	} ) => {
		await open( page, '/wp-admin/my-sites.php' );
		const primary = getApp( page )
			.locator( '.admin-app__sites > li' )
			.filter( { has: page.getByText( 'Primary', { exact: true } ) } )
			.getByRole( 'heading' );
		const before = await primary.textContent();
		const makePrimary = ( name ) =>
			getApp( page )
				.getByRole( 'button', {
					name: `Make “${ name }” your primary site`,
				} )
				.click();

		await page.route( '**/my-sites.php', ( route ) => route.abort() );
		await makePrimary( 'Stops' );
		await expect(
			snackbar( page, 'The server could not be reached.' )
		).toBeVisible();
		await expect( primary ).toHaveText( before );
		await page.unrouteAll();

		await page.route( '**/my-sites.php', ( route, request ) =>
			route.continue( {
				postData: request
					.postDataBuffer()
					.toString( 'latin1' )
					.replace( /(name="_wpnonce"\s+)\w+/, '$1old' ),
			} )
		);
		await makePrimary( 'Stops' );
		await expect(
			snackbar( page, 'The link you followed has expired.' )
		).toBeVisible();
		await expect( primary ).toHaveText( before );
		await page.unrouteAll();

		let answer;
		await page.route( '**/my-sites.php', async ( route ) => {
			await new Promise( ( resolve ) => ( answer = resolve ) );
			await route.continue();
		} );
		await makePrimary( 'Stops' );
		await expect( primary ).toHaveText( 'Stops' );
		await expect.poll( () => typeof answer ).toBe( 'function' );
		answer();
		await expect( status( page, 'Settings saved.' ) ).toHaveCount( 1 );
		await page.unrouteAll();
		await page.reload();
		await expect( primary ).toHaveText( 'Stops' );
	} );

	test( 'deletes a site only with the link in the email', async ( {
		page,
	} ) => {
		// The sites share the cookie with the choice between the app and the classic screen.
		await open(
			page,
			'/e2e-depot/wp-admin/ms-delete-site.php?admin_screen=app'
		);
		const button = getApp( page ).getByRole( 'button', {
			name: 'Delete My Site Permanently',
		} );
		await expect( button ).toBeDisabled();
		await getApp( page )
			.getByRole( 'checkbox', { name: /I'm sure/ } )
			.click();

		await page.route( '**/ms-delete-site.php*', ( route, request ) =>
			request.method() === 'POST'
				? route.continue( {
						postData: request
							.postDataBuffer()
							.toString( 'latin1' )
							.replace( /(name="_wpnonce"\s+)\w+/, '$1old' ),
					} )
				: route.continue()
		);
		await button.click();
		await expect(
			snackbar( page, 'The link you followed has expired.' )
		).toBeVisible();
		await page.unrouteAll();

		await button.click();
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Check your email' } )
		).toBeVisible();

		// The site is still there.
		await page.goto( '/wp-admin/my-sites.php' );
		await expect( site( page, 'Depot' ) ).toBeVisible();
		const email = await page.evaluate( async () =>
			( await fetch( 'admin-ajax.php?action=e2e_email' ) ).json()
		);
		const [ link ] = email.message.match(
			/http\S+ms-delete-site\.php\?h=\S+/
		);

		// A wrong link does nothing.
		await page.goto( link.replace( /h=.*/, 'h=wrong' ) );
		await expect(
			page.getByText( 'Sorry, the link you clicked is stale.' )
		).toBeVisible();
		await page.goto( link );
		await expect(
			page.getByText( 'your site has been deleted' )
		).toBeVisible();
		await page.goto( '/wp-admin/my-sites.php' );
		await expect( site( page, 'Stops' ) ).toBeVisible();
		await expect( site( page, 'Depot' ) ).toBeHidden();
	} );

	test( 'shows the classic screens without JavaScript', async ( {
		browser,
		page,
	} ) => {
		const context = await browser.newContext( {
			baseURL: test.info().project.use.baseURL,
			javaScriptEnabled: false,
			storageState: await page.context().storageState(),
		} );
		const classicPage = await context.newPage();
		try {
			await classicPage.goto( '/wp-admin/my-sites.php' );
			const primary = classicPage.getByRole( 'combobox', {
				name: 'Primary Site',
			} );
			await primary.selectOption(
				await primary
					.getByRole( 'option', { name: /e2e-stops/ } )
					.getAttribute( 'value' )
			);
			await classicPage
				.getByRole( 'button', { name: 'Save Changes' } )
				.click();
			await expect(
				classicPage.getByText( 'Settings saved.' )
			).toBeVisible();
			await classicPage.goto( '/e2e-depot/wp-admin/ms-delete-site.php' );
			await expect(
				classicPage.getByRole( 'checkbox', { name: /I'm sure/ } )
			).toBeVisible();
		} finally {
			// WordPress remembers that the classic screens were open.
			for ( const path of [
				'/wp-admin/my-sites.php',
				'/e2e-depot/wp-admin/ms-delete-site.php',
			] ) {
				await context.request.get( `${ path }?admin_screen=app` );
			}
			await context.close();
		}
	} );
} );
