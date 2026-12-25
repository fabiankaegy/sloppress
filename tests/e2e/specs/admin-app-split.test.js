/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { markPage } from '../utils/admin-app';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const heading = ( page, name ) =>
	getApp( page ).getByRole( 'heading', { level: 1, name, exact: true } );

const getAppScriptIds = ( page ) =>
	page.evaluate( () => {
		const app = document.getElementById( 'wp-admin-app' );
		return Array.from( document.querySelectorAll( 'script[id][src]' ) )
			.filter( ( script ) => {
				if ( ! app ) {
					return false;
				}
				const pos = script.compareDocumentPosition( app );
				return (
					app.contains( script ) ||
					Boolean( pos & Node.DOCUMENT_POSITION_FOLLOWING )
				);
			} )
			.map( ( script ) => script.id );
	} );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Split bundles in the admin app', () => {
	// The other tests delete the posts of the site.
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.createPost( {
			title: 'A post for the split',
			status: 'publish',
		} );
	} );

	test( 'loads only the split scripts needed for each screen', async ( {
		admin,
		page,
	} ) => {
		// Prevent idle preloading so this checks only what the screen prints.
		await page.addInitScript( () => {
			Object.defineProperty( navigator, 'connection', {
				configurable: true,
				value: { saveData: true },
			} );
		} );

		await admin.visitAdminPage( 'options-general.php' );
		await expect( heading( page, 'General' ) ).toBeVisible();
		const settingsScripts = await getAppScriptIds( page );
		expect( settingsScripts ).toContain( 'wp-admin-app-js' );
		for ( const unexpected of [
			'wp-components-js',
			'wp-theme-js',
			'wp-admin-app-ui-js',
			'wp-admin-app-forms-js',
			'wp-admin-app-dataviews-js',
			'wp-admin-app-posts-js',
			'wp-admin-app-list-js',
			'wp-admin-app-quick-edit-js',
			'wp-admin-app-plugin-details-js',
			'wp-admin-app-more-js',
			'wp-admin-app-overlays-js',
		] ) {
			expect( settingsScripts ).not.toContain( unexpected );
		}

		await admin.visitAdminPage( 'edit.php' );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		const postsScripts = await getAppScriptIds( page );
		expect( postsScripts ).toContain( 'wp-admin-app-js' );
		expect( postsScripts ).toContain( 'wp-admin-app-ui-js' );
		expect( postsScripts ).toContain( 'wp-admin-app-dataviews-js' );
		expect( postsScripts ).toContain( 'wp-admin-app-posts-js' );
		for ( const unexpected of [
			'wp-theme-js',
			'wp-admin-app-list-js',
			'wp-admin-app-quick-edit-js',
			'wp-admin-app-plugin-details-js',
			'wp-admin-app-more-js',
		] ) {
			expect( postsScripts ).not.toContain( unexpected );
		}

		await admin.visitAdminPage( 'users.php' );
		await expect( heading( page, 'Users' ) ).toBeVisible();
		const usersScripts = await getAppScriptIds( page );
		expect( usersScripts ).toContain( 'wp-admin-app-js' );
		expect( usersScripts ).toContain( 'wp-admin-app-ui-js' );
		expect( usersScripts ).toContain( 'wp-admin-app-dataviews-js' );
		expect( usersScripts ).toContain( 'wp-admin-app-list-js' );
		for ( const unexpected of [
			'wp-theme-js',
			'wp-admin-app-posts-js',
			'wp-admin-app-quick-edit-js',
			'wp-admin-app-plugin-details-js',
			'wp-admin-app-more-js',
		] ) {
			expect( usersScripts ).not.toContain( unexpected );
		}
	} );

	test( 'loads the script and the styles of a screen of the site only there', async ( {
		admin,
		page,
	} ) => {
		const script = page.locator( 'script#wp-admin-app-fonts-js' );
		const styles = page.locator( 'link#wp-admin-app-fonts-css' );

		await admin.visitAdminPage( 'options-general.php' );
		await expect( heading( page, 'General' ) ).toBeVisible();
		await expect( script ).toHaveCount( 0 );
		await expect( styles ).toHaveCount( 0 );
		const expectSamePage = await markPage( page );

		// In the app, without a page load.
		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		await menu.getByRole( 'link', { name: 'Appearance' } ).hover();
		await menu.getByRole( 'link', { name: 'Fonts' } ).click();
		await expect( heading( page, 'Fonts' ) ).toBeVisible();
		await expect( script ).toHaveCount( 1 );
		await expect( styles ).toHaveCount( 1 );
		await expectSamePage();
		await page.reload();
		await expect( heading( page, 'Fonts' ) ).toBeVisible();
		expect( await getAppScriptIds( page ) ).not.toContain(
			'wp-admin-app-more-js'
		);
	} );

	test( 'loads the menu of the frame when someone uses it, and loses no click', async ( {
		admin,
		page,
	} ) => {
		await page.addInitScript( () => {
			Object.defineProperty( navigator, 'connection', {
				configurable: true,
				value: { saveData: true },
			} );
		} );
		await admin.visitAdminPage( 'options-general.php' );
		await expect( heading( page, 'General' ) ).toBeVisible();
		const script = page.locator( 'script#wp-admin-app-overlays-js' );
		await expect( script ).toHaveCount( 0 );

		const options = getApp( page ).getByRole( 'button', {
			name: 'Options',
			exact: true,
		} );
		await options.click();
		const menu = page.getByRole( 'menu', { name: 'Options' } );
		await expect( menu ).toBeVisible();
		await expect( script ).toHaveCount( 1 );

		await menu.getByRole( 'menuitem', { name: 'Help' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Help' } );
		await expect( dialog ).toBeFocused();
		await expect(
			dialog.locator( '#contextual-help-wrap' )
		).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toHaveCount( 0 );
		await expect( options ).toBeFocused();
	} );

	test( 'loads quick edit only after its first click', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await expect(
			page.locator( 'script#wp-admin-app-quick-edit-js' )
		).toHaveCount( 0 );

		await getApp( page )
			.getByRole( 'button', { name: 'Actions', exact: true } )
			.first()
			.click();
		await page
			.getByRole( 'menuitem', { name: 'Quick edit', exact: true } )
			.click();

		await expect(
			page.locator( 'script#wp-admin-app-quick-edit-js' )
		).toHaveCount( 1 );
		const dialog = page.getByRole( 'dialog', { name: 'Quick edit' } );
		await expect( dialog ).toBeVisible();
		await dialog.getByRole( 'button', { name: 'Close' } ).click();
		await expect( dialog ).toHaveCount( 0 );
	} );

	test( 'loads plugin details only after its first click', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-general.php' );
		await expect( heading( page, 'General' ) ).toBeVisible();
		await expect(
			page.locator( 'script#wp-admin-app-plugin-details-js' )
		).toHaveCount( 0 );

		// Add a standard plugin-information link inside the screen and click it.
		await page.evaluate( () => {
			const link = document.createElement( 'a' );
			link.id = 'test-plugin-details-link';
			link.href =
				'/wp-admin/plugin-install.php?tab=plugin-information&plugin=akismet';
			link.textContent = 'View plugin details';
			document.getElementById( 'wp-admin-app-root' )?.append( link );
		} );

		await page.locator( '#test-plugin-details-link' ).click();
		await expect(
			page.locator( 'script#wp-admin-app-plugin-details-js' )
		).toHaveCount( 1 );
	} );

	test( 'opens a list on the first click from General Settings when saving data', async ( {
		admin,
		page,
	} ) => {
		await page.addInitScript( () => {
			Object.defineProperty( navigator, 'connection', {
				configurable: true,
				value: { saveData: true },
			} );
		} );

		await admin.visitAdminPage( 'options-general.php' );
		await expect( heading( page, 'General' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		await expect(
			page.locator( 'script#wp-admin-app-posts-js' )
		).toHaveCount( 0 );

		await page.locator( '#adminmenu a[href="edit.php"]' ).first().click();
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await expect( getApp( page ).locator( 'tbody tr' ).first() ).toBeVisible();
		await expectSamePage();
	} );

	test( 'preloads list bundles when idle and opens a list without a page load', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-general.php' );
		await expect( heading( page, 'General' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		// Idle preloading loads and runs both list bundles after the page settles.
		await expect(
			page.locator( 'script#wp-admin-app-posts-js' )
		).toHaveCount( 1, { timeout: 10000 } );
		await expect(
			page.locator( 'script#wp-admin-app-list-js' )
		).toHaveCount( 1, { timeout: 10000 } );

		await page.locator( '#adminmenu a[href="users.php"]' ).first().click();
		await expect( heading( page, 'Users' ) ).toBeVisible();
		await expect( getApp( page ).locator( 'tbody tr' ).first() ).toBeVisible();
		await expectSamePage();
	} );

	test( 'uses the Sunrise color scheme variables on buttons without ThemeProvider', async ( {
		admin,
		page,
	} ) => {
		const setScheme = async ( scheme ) => {
			await admin.visitAdminPage( 'profile.php' );
			await expect( heading( page, 'Profile' ) ).toBeVisible();
			const bodyClass = `admin-color-${ scheme }`;
			const hasClass = await page.evaluate(
				( cls ) => document.body.classList.contains( cls ),
				bodyClass
			);
			if ( hasClass ) {
				return;
			}
			await getApp( page )
				.locator( `label[for="admin_color_${ scheme }"]` )
				.click();
			await expect( page.locator( 'body' ) ).toHaveClass(
				new RegExp( `\\b${ bodyClass }\\b` )
			);
		};

		await admin.visitAdminPage( 'profile.php' );
		await expect( heading( page, 'Profile' ) ).toBeVisible();
		const initialScheme = await page.evaluate( () => {
			const match = document.body.className.match(
				/\badmin-color-([\w-]+)\b/
			);
			return match ? match[ 1 ] : 'modern';
		} );

		await setScheme( 'sunrise' );
		try {
			await admin.visitAdminPage( 'edit.php' );
			await expect( heading( page, 'Posts' ) ).toBeVisible();

			const colors = await page.evaluate( () => {
				const app = document.getElementById( 'wp-admin-app' );
				const primaryBtn = Array.from(
					app?.querySelectorAll( 'a' ) ?? []
				).find( ( { textContent } ) => /^Add post$/i.test( textContent ) );
				return {
					brandStrong: getComputedStyle( document.body )
						.getPropertyValue(
							'--wpds-color-background-interactive-brand-strong'
						)
						.trim(),
					buttonBg: primaryBtn
						? getComputedStyle( primaryBtn ).backgroundColor
						: '',
				};
			} );

			expect( colors.brandStrong ).toBe( '#ad631e' );
			expect( colors.buttonBg ).toBe( 'rgb(173, 99, 30)' );

			// Switching color scheme on Profile via SPA keeps the new scheme when navigating back.
			const expectSamePage = await markPage( page );
			await page.locator( '#wp-admin-bar-my-account > a' ).click();
			await expect( heading( page, 'Profile' ) ).toBeVisible();
			await getApp( page )
				.locator( 'label[for="admin_color_midnight"]' )
				.click();
			await expect( page.locator( 'body' ) ).toHaveClass(
				/\badmin-color-midnight\b/
			);
			page.once( 'dialog', ( dialog ) => dialog.accept() );
			await page
				.locator( '#adminmenu a[href="edit.php"]' )
				.first()
				.click();
			await expect( heading( page, 'Posts' ) ).toBeVisible();
			const midnightBrand = await page.evaluate( () =>
				getComputedStyle( document.body )
					.getPropertyValue(
						'--wpds-color-background-interactive-brand-strong'
					)
					.trim()
			);
			expect( midnightBrand ).toBe( '#bf332b' );
			await expectSamePage();
		} finally {
			await setScheme( initialScheme );
		}
	} );

	test( 'runs a plugin inline before script only after its dependencies finish', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_bundle_inline_order',
			`add_action( 'admin_enqueue_scripts', function () {
				wp_register_script( 'e2e-inline-dep', admin_url( 'e2e-inline-dep.js' ), array(), null );
				wp_add_inline_script( 'e2e-inline-dep', 'window.e2eOrder = [ "dep-before" ];', 'before' );
				wp_add_inline_script( 'e2e-inline-dep', 'window.e2eDepReady = true; window.e2eOrder.push( "dep-after" );', 'after' );
				wp_register_script( 'e2e-inline-plugin', admin_url( 'e2e-inline-plugin.js' ), array( 'e2e-inline-dep' ), null );
				wp_add_inline_script( 'e2e-inline-plugin', 'window.e2eOrder.push( "plugin-before:" + Boolean( window.e2eDepReady ) );', 'before' );
				wp_add_inline_script( 'e2e-inline-plugin', 'window.e2eOrder.push( "plugin-after" );', 'after' );
				$scripts = wp_scripts();
				if ( isset( $scripts->registered['wp-admin-app-posts'] ) ) {
					$scripts->registered['wp-admin-app-posts']->deps[] = 'e2e-inline-plugin';
				}
			}, 20 );`
		);

		let depFinished = false;
		let pluginRequestedBeforeDepFinished = false;
		await page.route( '**/e2e-inline-dep.js*', async ( route ) => {
			await new Promise( ( resolve ) => setTimeout( resolve, 80 ) );
			depFinished = true;
			await route.fulfill( {
				contentType: 'application/javascript',
				headers: { 'cache-control': 'public, max-age=60' },
				body: 'window.e2eOrder.push( "dep-script" );',
			} );
		} );
		await page.route( '**/e2e-inline-plugin.js*', async ( route ) => {
			if ( ! depFinished ) {
				pluginRequestedBeforeDepFinished = true;
			}
			await route.fulfill( {
				contentType: 'application/javascript',
				headers: { 'cache-control': 'public, max-age=60' },
				body: 'window.e2eOrder.push( "plugin-script" );',
			} );
		} );

		// Disable idle preloading so the click triggers `loadBundle( 'posts' )`.
		await page.addInitScript( () => {
			Object.defineProperty( navigator, 'connection', {
				configurable: true,
				value: { saveData: true },
			} );
		} );

		await admin.visitAdminPage( 'options-general.php' );
		await expect( heading( page, 'General' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		await page.locator( '#adminmenu a[href="edit.php"]' ).first().click();
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await expectSamePage();

		expect( pluginRequestedBeforeDepFinished ).toBe( true );
		expect( await page.evaluate( () => window.e2eOrder ) ).toEqual( [
			'dep-before',
			'dep-script',
			'dep-after',
			'plugin-before:true',
			'plugin-script',
			'plugin-after',
		] );
	} );
} );
