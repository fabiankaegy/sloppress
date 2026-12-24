/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const ICON =
	'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciLz4=';

const TOOLBAR_HEIGHT = 32;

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
		await expect( item.locator( '.e2e-icon' ) ).toHaveCSS( 'width', '24px' );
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
			await page.goto( '/wp-admin/edit.php', { waitUntil: 'commit' } );
			await expect(
				page.getByRole( 'menuitem', { name: 'Open command palette' } )
			).toBeVisible();
			await act();
			await expect( palette ).toBeHidden();
			loadScripts();
			await expect( palette ).toBeVisible();
			await page.unrouteAll( { behavior: 'ignoreErrors' } );
		}
	} );
} );
