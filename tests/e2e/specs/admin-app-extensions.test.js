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

const PLUGIN = 'e2e-test-plugin/e2e-test-plugin';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const heading = ( page, name ) =>
	getApp( page ).getByRole( 'heading', { level: 1, name, exact: true } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

/**
 * Marks the page, to notice when it loads again.
 *
 * @param {Object} page The page.
 * @return {Promise<Function>} Checks that it is still the same page.
 */
const markPage = async ( page ) => {
	await page.evaluate( () => ( window.isSameDocument = true ) );
	return async () =>
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
};

const readZip = async ( version ) =>
	( await readFile( `tests/e2e/assets/e2e-test-plugin-${ version }.zip` ) ).toString(
		'base64'
	);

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
				add_action( 'admin_footer-plugins.php', function () {
					?>
					<script>
						jQuery( 'tr[data-slug="hello-dolly"] .deactivate a' ).on( 'click', function ( event ) {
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
			await admin.visitAdminPage( 'plugins.php' );
			const app = getApp( page );
			const toggle = app.getByRole( 'switch', {
				name: 'Hello Dolly is active',
			} );
			await expect( toggle ).not.toBeChecked();
			await expect( app ).toContainText( 'A note about Hello Dolly' );
			const expectSamePage = await markPage( page );

			await toggle.click();
			await expect( snackbar( page, 'Plugin activated.' ) ).toBeVisible();
			await expect( toggle ).toBeChecked();
			// It prints a line of the song in the notices.
			await expect( page.locator( '#dolly' ) ).toBeVisible();

			await toggle.click();
			await expect
				.poll( () => page.evaluate( () => window.e2eAsked ) )
				.toBe( true );
			await expect( toggle ).toBeEnabled();
			await expect( toggle ).toBeChecked();

			await toggle.click();
			await expect(
				snackbar( page, 'Plugin deactivated.' )
			).toBeVisible();
			await expect( toggle ).not.toBeChecked();

			// The views of the list are tabs.
			await app
				.getByRole( 'link', { name: /^Must-Use/ } )
				.click();
			await expect( page ).toHaveURL( /plugin_status=mustuse/ );
			await expect( toggle ).toHaveCount( 0 );
			await app.getByRole( 'link', { name: /^All/ } ).click();
			await expect( toggle ).toBeVisible();
			await expectSamePage();

			await app
				.getByRole( 'row' )
				.filter( { hasText: 'Hello Dolly' } )
				.getByRole( 'button', { name: 'Actions', exact: true } )
				.click();
			await page
				.getByRole( 'menuitem', { name: 'Hello settings' } )
				.click();
			await expect( page ).toHaveURL( /options-general\.php\?from=hello/ );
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
					.getByRole( 'link', { name: 'Upload Plugin' } )
					.click();
				await expect(
					getApp( page ).getByRole( 'link', { name: 'Browse Plugins' } )
				).toBeVisible();
				await page
					.locator( '#pluginzip' )
					.setInputFiles( 'tests/e2e/assets/e2e-test-plugin-1.0.zip' );
				await getApp( page )
					.getByRole( 'button', { name: 'Install Now', exact: true } )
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
			await expect( heading( page, 'WordPress Updates' ) ).toBeVisible();
			const app = getApp( page );
			await app.getByLabel( 'Select E2E Test Plugin' ).check();
			await app
				.getByRole( 'button', { name: 'Update Plugins' } )
				.first()
				.click();
			await expect(
				app.getByLabel( 'Select E2E Test Plugin' )
			).toHaveCount( 0 );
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

			await app.getByRole( 'searchbox' ).fill( 'Twenty Twenty-Two' );
			await app.getByText( 'Twenty Twenty-Two', { exact: true } ).click();
			await expect( page ).toHaveURL( /theme=twentytwentytwo/ );
			const dialog = page.getByRole( 'dialog', {
				name: 'Twenty Twenty-Two',
			} );
			await expectSamePage();
			// The dialog has a URL.
			await page.reload();
			await markPage( page );
			await dialog.getByRole( 'button', { name: 'Activate' } ).click();
			await expect( dialog ).toBeHidden();
			await expect( app ).toContainText( 'New theme activated.' );
			await expectSamePage();
			await requestUtils.activateTheme( 'twentytwentyone' );
		} );

		test( 'keeps the widgets of the dashboard as the user puts them', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const post = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/posts',
				data: { title: 'With a comment', status: 'publish' },
			} );
			await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/comments',
				data: { post: post.id, content: 'A comment' },
			} );
			await admin.visitAdminPage( 'edit.php' );
			await expect( heading( page, 'Posts' ) ).toBeVisible();
			const expectSamePage = await markPage( page );
			await page.locator( '#menu-dashboard > a' ).click();
			await expect( heading( page, 'Dashboard' ) ).toBeVisible();

			const app = getApp( page );
			// The filters of the comments stay in their widget.
			await expect(
				app.locator( '#dashboard_activity .subsubsub' )
			).toBeVisible();
			const glance = app.locator( '#dashboard_right_now' );
			const toggle = async () => {
				const response = page.waitForResponse( /admin-ajax\.php/ );
				await glance.hover();
				await glance
					.getByRole( 'button', { name: 'Show or hide panel' } )
					.click();
				await response;
			};
			await expect( glance.locator( '.inside' ) ).toBeVisible();
			await toggle();
			await expect( glance.locator( '.inside' ) ).toBeHidden();

			await app
				.getByRole( 'button', { name: 'Options', exact: true } )
				.click();
			await page
				.getByRole( 'menuitem', { name: 'Screen Options' } )
				.click();
			const option = page.getByRole( 'dialog' ).getByLabel( 'Activity' );
			await option.uncheck();
			await expect( app.locator( '#dashboard_activity' ) ).toBeHidden();
			await option.check();
			await expect( app.locator( '#dashboard_activity' ) ).toBeVisible();
			await page.keyboard.press( 'Escape' );
			await expectSamePage();

			// The URL without a file is the dashboard as well.
			await page.goto( '/wp-admin/' );
			await expect( heading( page, 'Dashboard' ) ).toBeVisible();
			await expect( glance.locator( '.inside' ) ).toBeHidden();
			await toggle();
			await expect( glance.locator( '.inside' ) ).toBeVisible();
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/posts/${ post.id }`,
				params: { force: true },
			} );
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
			await app.getByRole( 'button', { name: 'Update File' } ).click();
			await expect( app.locator( '.editor-notices' ) ).toContainText(
				'File edited successfully.'
			);
			await expectSamePage();
		} );

		test( 'removes the warning of the editor with its screen', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'plugin-editor.php' );
			const name = `moved-${ randomUUID() }`;
			// Like the script of the warning, which moves it out of the content.
			await page.evaluate( ( id ) => {
				const form = document.querySelector( '#wp-admin-app #template' );
				form.dataset.e2e = id;
				document.body.append( form );
			}, name );
			await expect( page.locator( `[data-e2e="${ name }"]` ) ).toHaveCount(
				1
			);
			await page.evaluate( () =>
				document.querySelector( '#menu-users > a' ).click()
			);
			await expect( heading( page, 'Users' ) ).toBeVisible();
			await expect( page.locator( `[data-e2e="${ name }"]` ) ).toHaveCount(
				0
			);
		} );
	}
);
