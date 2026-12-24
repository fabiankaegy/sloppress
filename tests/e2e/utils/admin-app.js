/**
 * WordPress dependencies
 */
import { expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Waits until React is there. Before that, links of the admin app are ordinary ones, and load the page.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
export const waitForReact = async ( page ) => {
	await page.waitForFunction( () =>
		Object.keys(
			document.querySelector( '#wp-admin-app h1' ) ?? {}
		).some( ( key ) => key.startsWith( '__reactFiber' ) )
	);
};

/**
 * Marks the page, to notice when it loads again.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<Function>} Checks that it is still the same page.
 */
export const markPage = async ( page ) => {
	await waitForReact( page );
	await page.evaluate( () => ( window.isSameDocument = true ) );
	return async () =>
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
};
