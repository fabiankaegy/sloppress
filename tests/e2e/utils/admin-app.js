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
	await expect( page.locator( '#wp-admin-app h1' ) ).toBeVisible();
	await page.waitForFunction( () => window.wpAdminAppPage.screens );
};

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
