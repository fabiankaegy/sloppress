/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import { writeFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * Registers the pattern like a plugin does, from code instead of the database.
 *
 * @param {string} slug  Pattern slug.
 * @param {string} title Pattern title.
 * @param {string} text  The paragraph that instances cannot change.
 * @return {string} The plugin.
 */
const getPlugin = ( slug, title, text ) => `<?php
	add_action( 'init', function () {
		register_block_pattern( '${ slug }', array(
			'title'   => '${ title }',
			'synced'  => true,
			'content' => '<!-- wp:heading {"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><h2 class="wp-block-heading">Default title</h2><!-- /wp:heading --><!-- wp:paragraph --><p>${ text }</p><!-- /wp:paragraph -->',
		) );
	} );`;

test.describe( 'Synced patterns from code', () => {
	let file, slug, title;

	test.beforeEach( async ( { muPlugin } ) => {
		// The plugin stays until the next run, so every test needs its own pattern.
		const id = randomUUID();
		slug = `e2e/promo-${ id }`;
		title = `Promo ${ id }`;
		file = await muPlugin.write(
			'synced-patterns.php',
			getPlugin( slug, title, 'Version one' )
		);
	} );

	test( 'inserts an instance that keeps its own content and follows the code', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Synced pattern' } );
		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();
		await page.getByRole( 'searchbox', { name: 'Search' } ).fill( title );
		await page.getByRole( 'option', { name: title } ).click();

		expect( await editor.getEditedPostContent() ).toBe(
			`<!-- wp:block {"ref":"${ slug }"} /-->`
		);

		const heading = editor.canvas.getByRole( 'document', {
			name: 'Block: Heading',
		} );
		await heading.click();
		await page.keyboard.press( 'ControlOrMeta+a' );
		await page.keyboard.type( 'My title' );
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toBe(
				`<!-- wp:block {"ref":"${ slug }","content":{"Title":{"content":"My title"}}} /-->`
			);
		const postId = await editor.publishPost();

		await page.goto( `/?p=${ postId }` );
		await expect( page.getByText( 'My title' ) ).toBeVisible();
		await expect( page.getByText( 'Version one' ) ).toBeVisible();

		await writeFile( file, getPlugin( slug, title, 'Version two' ) );

		// PHP can serve the previous version of the file for a few seconds.
		await expect( async () => {
			await page.reload();
			await expect( page.getByText( 'Version two' ) ).toBeVisible( {
				timeout: 1000,
			} );
		} ).toPass();
		await expect( page.getByText( 'My title' ) ).toBeVisible();

		await admin.editPost( postId );
		await expect( editor.canvas.getByText( 'My title' ) ).toBeVisible();
		await expect( editor.canvas.getByText( 'Version two' ) ).toBeVisible();
	} );

	test( 'edits the original and goes back to the code', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const { id, link } = await postFactory.create( {
			title: 'Edit original',
			status: 'publish',
			content: `<!-- wp:block {"ref":"${ slug }"} /-->`,
		} );
		await admin.editPost( id );
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Pattern' } )
		);
		await editor.clickBlockToolbarButton( 'Edit original' );

		const text = editor.canvas.getByRole( 'document', {
			name: 'Block: Paragraph',
		} );
		await text.click();
		await page.keyboard.press( 'ControlOrMeta+a' );
		await page.keyboard.type( 'Changed here' );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		const readPost = async () => ( await page.request.get( link ) ).text();
		await expect.poll( readPost ).toContain( 'Changed here' );

		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'tab', { name: 'Pattern' } ).click();
		await settings.getByRole( 'button', { name: 'Actions' } ).click();
		await expect(
			page.getByRole( 'menuitem', { name: 'Delete' } )
		).toBeHidden();
		await page.getByRole( 'menuitem', { name: 'Reset' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Reset' } )
			.click();

		await expect( text ).toHaveText( 'Version one' );
		await expect.poll( readPost ).toContain( 'Version one' );
	} );

	test( 'reports a missing pattern without losing its content', async ( {
		admin,
		editor,
		loggedOutPage,
		page,
		postFactory,
	} ) => {
		const content =
			'<!-- wp:block {"ref":"e2e/gone","content":{"Title":{"content":"Kept"}}} /-->';
		const { id, link } = await postFactory.create( {
			title: 'Missing',
			status: 'publish',
			content,
		} );

		await admin.editPost( id );
		await expect(
			editor.canvas.getByText( 'The pattern “e2e/gone” is missing.' )
		).toBeVisible();
		expect( await editor.getEditedPostContent() ).toBe( content );

		await page.goto( link );
		await expect( page.getByRole( 'note' ) ).toContainText( 'e2e/gone' );

		await loggedOutPage.goto( link );
		await expect( loggedOutPage.getByRole( 'note' ) ).toBeHidden();
	} );
} );
