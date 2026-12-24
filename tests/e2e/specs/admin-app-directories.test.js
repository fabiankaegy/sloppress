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
import { markPage } from '../utils/admin-app';

const PLUGIN = 'e2e-test-plugin/e2e-test-plugin';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

/** A card is the item of a list. */
const getCard = ( page, name ) =>
	getApp( page )
		.getByRole( 'listitem' )
		.filter( { has: page.getByRole( 'heading', { name, exact: true } ) } );

/**
 * Answers in place of the plugin directory, with 40 plugins on two pages.
 *
 * @param {Object} page     The page.
 * @param {Object} muPlugin The fixture for plugins.
 * @return {Promise<void>}
 */
const addDirectory = async ( page, muPlugin ) => {
	const zip = await readFile( 'tests/e2e/assets/e2e-test-plugin-1.0.zip' );
	await addPagePlugin(
		page,
		muPlugin,
		'e2e_admin_app_directory',
		`add_filter( 'plugins_api', function ( $result, $action, $args ) {
			$plugins = array( array( 'E2E Test Plugin', 'e2e-test-plugin' ), array( 'Green Tea', 'green-tea' ) );
			for ( $number = 3; $number <= 40; $number++ ) {
				$plugins[] = array( "Tea $number", "tea-$number" );
			}
			$plugins = array_map(
				fn( $plugin ) => array(
					'name'              => $plugin[0],
					'slug'              => $plugin[1],
					'version'           => '1.0',
					'author'            => '<a href="https://example.com">Ada</a>',
					'author_profile'    => '',
					'requires'          => '6.0',
					'requires_php'      => '7.4',
					'requires_plugins'  => array(),
					'tested'            => '99.0',
					'rating'            => 90,
					'ratings'           => array(),
					'num_ratings'       => 12,
					'active_installs'   => 300,
					'last_updated'      => gmdate( 'Y-m-d g:ia', time() - 2 * DAY_IN_SECONDS ) . ' GMT',
					'homepage'          => '',
					'short_description' => "About {$plugin[0]}.",
					'icons'             => array( 'default' => includes_url( 'images/w-logo-blue.png' ) ),
					'download_link'     => 'e2e',
				),
				$plugins
			);
			if ( 'plugin_information' === $action ) {
				$plugin = array_find( $plugins, fn( $plugin ) => $plugin['slug'] === $args->slug );
				if ( ! $plugin ) {
					return new WP_Error( 'missing', 'Plugin not found.' );
				}
				$plugin['sections'] = array( 'description' => '<p>All about it.</p>', 'changelog' => '<p>First version.</p>' );
				return (object) $plugin;
			}
			if ( isset( $args->search ) ) {
				if ( 'broken' === $args->search ) {
					return new WP_Error( 'e2e', 'The directory is closed.' );
				}
				$plugins = array_values( array_filter( $plugins, fn( $plugin ) => false !== stripos( $plugin['name'], $args->search ) ) );
			}
			$total = count( $plugins );
			$plugins = array_slice( $plugins, ( $args->page - 1 ) * 36, 36 );
			return (object) array( 'info' => array( 'page' => $args->page, 'pages' => ceil( $total / 36 ), 'results' => $total ), 'plugins' => $plugins );
		}, 10, 3 );
		add_filter( 'upgrader_pre_download', function ( $reply, $package ) {
			if ( 'e2e' !== $package ) {
				return $reply;
			}
			$file = wp_tempnam( 'e2e-test-plugin.zip' );
			file_put_contents( $file, base64_decode( '${ zip.toString( 'base64' ) }' ) );
			return $file;
		}, 10, 2 );
		add_filter( 'plugin_install_action_links', function ( $links, $plugin ) {
			if ( 'green-tea' === ( (array) $plugin )['slug'] ) {
				$links[] = '<a href="https://example.com/tea">Try it first</a>';
			}
			return $links;
		}, 10, 2 );`
	);
};

const deletePlugin = async ( requestUtils ) => {
	const plugins = await requestUtils.rest( { path: '/wp/v2/plugins' } );
	if ( plugins.some( ( { plugin } ) => plugin === PLUGIN ) ) {
		await requestUtils.rest( {
			method: 'PUT',
			path: `/wp/v2/plugins/${ PLUGIN }`,
			data: { status: 'inactive' },
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/plugins/${ PLUGIN }`,
		} );
	}
};

test.use( { extraHTTPHeaders: {} } );

test.describe(
	'The plugin directory in the admin app',
	{ lock: [ PLUGINS, UPGRADER ] },
	() => {
		test.beforeEach( async ( { page, muPlugin } ) => {
			await addDirectory( page, muPlugin );
		} );

		test( 'searches and has pages', async ( { admin, page } ) => {
			await admin.visitAdminPage( 'plugin-install.php', 'tab=popular' );
			const app = getApp( page );
			await expect( app ).toContainText( '40 plugins' );
			const card = getCard( page, 'Green Tea' );
			await expect( card ).toContainText( 'About Green Tea.' );
			await expect( card ).toContainText( 'Updated 2 days ago' );
			await expect(
				card.getByText( '4.5 out of 5 stars from 12 ratings' )
			).toBeAttached();
			await expect(
				card.getByRole( 'link', { name: 'Try it first' } )
			).toHaveAttribute( 'href', 'https://example.com/tea' );

			await app.getByRole( 'button', { name: 'Next page' } ).click();
			await expect( getCard( page, 'Tea 40' ) ).toBeVisible();
			await expect( card ).toHaveCount( 0 );
			await expect( page ).toHaveURL( /tab=popular.*paged=2/ );

			const search = app.getByRole( 'searchbox' );
			await search.fill( 'green' );
			await expect( app ).toContainText( '1 plugin' );
			await expect( card ).toBeVisible();
			await expect( page ).toHaveURL( /s=green&type=term/ );
			await expect( search ).toBeFocused();

			await search.fill( 'coffee' );
			await expect( app ).toContainText( 'Nothing found' );
			await app.getByRole( 'button', { name: 'Clear search' } ).click();
			await expect( search ).toHaveValue( '' );
			await expect( search ).toBeFocused();
			await expect( app ).not.toContainText( 'Nothing found' );

			await search.fill( 'broken' );
			await expect( app ).toContainText( 'The directory is closed.' );
			await expect(
				app.getByRole( 'button', { name: 'Try again' } )
			).toBeVisible();
		} );

		test( 'shows the details of a plugin, also from its address', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'plugin-install.php', 'tab=popular' );
			const name = getCard( page, 'Green Tea' ).getByRole( 'button', {
				name: 'Green Tea',
				exact: true,
			} );
			await name.click();
			const details = page.getByRole( 'dialog', { name: 'Green Tea' } );
			await expect( details ).toContainText( 'All about it.' );
			await expect( details ).toContainText( '6.0 or higher' );
			await details.getByRole( 'tab', { name: 'Changelog' } ).click();
			await expect( details ).toContainText( 'First version.' );
			await expect( page ).toHaveURL( /plugin=green-tea/ );

			await page.reload();
			await expect( details ).toContainText( 'All about it.' );
			await page.keyboard.press( 'Escape' );
			await expect( details ).toHaveCount( 0 );
			await expect( page ).not.toHaveURL( /plugin=/ );
		} );

		test( 'installs and activates a plugin in its place', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await deletePlugin( requestUtils );
			await admin.visitAdminPage( 'plugin-install.php', 'tab=popular' );
			await markPage( page );
			const card = getCard( page, 'E2E Test Plugin' );
			await card
				.getByRole( 'button', { name: /^Install E2E Test Plugin/ } )
				.click();
			await card
				.getByRole( 'button', { name: /^Activate E2E Test Plugin/ } )
				.click();
			await expect( card ).toContainText( 'Active' );
			await expect( card.getByRole( 'button' ) ).toHaveCount( 1 );
			expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
				true
			);

			const { status } = await requestUtils.rest( {
				path: `/wp/v2/plugins/${ PLUGIN }`,
			} );
			expect( status ).toBe( 'active' );
			await deletePlugin( requestUtils );
		} );
	}
);
