/**
 * WordPress dependencies
 */
import { expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Waits until React is there. Before that, links and forms of the admin app are ordinary ones, and
 * load the page. The parts of a screen can start after its title.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
export const waitForReact = async ( page ) => {
	await page.waitForFunction( () => {
		const hasReact = ( element ) =>
			Object.keys( element ).some( ( key ) =>
				key.startsWith( '__reactFiber' )
			);
		const title = document.querySelector( '#wp-admin-app h1' );
		if ( ! title || ! hasReact( title ) ) {
			return false;
		}
		// React has a comment before each part that starts on its own.
		const comments = document.createTreeWalker(
			document.getElementById( 'wp-admin-app' ),
			window.NodeFilter.SHOW_COMMENT
		);
		while ( comments.nextNode() ) {
			const { data, nextSibling } = comments.currentNode;
			if (
				data.startsWith( '$' ) &&
				nextSibling?.nodeType === 1 &&
				! hasReact( nextSibling )
			) {
				return false;
			}
		}
		return true;
	} );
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
