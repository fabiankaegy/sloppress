/**
 * WordPress dependencies
 */
import { expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Waits until the app can open other screens. The screen shows before that, because the app also needs to know
 * what plugins print around it, and that is only there at the end of the page.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
export const waitForApp = async ( page ) => {
	await expect( page.locator( '#wp-admin-app h1' ).first() ).toBeVisible();
	await page.waitForFunction(
		() =>
			window.wpAdminAppPage.screens && document.readyState !== 'loading'
	);
};

/**
 * Opens a screen, whose scripts can not request anything. So everything that it shows was in the page.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string}                          url  The URL.
 * @param {Function}                        run  Checks what the screen shows.
 */
export const openWithoutRequests = async ( page, url, run ) => {
	const block = ( route ) =>
		[ 'fetch', 'xhr' ].includes( route.request().resourceType() )
			? route.abort()
			: route.fallback();
	await page.route( '**/*', block );
	try {
		await page.goto( url );
		await run();
	} finally {
		await page.unroute( '**/*', block );
	}
};

/**
 * Waits for the answer to a function that the app calls. The app shows a change before that, and loading the page
 * in the meantime would stop the request. Other requests can still be on their way, so this only takes its own.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string}                          name The name of the function in PHP, such as `patterns/run-action`.
 * @return {Promise<import('@playwright/test').Response>} The answer.
 */
export const waitForFunction = ( page, name ) =>
	page.waitForResponse(
		( response ) =>
			response.request().headers()[ 'x-wp-admin-app-function' ] === name
	);

/**
 * Marks the page, to notice when it loads again.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<Function>} Checks that it is still the same page.
 */
export const markPage = async ( page ) => {
	await waitForApp( page );
	await page.evaluate( () => ( window.isSameDocument = true ) );
	return async () =>
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
};
