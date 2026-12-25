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
import { PLUGINS, UPGRADER } from '../utils/locks';
import { markPage } from '../utils/admin-app';

const PLUGIN = 'e2e-test-plugin/e2e-test-plugin';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const heading = ( page, name ) =>
	getApp( page ).getByRole( 'heading', { level: 1, name, exact: true } );

/** What a screen reader reads out when the screen shows the result already. */
const status = ( page, text ) =>
	page.locator( '#a11y-speak-polite' ).filter( { hasText: text } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const readZip = async ( version ) =>
	(
		await readFile( `tests/e2e/assets/e2e-test-plugin-${ version }.zip` )
	).toString( 'base64' );

const deletePlugin = async ( requestUtils ) => {
	const plugins = await requestUtils.rest( { path: '/wp/v2/plugins' } );
	if ( ! plugins.some( ( { plugin } ) => plugin === PLUGIN ) ) {
		return;
	}
	await requestUtils.rest( {
		method: 'PUT',
		path: `/wp/v2/plugins/${ PLUGIN }`,
		data: { status: 'inactive' },
	} );
	await requestUtils.rest( {
		method: 'DELETE',
		path: `/wp/v2/plugins/${ PLUGIN }`,
	} );
};

test.use( { extraHTTPHeaders: {} } );

test.describe(
	'Plugins and themes in the admin app',
	{ lock: [ PLUGINS, UPGRADER ] },
	() => {
		test( 'turns a plugin on and off, and lets a script ask first', async ( {
			admin,
			muPlugin,
			page,
			requestUtils,
		} ) => {
			// Like the plugins that ask why someone leaves.
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_plugins',
				`add_filter( 'plugin_action_links_hello.php', function ( $links ) {
					$links[] = '<a href="options-general.php?from=hello">Hello settings</a>';
					return $links;
				} );
				add_action( 'after_plugin_row_hello.php', function () {
					echo '<tr class="plugin-update-tr"><td colspan="4">A note about Hello Dolly</td></tr>';
				} );
				if ( isset( $_GET['e2e_store'] ) ) {
					header( 'Content-Type: text/javascript' );
					echo 'window.e2eStores = ( window.e2eStores || 0 ) + 1; window.addEventListener( "hashchange", () => { window.e2eStoreHeard = true; } );';
					exit;
				}
				add_action( 'admin_footer-plugins.php', function () {
					// It has what other scripts work with, and nothing on the screen.
					wp_print_script_tag( array( 'id' => 'e2e-store-js', 'src' => home_url( '/?e2e_store=1' ) ) );
					?>
					<script>
						const e2eLinks = jQuery( 'tr[data-slug="hello-dolly"] .deactivate a' );
						e2eLinks.on( 'click', function ( event ) {
							if ( ! window.e2eAsked ) {
								event.preventDefault();
								window.e2eAsked = true;
							}
						} );
					</script>
					<?php
				} );`
			);
			await requestUtils.deactivatePlugin( 'hello-dolly' );
			const errors = [];
			page.on( 'pageerror', ( error ) => errors.push( error.message ) );
			await admin.visitAdminPage( 'plugins.php' );
			const app = getApp( page );
			const toggle = app.getByRole( 'switch', {
				name: 'Hello Dolly is active',
			} );
			await expect( toggle ).not.toBeChecked();
			await expect( app ).toContainText( 'A note about Hello Dolly' );
			const expectSamePage = await markPage( page );

			// It moves right away, and stays there while the server is slow.
			let answer;
			const isSlow = new Promise( ( resolve ) => ( answer = resolve ) );
			await page.route( /action=activate/, async ( route ) => {
				await isSlow;
				await route.continue();
			} );
			const request = page.waitForRequest( /action=activate/ );
			await toggle.click();
			await request;
			await expect( toggle ).toBeChecked();
			await expect( status( page, 'Plugin activated.' ) ).toHaveCount( 0 );
			answer();
			await expect( status( page, 'Plugin activated.' ) ).toHaveCount( 1 );
			await expect( toggle ).toBeChecked();
			// It prints a random line of the song. One that the user has seen before is in the tray.
			await expect( page.locator( '#dolly' ) ).toHaveCount( 1 );

			await toggle.click();
			await expect
				.poll( () => page.evaluate( () => window.e2eAsked ) )
				.toBe( true );
			await expect( toggle ).toBeEnabled();
			await expect( toggle ).toBeChecked();

			await toggle.press( 'Space' );
			await expect(
				status( page, 'Plugin deactivated.' )
			).toHaveCount( 1 );
			await expect( toggle ).not.toBeChecked();
			// The list has new data now, but the switch is the same.
			await expect( toggle ).toBeFocused();

			// The views of the list are tabs.
			await app.getByRole( 'link', { name: /^Must-Use/ } ).click();
			await expect( page ).toHaveURL( /plugin_status=mustuse/ );
			await expect( toggle ).toHaveCount( 0 );
			await app.getByRole( 'link', { name: /^All/ } ).click();
			await expect( toggle ).toBeVisible();
			await expectSamePage();
			// The scripts ran again each time, apart from the one that can stay.
			expect( errors ).toEqual( [] );
			expect( await page.evaluate( () => window.e2eStores ) ).toBe( 1 );
			await page.evaluate( () =>
				window.dispatchEvent( new Event( 'hashchange' ) )
			);
			expect( await page.evaluate( () => window.e2eStoreHeard ) ).toBe(
				true
			);

			await app
				.getByRole( 'row' )
				.filter( { hasText: 'Hello Dolly' } )
				.getByRole( 'button', { name: 'Actions', exact: true } )
				.click();
			await page
				.getByRole( 'menuitem', { name: 'Hello settings' } )
				.click();
			await expect( page ).toHaveURL(
				/options-general\.php\?from=hello/
			);
		} );

		test( 'installs, updates and deletes a plugin', async ( {
			admin,
			muPlugin,
			page,
			requestUtils,
		} ) => {
			// The same as what the plugin directory says about an update.
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_updates',
				`add_filter( 'upgrader_pre_download', function ( $reply, $package ) {
					if ( 'e2e' !== $package ) {
						return $reply;
					}
					$file = wp_tempnam( 'e2e-test-plugin.zip' );
					file_put_contents( $file, base64_decode( '${ await readZip( '2.0' ) }' ) );
					return $file;
				}, 10, 2 );
				add_filter( 'site_transient_update_plugins', function ( $updates ) {
					$file = '${ PLUGIN }.php';
					if ( ! file_exists( WP_PLUGIN_DIR . "/$file" ) || str_contains( file_get_contents( WP_PLUGIN_DIR . "/$file" ), 'Version: 2.0' ) ) {
						return $updates;
					}
					$updates           = is_object( $updates ) ? clone $updates : (object) array( 'checked' => array( $file => '1.0' ) );
					$updates->response = array( $file => (object) array( 'id' => $file, 'slug' => 'e2e-test-plugin', 'plugin' => $file, 'new_version' => '2.0', 'package' => 'e2e', 'url' => '' ) ) + ( $updates->response ?? array() );
					return $updates;
				} );`
			);
			const upload = async () => {
				await admin.visitAdminPage( 'plugin-install.php' );
				await getApp( page )
					.getByRole( 'button', { name: 'Upload plugin' } )
					.click();
				const dialog = page.getByRole( 'dialog' );
				await dialog
					.getByLabel( 'Plugin zip file' )
					.setInputFiles(
						'tests/e2e/assets/e2e-test-plugin-1.0.zip'
					);
				await expect( dialog ).toContainText(
					'e2e-test-plugin-1.0.zip'
				);
				await dialog
					.getByRole( 'button', { name: 'Install', exact: true } )
					.click();
				await expect( getApp( page ) ).toContainText(
					/Plugin installed successfully|already installed/
				);
			};
			await deletePlugin( requestUtils );
			await upload();
			const expectSamePage = await markPage( page );

			// The answer to the upload has links to what comes next.
			await getApp( page )
				.getByRole( 'link', { name: 'Activate Plugin' } )
				.click();
			await expect( getApp( page ) ).toContainText( 'Plugin activated.' );
			const row = getApp( page )
				.getByRole( 'row' )
				.filter( { hasText: 'E2E Test Plugin' } );
			await expect( row ).toContainText( '1.0' );

			// The link in the text does the same as the action.
			const update = row.getByRole( 'link', { name: /^Update .+ now$/ } );
			await update.click();
			await expect( update ).toHaveCount( 0 );
			await expect( row ).toContainText( '2.0' );

			await row.getByRole( 'switch' ).click();
			await expect( row.getByRole( 'switch' ) ).not.toBeChecked();
			await row
				.getByRole( 'button', { name: 'Actions', exact: true } )
				.click();
			await page.getByRole( 'menuitem', { name: /^Delete/ } ).click();
			await page
				.getByRole( 'dialog' )
				.getByRole( 'button', { name: 'Delete' } )
				.click();
			await expect( row ).toHaveCount( 0 );
			await expectSamePage();
			const plugins = await requestUtils.rest( {
				path: '/wp/v2/plugins',
			} );
			expect( plugins.map( ( { plugin } ) => plugin ) ).not.toContain(
				PLUGIN
			);

			// The screen with all updates.
			await upload();
			await markPage( page );
			await page.locator( '#menu-dashboard > a' ).hover();
			await page
				.locator( '#menu-dashboard .wp-submenu' )
				.getByRole( 'link', { name: /^Updates/ } )
				.click();
			await expect( heading( page, 'WordPress updates' ) ).toBeVisible();
			const app = getApp( page );
			const checkbox = app.getByRole( 'checkbox', {
				name: 'Select E2E Test Plugin',
			} );
			await checkbox.check();
			await app
				.getByRole( 'button', { name: 'Update plugins (1)' } )
				.click();
			await expect( checkbox ).toHaveCount( 0 );
			await expectSamePage();
			await deletePlugin( requestUtils );
		} );

		test( 'searches and activates themes', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await requestUtils.activateTheme( 'twentytwentyone' );
			await admin.visitAdminPage( 'themes.php' );
			const app = getApp( page );
			await expect( heading( page, 'Themes' ) ).toBeVisible();
			const expectSamePage = await markPage( page );

			// The version and the author are only in the details.
			const card = app
				.getByRole( 'gridcell' )
				.filter( { hasText: 'Active' } );
			await expect( card ).toContainText( 'Twenty Twenty-One' );
			await expect( card ).not.toContainText( 'Version' );

			await app.getByRole( 'searchbox' ).fill( 'Twenty Twenty-Two' );
			await app.getByText( 'Twenty Twenty-Two', { exact: true } ).click();
			await expect( page ).toHaveURL( /theme=twentytwentytwo/ );
			const dialog = page.getByRole( 'dialog', {
				name: 'Twenty Twenty-Two',
				exact: true,
			} );
			await expect( dialog ).toContainText( 'By the WordPress team' );
			await expect( dialog ).toContainText( 'Version' );
			await expectSamePage();
			// The drawer has a URL.
			await page.reload();
			await markPage( page );
			await dialog.getByRole( 'button', { name: 'Activate' } ).click();
			// It changes the site for everyone, so there is a question first.
			await page
				.getByRole( 'dialog', { name: 'Activate “Twenty Twenty-Two”?' } )
				.getByRole( 'button', { name: 'Activate' } )
				.click();
			await expect( dialog ).toBeHidden();
			await expect( app ).toContainText( 'New theme activated.' );
			await expectSamePage();
			await requestUtils.activateTheme( 'twentytwentyone' );
		} );

		test( 'edits the file of a plugin', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await requestUtils.deactivatePlugin( 'hello-dolly' );
			await admin.visitAdminPage( 'users.php' );
			await expect( heading( page, 'Users' ) ).toBeVisible();
			const expectSamePage = await markPage( page );
			await page.locator( '#menu-plugins > a' ).hover();
			await page
				.locator( '#menu-plugins .wp-submenu' )
				.getByRole( 'link', { name: 'Plugin File Editor' } )
				.click();
			const app = getApp( page );
			// WordPress only warns a user once.
			await page.addLocatorHandler(
				page.getByRole( 'button', { name: 'I understand' } ),
				( button ) => button.click()
			);
			await expect( app.locator( '.CodeMirror' ) ).toBeVisible();
			const update = app.getByRole( 'button', { name: 'Save' } );
			await app.locator( '.CodeMirror-line' ).first().click();
			await page.keyboard.type( ' ' );
			await update.click();
			await expect(
				page
					.getByTestId( 'snackbar' )
					.filter( { hasText: 'File edited successfully.' } )
			).toBeVisible();
			await expect( update ).toBeDisabled();
			// The file belongs to the site, so it gets its content back.
			await app.locator( '.CodeMirror-line' ).first().click();
			await page.keyboard.press( 'ControlOrMeta+z' );
			await expect( update ).toBeEnabled();
			const saved = page.waitForResponse( '**/admin-ajax.php' );
			await update.click();
			await saved;
			await expect( update ).toBeDisabled();
			await expectSamePage();
		} );

		test( 'removes what a script moved out of a screen, with the screen', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'about.php' );
			const name = `moved-${ randomUUID() }`;
			// Like the scripts of many dialogs, which move them out of the content.
			await page.evaluate( ( id ) => {
				const section = document.querySelector(
					'#wp-admin-app .about__section'
				);
				section.dataset.e2e = id;
				document.body.append( section );
			}, name );
			await expect(
				page.locator( `[data-e2e="${ name }"]` )
			).toHaveCount( 1 );
			await page.evaluate( () =>
				document.querySelector( '#menu-users > a' ).click()
			);
			await expect( heading( page, 'Users' ) ).toBeVisible();
			await expect(
				page.locator( `[data-e2e="${ name }"]` )
			).toHaveCount( 0 );
		} );
	}
);
