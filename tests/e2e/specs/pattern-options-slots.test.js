/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * Registers a section with a slot that takes cards, and the card, which has
 * two options.
 *
 * @param {string} id Makes the patterns unique to one test.
 * @return {string} The plugin.
 */
const getPlugin = ( id ) => `<?php
	add_action( 'init', function () {
		register_block_pattern_category( 'cards-${ id }', array( 'label' => 'Category ${ id }' ) );
		register_block_pattern( 'e2e/card-${ id }', array(
			'title'   => 'Card ${ id }',
			'synced'  => true,
			'categories' => array( 'cards-${ id }' ),
			'content' => '<!-- wp:group {"metadata":{"name":"Card","options":{"tone":{"label":"Tone","choices":[{"value":"light","label":"Light"},{"value":"dark","label":"Dark","attributes":{"className":"card is-dark"}}]}}},"className":"card"} --><div class="wp-block-group card"><!-- wp:paragraph {"metadata":{"options":{"badge":{"label":"Badge","choices":[{"value":"show"},{"value":"hide","hidden":true}]}}}} --><p>New</p><!-- /wp:paragraph --><!-- wp:heading {"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><h2 class="wp-block-heading">Card title</h2><!-- /wp:heading --></div><!-- /wp:group -->',
		) );
		register_block_pattern( 'e2e/cards-${ id }', array(
			'title'   => 'Section ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:group {"metadata":{"name":"Cards","slot":{"type":"repeat","max":2}},"className":"cards"} --><div class="wp-block-group cards"><!-- wp:block {"ref":"e2e/card-${ id }","content":{"Title":{"content":"Example"}}} /--></div><!-- /wp:group -->',
		) );
		register_block_pattern( 'e2e/plain-${ id }', array(
			'title'   => 'Plain ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>Default text</p><!-- /wp:paragraph --></div><!-- /wp:group --></div><!-- /wp:group -->',
		) );
	} );`;

test.describe( 'Options and slots of synced patterns', () => {
	let id;

	test.beforeEach( async ( { muPlugin } ) => {
		// The plugin stays until the next run, so every test needs its own patterns.
		id = randomUUID();
		await muPlugin.write( 'pattern-options-slots.php', getPlugin( id ) );
	} );

	test( 'lists the patterns as components in the inserter', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { title: 'Components' } );
		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();
		await page.getByRole( 'tab', { name: 'Patterns' } ).click();
		await page.getByRole( 'tab', { name: 'Components' } ).click();
		await page.getByRole( 'option', { name: `Section ${ id }` } ).click();

		expect( await editor.getEditedPostContent() ).toBe(
			`<!-- wp:block {"ref":"e2e/cards-${ id }"} /-->`
		);
	} );

	test( 'fills a slot with cards that have their own options', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const { id: postId, link } = await postFactory.create( {
			title: 'Cards',
			status: 'publish',
			content: `<!-- wp:block {"ref":"e2e/cards-${ id }"} /-->`,
		} );
		await admin.editPost( postId );

		const titles = editor.canvas.getByRole( 'document', {
			name: 'Block: Heading',
		} );
		await expect( titles ).toHaveText( [ 'Example' ] );
		// Loading a pattern does not copy it into the post.
		expect( await editor.getEditedPostContent() ).toBe(
			`<!-- wp:block {"ref":"e2e/cards-${ id }"} /-->`
		);

		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Pattern' } ).first()
		);
		await editor.canvas
			.getByRole( 'button', { name: `Add Card ${ id }` } )
			.click();
		await expect( titles ).toHaveText( [ 'Example', 'Card title' ] );
		await titles.nth( 1 ).click();
		await page.keyboard.press( 'ControlOrMeta+a' );
		await page.keyboard.type( 'Second card' );

		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'radio', { name: 'Dark' } ).click();
		await settings.getByRole( 'switch', { name: 'Badge' } ).click();

		const card = `{"ref":"e2e/card-${ id }"`;
		const content = `<!-- wp:block {"ref":"e2e/cards-${ id }"} -->
<!-- wp:slot {"name":"Cards"} -->
<!-- wp:block ${ card },"content":{"Title":{"content":"Example"}}} /-->

<!-- wp:block ${ card },"content":{"Title":{"content":"Second card"}},"options":{"tone":"dark","badge":"hide"}} /-->
<!-- /wp:slot -->
<!-- /wp:block -->`;
		await expect.poll( () => editor.getEditedPostContent() ).toBe( content );

		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		await admin.editPost( postId );
		await expect( titles ).toHaveText( [ 'Example', 'Second card' ] );
		expect( await editor.getEditedPostContent() ).toBe( content );

		await page.goto( link );
		const cards = page.locator( '.cards .card' );
		await expect( cards.getByRole( 'heading' ) ).toHaveText( [
			'Example',
			'Second card',
		] );
		await expect( cards.nth( 0 ) ).toContainText( 'New' );
		await expect( cards.nth( 0 ) ).not.toHaveClass( /is-dark/ );
		await expect( cards.nth( 1 ) ).not.toContainText( 'New' );
		await expect( cards.nth( 1 ) ).toHaveClass( /is-dark/ );
	} );
} );
