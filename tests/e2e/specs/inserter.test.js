/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Inserting blocks', () => {
	test( 'gives a query an ID that does not depend on previews', async ( {
		admin,
		editor,
		muPlugin,
		page,
		postFactory,
	} ) => {
		const title = `Latest posts ${ randomUUID() }`;
		const getQuery = ( attributes ) =>
			`<!-- wp:query ${ JSON.stringify( {
				...attributes,
				query: { perPage: 1, postType: 'post', inherit: false },
			} ) } --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->`;
		await muPlugin.write(
			'query-pattern.php',
			`<?php add_action( 'init', function () {
				register_block_pattern( 'e2e/query', array( 'title' => '${ title }', 'content' => '${ getQuery() }' ) );
			} );`
		);
		const { id } = await postFactory.create( {
			title: 'Two queries',
			content: getQuery( { queryId: 1 } ),
		} );

		await admin.editPost( id );
		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();
		const library = page.getByRole( 'region', { name: 'Block Library' } );
		await library.getByRole( 'tab', { name: 'Patterns' } ).click();
		await library.getByRole( 'searchbox' ).fill( title );
		const pattern = library.getByRole( 'option', { name: title } );
		// Hovering shows it on the page too.
		await pattern.hover();
		await expect(
			editor.canvas.locator(
				'.block-editor-block-list__insertion-preview'
			)
		).toBeVisible();
		await pattern.click();

		await expect
			.poll( async () =>
				( await editor.getBlocks() ).map(
					( { attributes } ) => attributes.queryId
				)
			)
			.toEqual( [ 1, 2 ] );
	} );
} );
