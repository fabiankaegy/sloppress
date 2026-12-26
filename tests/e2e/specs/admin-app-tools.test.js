/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { signIn } from '../fixtures/user';
import { markPage, openWithoutRequests } from '../utils/admin-app';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const section = ( page, name ) =>
	getApp( page )
		.locator( 'section' )
		.filter( { has: page.getByRole( 'heading', { name, exact: true } ) } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const row = ( page, text ) =>
	getApp( page ).getByRole( 'row' ).filter( { hasText: text } );

const runRowAction = async ( page, text, name ) => {
	await row( page, text ).getByRole( 'button', { name: 'Actions' } ).click();
	await page.getByRole( 'menuitem', { name } ).click();
};

const isAjax =
	( action ) =>
	( { url, postDataBuffer } ) =>
		url.includes( 'admin-ajax.php' ) && postDataBuffer.includes( action );

/**
 * Answers the ajax requests with an action.
 *
 * @param {Object}   page   The page.
 * @param {string}   action The name of the action.
 * @param {Function} answer Gets the route.
 */
const routeAjax = ( page, action, answer ) =>
	page.route( '**/admin-ajax.php', ( route ) =>
		isAjax( action )( {
			url: route.request().url(),
			postDataBuffer: String( route.request().postDataBuffer() ),
		} )
			? answer( route )
			: route.fallback()
	);

const sendRequest = async ( page, email, needsConfirmation = false ) => {
	await page.getByRole( 'button', { name: 'Add request' } ).click();
	const dialog = page.getByRole( 'dialog' );
	await dialog.getByLabel( 'Username or email address' ).fill( email );
	if ( ! needsConfirmation ) {
		await dialog
			.getByRole( 'checkbox', { name: /confirmation email/ } )
			.click();
	}
	await dialog.getByRole( 'button', { name: 'Send request' } ).click();
	return dialog;
};

const addRequest = async ( ...args ) =>
	expect( await sendRequest( ...args ) ).toBeHidden();

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Tools in the admin app', () => {
	let page;
	let errors;

	test.beforeEach( async ( { loggedOutPage, muPlugin, userFactory } ) => {
		page = loggedOutPage;
		errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		await page.setViewportSize( { width: 1280, height: 1000 } );
		const plugin = await readFile(
			'tests/e2e/assets/admin-app-tools.php',
			'utf8'
		);
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_tools',
			plugin.replace( '<?php', '' )
		);
		const { username, password } = await userFactory.create( {
			roles: [ 'administrator' ],
		} );
		await signIn( page, username, password );
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Dashboard' } )
		).toBeVisible();
	} );

	test.afterEach( () => {
		expect( errors ).toEqual( [] );
	} );

	test( 'opens every tool without a page load, and has the ones of plugins', async () => {
		const checkPage = await markPage( page );
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Tools', exact: true } )
			.click();
		await expect(
			getApp( page ).getByRole( 'link', { name: 'Acme Cleaner' } )
		).toHaveAttribute( 'href', /tools\.php\?page=acme-cleaner$/ );

		// The script of the card works.
		await section( page, 'Acme Card' )
			.getByRole( 'button', { name: 'Hello' } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Hello to you' } )
		).toBeVisible();

		const app = getApp( page );
		const title = app.getByRole( 'heading', { level: 1 } );
		const menu = page.locator( '#menu-tools .wp-submenu' );
		for ( const [ name, tabs ] of [
			[ 'Import and export', { Import: 'import', Export: 'export' } ],
			[
				'Personal data',
				{
					Export: 'export-personal-data',
					Erase: 'erase-personal-data',
				},
			],
			[ 'Site Health', {} ],
		] ) {
			await app.getByRole( 'link', { name, exact: true } ).click();
			await expect( title ).toHaveText( name );
			for ( const [ tab, file ] of Object.entries( tabs ) ) {
				await app
					.getByRole( 'link', { name: tab, exact: true } )
					.press( 'Enter' );
				await expect( page ).toHaveURL(
					new RegExp( `/${ file }.php` )
				);
				await expect(
					app.getByRole( 'link', { name: tab, exact: true } )
				).toHaveAttribute( 'aria-current', 'page' );
				// The two screens have different contents, and still the same tabs.
				await expect(
					app.getByRole( 'link', { name: tab, exact: true } )
				).toBeFocused();
				await expect( menu.locator( 'a.current:visible' ) ).toHaveText(
					name
				);
			}
			await checkPage();
			await menu.getByRole( 'link', { name: 'Available Tools' } ).click();
			await expect( section( page, 'Acme Card' ) ).toBeVisible();
		}
		await checkPage();
	} );

	test( 'shows the screens without another request', async () => {
		const texts = {
			'tools.php': 'Site Health',
			'import.php': 'Imports everything from Acme.',
			'export.php': 'Download export file',
			'site-health.php': 'Acme has a critical problem',
			'site-health.php?tab=debug': 'Ultramarine',
			'export-personal-data.php': 'Add request',
			'erase-personal-data.php': 'Add request',
			'options-privacy.php?tab=policyguide': 'Acme Privacy',
			'privacy-policy-guide.php': 'Acme Privacy',
		};
		for ( const [ path, text ] of Object.entries( texts ) ) {
			await openWithoutRequests( page, `/wp-admin/${ path }`, () =>
				expect( page.locator( '#wp-admin-app' ), path ).toContainText(
					text
				)
			);
		}
	} );

	test( 'shows the classic screens without JavaScript', async ( {
		browser,
	} ) => {
		const context = await browser.newContext( {
			baseURL: test.info().project.use.baseURL,
			javaScriptEnabled: false,
			storageState: await page.context().storageState(),
		} );
		const classicPage = await context.newPage();
		await classicPage.goto( '/wp-admin/import.php' );
		await expect(
			classicPage.getByText( 'Imports everything from Acme.' ).first()
		).toBeVisible();
		await classicPage.goto( '/wp-admin/export.php' );
		await expect(
			classicPage.getByRole( 'button', { name: 'Download Export File' } )
		).toBeVisible();
		await classicPage.goto( '/wp-admin/erase-personal-data.php' );
		await expect(
			classicPage.getByRole( 'button', { name: 'Send Request' } )
		).toBeVisible();
		await context.close();
	} );

	test( 'runs and installs importers', async () => {
		await page.goto( '/wp-admin/import.php' );
		const card = ( name ) =>
			getApp( page )
				.getByRole( 'listitem' )
				.filter( {
					has: page.getByRole( 'heading', { name, exact: true } ),
				} );
		await expect( card( 'Acme Platform' ) ).toContainText(
			'Installed and active'
		);
		await expect( section( page, 'More import options' ) ).toContainText(
			'Acme can import from a URL, too.'
		);

		// The tests do not install a plugin.
		let answer = { success: true, data: { slug: 'tumblr-importer' } };
		const slugs = [];
		await routeAjax( page, 'action=install-plugin', async ( route ) => {
			slugs.push(
				new URLSearchParams( route.request().postData() ).get( 'slug' )
			);
			await new Promise( ( resolve ) => setTimeout( resolve, 300 ) );
			await route.fulfill( { json: answer } );
		} );
		const install = card( 'Tumblr' ).getByRole( 'link', {
			name: 'Install the Tumblr importer',
		} );
		// A page load would lose it.
		const checkPage = await markPage( page );
		await install.click();
		await expect( install ).toHaveText( 'Installing…' );
		await expect(
			snackbar( page, 'Installed the Tumblr importer.' )
		).toBeVisible();
		await expect( install ).toHaveText( 'Install' );

		answer = {
			success: false,
			data: {
				slug: 'tumblr-importer',
				errorMessage: 'The disk is full.',
			},
		};
		await install.click();
		await expect( snackbar( page, 'The disk is full.' ) ).toBeVisible();
		await expect( install ).toHaveText( 'Install' );
		expect( slugs ).toEqual( [ 'tumblr-importer', 'tumblr-importer' ] );
		await checkPage();

		// The panel of the app, and not the frame of WordPress.
		await page.route( /tab=plugin-information/, ( route ) =>
			route.fulfill( {
				contentType: 'text/html',
				body: `<!DOCTYPE html><body id="plugin-information">
					<div id="plugin-information-title"><h2>Tumblr Importer</h2></div>
					<div id="plugin-information-tabs"><a name="description" href="#">Description</a></div>
					<div id="section-holder"><div id="section-description">Posts from Tumblr.</div></div>`,
			} )
		);
		await card( 'Tumblr' )
			.getByRole( 'link', { name: 'Details of the Tumblr importer' } )
			.click();
		const details = page.getByRole( 'dialog', { name: 'Tumblr Importer' } );
		await expect( details ).toContainText( 'Posts from Tumblr.' );
		await expect( page.locator( '#TB_window' ) ).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );
		await expect( details ).toHaveCount( 0 );

		await card( 'Acme Platform' )
			.getByRole( 'link', { name: 'Run the Acme Platform importer' } )
			.click();
		await expect(
			page.getByRole( 'heading', { name: 'Import from Acme' } )
		).toBeVisible();
	} );

	test( 'downloads an export with the filters of WordPress and plugins', async () => {
		await page.goto( '/wp-admin/export.php' );
		const download = async () => {
			const [ request, file ] = await Promise.all( [
				page.waitForRequest( /export\.php\?/ ),
				page.waitForEvent( 'download' ),
				page
					.getByRole( 'button', { name: 'Download export file' } )
					.click(),
			] );
			expect( await readFile( await file.path(), 'utf8' ) ).toContain(
				'<wp:wxr_version>'
			);
			return Object.fromEntries( new URL( request.url() ).searchParams );
		};
		expect( await download() ).toMatchObject( {
			download: 'true',
			content: 'all',
			acme_year: '2026',
		} );

		const posts = page.getByRole( 'group', { name: 'Posts' } );
		await expect( posts ).toBeHidden();
		await page.getByRole( 'radio', { name: 'Posts' } ).click();
		await posts.getByRole( 'combobox', { name: 'Status' } ).click();
		await page.getByRole( 'option', { name: 'Draft' } ).click();
		expect( await download() ).toMatchObject( {
			content: 'posts',
			post_status: 'draft',
			cat: '0',
		} );

		// The choice of the plugin is one of the same group.
		await page.getByRole( 'radio', { name: 'Acme orders' } ).click();
		await expect( posts ).toBeHidden();
		await expect(
			page.getByRole( 'radio', { name: 'Posts' } )
		).not.toBeChecked();
		expect( await download() ).toMatchObject( { content: 'acme' } );
		await page.getByRole( 'radio', { name: 'All content' } ).click();
		await expect(
			page.getByRole( 'radio', { name: 'Acme orders' } )
		).not.toBeChecked();
		expect( await download() ).toMatchObject( { content: 'all' } );
	} );

	test( 'shows the last results of Site Health until the new ones are there', async () => {
		let finish;
		let waiting = new Promise( ( resolve ) => ( finish = resolve ) );
		await routeAjax( page, 'health-check-acme-async', async ( route ) => {
			await waiting;
			await route.fallback();
		} );
		await page.evaluate( () => {
			// What happens when the tests ran before, but not in this test.
			window.sessionStorage.clear();
		} );
		await page.goto( '/wp-admin/site-health.php' );
		const app = getApp( page );
		const direct = app
			.getByRole( 'group' )
			.filter( { hasText: 'Acme has a critical problem' } )
			.last();
		await direct.locator( 'summary' ).click();
		await expect( direct ).toContainText( 'Turn it off and on.' );
		await expect(
			direct.getByRole( 'link', { name: 'Fix it' } )
		).toBeVisible();
		await expect( app ).toContainText( 'Checking' );

		const [ stored ] = await Promise.all( [
			page.waitForRequest( ( request ) =>
				isAjax( 'health-check-site-status-result' )( {
					url: request.url(),
					postDataBuffer: String( request.postDataBuffer() ),
				} )
			),
			finish(),
		] );
		// A test that did not run says nothing about the site.
		const data = new URLSearchParams( stored.postData() );
		expect( JSON.parse( data.get( 'results' ) ) ).toEqual( {
			acme_direct: { status: 'critical' },
			acme_async: { status: 'good' },
		} );
		expect( data.get( 'counts[critical]' ) ).toBe( '1' );
		await expect(
			app.getByRole( 'heading', { name: '1 recommended improvement' } )
		).toBeVisible();
		await app.getByText( 'A test is unavailable' ).click();
		await expect( app ).toContainText( 'Acme <b>sleeps</b>.' );
		await app.locator( 'summary' ).getByText( '1 passed test' ).click();
		await app.getByText( 'Acme is fast' ).click();
		await expect( app ).toContainText( 'It took a moment.' );
		await expect(
			page.locator( '#adminmenu .site-health-counter .count' )
		).toHaveText( '1' );

		// Now the server knows a result, which shows until the tests are done.
		waiting = new Promise( ( resolve ) => ( finish = resolve ) );
		await page.reload( { waitUntil: 'commit' } );
		await expect( app ).toContainText( 'Last checked' );
		finish();
	} );

	test( 'keeps the last results of Site Health without a connection', async () => {
		await routeAjax( page, 'health-check-acme-async', ( route ) =>
			route.abort()
		);
		let isStored = false;
		await routeAjax( page, 'health-check-site-status-result', ( route ) => {
			isStored = true;
			return route.fallback();
		} );
		await page.goto( '/wp-admin/site-health.php' );
		await expect(
			snackbar( page, 'The server could not be reached.' )
		).toBeVisible();
		await expect( getApp( page ) ).toContainText(
			'Acme has a critical problem'
		);
		await expect( getApp( page ) ).not.toContainText( 'Checking' );
		expect( isStored ).toBe( false );
	} );

	test( 'has the details about the site, and the tabs of plugins', async () => {
		await page
			.context()
			.grantPermissions( [ 'clipboard-read', 'clipboard-write' ] );
		await page.route( /directory-sizes/, ( route ) =>
			route.fulfill( {
				json: {
					uploads_size: {
						size: '5.00 MB',
						debug: '5.00 MB (5 bytes)',
					},
				},
			} )
		);
		await page.goto(
			'/wp-admin/site-health.php?tab=debug#health-check-section-acme'
		);
		const app = getApp( page );
		// The link opens the group.
		await expect(
			app.getByRole( 'row', { name: 'Color Ultramarine' } )
		).toBeVisible();
		await expect( app.getByText( 'What Acme knows.' ) ).toBeVisible();

		await app.getByRole( 'button', { name: 'Copy site info' } ).click();
		await expect(
			snackbar( page, 'copied to your clipboard' )
		).toBeVisible();
		const text = await page.evaluate( () =>
			window.navigator.clipboard.readText()
		);
		expect( text ).toContain( 'uploads_size: 5.00 MB (5 bytes)' );
		expect( text ).toContain( 'color: Ultramarine' );

		await app
			.getByRole( 'searchbox', { name: 'Search site info' } )
			.fill( 'uploads directory size' );
		await expect(
			app.getByRole( 'row', { name: 'Uploads directory size 5.00 MB' } )
		).toBeVisible();
		await expect( app.getByText( 'Acme Engine' ) ).toBeHidden();

		const checkPage = await markPage( page );
		await app.getByRole( 'link', { name: 'Acme Tab' } ).click();
		await app.getByRole( 'button', { name: 'Acme Section' } ).click();
		await expect( app.getByText( 'Acme Details' ) ).toBeVisible();
		await app.getByRole( 'link', { name: 'Status' } ).click();
		await expect( app ).toContainText( 'Acme has a critical problem' );
		await checkPage();
	} );

	test( 'exports the personal data of someone', async () => {
		const email = `${ randomUUID() }@example.org`;
		await page.goto( '/wp-admin/export-personal-data.php' );
		const checkPage = await markPage( page );
		await addRequest( page, email );
		await expect(
			snackbar( page, 'Request added successfully.' )
		).toBeVisible();
		// The column of a plugin.
		await expect( row( page, email ) ).toContainText(
			`Gold for ${ email }`
		);

		const [ file ] = await Promise.all( [
			page.waitForEvent( 'download' ),
			runRowAction( page, email, 'Download personal data' ),
		] );
		expect( file.suggestedFilename() ).toMatch( /\.zip$/ );
		const app = getApp( page );
		await expect( app ).toContainText(
			'This user’s personal data export file was downloaded.'
		);

		await row( page, email )
			.getByRole( 'button', { name: 'Send export link' } )
			.click();
		await expect( app ).toContainText(
			'This user’s personal data export link was sent.'
		);
		await expect( row( page, email ) ).toContainText( 'Completed' );
		await checkPage();

		await row( page, email )
			.getByRole( 'button', { name: 'Remove request' } )
			.click();
		await expect( row( page, email ) ).toBeHidden();
	} );

	test( 'erases the personal data of someone', async () => {
		const emails = [ 1, 2 ].map( () => `${ randomUUID() }@example.org` );
		await page.goto( '/wp-admin/erase-personal-data.php' );
		await addRequest( page, emails[ 0 ] );
		await expect( row( page, emails[ 0 ] ) ).toBeVisible();
		await addRequest( page, emails[ 1 ], true );
		await expect( row( page, emails[ 1 ] ) ).toContainText(
			'Waiting for confirmation'
		);

		await row( page, emails[ 0 ] )
			.getByRole( 'button', { name: 'Erase personal data' } )
			.click();
		const app = getApp( page );
		await expect( app ).toContainText(
			'some of the personal data found was not erased.'
		);
		await expect( app ).toContainText( 'Acme keeps the invoices.' );
		await expect( row( page, emails[ 0 ] ) ).toContainText( 'Completed' );

		// Without a confirmation of the person, it asks first.
		await runRowAction( page, emails[ 1 ], 'Force erase personal data' );
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Force erase personal data' } )
			.click();
		await expect( row( page, emails[ 1 ] ) ).toContainText( 'Completed' );
	} );

	test( 'says why something about personal data did not work', async () => {
		const email = `${ randomUUID() }@example.org`;
		await page.goto( '/wp-admin/erase-personal-data.php' );
		const app = getApp( page );
		await addRequest( page, 'nobody' );
		await expect( app ).toContainText(
			'A valid email address or username must be supplied.'
		);
		await addRequest( page, email );
		const erase = row( page, email ).getByRole( 'button', {
			name: 'Erase personal data',
		} );

		const answers = {
			'The server could not be reached.': ( route ) => route.abort(),
			'This page is out of date.': ( route ) =>
				route.fulfill( { status: 403, body: '-1' } ),
			'You are logged out.': ( route ) =>
				route.fulfill( { status: 400, body: '0' } ),
			'Acme refuses.': ( route ) =>
				route.fulfill( {
					json: { success: false, data: 'Acme refuses.' },
				} ),
		};
		let answer;
		await routeAjax( page, 'wp-privacy-erase-personal-data', ( route ) =>
			answer( route )
		);
		for ( const [ text, newAnswer ] of Object.entries( answers ) ) {
			answer = newAnswer;
			await erase.click();
			await expect( app ).toContainText( text );
			if ( text === 'You are logged out.' ) {
				// The login is on top of the screen.
				await page
					.getByRole( 'button', { name: 'Close dialog' } )
					.click();
			}
			// It is possible to try again.
			await expect( erase ).toBeEnabled();
		}

		// The nonce of the form is too old.
		await page.route( '**/erase-personal-data.php', ( route ) =>
			route.continue( {
				postData: route
					.request()
					.postData()
					?.replace( /_wpnonce=\w+/, '_wpnonce=old' ),
			} )
		);
		const dialog = await sendRequest( page, 'someone@example.org' );
		await expect( snackbar( page, 'expired' ) ).toBeVisible();
		// What someone typed is still there.
		await expect(
			dialog.getByLabel( 'Username or email address' )
		).toHaveValue( 'someone@example.org' );
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
		await expect( row( page, email ) ).toBeVisible();
	} );

	test( 'has the texts for the privacy policy', async () => {
		await page
			.context()
			.grantPermissions( [ 'clipboard-read', 'clipboard-write' ] );
		await page.goto( '/wp-admin/options-privacy.php' );
		const checkPage = await markPage( page );
		await getApp( page )
			.getByRole( 'link', { name: 'Policy guide', exact: true } )
			.click();

		const guide = section( page, 'Privacy policy guide' );
		const toggle = guide.getByRole( 'button', { name: 'Show all' } );
		await expect( toggle ).toHaveAttribute( 'aria-expanded', 'false' );
		await toggle.click();
		await expect(
			guide.getByRole( 'button', { name: 'Show less' } )
		).toHaveAttribute( 'aria-expanded', 'true' );

		await getApp( page )
			.getByRole( 'button', {
				name: 'Copy suggested policy text from Acme Privacy.',
			} )
			.click();
		await expect(
			getApp( page ).getByRole( 'button', { name: 'Copied!' } )
		).toBeVisible();
		// The note is not a part of the policy.
		expect(
			await page.evaluate( () => window.navigator.clipboard.readText() )
		).toBe( 'Acme stores nothing.' );
		await checkPage();
	} );
} );
