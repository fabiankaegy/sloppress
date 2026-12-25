/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const ICON =
	'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciLz4=';

const TOOLBAR_HEIGHT = 32;

// WordPress remembers the choice of the classic list, which other tests make.
const LIST_URL = '/wp-admin/edit.php?posts_list=app';

// The design is for the screens of the admin app.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'Toolbar', () => {
	test( 'centers the icon and the count of a plugin, and leaves room for its text', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_toolbar_items',
			`add_action( 'admin_bar_menu', function ( $bar ) {
				$bar->add_node( array(
					'id'    => 'e2e-seo',
					'href'  => '#',
					'title' => '<div class="e2e-icon" style="background-image: url(${ ICON })"><span class="screen-reader-text">SEO</span></div><span class="wp-ui-notification">3</span><span class="update-plugins count-0">0</span>',
				) );
				$bar->add_node( array( 'id' => 'e2e-badge', 'href' => '#', 'title' => '<span>Coming soon</span>' ) );
			}, 99 );
			add_action( 'admin_head', function () {
				echo '<style>
					#wpadminbar .quicklinks #wp-admin-bar-e2e-badge a.ab-item { height: 18px; line-height: 17px; background: #fff; color: #000; }
					#wpadminbar .e2e-icon { height: 30px; width: 26px; padding-top: 6px; }
				</style>';
			} );`
		);
		await page.setViewportSize( { width: 1440, height: 900 } );
		await admin.visitAdminPage( 'index.php' );

		const item = page.locator( '#wp-admin-bar-e2e-seo' );
		for ( const part of [ '.e2e-icon', '.wp-ui-notification' ] ) {
			const { y, height } = await item.locator( part ).boundingBox();
			expect( y + height / 2 ).toBe( TOOLBAR_HEIGHT / 2 );
		}
		await expect( item.locator( '.e2e-icon' ) ).toHaveCSS(
			'width',
			'24px'
		);
		await expect( item.locator( '.update-plugins' ) ).toBeHidden();

		// Its background does not cover the border around it.
		const [ room, text ] = await page
			.locator( '#wp-admin-bar-e2e-badge > .ab-item' )
			.evaluate( ( element ) => [
				element.clientHeight,
				parseFloat( getComputedStyle( element ).lineHeight ),
			] );
		expect( room ).toBeGreaterThanOrEqual( text );
	} );

	test( 'opens the command palette also when its scripts are not there yet', async ( {
		page,
	} ) => {
		const palette = page.getByRole( 'dialog', { name: 'Command palette' } );
		const actions = [
			() =>
				page
					.getByRole( 'menuitem', { name: 'Open command palette' } )
					.click( { noWaitAfter: true } ),
			() => page.keyboard.press( 'ControlOrMeta+k' ),
		];
		for ( const act of actions ) {
			let loadScripts;
			const scriptsLoad = new Promise(
				( resolve ) => ( loadScripts = resolve )
			);
			await page.route( /\/commands(\.min)?\.js/, async ( route ) => {
				await scriptsLoad;
				await route.continue();
			} );
			await page.goto( LIST_URL, { waitUntil: 'commit' } );
			await expect(
				page.getByRole( 'menuitem', { name: 'Open command palette' } )
			).toBeVisible();
			await act();
			// The panel is there at once, and keeps the text.
			await expect( palette ).toBeVisible();
			await page.keyboard.type( 'media' );
			await expect( palette.getByRole( 'option' ) ).toHaveCount( 0 );
			loadScripts();
			await expect(
				palette.getByRole( 'option', { name: 'Media', exact: true } )
			).toBeVisible();
			await expect( palette ).toHaveCount( 1 );
			await expect( palette.getByRole( 'combobox' ) ).toHaveValue(
				'media'
			);
			await expect( palette.getByRole( 'combobox' ) ).toBeFocused();
			await page.unrouteAll( { behavior: 'ignoreErrors' } );
		}
	} );

	test( 'opens the command palette when only the toolbar is there', async ( {
		page,
		muPlugin,
	} ) => {
		// The rest of the page takes longer than the first click.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_slow_page',
			`add_action( 'in_admin_header', function () {
				echo str_repeat( ' ', 9000 );
				if ( ob_get_level() ) {
					ob_flush();
				}
				flush();
				usleep( 700000 );
			}, 99 );`
		);
		await page.goto( LIST_URL, { waitUntil: 'commit' } );
		await page
			.getByRole( 'menuitem', { name: 'Open command palette' } )
			.click( { noWaitAfter: true } );
		await expect(
			page.getByRole( 'dialog', { name: 'Command palette' } )
		).toBeVisible();
	} );

	test( 'loads the command palette after the page, with the scripts of plugins that add commands', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		const files = [];
		page.on( 'request', ( request ) => {
			if (
				request.resourceType() === 'script' &&
				request.url().includes( '/js/dist/' )
			) {
				files.push( request.url() );
			}
		} );
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_palette_scripts',
			`add_action( 'admin_enqueue_scripts', function ( $screen ) {
				foreach ( array( 'every' => true, 'users' => 'users.php' === $screen ) as $name => $is_here ) {
					if ( $is_here ) {
						wp_register_script( "e2e-$name", false, array( 'wp-commands' ), null, true );
						wp_enqueue_script( "e2e-$name" );
						wp_add_inline_script( "e2e-$name", "document.addEventListener( 'DOMContentLoaded', () => wp.data.dispatch( 'core/commands' ).registerCommand( { name: 'e2e/$name', label: 'E2E command $name', callback() {} } ) );" );
					}
				}
			} );`
		);
		await page.addInitScript( () => {
			window.addEventListener( 'DOMContentLoaded', () => {
				window.e2eHasPalette = !! window.wp?.commands;
			} );
		} );
		const palette = page.getByRole( 'dialog', { name: 'Command palette' } );
		const expectCommands = async ( names ) => {
			await page.keyboard.press( 'ControlOrMeta+k' );
			await palette.getByRole( 'combobox' ).fill( 'E2E command' );
			await expect(
				palette.getByRole( 'option', { name: 'E2E command' } )
			).toContainText( names.map( ( name ) => `E2E command ${ name }` ) );
			await page.keyboard.press( 'Escape' );
			await page.keyboard.press( 'Escape' );
			await expect( palette ).toBeHidden();
		};

		for ( const isIdle of [ true, false ] ) {
			if ( ! isIdle ) {
				// The next screen opens before the palette is there.
				await page.addInitScript( () => {
					window.requestIdleCallback = () => {};
				} );
			}
			files.length = 0;
			await admin.visitAdminPage( 'tools.php' );
			expect( await page.evaluate( () => window.e2eHasPalette ) ).toBe(
				false
			);
			if ( isIdle ) {
				await page.waitForFunction( () => window.wp.coreCommands );
				await expectCommands( [ 'every' ] );
			}
			await page.evaluate( () => ( window.e2eIsSamePage = true ) );
			await page
				.locator( '#adminmenu' )
				.getByRole( 'link', { name: 'Users', exact: true } )
				.click();
			await expect(
				page.getByRole( 'heading', { name: 'Users', level: 1 } )
			).toBeVisible();
			await page.waitForFunction( () => window.wp.coreCommands );
			await expectCommands( [ 'every', 'users' ] );
			expect( await page.evaluate( () => window.e2eIsSamePage ) ).toBe(
				true
			);
			expect( new Set( files ).size ).toBe( files.length );
		}
		expect( errors ).toEqual( [] );
	} );
} );
