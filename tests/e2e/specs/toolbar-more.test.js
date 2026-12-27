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

const getMore = ( page ) => page.locator( '#wp-admin-bar-more' );
const getItems = ( page ) => page.locator( '#wp-admin-bar-more-default > li' );
const NUMBER_OF_ITEMS = 15;

/** The items that are in the toolbar, with their top edge. */
const getLine = ( page ) =>
	page.evaluate( () =>
		Array.from( document.querySelectorAll( '#wp-toolbar > ul > li' ) )
			.filter( ( item ) => item.offsetWidth )
			.map( ( item ) => ( {
				id: item.id.replace( 'wp-admin-bar-', '' ),
				top: item.getBoundingClientRect().top,
				right: item.getBoundingClientRect().right,
			} ) )
	);

const expectOneLine = async ( page ) => {
	const line = await getLine( page );
	expect( new Set( line.map( ( { top } ) => top ) ).size ).toBe( 1 );
	const { width } = page.viewportSize();
	expect( Math.max( ...line.map( ( { right } ) => right ) ) ).toBeLessThanOrEqual( width );
	expect( await page.evaluate( () => document.documentElement.scrollWidth ) ).toBe( width );
	return line.map( ( { id } ) => id );
};

test.describe( 'The toolbar with many items of plugins', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'toolbar-items',
			( await readFile( 'tests/e2e/assets/toolbar-items.php', 'utf8' ) ).replace( '<?php', '' )
		);
	} );

	test( 'has one line, and the rest in a menu', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 1200, height: 800 } );
		await admin.visitAdminPage( 'users.php' );
		const shown = await expectOneLine( page );
		// Those of WordPress stay, and the last ones of plugins go.
		for ( const id of [ 'site-name', 'comments', 'new-content', 'e2e-item-1', 'more', 'my-account' ] ) {
			expect( shown ).toContain( id );
		}
		await getMore( page ).hover();
		await expect( getItems( page ).last() ).toBeVisible();
		await expect( getItems( page ).last().locator( '> .ab-item' ) ).toHaveText( /Cache3$/ );
		await expect( getItems( page ).last().locator( '> .ab-item' ) ).toHaveAccessibleName( 'Cache 3' );
		expect( shown.filter( ( id ) => id.startsWith( 'e2e' ) ).length + ( await getItems( page ).count() ) ).toBe( NUMBER_OF_ITEMS );

		// Only those with the same name have their picture.
		const pictures = getItems( page ).locator( '.wp-admin-bar-more-picture' );
		await expect( pictures ).toHaveCount( 2 );
		await expect( pictures.first() ).toHaveText( /\S/ );
		await expect( pictures.last() ).toHaveCSS( 'background-image', /w-logo-blue/ );
		await expect( page.getByRole( 'menuitem', { name: 'Reports', exact: true } ) ).toHaveCount( 2 );

		await getItems( page ).last().hover();
		await expect( page.getByRole( 'menuitem', { name: 'Clear the cache' } ) ).toBeInViewport( { ratio: 1 } );

		await page.mouse.move( 600, 600 );
		await page.setViewportSize( { width: 4000, height: 800 } );
		await expect( getMore( page ) ).toBeHidden();
		await expect( page.locator( '#wp-admin-bar-root-default > #wp-admin-bar-e2e-icon' ) ).toBeVisible();
	} );

	test( 'keeps long names, long lists and fields inside of the window', async ( {
		admin,
		browser,
		page,
	} ) => {
		await page.setViewportSize( { width: 900, height: 600 } );
		await admin.visitAdminPage( 'users.php' );
		await getMore( page ).hover();
		const item = page.locator( '#wp-admin-bar-e2e-long' );
		await item.hover();
		const menu = item.locator( '> .ab-sub-wrapper' );
		await expect( menu ).toBeInViewport( { ratio: 1 } );
		expect( ( await menu.boundingBox() ).width ).toBeLessThanOrEqual( 320 );
		expect( ( await item.boundingBox() ).width ).toBeLessThanOrEqual( 320 );
		const last = page.getByRole( 'menuitem', { name: 'Entry 40' } );
		await last.scrollIntoViewIfNeeded();
		await last.click();
		await expect( page ).toHaveURL( /entry=40/ );

		await getMore( page ).hover();
		await page.locator( '#wp-admin-bar-e2e-field' ).getByRole( 'searchbox' ).fill( 'cache' );

		const context = await browser.newContext( {
			hasTouch: true,
			isMobile: true,
			storageState: await page.context().storageState(),
			viewport: { width: 320, height: 600 },
		} );
		const phone = await context.newPage();
		await phone.goto( page.url() );
		await getMore( phone ).locator( '> a' ).tap();
		const { width } = await getMore( phone ).locator( '> .ab-sub-wrapper' ).boundingBox();
		expect( width ).toBe( 320 );
		await expectOneLine( phone );
		await context.close();
	} );

	test( 'is in its place at the first paint', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 1000, height: 800 } );
		await page.addInitScript( () => {
			window.shifts = 0;
			new window.PerformanceObserver( ( list ) =>
				list.getEntries().forEach( ( { sources, value } ) => {
					if ( sources.some( ( { node } ) => node?.parentElement?.closest( '#wpadminbar' ) ) ) {
						window.shifts += value;
					}
				} )
			).observe( { type: 'layout-shift', buffered: true } );
		} );
		await admin.visitAdminPage( 'users.php' );
		await expect( getMore( page ) ).toBeVisible();
		expect( await page.evaluate( () => window.shifts ) ).toBe( 0 );
	} );

	test( 'stays the same when another screen opens', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 1000, height: 800 } );
		await admin.visitAdminPage( 'users.php' );
		const shown = await expectOneLine( page );
		const names = await getItems( page ).allTextContents();
		await page.evaluate( () => ( window.isSameDocument = true ) );
		await page.locator( '#menu-settings > a' ).click();
		await expect( page.getByRole( 'heading', { name: 'General', level: 1 } ) ).toBeVisible();

		expect( await page.evaluate( () => window.isSameDocument ) ).toBe( true );
		expect( await expectOneLine( page ) ).toEqual( shown );
		expect( await getItems( page ).allTextContents() ).toEqual( names );
		await expect( page.locator( '#wp-admin-bar-e2e-icon' ) ).toHaveCount( 1 );
	} );

	test( 'works with the keyboard', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 1000, height: 800 } );
		await admin.visitAdminPage( 'users.php' );
		const button = getMore( page ).locator( '> a' );
		await expect( button ).toHaveAccessibleName( 'More' );
		await button.focus();
		await page.keyboard.press( 'ArrowDown' );
		await expect( button ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( getItems( page ).first().locator( '> .ab-item' ) ).toBeFocused();
		await page.keyboard.press( 'ArrowUp' );
		await expect( getItems( page ).last().locator( '> .ab-item' ) ).toBeFocused();
		await page.keyboard.press( 'ArrowRight' );
		const child = page.getByRole( 'menuitem', { name: 'Clear the cache' } );
		await expect( child ).toBeFocused();
		await page.keyboard.press( 'ArrowLeft' );
		await expect( child ).toBeHidden();
		await expect( getItems( page ).last().locator( '> .ab-item' ) ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( getItems( page ).last() ).toBeHidden();
		await expect( button ).toBeFocused();
	} );

	test( 'has all of them in the menu on a phone', async ( { admin, browser, page } ) => {
		await admin.visitAdminPage( 'users.php' );
		const context = await browser.newContext( {
			hasTouch: true,
			isMobile: true,
			storageState: await page.context().storageState(),
			viewport: { width: 320, height: 600 },
		} );
		const phone = await context.newPage();
		await phone.goto( page.url() );
		const shown = await expectOneLine( phone );
		expect( shown.filter( ( id ) => id.startsWith( 'e2e' ) ) ).toEqual( [] );
		await expect( getItems( phone ) ).toHaveCount( NUMBER_OF_ITEMS );

		await getMore( phone ).locator( '> a' ).tap();
		await getItems( phone ).last().locator( '> .ab-item' ).tap();
		const child = phone.getByRole( 'menuitem', { name: 'Clear the cache' } );
		await child.tap();
		await expect( phone ).toHaveURL( /item=child/ );
		await context.close();
	} );

	test( 'can be used without JavaScript', async ( { admin, browser, page } ) => {
		await admin.visitAdminPage( 'users.php' );
		const context = await browser.newContext( {
			javaScriptEnabled: false,
			storageState: await page.context().storageState(),
			viewport: { width: 1000, height: 800 },
		} );
		const plain = await context.newPage();
		await plain.goto( page.url() );
		await expect( plain.locator( '#wp-admin-bar-e2e-item-10' ) ).toBeInViewport( { ratio: 1 } );
		await expect( plain.locator( '#wp-admin-bar-my-account' ) ).toBeInViewport( { ratio: 1 } );
		await context.close();
	} );
} );

test( 'The links to the site are in the menu on a phone', async ( { admin, browser, page, muPlugin } ) => {
	await addPagePlugin(
		page,
		muPlugin,
		'toolbar-links',
		`add_action( 'init', static function () {
			register_post_type( 'e2e_study', array( 'public' => true, 'has_archive' => true, 'labels' => array( 'name' => 'Case Studies', 'view_items' => 'View all Case Studies' ) ) );
		} );
		// A plugin can show them, although WordPress hides them on a phone.
		add_action( 'admin_head', static function () {
			echo '<style>#wpadminbar #wp-admin-bar-archive, #wpadminbar #wp-admin-bar-view { display: block; }</style>';
		} );`
	);
	await page.setViewportSize( { width: 1200, height: 800 } );
	await admin.visitAdminPage( 'edit.php', 'post_type=e2e_study' );
	expect( await expectOneLine( page ) ).toContain( 'archive' );
	await expect( getMore( page ) ).toBeHidden();

	const context = await browser.newContext( {
		hasTouch: true,
		isMobile: true,
		storageState: await page.context().storageState(),
		viewport: { width: 440, height: 900 },
	} );
	const phone = await context.newPage();
	for ( const [ path, id, name ] of [
		[ 'term.php?taxonomy=category&tag_ID=1', 'view', 'View Category' ],
		[ 'edit.php?post_type=e2e_study', 'archive', 'View all Case Studies' ],
	] ) {
		await phone.goto( new URL( path, page.url() ).href );
		for ( const width of [ 360, 390, 440 ] ) {
			await phone.setViewportSize( { width, height: 900 } );
			await expect( getItems( phone ) ).toHaveText( [ new RegExp( `${ name }$` ) ] );
			// In the toolbar, its text would have two lines and cover the screen.
			expect( await expectOneLine( phone ) ).not.toContain( id );
		}
	}
	await getMore( phone ).locator( '> a' ).tap();
	await phone.getByRole( 'menuitem', { name: 'View all Case Studies' } ).tap();
	await expect( phone ).toHaveURL( /e2e_study/ );
	await expect( phone ).not.toHaveURL( /wp-admin/ );
	await context.close();
} );
