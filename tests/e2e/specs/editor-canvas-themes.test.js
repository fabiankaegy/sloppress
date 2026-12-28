/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { cleanUp, compareCanvas, createPosts } from '../utils/editor-canvas';

// More themes for `editor-canvas.test.js`. Each of these needs something in the canvas that the others do not.
test.describe( 'The canvas of the editor from the server, in more themes', () => {
	let posts;

	test.beforeAll( async ( { requestUtils } ) => {
		posts = await createPosts( requestUtils );
	} );

	test.afterAll( ( { requestUtils } ) => cleanUp( requestUtils ) );

	for ( const theme of [ 'twentynineteen', 'twentysixteen', 'twentyten' ] ) {
		test( `has everything in the same place as the editor in ${ theme }`, ( {
			admin,
			context,
			page,
			requestUtils,
		} ) =>
			compareCanvas(
				{ admin, context, page, requestUtils },
				theme,
				posts
			) );
	}
} );
