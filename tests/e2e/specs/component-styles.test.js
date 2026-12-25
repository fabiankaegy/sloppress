/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'The styles of components', () => {
	for ( const [ screen, files ] of Object.entries( {
		'post-new.php': [ 'components' ],
		'edit.php': [ 'components', 'admin-app' ],
	} ) ) {
		test( `come after all other stylesheets of ${ screen }`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( screen );

			const last = await page.evaluate(
				( count ) =>
					Array.from(
						document.head.querySelectorAll(
							'link[rel="stylesheet"]'
						)
					)
						.slice( -count )
						.map(
							( { href } ) =>
								href?.match( /dist\/([^/]+)\/modules\.css/ )?.[ 1 ]
						),
				files.length
			);
			expect( last ).toEqual( files );
		} );
	}

	test( 'win against a rule of the editor with the same weight', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await editor.openDocumentSettingsSidebar();

		// The stylesheet of the editor has `space-between` for it, and its component `center`.
		await expect(
			page.locator( '.editor-post-card-panel__header' )
		).toHaveCSS( 'justify-content', 'center' );
	} );
} );
