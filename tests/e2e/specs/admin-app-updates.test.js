/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { PLUGINS, UPGRADER } from '../utils/locks';
import { deleteTheme } from '../utils/themes';
import { markPage, waitForReact } from '../utils/admin-app';

const PLUGIN = 'e2e-test-plugin/e2e-test-plugin';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const section = ( page, name ) =>
	getApp( page )
		.locator( 'section' )
		.filter( { has: page.getByRole( 'heading', { level: 2, name } ) } );

const item = ( page, name ) =>
	getApp( page )
		.getByRole( 'listitem' )
		.filter( { has: page.getByRole( 'heading', { level: 3, name } ) } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const readAsset = ( name ) => readFile( `tests/e2e/assets/${ name }` );

/**
 * Installs the old version of a plugin or a theme, with the form of WordPress.
 *
 * @param {Object} page The page.
 * @param {string} type `plugin` or `theme`.
 * @param {string} file The name of the file.
 */
const install = async ( page, type, file ) => {
	const { request } = page.context();
	const send = async ( url, options ) => {
		const response = await request.fetch( url, {
			headers: { 'X-E2E-Classic-Screens': '1' },
			...options,
		} );
		expect( response.ok() ).toBe( true );
		return response.text();
	};
	const form = await send(
		`/wp-admin/${ type }-install.php?${
			type === 'plugin' ? 'tab=upload' : 'browse=popular'
		}`
	);
	const answer = await send( `/wp-admin/update.php?action=upload-${ type }`, {
		method: 'POST',
		multipart: {
			_wpnonce: form.match(
				/wp-upload-form[\s\S]*?name="_wpnonce" value="(\w+)"/
			)[ 1 ],
			[ `${ type }zip` ]: {
				name: file,
				mimeType: 'application/zip',
				buffer: await readAsset( file ),
			},
		},
	} );
	// It asks before it replaces the version of an earlier test.
	const replace = answer.match( /href="([^"]*overwrite=[^"]*)"/ );
	if ( replace ) {
		await send(
			new URL(
				replace[ 1 ]
					.replaceAll( '&#038;', '&' )
					.replaceAll( '&amp;', '&' ),
				new URL( '/wp-admin/', page.url() )
			).href
		);
	}
};

test.use( { extraHTTPHeaders: {} } );

test.describe(
	'Updates in the admin app',
	{ lock: [ PLUGINS, UPGRADER ] },
	() => {
		let errors;

		test.beforeEach( async ( { admin, muPlugin, page } ) => {
			errors = [];
			page.on( 'pageerror', ( { message } ) => errors.push( message ) );
			await admin.visitAdminPage( 'index.php' );
			await install( page, 'plugin', 'e2e-test-plugin-1.0.zip' );
			await install( page, 'theme', 'e2e-test-theme.zip' );
			const plugin = String( await readAsset( 'admin-app-updates.php' ) );
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_updates',
				plugin
					.replace( '<?php', '' )
					.replace(
						'PLUGIN_ZIP',
						(
							await readAsset( 'e2e-test-plugin-2.0.zip' )
						).toString( 'base64' )
					)
					.replace(
						'THEME_ZIP',
						(
							await readAsset( 'e2e-test-theme-2.0.zip' )
						).toString( 'base64' )
					)
			);
			await admin.visitAdminPage( 'index.php', 'e2e-reset=1' );
		} );

		test.afterEach( async ( { page, requestUtils } ) => {
			await page.context().setOffline( false );
			await page.request.get( '/wp-admin/index.php?e2e-reset=1' );
			const plugins = await requestUtils.rest( {
				path: '/wp/v2/plugins',
			} );
			if ( plugins.some( ( { plugin } ) => plugin === PLUGIN ) ) {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/plugins/${ PLUGIN }`,
				} );
			}
			await deleteTheme( requestUtils );
			expect( errors ).toEqual( [] );
		} );

		test( 'updates one after another, and says why one did not work', async ( {
			page,
		} ) => {
			await expect(
				getApp( page ).getByRole( 'heading', { name: 'Dashboard' } )
			).toBeVisible();
			const checkPage = await markPage( page );
			await page
				.locator( '#menu-dashboard .wp-submenu' )
				.getByRole( 'link', { name: /^Updates/ } )
				.click();
			const plugins = section( page, /^Plugins/ );
			await expect( plugins ).toContainText(
				'2 plugins have new versions.'
			);
			const works = item( page, 'E2E Test Plugin' ).first();
			const fails = item( page, 'Hello Dolly' );
			await expect( works ).toContainText(
				'You have version 1.0 installed. Update to 2.0.'
			);
			await expect( works ).toContainText(
				/Compatibility with WordPress .+: Yes/
			);
			await expect( fails ).toContainText(
				'This version has a new song.'
			);
			await expect( fails ).toContainText( 'Acme needs a new license.' );

			// Each update has a request of its own.
			const requests = [];
			await page.route( '**/admin-ajax.php', async ( route ) => {
				const data = new URLSearchParams( route.request().postData() );
				if ( data.get( 'action' ) !== 'update-plugin' ) {
					return route.fallback();
				}
				requests.push( data.get( 'plugin' ) );
				if ( requests.length === 1 ) {
					await expect( works ).toContainText( 'Updating…' );
					await expect( fails ).toContainText( 'Waiting' );
					await expect(
						plugins.getByRole( 'button', {
							name: 'Updating 1 of 2…',
						} )
					).toBeVisible();
				}
				return route.continue();
			} );
			const update = plugins.getByRole( 'button', {
				name: /^Update plugins/,
			} );
			await expect( update ).toBeDisabled();
			await plugins
				.getByRole( 'checkbox', { name: 'Select all' } )
				.check();
			await plugins
				.getByRole( 'button', { name: 'Update Plugins (2)' } )
				.click();

			await expect(
				snackbar( page, 'Updated E2E Test Plugin.' )
			).toBeVisible();
			expect( requests ).toEqual( [ `${ PLUGIN }.php`, 'hello.php' ] );
			await expect( fails ).toContainText(
				'The license of this plugin has expired.'
			);
			await expect( plugins ).toContainText(
				'1 plugin has a new version.'
			);
			await expect(
				plugins.getByRole( 'checkbox', {
					name: 'Select E2E Test Plugin',
				} )
			).toHaveCount( 0 );
			// The other one can be tried again.
			await expect(
				plugins.getByRole( 'checkbox', { name: 'Select Hello Dolly' } )
			).toBeChecked();

			const themes = section( page, /^Themes/ );
			await expect( item( page, 'Twenty Twenty-One' ) ).toContainText(
				'This update does not work with your version of PHP.'
			);
			await expect(
				themes.getByRole( 'checkbox', {
					name: 'Select Twenty Twenty-One',
				} )
			).toHaveCount( 0 );
			await themes
				.getByRole( 'checkbox', { name: 'Select E2E Test Theme' } )
				.check();
			await themes
				.getByRole( 'button', { name: 'Update Themes (1)' } )
				.click();
			await expect(
				snackbar( page, 'Updated E2E Test Theme.' )
			).toBeVisible();
			// What went wrong in another list is still there.
			await expect( fails ).toContainText(
				'The license of this plugin has expired.'
			);

			const translations = section( page, /^Translations/ );
			await translations
				.getByRole( 'checkbox', { name: /^Select WordPress/ } )
				.uncheck();
			await translations
				.getByRole( 'button', { name: 'Update Translations (1)' } )
				.click();
			await expect(
				snackbar( page, 'Updated 1 translation.' )
			).toBeVisible();
			await expect(
				translations.getByRole( 'heading', { level: 3 } )
			).toHaveText( [ 'WordPress' ] );
			// WordPress remembers what someone left for later.
			await expect(
				translations.getByRole( 'checkbox', {
					name: /^Select WordPress/,
				} )
			).not.toBeChecked();
			await checkPage();
		} );

		test( 'keeps what plugins add, and checks again', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'update-core.php' );
			const checkPage = await markPage( page );
			const app = getApp( page );
			await expect( app ).toContainText(
				'Acme installs updates at night.'
			);
			const button = section( page, 'Acme Add-ons' ).getByRole(
				'button'
			);
			await button.click();
			await expect( button ).toHaveText( 'The add-ons are up to date' );

			const request = page.waitForRequest( /force-check=1/ );
			await app.getByRole( 'button', { name: 'Check again' } ).click();
			await request;
			await expect(
				snackbar( page, 'Checked for updates.' )
			).toBeVisible();
			await expect( page ).toHaveURL( /update-core\.php$/ );

			// Twice, so that the option of the site is the same after that.
			for ( let i = 0; i < 2; i++ ) {
				const link = app.getByRole( 'link', {
					name: /automatic updates for/,
				} );
				const label = await link.textContent();
				await link.click();
				await expect( link ).not.toHaveText( label );
				await expect(
					snackbar( page, /automatic/i ).first()
				).toBeVisible();
			}
			await checkPage();
		} );

		test( 'shows the details of a plugin, and updates it from there', async ( {
			admin,
			page,
		} ) => {
			await page.route( /tab=plugin-information/, ( route ) =>
				route.fulfill( {
					contentType: 'text/html',
					body: `<!DOCTYPE html><body id="plugin-information">
						<div id="plugin-information-title"><h2>E2E Test Plugin</h2></div>
						<div id="plugin-information-tabs"><a name="description" href="#">Description</a><a name="changelog" href="#">Changelog</a></div>
						<div id="section-holder">
							<div id="section-description" class="section"><p>What it does.</p></div>
							<div id="section-changelog" class="section"><p>What is new.</p></div>
						</div></body>`,
				} )
			);
			await admin.visitAdminPage( 'update-core.php' );
			const link = getApp( page ).getByRole( 'link', {
				name: 'View E2E Test Plugin version 2.0 details',
			} );
			await link.click();
			const dialog = page.getByRole( 'dialog' );
			await expect( dialog ).toContainText( 'What is new.' );
			await page.keyboard.press( 'Escape' );
			await expect( dialog ).toHaveCount( 0 );
			await expect( link ).toBeFocused();
		} );

		test( 'hides an update of WordPress, and loads the page to install it', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'update-core.php' );
			const core = section( page, /^WordPress/ );
			await expect( core ).toContainText( 'Update available' );
			await expect( core ).toContainText( 'Before updating, please' );
			const checkPage = await markPage( page );
			await core
				.getByRole( 'button', { name: 'Hide this update' } )
				.click();
			const update = core.getByRole( 'button', {
				name: /^Update to version 99\.0/,
			} );
			await expect( update ).toHaveCount( 0 );
			await core
				.getByRole( 'button', { name: 'Show hidden updates' } )
				.click();
			await core
				.getByRole( 'button', { name: 'Bring back this update' } )
				.click();
			await expect( update ).toBeVisible();
			await checkPage();

			// It replaces the files of the app.
			await update.click();
			await expect( page ).toHaveURL( /action=do-core-upgrade/ );
			await expect( page.locator( '#wpbody-content' ) ).toContainText(
				'The license of this plugin has expired.'
			);
			await expect( getApp( page ) ).toHaveCount( 0 );
		} );

		test( 'hides an update of WordPress before React is there', async ( {
			page,
		} ) => {
			// The code of the app never arrives, so the browser sends the form.
			await page.route( '**/react-apps/**/*.js*', () => {} );
			await page.goto( '/wp-admin/update-core.php', {
				waitUntil: 'commit',
			} );
			const core = section( page, /^WordPress/ );
			await core
				.getByRole( 'button', { name: 'Hide this update' } )
				.click( { noWaitAfter: true } );
			await expect( page ).toHaveURL( /action=upgrade-core/ );
			await expect(
				core.getByRole( 'button', { name: 'Show hidden updates' } )
			).toBeVisible();
			await expect(
				core.getByRole( 'button', { name: 'Hide this update' } )
			).toHaveCount( 0 );
		} );

		test( 'says when the connection or the login is gone', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'update-core.php' );
			await waitForReact( page );
			const app = getApp( page );
			const plugins = section( page, /^Plugins/ );
			const checkbox = plugins.getByRole( 'checkbox', {
				name: 'Select E2E Test Plugin',
			} );
			await checkbox.check();
			const update = plugins.getByRole( 'button', {
				name: 'Update plugins (1)',
			} );

			await page.context().setOffline( true );
			await update.click();
			await expect(
				item( page, 'E2E Test Plugin' ).first()
			).toContainText( /connection|offline/i );
			await expect( update ).toBeEnabled();
			await app.getByRole( 'button', { name: 'Check again' } ).click();
			await expect(
				snackbar( page, /connection|offline/i )
			).toBeVisible();
			await page.context().setOffline( false );

			// The nonce is too old.
			await page.evaluate(
				() => ( window.wp.updates.ajaxNonce = 'old' )
			);
			await update.click();
			await expect(
				item( page, 'E2E Test Plugin' ).first()
			).toContainText( 'This page is out of date.' );
			await expect( checkbox ).toBeChecked();
			await expect(
				item( page, 'E2E Test Plugin' ).first()
			).toContainText( 'You have version 1.0 installed.' );
		} );

		test( 'asks for the credentials that the server needs', async ( {
			admin,
			muPlugin,
			page,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_credentials',
				`add_filter( 'filesystem_method', fn() => 'ftpext' );`
			);
			await admin.visitAdminPage( 'update-core.php' );
			await waitForReact( page );
			const plugins = section( page, /^Plugins/ );
			await plugins
				.getByRole( 'checkbox', { name: 'Select E2E Test Plugin' } )
				.check();
			const update = plugins.getByRole( 'button', {
				name: 'Update plugins (1)',
			} );
			await update.click();
			const dialog = page.getByRole( 'dialog', {
				name: 'Connection Information',
			} );
			await expect( dialog ).toBeVisible();
			await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
			await expect( dialog ).toBeHidden();
			await expect( update ).toBeEnabled();

			// WordPress cannot connect with them, and asks again.
			await update.click();
			await dialog.getByLabel( 'Hostname' ).fill( '127.0.0.1:1' );
			await dialog.getByLabel( 'FTP Username' ).fill( 'user' );
			await dialog.getByLabel( 'FTP Password' ).fill( 'password' );
			const request = page.waitForRequest( ( sent ) =>
				String( sent.postData() ).includes( 'action=update-plugin' )
			);
			await dialog.getByRole( 'button', { name: 'Proceed' } ).click();
			const data = new URLSearchParams( ( await request ).postData() );
			expect( data.get( 'username' ) ).toBe( 'user' );
			await expect( dialog.locator( '.notice-error' ) ).toBeVisible();
			await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
			await expect( update ).toBeEnabled();
		} );

		test( 'says when everything is up to date', async ( {
			admin,
			muPlugin,
			page,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_no_updates',
				`foreach ( array( 'core', 'plugins', 'themes' ) as $type ) {
					add_filter( "site_transient_update_$type", fn() => (object) array( 'updates' => array(), 'response' => array(), 'translations' => array(), 'last_checked' => time(), 'version_checked' => wp_get_wp_version() ), 20 );
				}`
			);
			await admin.visitAdminPage( 'update-core.php' );
			const app = getApp( page );
			await expect( app ).toContainText( 'Everything is up to date.' );
			await expect( section( page, 'Plugins' ) ).toContainText(
				'Your plugins are all up to date.'
			);
			await expect( app.getByRole( 'checkbox' ) ).toHaveCount( 0 );
		} );

		test( 'is in the first HTML, and works without JavaScript', async ( {
			admin,
			browser,
			page,
		} ) => {
			const response = await page.request.get(
				'/wp-admin/update-core.php'
			);
			expect( await response.text() ).toMatch(
				/id="wp-admin-app"[\s\S]*Select E2E Test Plugin/
			);

			const context = await browser.newContext( {
				javaScriptEnabled: false,
				storageState: await page.context().storageState(),
			} );
			const classicPage = await context.newPage();
			await classicPage.goto( '/wp-admin/update-core.php' );
			const form = classicPage.locator( 'form[name="upgrade-plugins"]' );
			await form.getByLabel( 'Select E2E Test Plugin' ).check();
			await form
				.getByRole( 'button', { name: 'Update plugins' } )
				.first()
				.click();
			await expect( classicPage ).toHaveURL( /do-plugin-upgrade/ );
			await expect(
				classicPage.locator( 'iframe[title="Update progress"]' )
			).toBeAttached();
			await context.close();

			await admin.visitAdminPage(
				'update-core.php',
				'admin_screen=classic'
			);
			await expect( getApp( page ) ).toHaveCount( 0 );
			await expect(
				page.getByRole( 'heading', { name: 'WordPress updates' } )
			).toBeVisible();
			// WordPress remembers the choice of the user.
			await page
				.getByRole( 'link', { name: 'Switch to the new screen' } )
				.click();
			await expect(
				section( page, /^Plugins/ ).getByRole( 'button' )
			).toBeVisible();
		} );
	}
);
