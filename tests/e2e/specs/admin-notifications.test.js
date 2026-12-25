/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { signIn } from '../fixtures/user';

test.use( { extraHTTPHeaders: {} } );

const getButton = ( page ) =>
	page.locator( '#wp-admin-notifications-button' );
const getTray = ( page ) =>
	page.getByRole( 'dialog', { name: 'Notifications' } );
const getProblem = ( page ) =>
	page.locator( '.wp-admin-notifications-problem' );

/** Clicks an item of the menu, which opens a screen without a page load. */
const openScreen = async ( page, name ) => {
	await page
		.locator( '#adminmenu > li > a' )
		.filter( { hasText: new RegExp( `^\\s*${ name }` ) } )
		.click();
	await expect(
		page.getByRole( 'heading', { level: 1 } ).first()
	).toContainText( name );
};

/** Adds the notices, and signs in as someone who has never seen one. */
const start = async ( page, muPlugin, userFactory ) => {
	await addPagePlugin(
		page,
		muPlugin,
		'admin-notifications',
		( await readFile( 'tests/e2e/assets/admin-notifications.php', 'utf8' ) ).replace( '<?php', '' )
	);
	const { username, password } = await userFactory.create( {
		roles: [ 'administrator' ],
	} );
	await signIn( page, username, password );
	await page.waitForURL( /wp-admin/ );
};

test.describe( 'Notifications', () => {
	// Each test has a user of its own.
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeEach( ( { page, muPlugin, userFactory } ) =>
		start( page, muPlugin, userFactory )
	);

	test( 'keep forms and scripts of plugins working, and show the answer on the page', async ( { page } ) => {
		await page.goto( '/wp-admin/tools.php' );
		await expect( getButton( page ) ).toHaveAccessibleName( 'Notifications, 3 new' );
		// It is hidden until something happens.
		await expect( page.locator( '#wp-admin-app-notices #test-lost' ) ).toBeHidden();

		await getButton( page ).click();
		const tray = getTray( page );
		await expect( tray.getByRole( 'listitem' ) ).toHaveCount( 3 );
		await expect( tray.getByText( 'The script works.' ) ).toBeVisible();
		await tray.getByRole( 'button', { name: 'Import' } ).click();

		await page.waitForURL( /test=done/ );
		await expect( page.locator( '#wp-admin-app-notices #test-answer' ) ).toHaveText( 'Imported 42 orders.' );
		// The others do not come back to the page with it.
		await expect( page.locator( '#wp-admin-app-notices #test-form' ) ).toHaveCount( 0 );
		await expect( getButton( page ) ).toHaveAccessibleName( 'Notifications' );
	} );

	test( 'keep their buttons working when another screen opens', async ( { page, muPlugin } ) => {
		// The script is on all screens, so it does not run again.
		await addPagePlugin(
			page,
			muPlugin,
			'admin-notifications-buttons',
			`add_action( 'admin_notices', static function () {
				echo '<div class="notice notice-info" id="test-later"><p>Rate us.</p><button type="button" class="button">Later</button></div>';
				if ( 'upload' === get_current_screen()->id ) {
					echo '<div class="notice notice-info" id="test-new"><p>Resize all files.</p><button type="button" class="button">Resize</button></div>';
				}
			} );
			add_action( 'admin_footer', static function () {
				echo '<script>document.querySelectorAll( "#test-later button, #test-new button" ).forEach( ( button ) => button.addEventListener( "click", () => { if ( button.textContent === "Done" ) { button.parentElement.style.display = "none"; } button.textContent = "Done"; } ) );</script>';
			} );`
		);
		// Right after a change, a new notice is on the page.
		await page.goto( '/wp-admin/tools.php?settings-updated=true' );
		await expect( page.locator( '#wp-admin-app-notices #test-later' ) ).toBeVisible();
		await page.evaluate( () => ( window.isSameDocument = true ) );
		const isSame = () => page.evaluate( () => window.isSameDocument );

		await openScreen( page, 'Users' );
		expect( await isSame() ).toBe( true );
		await openScreen( page, 'Tools' );
		await openScreen( page, 'Users' );
		expect( await isSame() ).toBe( true );
		await getButton( page ).click();
		await expect( getTray( page ).locator( '#test-later' ) ).toHaveCount( 1 );
		await getTray( page ).getByRole( 'button', { name: 'Later' } ).click();
		await getTray( page ).getByRole( 'button', { name: 'Done' } ).click();
		// A plugin can hide its notice, and not remove it. It does not come back on a screen from before.
		await expect( page.locator( '#wp-admin-notifications li:not([hidden])' ).filter( { hasText: 'Rate us.' } ) ).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );
		await openScreen( page, 'Tools' );
		expect( await isSame() ).toBe( true );
		await expect( page.locator( '#wp-admin-notifications li:not([hidden])' ).filter( { hasText: 'Rate us.' } ) ).toHaveCount( 0 );

		// The page has never had this one, so no script knows its button.
		await openScreen( page, 'Media' );
		expect( await isSame() ).toBeUndefined();
		await getButton( page ).click();
		await getTray( page ).getByRole( 'button', { name: 'Resize' } ).click();
		await expect( getTray( page ).getByRole( 'button', { name: 'Done' } ) ).toBeVisible();
	} );

	test( 'leave the messages of a screen without a usual heading on the page', async ( { page } ) => {
		await page.goto( '/wp-admin/tools.php?page=test-shop' );
		const message = page.getByText( 'The prices are saved.' );
		await expect( message ).toBeVisible();
		// Not after the heading of the tray, where `common.js` would move it.
		await expect( page.locator( '.test-shop' ) ).toContainText( 'The prices are saved.' );
	} );

	test( 'open and close with the keyboard', async ( { page } ) => {
		await page.goto( '/wp-admin/tools.php' );
		await getButton( page ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( getTray( page ) ).toBeFocused();
		await expect( getButton( page ) ).toHaveAttribute( 'aria-expanded', 'true' );
		await page.keyboard.press( 'Tab' );
		await expect( getTray( page ).getByRole( 'button', { name: 'Close' } ) ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( getTray( page ) ).toBeHidden();
		await expect( getButton( page ) ).toBeFocused();
	} );

	test( 'are the ones of the screen that opens, without a page load', async ( { page } ) => {
		await page.goto( '/wp-admin/tools.php' );
		await page.evaluate( () => ( window.isSameDocument = true ) );
		await getButton( page ).click();
		await expect( getTray( page ) ).not.toContainText( 'Only about people.' );
		await page.keyboard.press( 'Escape' );

		await openScreen( page, 'Users' );
		await expect( getButton( page ) ).toHaveAccessibleName( 'Notifications, 1 new' );
		await getButton( page ).click();
		await expect( getTray( page ) ).toContainText( 'Only about people.' );

		// A link in the tray opens a screen, and closes the tray.
		await getTray( page ).getByRole( 'link', { name: 'Look at comments' } ).click();
		await expect( page.getByRole( 'heading', { level: 1, name: 'Comments' } ) ).toBeVisible();
		await expect( getTray( page ) ).toBeHidden();
		await expect( getButton( page ) ).toHaveAccessibleName( 'Notifications' );

		await page.goBack();
		await expect( page.getByRole( 'heading', { level: 1, name: 'Users' } ) ).toBeVisible();
		await expect( getButton( page ) ).toHaveAccessibleName( 'Notifications' );
		await getButton( page ).click();
		await expect( getTray( page ) ).toContainText( 'Only about people.' );
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe( true );
	} );

	test( 'say a new problem on the page, until someone has seen it', async ( { page } ) => {
		await page.goto( '/wp-admin/tools.php' );
		await expect( getProblem( page ) ).toContainText( 'The license is not valid.' );
		await expect( page.locator( '#a11y-speak-polite' ) ).toContainText( 'The license is not valid.' );
		await expect( getButton( page ).locator( '.has-problem' ) ).toHaveText( '3' );

		const saved = page.waitForResponse( ( response ) =>
			!! response.request().postData()?.includes( 'admin-notifications' )
		);
		await getProblem( page ).getByRole( 'button', { name: 'View' } ).press( 'Enter' );
		await expect( getTray( page ) ).toBeFocused();
		await expect( getProblem( page ) ).toHaveCount( 0 );
		await saved;
		await page.keyboard.press( 'Escape' );
		await expect( getButton( page ) ).toBeFocused();

		await page.goto( '/wp-admin/edit.php' );
		await expect( getButton( page ) ).toHaveAccessibleName( 'Notifications' );
		await expect( getProblem( page ) ).toHaveCount( 0 );
	} );

	test( 'are not new on the next page, when the server does not know yet', async ( { page } ) => {
		await page.route( '**/admin-ajax.php', ( route ) =>
			route.request().postData()?.includes( 'admin-notifications' ) ? route.abort() : route.continue()
		);
		await page.goto( '/wp-admin/tools.php' );
		await getButton( page ).click();
		await expect( getTray( page ) ).toBeVisible();
		await page.goto( '/wp-admin/options-general.php' );
		await expect( getButton( page ) ).toHaveAccessibleName( 'Notifications' );
		await expect( getProblem( page ) ).toHaveCount( 0 );
	} );

	test( 'stay closed, also when the plugin does not save that', async ( { page } ) => {
		await page.goto( '/wp-admin/tools.php' );
		await getButton( page ).click();
		const titles = getTray( page ).getByText( /^(Needs attention|Other)$/ );
		await expect( titles.filter( { visible: true } ) ).toHaveCount( 2 );
		const saved = page.waitForResponse( ( response ) =>
			!! response.request().postData()?.includes( 'closed' )
		);
		await getTray( page ).getByRole( 'button', { name: 'Dismiss this notice.' } ).click();
		await expect( getTray( page ).getByRole( 'listitem' ) ).toHaveCount( 2 );
		// One group needs no title.
		await expect( titles.filter( { visible: true } ) ).toHaveCount( 0 );
		await expect( getTray( page ) ).toBeFocused();
		await saved;

		await page.reload();
		await getButton( page ).click();
		await expect( getTray( page ).getByRole( 'listitem' ) ).toHaveCount( 2 );
		await expect( getTray( page ) ).not.toContainText( 'The license is not valid.' );

		// Without the plugin.
		await page.context().clearCookies( { name: 'admin-notifications' } );
		await page.reload();
		await getButton( page ).click();
		await expect( getTray( page ).getByText( 'There are no notifications.' ) ).toBeVisible();
		await expect( titles.filter( { visible: true } ) ).toHaveCount( 0 );
	} );

	test( 'can come from JavaScript, and stay until they are solved', async ( { page } ) => {
		const run = ( name, ...args ) =>
			page.evaluate( ( [ action, params ] ) => window.wp.data.dispatch( 'core/notices' )[ action ]( ...params ), [ name, args ] );
		const create = () =>
			run( 'createNotice', 'error', 'The shop needs a key', {
				type: 'persistent',
				id: 'my-plugin/key',
				actions: [ { label: 'Add the key', url: '/wp-admin/options-general.php' } ],
			} );
		const item = getTray( page ).getByRole( 'listitem' ).filter( { hasText: 'The shop needs a key' } );

		await page.goto( '/wp-admin/tools.php' );
		await page.waitForFunction( () => window.wp?.data?.select( 'core/notices' ) && window.wp.data.select( 'core' ) );
		await getButton( page ).click();
		await page.keyboard.press( 'Escape' );
		await expect( getButton( page ) ).toHaveAccessibleName( 'Notifications' );

		// At once, on the screen where it was made.
		await create();
		await expect( getButton( page ) ).toHaveAccessibleName( 'Notifications, 1 new' );
		await getButton( page ).click();
		await expect( item.getByRole( 'link', { name: 'Add the key' } ) ).toBeVisible();
		await expect( item.getByRole( 'button' ) ).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );

		await page.goto( '/wp-admin/edit.php' );
		await getButton( page ).click();
		await expect( item ).toBeVisible();

		await page.goto( '/wp-admin/tools.php' );
		await page.waitForFunction( () => window.wp?.data?.select( 'core/notices' ) && window.wp.data.select( 'core' ) );
		await run( 'removeNotice', 'my-plugin/key', 'persistent' );
		await getButton( page ).click();
		await expect( item ).toHaveCount( 0 );
	} );

	test( 'fit on a phone, and in a language from right to left', async ( { page, muPlugin } ) => {
		await page.setViewportSize( { width: 320, height: 700 } );
		await page.goto( '/wp-admin/tools.php' );
		// In one line with the rest of the toolbar, also when a plugin adds to it.
		await expect( page.locator( '#wp-admin-bar-test-shop' ) ).toBeHidden();
		let left = 0;
		for ( const item of [ getButton( page ), page.locator( '#wp-admin-bar-my-account' ) ] ) {
			const { x, y, width } = await item.boundingBox();
			expect( y ).toBe( 0 );
			expect( x ).toBeGreaterThan( left );
			left = x;
			expect( x + width ).toBeLessThanOrEqual( 320 );
		}
		await getButton( page ).click();
		await expect( getTray( page ) ).toBeVisible();
		const content = getTray( page ).locator( '.wp-admin-notifications__content' );
		expect( await content.evaluate( ( element ) => element.scrollWidth - element.clientWidth ) ).toBe( 0 );
		expect( ( await getTray( page ).boundingBox() ).width ).toBe( 320 );

		await addPagePlugin(
			page,
			muPlugin,
			'e2e-notifications-rtl',
			"add_filter( 'gettext_with_context', fn( $text, $source, $context ) => 'text direction' === $context ? 'rtl' : $text, 10, 3 );"
		);
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.goto( '/wp-admin/tools.php' );
		await getButton( page ).click();
		const tray = await getTray( page ).boundingBox();
		const button = await getButton( page ).boundingBox();
		expect( tray.x ).toBe( 8 );
		expect( button.x ).toBeLessThan( tray.x + tray.width );
	} );
} );

for ( const name of [ 'firefox', 'webkit' ] ) {
	test( `Notifications work in ${ name }`, async ( { playwright, baseURL, muPlugin } ) => {
		const browser = await playwright[ name ].launch();
		try {
			const page = await browser.newPage();
			await addPagePlugin(
				page,
				muPlugin,
				'admin-notifications',
				( await readFile( 'tests/e2e/assets/admin-notifications.php', 'utf8' ) ).replace( '<?php', '' )
			);
			await page.goto( new URL( 'wp-admin/tools.php', baseURL ).href );
			await getButton( page ).click();
			await expect( getTray( page ) ).toContainText( 'The script works.' );
			await expect( getTray( page ) ).toBeFocused();
			await page.keyboard.press( 'Escape' );
			await expect( getTray( page ) ).toBeHidden();
			await openScreen( page, 'Users' );
			await getButton( page ).click();
			await expect( getTray( page ) ).toContainText( 'Only about people.' );
		} finally {
			await browser.close();
		}
	} );
}

test( 'Notifications open without JavaScript', async ( { browser, baseURL, muPlugin } ) => {
	const context = await browser.newContext( { javaScriptEnabled: false } );
	const page = await context.newPage();
	await addPagePlugin(
		page,
		muPlugin,
		'admin-notifications',
		( await readFile( 'tests/e2e/assets/admin-notifications.php', 'utf8' ) ).replace( '<?php', '' )
	);
	await page.goto( new URL( 'wp-admin/options-writing.php', baseURL ).href );
	await getButton( page ).click();
	await expect( getTray( page ).getByRole( 'button', { name: 'Import' } ) ).toBeVisible();
	await context.close();
} );
