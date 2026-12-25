/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { chromium, firefox, webkit } from '@playwright/test';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const PHONE = { width: 390, height: 844 };
const DESKTOP = { width: 1280, height: 800 };
const TABLET = { width: 700, height: 900 };

const HEADER = `<!-- wp:group {"metadata":{"name":"Bar"},"layout":{"type":"flex","justifyContent":"space-between"}} --><div class="wp-block-group">
<!-- wp:navigation {"menuButtonAt":"@tablet"} --><!-- wp:navigation-link {"label":"Bags","url":"#bags"} /--><!-- wp:navigation-link {"label":"Garden","url":"#garden"} /--><!-- /wp:navigation -->
<!-- wp:search {"label":"Search","showLabel":false,"buttonPosition":"no-button","metadata":{"placeInMenu":true}} /-->
<!-- wp:example/cart {"metadata":{"placeInMenu":true}} /-->
</div><!-- /wp:group -->`;

async function useHeader( page, tabKey ) {
	await page.setViewportSize( DESKTOP );
	await page.goto( '/' );
	const header = page.locator( 'header' ).first();
	const search = page.getByRole( 'searchbox' );
	const cart = page.getByRole( 'button', { name: /^Cart/ } );
	const button = header.getByRole( 'button', { name: 'Open menu' } );
	await expect( button ).toBeHidden();
	await expect( search ).toHaveCount( 1 );
	await expect( search ).toBeVisible();

	// On a phone, the menu has them, after its links. Not before: nothing can get the focus that nobody sees.
	await page.setViewportSize( TABLET );
	await expect( button ).toBeVisible();
	await expect( search ).toBeHidden();
	await expect( cart ).toBeHidden();
	// What the header knows changes while the cart is not there.
	await page.getByRole( 'button', { name: 'Add' } ).click();
	await button.click();
	const menu = page.getByRole( 'dialog', { name: 'Menu' } );
	await expect( menu.getByRole( 'searchbox' ) ).toBeVisible();
	await expect( page.getByRole( 'searchbox' ) ).toHaveCount( 1 );
	await expect( menu.getByRole( 'button', { name: 'Cart: 2' } ) ).toBeVisible();
	await menu.getByRole( 'button', { name: 'Cart: 2' } ).click();
	await expect( menu.getByRole( 'button', { name: 'Cart: 0' } ) ).toBeVisible();

	// The keys go through the links, the search, the cart, and back to the start.
	await menu.getByRole( 'link', { name: 'Garden' } ).focus();
	await page.keyboard.press( tabKey );
	await expect( search ).toBeFocused();
	await page.keyboard.press( tabKey );
	await expect( cart ).toBeFocused();
	await page.keyboard.press( tabKey );
	expect( await menu.evaluate( ( element ) => element.contains( document.activeElement ) ) ).toBe( true );
	await page.keyboard.press( 'Escape' );
	await expect( menu ).toBeHidden();
	await expect( button ).toBeFocused();

	// Back in the header, with the same state.
	await page.setViewportSize( DESKTOP );
	await expect( search ).toBeVisible();
	await expect( page.getByRole( 'button', { name: 'Cart: 0' } ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Add' } ).click();
	await expect( page.getByRole( 'button', { name: 'Cart: 1' } ) ).toBeVisible();

	// Whoever types in the search goes with it into the menu.
	await search.fill( 'linen' );
	await page.setViewportSize( PHONE );
	await expect( menu.getByRole( 'searchbox' ) ).toBeFocused();
	await expect( search ).toHaveValue( 'linen' );
}

test.describe( 'Blocks of the header in the menu', () => {
	test.beforeEach( async ( { muPlugin, page, requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await addPagePlugin( page, muPlugin, 'cart', await readFile( join( __dirname, '../assets/cart.php' ), 'utf8' ), { isForRequests: true } );
		await requestUtils.createTemplate( 'wp_template_part', { slug: 'header', title: 'Header', content: HEADER, area: 'header' } );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllTemplates( 'wp_template_part' );
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	for ( const [ name, type ] of Object.entries( { chromium, firefox, webkit } ) ) {
		test( `search and cart are in the menu on a small screen in ${ name }`, async ( { page, baseURL } ) => {
			const browser = await type.launch();
			const context = await browser.newContext( { baseURL } );
			await context.addCookies( await page.context().cookies() );
			// Safari only goes to links and buttons with the Option key.
			await useHeader( await context.newPage(), name === 'webkit' ? 'Alt+Tab' : 'Tab' );
			await browser.close();
		} );
	}

	test( 'without JavaScript, they stay in the header, and nothing moves with it', async ( { page, browser } ) => {
		const context = await browser.newContext( { javaScriptEnabled: false, viewport: PHONE } );
		await context.addCookies( await page.context().cookies() );
		const plain = await context.newPage();
		await plain.goto( '/' );
		await expect( plain.getByRole( 'searchbox' ) ).toBeVisible();
		await context.close();

		await page.setViewportSize( PHONE );
		await page.addInitScript( () => {
			window.shift = 0;
			new window.PerformanceObserver( ( list ) =>
				list.getEntries().forEach( ( entry ) => {
					if ( entry.sources.some( ( { node } ) => node?.parentElement?.closest( 'header' ) || node?.localName === 'header' ) ) {
						window.shift += entry.value;
					}
				} )
			).observe( { type: 'layout-shift', buffered: true } );
		} );
		await page.goto( '/', { waitUntil: 'load' } );
		await expect( page.getByRole( 'button', { name: 'Open menu' } ) ).toBeVisible();
		expect( await page.evaluate( () => window.shift ) ).toBeLessThan( 0.01 );
	} );

	test( 'the canvas shows a block in the menu, and List View has it once', async ( { admin, editor, page } ) => {
		await admin.visitAdminPage( 'post.php', 'post_type=wp_template_part&template=twentytwentyfive%2F%2Fheader&action=edit' );
		await editor.setPreferences( 'core/edit-post', { welcomeGuide: false } );
		await editor.openDocumentSettingsSidebar();
		const search = editor.canvas.locator( '[data-type="core/search"]' );
		await editor.selectBlocks( search );
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		const isPlaced = settings.getByRole( 'switch', { name: 'Move into the menu' } );
		await expect( isPlaced ).toBeChecked();
		await isPlaced.click();
		await expect( isPlaced ).not.toBeChecked();
		await isPlaced.click();

		await editor.selectBlocks( editor.canvas.locator( '[data-type="core/navigation"]' ) );
		await settings.getByRole( 'tab', { name: 'Settings' } ).click();
		await expect( settings.getByRole( 'combobox', { name: 'Menu button at' } ) ).toHaveText( /^Tablet/ );
		await page.getByRole( 'button', { name: 'View', exact: true } ).click();
		await page.getByRole( 'menuitemradio', { name: /^Mobile/ } ).click();
		await page.keyboard.press( 'Escape' );
		await expect( search ).toBeHidden();
		await editor.canvas.getByRole( 'button', { name: 'Open menu' } ).click();
		const inMenu = editor.canvas.getByRole( 'dialog' ).locator( '[data-type="core/search"]' );
		await expect( inMenu ).toBeVisible();
		await expect( search ).toHaveCount( 1 );
		await editor.selectBlocks( inMenu );
		await expect( isPlaced ).toBeChecked();

		await page.getByRole( 'button', { name: 'Document Overview' } ).click();
		await expect( page.getByRole( 'treegrid', { name: 'Block navigation structure' } ).getByRole( 'link', { name: 'Search' } ) ).toHaveCount( 1 );
		await editor.canvas.getByRole( 'button', { name: 'Close menu' } ).click();
		await expect( editor.canvas.locator( '[data-type="core/search"]' ) ).toHaveCount( 1 );
	} );
} );
