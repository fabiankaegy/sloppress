/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

test.use( { extraHTTPHeaders: {} } );

const getMenu = ( page ) => page.locator( '#adminmenu' );

/** The pages of the current section. */
const getSection = ( page ) => page.locator( '#adminmenu > .wp-has-current-submenu > .wp-submenu' );

/** An item of the menu, by its name. */
const getItem = ( page, name ) =>
	getMenu( page )
		.locator( '> li > a' )
		.filter( { hasText: new RegExp( `^\\s*${ name }` ) } );

/** The pages below an item. */
const getPopover = ( page, name ) =>
	getItem( page, name ).locator( '+ .wp-submenu' );

const markPage = ( page ) =>
	page.evaluate( () => ( window.isSameDocument = true ) );
const isSamePage = ( page ) =>
	page.evaluate( () => !! window.isSameDocument );

test.describe( 'The navigation of the admin', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'admin-navigation',
			( await readFile( 'tests/e2e/assets/admin-navigation.php', 'utf8' ) ).replace( '<?php', '' )
		);
	} );

	test( 'puts the items into groups, in the order of the plugins', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );
		const groups = await getMenu( page ).evaluate( ( menu ) => {
			const result = [ [] ];
			for ( const item of menu.children ) {
				if ( item.matches( '.wp-menu-separator' ) ) {
					result.push( [] );
				} else if ( item.matches( '.menu-top' ) ) {
					result.at( -1 ).push( item.querySelector( '.wp-menu-name' ).firstChild.textContent.trim() );
				}
			}
			return result;
		} );
		expect( groups[ 0 ] ).toEqual( [ 'Dashboard' ] );
		expect( groups[ 1 ] ).toEqual( [ 'Posts', 'Media', 'Pages', 'Comments', 'Books' ] );
		expect( groups[ 2 ] ).toEqual( [ 'Appearance', 'Plugins', 'Users', 'Tools', 'Settings' ] );
		// Last, so that a new plugin does not move the others.
		expect( groups[ 3 ] ).toEqual( [ 'Shop', 'Logs' ] );
	} );

	test( 'shows the pages of the current section below it, and keeps the sheet in its place', async ( { admin, page } ) => {
		// Another test can have opened the classic list, and WordPress remembers that.
		await admin.visitAdminPage( 'edit.php', 'posts_list=app' );
		const section = getSection( page );
		const app = page.locator( '.admin-app__surface' );
		const place = await app.boundingBox();
		expect( place.y ).toBe( await page.locator( '#wpadminbar' ).evaluate( ( { offsetHeight } ) => offsetHeight ) );
		await expect( section.locator( '[aria-current]' ) ).toHaveText( 'All Posts' );
		await expect( getItem( page, 'Posts' ) ).toHaveAttribute( 'aria-current', 'true' );

		await markPage( page );
		await section.getByRole( 'link', { name: 'Categories' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Categories', level: 1 } ) ).toBeVisible();
		await expect( section.locator( '[aria-current]' ) ).toHaveText( 'Categories' );
		expect( await app.boundingBox() ).toEqual( place );

		// Also on a screen without other pages in its section.
		await getItem( page, 'Comments' ).click();
		await expect( page.getByRole( 'heading', { name: 'Comments', level: 1 } ) ).toBeVisible();
		await expect( getItem( page, 'Posts' ) ).not.toHaveAttribute( 'aria-current' );
		await expect( getPopover( page, 'Posts' ) ).toBeHidden();
		expect( await app.boundingBox() ).toEqual( place );

		await page.goBack();
		await expect( section.locator( '[aria-current]' ) ).toHaveText( 'Categories' );
		expect( await isSamePage( page ) ).toBe( true );
	} );

	test( 'closes the last section while the next one opens', async ( { admin, page } ) => {
		// The other tests run with less motion.
		await page.emulateMedia( { reducedMotion: 'no-preference' } );
		await admin.visitAdminPage( 'users.php' );
		await markPage( page );
		await page.evaluate( () => {
			window.sizes = [];
			const measure = () => {
				const copy = document.querySelector( '#adminmenu > .is-closing' );
				const pages = document.querySelector( '#menu-settings.wp-has-current-submenu > .wp-submenu' );
				if ( copy && pages ) {
					window.sizes.push( [ copy.offsetHeight, pages.offsetHeight ] );
				}
				window.requestAnimationFrame( measure );
			};
			measure();
		} );
		await getItem( page, 'Settings' ).click();
		await expect( page.getByRole( 'heading', { name: 'General Settings', level: 1 } ) ).toBeVisible();
		await expect( page.locator( '#adminmenu > .is-closing' ) ).toHaveCount( 0 );
		const sizes = await page.evaluate( () => window.sizes );
		expect( sizes.length ).toBeGreaterThan( 2 );
		expect( sizes.at( -1 )[ 0 ] ).toBeLessThan( sizes[ 0 ][ 0 ] );
		expect( sizes.at( -1 )[ 1 ] ).toBeGreaterThan( sizes[ 0 ][ 1 ] );

		// The keyboard is faster than that.
		await page.evaluate( () => ( window.sizes = [] ) );
		await getItem( page, 'Users' ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( page.getByRole( 'heading', { name: 'Users', level: 1 } ) ).toBeVisible();
		await expect( getPopover( page, 'Users' ) ).toBeVisible();
		expect( await page.evaluate( () => window.sizes ) ).toEqual( [] );
	} );

	test( 'has the pages of the current section before any script runs', async ( { admin, browser, page } ) => {
		await admin.visitAdminPage( 'options-reading.php' );
		const context = await browser.newContext( { javaScriptEnabled: false, storageState: await page.context().storageState() } );
		const plain = await context.newPage();
		await plain.goto( page.url() );
		await expect( getSection( plain ).getByRole( 'link', { name: 'Reading' } ) ).toBeVisible();
		await context.close();
	} );

	test( 'scrolls a long menu on its own, to the current item', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 1200, height: 420 } );
		await admin.visitAdminPage( 'admin.php', 'page=nav-shop' );
		await expect( getItem( page, 'Shop' ) ).toBeInViewport( { ratio: 1 } );
		await expect( getMenu( page ).getByRole( 'button', { name: 'Collapse' } ) ).toBeInViewport( { ratio: 1 } );
		const [ item, button ] = await Promise.all( [
			getItem( page, 'Shop' ).boundingBox(),
			getMenu( page ).getByRole( 'button', { name: 'Collapse' } ).boundingBox(),
		] );
		expect( item.y + item.height ).toBeLessThanOrEqual( button.y );
		expect( await page.evaluate( () => window.scrollY ) ).toBe( 0 );
	} );

	test( 'opens the pages of another section next to the menu', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php' );
		const settings = getPopover( page, 'Settings' );
		const users = getPopover( page, 'Users' );
		await expect( settings ).toBeHidden();

		await getItem( page, 'Settings' ).hover();
		await expect( settings ).toBeVisible();
		// It has more pages than fit, so it scrolls.
		await expect( settings ).toBeInViewport( { ratio: 1 } );
		await settings.getByRole( 'link', { name: 'Integration number 14' } ).scrollIntoViewIfNeeded();
		await expect( settings ).toBeVisible();
		await settings.getByRole( 'link', { name: 'General', exact: true } ).scrollIntoViewIfNeeded();

		// On the way to a page, the pointer crosses the item above.
		const item = await getItem( page, 'Settings' ).boundingBox();
		const { x, y } = await settings.getByRole( 'link', { name: 'Reading' } ).boundingBox();
		await page.mouse.move( item.x + 60, item.y + 10 );
		for ( let step = 1; step <= 12; step++ ) {
			await page.mouse.move( item.x + 60 + ( ( x + 5 - item.x - 60 ) * step ) / 12, item.y + 10 + ( ( y + 5 - item.y - 10 ) * step ) / 12 );
			// Slowly.
			await page.waitForTimeout( 120 );
		}
		await expect( settings ).toBeVisible();
		await expect( users ).toBeHidden();

		// Straight up, it opens the next one.
		await getItem( page, 'Settings' ).hover();
		await getItem( page, 'Users' ).hover();
		await expect( users ).toBeVisible();
		await expect( settings ).toBeHidden();

		await page.mouse.move( 700, 400 );
		await expect( users ).toBeHidden();
	} );

	test( 'works with the keyboard', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php' );
		const tools = getItem( page, 'Tools' );
		await getItem( page, 'Users' ).focus();
		// The pages of a closed section are not in between.
		await page.keyboard.press( 'Tab' );
		await expect( tools ).toBeFocused();
		await expect( tools ).toHaveAttribute( 'aria-expanded', 'false' );
		await page.keyboard.press( 'ArrowRight' );
		await expect( tools ).toHaveAttribute( 'aria-expanded', 'true' );
		const popover = getPopover( page, 'Tools' );
		await expect( popover.getByRole( 'link' ).first() ).toBeFocused();
		await page.keyboard.press( 'ArrowDown' );
		await expect( popover.getByRole( 'link', { name: 'Import' } ) ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( tools ).toBeFocused();
		await expect( popover ).toBeHidden();
		await page.keyboard.press( 'ArrowUp' );
		await expect( getItem( page, 'Users' ) ).toBeFocused();
	} );

	test( 'opens a section with one tap on a tablet', async ( { admin, browser, page } ) => {
		await admin.visitAdminPage( 'users.php' );
		const context = await browser.newContext( {
			hasTouch: true,
			storageState: await page.context().storageState(),
			viewport: { width: 1024, height: 768 },
		} );
		const tablet = await context.newPage();
		await tablet.goto( page.url() );
		await getItem( tablet, 'Settings' ).tap();
		await expect( tablet.getByRole( 'heading', { name: 'General Settings', level: 1 } ) ).toBeVisible();
		await getSection( tablet ).getByRole( 'link', { name: 'Writing' } ).tap();
		await expect( tablet.getByRole( 'heading', { name: 'Writing Settings', level: 1 } ) ).toBeVisible();
		await context.close();
	} );

	test( 'has the frame around the screen of a plugin', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=nav-shop' );
		const getFrame = () =>
			page.evaluate( () => {
				const { display, width } = window.getComputedStyle( document.querySelector( '#adminmenumain' ), '::after' );
				return { display, width: parseFloat( width ) };
			} );
		const { width } = page.viewportSize();
		// Some plugins draw the arrow of the classic menu.
		await page.addStyleTag( { content: '.wp-has-current-submenu::after { content: " "; border: 8px solid red; position: absolute; }' } );
		expect(
			await page.locator( '#adminmenu .wp-has-current-submenu' ).evaluateAll( ( elements ) =>
				elements.map( ( element ) => window.getComputedStyle( element, '::after' ).display )
			)
		).toEqual( [ 'none', 'none' ] );
		// The menu is on one side, and the frame on the other.
		expect( ( await getFrame() ).width ).toBe( width - 160 - 8 );
		const content = await page.locator( '#wpcontent' ).boundingBox();
		expect( content.x + content.width ).toBe( width - 8 );
		expect( await page.evaluate( () => document.documentElement.scrollWidth ) ).toBe( width );
	} );

	test( 'opens the pages of the current section next to a folded menu', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 900, height: 700 } );
		await admin.visitAdminPage( 'options-reading.php' );
		const pages = getPopover( page, 'Settings' );
		await expect( pages ).toBeHidden();
		await getItem( page, 'Settings' ).hover();
		await expect( pages.getByRole( 'link', { name: 'Writing' } ) ).toBeVisible();
		await page.mouse.move( 600, 400 );
		await expect( pages ).toBeHidden();
	} );

	test( 'opens as a drawer on top of the page on a phone', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		// A classic screen of a plugin, low in the menu.
		await admin.visitAdminPage( 'admin.php', 'page=nav-shop' );
		const button = page.locator( '#wp-admin-bar-menu-toggle > a' );
		const drawer = page.locator( '#adminmenuwrap' );
		const getPlaces = () => Promise.all( [ '#wpadminbar', '#wpcontent' ].map( ( name ) => page.locator( name ).boundingBox() ) );
		const places = await getPlaces();
		await expect( drawer ).toBeHidden();

		await button.click();
		await expect( drawer ).toBeInViewport();
		expect( ( await drawer.boundingBox() ).width ).toBe( 280 );
		// The current section and its pages are in view, and nothing behind them moves.
		await expect( getItem( page, 'Shop' ) ).toBeFocused();
		await expect( getItem( page, 'Shop' ) ).toBeInViewport( { ratio: 1 } );
		await expect( getSection( page ).getByRole( 'link', { name: 'Orders' } ) ).toBeInViewport( { ratio: 1 } );
		expect( await getPlaces() ).toEqual( places );
		expect( await page.evaluate( () => document.documentElement.scrollWidth ) ).toBe( 390 );
		await expect( page.locator( '#wpbody' ) ).toHaveAttribute( 'inert' );
		await page.mouse.move( 350, 500 );
		await page.mouse.wheel( 0, 300 );
		expect( await page.evaluate( () => window.scrollY ) ).toBe( 0 );

		// The dark layer, the same button, and the Escape key close it.
		await page.mouse.click( 350, 500 );
		await expect( drawer ).toBeHidden();
		await expect( button ).toBeFocused();
		await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( page.locator( '#wpbody' ) ).not.toHaveAttribute( 'inert' );
		await button.click();
		await expect( drawer ).toBeVisible();
		await button.click();
		await expect( drawer ).toBeHidden();
		await button.click();
		await page.keyboard.press( 'Escape' );
		await expect( drawer ).toBeHidden();
		await expect( button ).toBeFocused();
	} );

	test( 'does not move over the toolbar while another page loads', async ( { admin, page } ) => {
		await page.emulateMedia( { reducedMotion: 'no-preference' } );
		await page.setViewportSize( { width: 1280, height: 400 } );
		await page.addInitScript( () =>
			window.addEventListener( 'pagereveal', ( { viewTransition } ) =>
				viewTransition?.ready.then( () => {
					window.menuLayers = window.getComputedStyle(
						document.documentElement,
						'::view-transition-group-children(wp-admin-menu)'
					).overflowY;
				} )
			)
		);
		// The screens of the app have no view transition.
		await admin.visitAdminPage( 'index.php', 'admin_screen=classic' );
		await page.evaluate( () =>
			window.location.assign( 'options-general.php?admin_screen=classic' )
		);
		await page.waitForURL( '**/options-general.php*' );
		await expect.poll( () => page.evaluate( () => window.menuLayers ) ).toBe( 'clip' );
	} );

	test( 'opens other sections and screens from the drawer', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await admin.visitAdminPage( 'users.php' );
		await page.locator( '#wp-admin-bar-menu-toggle > a' ).click();
		// The last section is low in the drawer.
		await getItem( page, 'Shop' ).click();
		await expect( getMenu( page ).getByRole( 'link', { name: 'Orders' } ) ).toBeInViewport();
		await getItem( page, 'Posts' ).click();
		await getMenu( page ).getByRole( 'link', { name: 'Tags', exact: true } ).click();
		await expect( page.getByRole( 'heading', { name: 'Tags', level: 1 } ) ).toBeVisible();
		await expect( page.locator( '#adminmenuwrap' ) ).toBeHidden();
		await expect( page.locator( '#wpbody' ) ).not.toHaveAttribute( 'inert' );
	} );
} );
