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
import { markPage, openWithoutRequests } from '../utils/admin-app';

const PLUGIN = 'e2e-test-plugin/e2e-test-plugin';
const THEME = 'e2e-test-theme';
const THEME_ZIP = 'tests/e2e/assets/e2e-test-theme.zip';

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
		}, 10, 2 );
		add_filter( 'plugin_row_meta', function ( $links, $file ) {
			if ( 'hello.php' === $file ) {
				$links[] = '<a class="thickbox open-plugin-details-modal" href="' . self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=green-tea&section=changelog&TB_iframe=true&width=600' ) . '">About Green Tea</a>';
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

/**
 * Answers in place of the theme directory, with 30 themes on two pages. Every tenth has wide blocks.
 *
 * @param {Object} page     The page.
 * @param {Object} muPlugin The fixture for plugins.
 * @return {Promise<void>}
 */
const addThemeDirectory = async ( page, muPlugin ) =>
	addPagePlugin(
		page,
		muPlugin,
		'e2e_admin_app_themes',
		`add_filter( 'themes_api', function ( $result, $action, $args ) {
			$themes = array( array( 'E2E Test Theme', '${ THEME }' ) );
			for ( $number = 2; $number <= 30; $number++ ) {
				$themes[] = array( "Leaf $number", "leaf-$number" );
			}
			$themes = array_map(
				fn( $theme, $index ) => (object) array(
					'name'            => $theme[0],
					'slug'            => $theme[1],
					'version'         => '1.0',
					'author'          => array( 'display_name' => 'Ada' ),
					'requires'        => '6.0',
					'requires_php'    => 1 === $index ? '99.0' : '7.4',
					'rating'          => 90,
					'num_ratings'     => 12,
					'active_installs' => 300,
					'last_updated'    => gmdate( 'Y-m-d g:ia', time() - 2 * DAY_IN_SECONDS ) . ' GMT',
					'homepage'        => 'https://example.com/',
					'preview_url'     => 'https://example.com/preview',
					'description'     => "About {$theme[0]}.",
					'screenshot_url'  => includes_url( 'images/w-logo-blue.png' ),
					'download_link'   => 'e2e-theme',
					'tags'            => 0 === $index % 10 ? array( 'wide-blocks' => 'Wide Blocks' ) : array(),
				),
				$themes,
				array_keys( $themes )
			);
			if ( 'theme_information' === $action ) {
				return array_find( $themes, fn( $theme ) => $theme->slug === $args->slug );
			}
			if ( isset( $args->search ) ) {
				$themes = array_values( array_filter( $themes, fn( $theme ) => false !== stripos( $theme->name, $args->search ) ) );
			}
			foreach ( (array) ( $args->tag ?? array() ) as $tag ) {
				$themes = array_values( array_filter( $themes, fn( $theme ) => isset( $theme->tags[ $tag ] ) ) );
			}
			$total = count( $themes );
			$themes = array_slice( $themes, ( $args->page - 1 ) * 24, 24 );
			return (object) array( 'info' => array( 'page' => $args->page, 'pages' => ceil( $total / 24 ), 'results' => $total ), 'themes' => $themes );
		}, 10, 3 );
		add_filter( 'upgrader_pre_download', function ( $reply, $package ) {
			if ( 'e2e-theme' !== $package ) {
				return $reply;
			}
			$file = wp_tempnam( 'e2e-test-theme.zip' );
			file_put_contents( $file, base64_decode( '${ await readFile(
				THEME_ZIP,
				'base64'
			) }' ) );
			return $file;
		}, 10, 2 );
		add_action( 'admin_init', function () {
			if ( isset( $_GET['e2e-delete-theme'] ) ) {
				delete_theme( '${ THEME }' );
			}
		} );`
	);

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
			// The first one is the icon in the field.
			await app
				.getByRole( 'button', { name: 'Clear search' } )
				.last()
				.click();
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

		test( 'shows the details for a link to the page of WordPress', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'plugins.php' );
			const checkPage = await markPage( page );
			await getApp( page )
				.getByRole( 'row' )
				.filter( { hasText: 'Hello Dolly' } )
				.getByRole( 'button', { name: 'Actions', exact: true } )
				.click();
			await page
				.getByRole( 'menuitem', { name: 'About Green Tea' } )
				.click();
			const details = page.getByRole( 'dialog', { name: 'Green Tea' } );
			await expect( details ).toContainText( 'First version.' );
			await expect( page.locator( '#TB_window' ) ).toHaveCount( 0 );
			await page.keyboard.press( 'Escape' );
			await expect( details ).toHaveCount( 0 );
			await checkPage();

			// In a new tab, or from another place.
			await page.goto(
				'/wp-admin/plugin-install.php?tab=plugin-information&plugin=green-tea&section=changelog&TB_iframe=true'
			);
			await expect( page ).toHaveURL(
				/plugin-install\.php\?plugin=green-tea&section=changelog$/
			);
			await expect( details ).toContainText( 'First version.' );
			await page.keyboard.press( 'Escape' );
			await expect( page ).not.toHaveURL( /plugin=|section=/ );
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

test.describe(
	'The theme directory in the admin app',
	{ lock: [ PLUGINS, UPGRADER ] },
	() => {
		test.beforeEach( async ( { admin, page, muPlugin } ) => {
			await addThemeDirectory( page, muPlugin );
			await admin.visitAdminPage( 'index.php', 'e2e-delete-theme=1' );
		} );

		test.afterEach( async ( { admin } ) => {
			await admin.visitAdminPage( 'index.php', 'e2e-delete-theme=1' );
		} );

		test( 'searches, filters and has pages', async ( { admin, page } ) => {
			await openWithoutRequests(
				page,
				'/wp-admin/theme-install.php',
				() => expect( getCard( page, 'Leaf 2' ) ).toBeVisible()
			);

			await admin.visitAdminPage( 'theme-install.php' );
			const app = getApp( page );
			await expect( app ).toContainText( '30 themes' );
			await expect( getCard( page, 'Leaf 2' ) ).toContainText(
				'This theme does not work with your version of PHP.'
			);
			await expect(
				getCard( page, 'Leaf 2' ).getByRole( 'button' )
			).toHaveCount( 1 );

			await app.getByRole( 'button', { name: 'Next page' } ).click();
			await expect( getCard( page, 'Leaf 30' ) ).toBeVisible();
			await expect( page ).toHaveURL( /browse=popular&paged=2/ );

			await app.getByRole( 'button', { name: 'Add filter' } ).click();
			await page
				.getByRole( 'checkbox', { name: 'Wide Blocks' } )
				.click();
			await expect( app ).toContainText( '3 themes' );
			await expect( page ).toHaveURL( /features=wide-blocks/ );
			await page.keyboard.press( 'Escape' );
			await expect(
				app.getByRole( 'button', { name: '1 feature' } )
			).toBeVisible();

			await app.getByRole( 'searchbox' ).fill( 'leaf' );
			await expect( app ).toContainText( '2 themes' );
			await expect( page ).toHaveURL(
				/search=leaf&features=wide-blocks/
			);
			await app.getByRole( 'searchbox' ).fill( 'coffee' );
			await expect( app ).toContainText( 'Nothing found' );
		} );

		test( 'shows the details of a theme, also from its address', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'theme-install.php' );
			await getCard( page, 'Leaf 3' )
				.getByRole( 'button', { name: 'Leaf 3', exact: true } )
				.click();
			await expect(
				page.getByRole( 'dialog', { name: 'Leaf 3' } )
			).toContainText( 'About Leaf 3.' );
			await expect( page ).toHaveURL( /theme=leaf-3/ );
			await page.keyboard.press( 'Escape' );
			await expect( page ).not.toHaveURL( /theme=/ );

			// It is on the second page.
			await admin.visitAdminPage( 'theme-install.php', 'theme=leaf-30' );
			const details = page.getByRole( 'dialog', { name: 'Leaf 30' } );
			await expect( details ).toContainText( '6.0 or higher' );
			await expect(
				details.getByRole( 'link', { name: 'Preview' } )
			).toHaveAttribute( 'href', 'https://example.com/preview' );
		} );

		test( 'installs a theme, and asks before it changes the site', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await admin.visitAdminPage( 'theme-install.php' );
			await markPage( page );
			const card = getCard( page, 'E2E Test Theme' );
			await card
				.getByRole( 'button', { name: 'Install E2E Test Theme' } )
				.click();
			await card
				.getByRole( 'button', { name: 'Activate E2E Test Theme' } )
				.click();
			const [ theme ] = await requestUtils.rest( {
				path: '/wp/v2/themes?status=active',
			} );
			await page
				.getByRole( 'dialog' )
				.getByRole( 'button', { name: 'Activate' } )
				.click();
			await expect( page ).toHaveURL( /themes\.php/ );
			await expect
				.poll( async () => {
					const [ { stylesheet } ] = await requestUtils.rest( {
						path: '/wp/v2/themes?status=active',
					} );
					return stylesheet;
				} )
				.toBe( THEME );
			expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
				true
			);
			await requestUtils.activateTheme( theme.stylesheet );
		} );

		test( 'uploads a theme, and asks before it replaces one', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'theme-install.php' );
			await markPage( page );
			const app = getApp( page );
			const upload = async ( file ) => {
				await app
					.getByRole( 'button', { name: 'Upload theme' } )
					.click();
				const dialog = page.getByRole( 'dialog' );
				await dialog.getByLabel( 'Theme zip file' ).setInputFiles( file );
				await dialog.getByRole( 'button', { name: 'Install' } ).click();
			};

			// The dialog stays open, for another file.
			await upload( {
				name: 'broken.zip',
				mimeType: 'application/zip',
				buffer: Buffer.from( 'Not a file.' ),
			} );
			await expect(
				page.getByText( 'Incompatible Archive.' ).first()
			).toBeVisible();
			await page.getByRole( 'button', { name: 'Cancel' } ).click();

			await upload( THEME_ZIP );
			await expect(
				app.getByRole( 'heading', {
					name: 'Theme installed successfully.',
				} )
			).toBeVisible();
			await app
				.getByRole( 'link', { name: 'Go to Themes page' } )
				.click();
			await expect(
				app.getByRole( 'heading', { name: 'Themes', exact: true } )
			).toBeVisible();
			// This has to be the directory again, and not the result of the upload.
			await page
				.getByRole( 'link', { name: 'Add theme', exact: true } )
				.first()
				.click();
			await upload( 'tests/e2e/assets/e2e-test-theme-2.0.zip' );
			await expect(
				app.getByRole( 'heading', {
					name: 'This theme is already installed.',
				} )
			).toBeVisible();
			await expect(
				app.getByRole( 'row', { name: 'Version 1.0 2.0' } )
			).toBeVisible();
			await app
				.getByRole( 'link', { name: /^Replace installed/ } )
				.click();
			await expect(
				app.getByRole( 'heading', {
					name: 'Theme updated successfully.',
				} )
			).toBeVisible();
			expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
				true
			);
		} );
	}
);
