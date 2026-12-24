/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const getMenu = ( page ) =>
	page.getByRole( 'navigation', { name: 'Main menu' } );

const getMenuLink = ( page, name ) =>
	getMenu( page ).getByRole( 'link', { name, exact: true } ).first();

const heading = ( page, name ) =>
	page
		.locator( '#wp-admin-app' )
		.getByRole( 'heading', { level: 1, name, exact: true } );

/** @param {Object} page The page. A page load would remove what this sets. */
const markDocument = ( page ) =>
	page.evaluate( () => ( window.isSameDocument = true ) );

const isSameDocument = ( page ) =>
	page.evaluate( () => window.isSameDocument === true );

test.use( {
	extraHTTPHeaders: {},
	contextOptions: { reducedMotion: 'no-preference', strictSelectors: true },
	viewport: { width: 1280, height: 900 },
} );

test.describe( 'Movements of the admin app', () => {
	test( 'opens a flyout only when the pointer moves', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		await getMenuLink( page, 'Users' ).click();
		await expect( heading( page, 'Users' ) ).toBeVisible();

		// The submenu of the posts is gone, so another item is under the pointer now.
		const flyout = page.locator( '#adminmenu .opensub' );
		const hovered = page.locator( '#adminmenu > li.menu-top:hover' );
		await expect( hovered ).toHaveClass( /wp-not-current-submenu/ );
		// `common.js` waits for less than that before it opens one.
		await page.waitForTimeout( 400 );
		await expect( flyout ).toHaveCount( 0 );

		const box = await hovered.boundingBox();
		await page.mouse.move(
			box.x + box.width / 2 + 3,
			box.y + box.height / 2
		);
		await expect( flyout ).toHaveCount( 1 );
	} );

	test( 'counts the next click while a screen comes in', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		await markDocument( page );
		await page.evaluate( () => {
			new window.MutationObserver( ( _, observer ) => {
				if ( document.querySelector( '.admin-app-copy' ) ) {
					observer.disconnect();
					window.wasMoving = true;
					document
						.querySelector(
							'#adminmenu a[href="edit-comments.php"]'
						)
						.click();
				}
			} ).observe( document.getElementById( 'wpbody-content' ), {
				childList: true,
			} );
		} );
		await getMenuLink( page, 'Users' ).click();

		await expect( heading( page, 'Comments' ) ).toBeVisible();
		await expect( page.locator( '.admin-app-copy' ) ).toHaveCount( 0 );
		expect( await page.evaluate( () => window.wasMoving ) ).toBe( true );
		expect( await isSameDocument( page ) ).toBe( true );
	} );

	test( 'goes into an item of a list and back', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { name } = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/categories',
			data: { name: `0 Rivers ${ Date.now() }` },
		} );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		await markDocument( page );
		// How far the content is to the side, in the first frame of each movement.
		await page.evaluate( () => {
			window.steps = [];
			new window.MutationObserver( () => {
				if ( document.querySelector( '.admin-app-copy' ) ) {
					const { transform } = window.getComputedStyle(
						document.querySelector(
							'#wp-admin-app .admin-app__page > *'
						)
					);
					window.steps.push(
						Math.sign( new window.DOMMatrix( transform ).e )
					);
				}
			} ).observe( document.getElementById( 'wpbody-content' ), {
				childList: true,
			} );
		} );

		await page
			.locator( '#wp-admin-app' )
			.getByRole( 'link', { name, exact: true } )
			.click();
		await expect( heading( page, 'Edit Category' ) ).toBeVisible();
		await expect( page.locator( '.admin-app-copy' ) ).toHaveCount( 0 );
		await page.goBack();
		await expect( heading( page, 'Categories' ) ).toBeVisible();

		expect( await isSameDocument( page ) ).toBe( true );
		expect( [
			...new Set( await page.evaluate( () => window.steps ) ),
		] ).toEqual( [ 1, -1 ] );
	} );

	test( 'goes into a panel and back out when there is only room for one', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		// Where the content of the panel comes from, for each movement.
		await page.evaluate( () => {
			window.steps = [];
			new window.MutationObserver( ( changes ) => {
				if ( changes.some( ( { addedNodes } ) => addedNodes.length ) ) {
					const content = Array.from(
						document.querySelectorAll(
							'#wp-admin-app .admin-app__page > *'
						)
					).find( ( { offsetWidth } ) => offsetWidth );
					const { transform } = window.getComputedStyle( content );
					window.steps.push(
						Math.sign( new window.DOMMatrix( transform ).e )
					);
				}
			} ).observe( document.getElementById( 'wpbody-content' ), {
				childList: true,
			} );
		} );

		const open = page
			.getByRole( 'region', { name: 'Categories' } )
			.getByRole( 'button', { name: 'Add Category' } );
		await open.click();
		await expect( page.locator( '.admin-app-copy' ) ).toHaveCount( 0 );
		await page.getByRole( 'button', { name: 'Back' } ).click();
		await expect( open ).toBeFocused();

		expect( await page.evaluate( () => window.steps ) ).toEqual( [
			1, -1,
		] );
	} );
} );
