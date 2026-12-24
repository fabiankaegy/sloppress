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

const getMenu = ( page ) => page.locator( '#adminmenu' );
const getSection = ( page ) => page.locator( '#wp-admin-section' );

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

	test( 'shows the pages of the current section above the screen', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php' );
		const section = getSection( page );
		// The header has the button to add one.
		await expect( section.getByRole( 'link' ) ).toHaveText( [ 'Posts', 'Categories', 'Tags' ] );
		await expect( section.locator( '[aria-current]' ) ).toHaveText( 'Posts' );
		await expect( page.getByRole( 'navigation', { name: 'Posts', exact: true } ) ).toBeVisible();

		await markPage( page );
		const before = await section.getByRole( 'link', { name: 'Tags' } ).boundingBox();
		await section.getByRole( 'link', { name: 'Categories' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Categories', level: 1 } ) ).toBeVisible();
		// The current page is bolder, and the others stay in their place.
		expect( await section.getByRole( 'link', { name: 'Tags' } ).boundingBox() ).toEqual( before );
		await expect( section.locator( '[aria-current]' ) ).toHaveText( 'Categories' );

		// A section with one page has no row, and its content has the space.
		const app = page.locator( '.admin-app__surface' );
		const { height } = await app.boundingBox();
		await getItem( page, 'Media' ).click();
		await expect( page.getByRole( 'heading', { name: 'Media Library', level: 1 } ) ).toBeVisible();
		await expect( section ).toBeHidden();
		await expect.poll( async () => ( await app.boundingBox() ).height ).toBe( height + 40 );

		await page.goBack();
		await expect( section.locator( '[aria-current]' ) ).toHaveText( 'Categories' );
		expect( await isSamePage( page ) ).toBe( true );
	} );

	test( 'follows the menu of a plugin', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=nav-shop' );
		const section = getSection( page );
		// A count of 0 does not show.
		await expect( section.getByRole( 'link' ) ).toHaveText( [ 'Overview', 'Orders 2', /^Extensions\s*$/ ] );

		// A script of the plugin listens to the link in the menu.
		await section.getByRole( 'link', { name: 'Orders' } ).click();
		await expect( page ).toHaveTitle( 'Heard the click' );
		await expect( page ).toHaveURL( /page=nav-shop/ );

		// Another one marks the current page.
		await page.evaluate( () => {
			document.querySelector( '#adminmenu .wp-submenu .current a' ).parentElement.classList.remove( 'current' );
			document.querySelector( '#adminmenu .wp-submenu a.current' ).classList.remove( 'current' );
			document.querySelector( '#adminmenu a[href$=nav-orders]' ).parentElement.classList.add( 'current' );
		} );
		await expect( section.locator( '[aria-current]' ) ).toHaveText( 'Orders 2' );
	} );

	test( 'has the row in its place from the first paint on', async ( { admin, page, muPlugin } ) => {
		await page.addInitScript( () => {
			window.shifts = [];
			new PerformanceObserver( ( list ) =>
				list.getEntries().forEach( ( entry ) =>
					entry.sources.forEach( ( { node } ) => window.shifts.push( node?.id || node?.className ) )
				)
			).observe( { type: 'layout-shift', buffered: true } );
		} );
		const getShifts = async () => {
			// What the script reads from the layout is known by then.
			await page.evaluate( () => new Promise( ( resolve ) => setTimeout( resolve, 500 ) ) );
			return page.evaluate( () => window.shifts );
		};

		// Not all of the pages fit.
		await page.setViewportSize( { width: 1100, height: 700 } );
		await admin.visitAdminPage( 'options-general.php', 'page=nav-integration-14' );
		await expect( getSection( page ).getByRole( 'button', { name: 'More' } ) ).toBeVisible();
		expect( await getShifts() ).toEqual( [] );

		// The styles of a plugin hide all pages but one, so there is no row.
		await addPagePlugin(
			page,
			muPlugin,
			'admin-hidden-pages',
			`add_action( 'admin_head', static function () {
				echo '<style>#menu-tools .wp-submenu li:nth-child(n+3) { display: none }</style>';
			} );`
		);
		await admin.visitAdminPage( 'tools.php' );
		await expect( getSection( page ) ).toBeHidden();
		await admin.visitAdminPage( 'tools.php' );
		await expect( getSection( page ) ).toBeHidden();
		expect( await getShifts() ).toEqual( [] );
	} );

	test( 'leaves out the row when a plugin has its own', async ( { admin, page, muPlugin } ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'admin-own-navigation',
			`add_action( 'in_admin_header', static function () {
				echo '<div class="own"><a href="admin.php?page=nav-shop">Overview</a> <a href="admin.php?page=nav-orders">Orders</a> <a href="admin.php?page=nav-extensions">Extensions</a></div>';
			} );`
		);
		await admin.visitAdminPage( 'admin.php', 'page=nav-shop' );
		await expect( page.locator( '.own' ) ).toBeVisible();
		await expect( getSection( page ) ).toBeHidden();
		await admin.visitAdminPage( 'options-general.php', 'page=nav-integration-1' );
		await expect( getSection( page ) ).toBeVisible();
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

	test( 'puts what does not fit into a menu, but never the current page', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 1100, height: 700 } );
		await admin.visitAdminPage( 'options-general.php', 'page=nav-integration-14' );
		const section = getSection( page );
		await expect( section.locator( '[aria-current]' ) ).toHaveText( 'Integration number 14' );
		await expect( section.locator( '[aria-current]' ) ).toBeInViewport( { ratio: 1 } );
		expect( ( await section.boundingBox() ).height ).toBe( 40 );
		expect( await section.locator( '> ul' ).evaluate( ( list ) => list.scrollWidth > list.clientWidth ) ).toBe( false );

		await section.getByRole( 'button', { name: 'More' } ).click();
		const link = section.getByRole( 'link', { name: 'Integration number 13' } );
		await expect( link ).toBeInViewport( { ratio: 1 } );
		await page.keyboard.press( 'Escape' );
		await expect( link ).toBeHidden();

		await section.getByRole( 'button', { name: 'More' } ).click();
		await link.click();
		await expect( page.getByRole( 'heading', { name: 'Integration number 13' } ) ).toBeVisible();
		await expect( section.locator( '[aria-current]' ) ).toHaveText( 'Integration number 13' );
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
		await expect( getPopover( tablet, 'Settings' ) ).toBeHidden();
		const writing = getSection( tablet ).getByRole( 'link', { name: 'Writing' } );
		expect( ( await writing.boundingBox() ).height ).toBe( 44 );
		await writing.tap();
		await expect( tablet.getByRole( 'heading', { name: 'Writing Settings', level: 1 } ) ).toBeVisible();
		await context.close();
	} );

	test( 'says where people are', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		await expect( getItem( page, 'Posts' ) ).toHaveAttribute( 'aria-current', 'true' );
		await expect( page.getByRole( 'navigation', { name: 'Posts', exact: true } ) ).toMatchAriaSnapshot(
			[
				'- navigation "Posts":',
				'  - list:',
				'    - listitem:',
				'      - link "Posts"',
				'    - listitem:',
				'      - link "Categories"',
				'    - listitem:',
				'      - link "Tags"',
				'  - button "Add to favorites"',
			].join( '\n' )
		);
		await expect( getSection( page ).locator( '[aria-current="page"]' ) ).toHaveText( 'Categories' );

		await getItem( page, 'Users' ).click();
		await expect( page.getByRole( 'heading', { name: 'Users', level: 1 } ) ).toBeVisible();
		await expect( getItem( page, 'Users' ) ).toHaveAttribute( 'aria-current', 'true' );
		await expect( getItem( page, 'Posts' ) ).not.toHaveAttribute( 'aria-current' );
	} );

	test( 'has the frame around the screen of a plugin', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=nav-shop' );
		const getFrame = () =>
			page.evaluate( () => {
				const { display, width } = window.getComputedStyle( document.querySelector( '#adminmenumain' ), '::after' );
				return { display, width: parseFloat( width ) };
			} );
		const { width } = page.viewportSize();
		// The menu is on one side, and the frame on the other.
		expect( ( await getFrame() ).width ).toBe( width - 160 - 8 );
		const content = await page.locator( '#wpcontent' ).boundingBox();
		expect( content.x + content.width ).toBe( width - 8 );
		expect( await page.evaluate( () => document.documentElement.scrollWidth ) ).toBe( width );
	} );

	test( 'keeps a favorite page at the top of the menu', async ( { admin, browser, page, userFactory } ) => {
		await admin.visitAdminPage( 'index.php' );
		const { username, password } = await userFactory.create( { roles: [ 'administrator' ] } );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const own = await context.newPage();
		await signIn( own, username, password );
		await own.goto( new URL( '/wp-admin/edit-tags.php?taxonomy=category', page.url() ).href );

		const button = getSection( own ).getByRole( 'button', { name: 'Add to favorites' } );
		const saved = own.waitForResponse( /admin-ajax/ );
		await button.click();
		const favorite = getMenu( own ).locator( '> .menu-favorite > a' );
		await expect( favorite ).toHaveText( 'Categories' );
		await expect( favorite ).toHaveAttribute( 'aria-current', 'page' );
		expect( ( await saved ).ok() ).toBe( true );

		await own.goto( new URL( '/wp-admin/upload.php', page.url() ).href );
		await expect( getMenu( own ).locator( '> .menu-top .wp-menu-name' ).nth( 1 ) ).toHaveText( 'Categories' );
		await markPage( own );
		await favorite.click();
		await expect( own.getByRole( 'heading', { name: 'Categories', level: 1 } ) ).toBeVisible();
		await expect( favorite ).toHaveAttribute( 'aria-current', 'page' );
		await expect( getSection( own ).locator( '[aria-current]' ) ).toHaveText( 'Categories' );
		expect( await isSamePage( own ) ).toBe( true );

		// The server says no, so it stays.
		await own.route( '**/admin-ajax.php', ( route ) => route.fulfill( { status: 403, body: '-1' } ) );
		const remove = getSection( own ).getByRole( 'button', { name: 'Remove from favorites' } );
		await remove.click();
		await expect( favorite ).toBeVisible();
		await own.unroute( '**/admin-ajax.php' );

		const removed = own.waitForResponse( /admin-ajax/ );
		await remove.click();
		await expect( favorite ).toBeHidden();
		await removed;
		await own.reload();
		await expect( getSection( own ) ).toBeVisible();
		await expect( favorite ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'can be the classic menu', async ( { admin, browser, page, userFactory } ) => {
		await admin.visitAdminPage( 'index.php' );
		const { username, password } = await userFactory.create( { roles: [ 'administrator' ] } );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const own = await context.newPage();
		await signIn( own, username, password );
		await own.goto( new URL( '/wp-admin/profile.php', page.url() ).href );
		await own.getByLabel( /Use the classic menu/ ).check();
		await own.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( own.getByRole( 'button', { name: 'Saved' } ) ).toBeVisible();

		await own.goto( new URL( '/wp-admin/options-writing.php', page.url() ).href );
		await expect( getSection( own ) ).toHaveCount( 0 );
		await expect( getMenu( own ).getByRole( 'link', { name: 'Reading' } ) ).toBeVisible();
		await context.close();
	} );

	test( 'opens the search', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php' );
		await getMenu( page ).getByRole( 'button', { name: /^Search/ } ).click();
		await expect( page.getByRole( 'dialog', { name: 'Command palette' } ) ).toBeVisible();
	} );

	test( 'has the pages in the drawer and in a row on a phone', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await admin.visitAdminPage( 'options-general.php', 'page=nav-integration-14' );
		const section = getSection( page );
		await expect( section.locator( '[aria-current]' ) ).toBeInViewport( { ratio: 1 } );
		expect( await page.evaluate( () => document.documentElement.scrollWidth ) ).toBe( 390 );

		await page.locator( '#wp-admin-bar-menu-toggle' ).click();
		// The last section is low in the drawer.
		await getItem( page, 'Shop' ).click();
		await expect( getMenu( page ).getByRole( 'link', { name: 'Orders' } ) ).toBeInViewport();
		await getItem( page, 'Posts' ).click();
		await getMenu( page ).getByRole( 'link', { name: 'Tags', exact: true } ).click();
		await expect( page.getByRole( 'heading', { name: 'Tags', level: 1 } ) ).toBeVisible();
		await expect( section.getByRole( 'link', { name: 'Posts' } ) ).toBeVisible();
	} );

	test( 'has the keys of the computer for the search, also after another screen opened', async ( {
		admin,
		browser,
		page,
	} ) => {
		await admin.visitAdminPage( 'users.php' );
		const context = await browser.newContext( {
			storageState: await page.context().storageState(),
			userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/140.0.0.0 Safari/537.36',
		} );
		const mac = await context.newPage();
		await mac.goto( page.url() );
		const keys = getMenu( mac ).locator( '#menu-search kbd' );
		await expect( keys ).toHaveText( '⌘K' );
		await markPage( mac );
		await getItem( mac, 'Settings' ).click();
		await expect( mac.getByRole( 'heading', { name: 'General Settings', level: 1 } ) ).toBeVisible();
		await expect( keys ).toHaveText( '⌘K' );
		await context.close();
	} );
} );
