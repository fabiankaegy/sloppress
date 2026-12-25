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
		register_block_pattern( 'e2e/notes-${ id }', array(
			'title'   => 'Notes ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:group {"metadata":{"name":"Notes","slot":{"type":"free"}}} --><div class="wp-block-group"><!-- wp:paragraph --><p>A note</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
		) );
		register_block_pattern( 'e2e/board-${ id }', array(
			'title'   => 'Board ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:group {"metadata":{"name":"Board","slot":{"type":"repeat"}}} --><div class="wp-block-group"><!-- wp:block {"ref":"e2e/notes-${ id }"} /--></div><!-- /wp:group -->',
		) );
		register_block_pattern( 'e2e/questions-${ id }', array(
			'title'   => 'Questions ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:accordion {"iconPosition":"left","metadata":{"name":"Questions","slot":{"type":"repeat"}}} --><div role="group" class="wp-block-accordion"><!-- wp:accordion-item --><div class="wp-block-accordion-item"><!-- wp:accordion-heading {"iconPosition":"left"} --><h3 class="wp-block-accordion-heading has-icon has-icon-left"><button type="button" class="wp-block-accordion-heading__toggle"><span class="wp-block-accordion-heading__toggle-icon" aria-hidden="true">+</span><span class="wp-block-accordion-heading__toggle-title">A question</span></button></h3><!-- /wp:accordion-heading --><!-- wp:accordion-panel --><div role="region" class="wp-block-accordion-panel"><!-- wp:paragraph --><p>An answer</p><!-- /wp:paragraph --></div><!-- /wp:accordion-panel --></div><!-- /wp:accordion-item --></div><!-- /wp:accordion -->',
		) );
		register_block_pattern( 'e2e/plain-${ id }', array(
			'title'   => 'Plain ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>Default text</p><!-- /wp:paragraph --></div><!-- /wp:group --></div><!-- /wp:group -->',
		) );
	} );
	add_filter( 'wp_theme_json_data_theme', function ( $theme_json ) {
		return $theme_json->update_with( array(
			'version'  => 3,
			'settings' => array(
				'patternOptions' => array(
					'surface-${ id }' => array(
						'label'   => 'Surface ${ id }',
						'choices' => array(
							array( 'value' => 'paper', 'label' => 'Paper' ),
							array( 'value' => 'ink', 'label' => 'Ink', 'attributes' => array( 'className' => 'is-ink' ) ),
						),
					),
				),
			),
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
		pageUtils,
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
			.getByRole( 'button', { name: `Add card ${ id }` } )
			.click();
		await expect( titles ).toHaveText( [ 'Example', 'Card title' ] );
		// Two are the maximum.
		await expect(
			editor.canvas.getByRole( 'button', { name: `Add card ${ id }` } )
		).toBeHidden();
		await expect( editor.canvas.getByText( 'Maximum of 2 items' ) ).toBeVisible();

		// The slot only accepts cards, so a paragraph does not replace this one.
		await editor.selectBlocks(
			editor.canvas
				.getByRole( 'document', { name: 'Block: Pattern' } )
				.last()
		);
		pageUtils.setClipboardData( {
			html: '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->',
		} );
		await pageUtils.pressKeys( 'primary+v' );
		await expect(
			page
				.getByRole( 'button', { name: 'Dismiss this notice' } )
				.filter( {
					hasText: '“Cards” does not accept the block “Paragraph”.',
				} )
		).toBeVisible();
		await expect( titles ).toHaveCount( 2 );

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
		// The notice from above can still be there.
		await expect(
			page
				.getByRole( 'button', { name: 'Dismiss this notice' } )
				.filter( { hasText: 'Post updated.' } )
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

	test( 'lists the items of a slot, and edits them with one click', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const { id: postId } = await postFactory.create( {
			title: 'Cards',
			content: `<!-- wp:block {"ref":"e2e/cards-${ id }"} /-->`,
		} );
		await admin.editPost( postId );

		// Write is the default mode.
		const title = editor.canvas.getByText( 'Example', { exact: true } );
		const { x, y, height } = await title.boundingBox();
		await page.mouse.click( x + 5, y + height / 2 );
		await page.keyboard.press( 'Home' );
		await page.keyboard.type( 'One ' );
		await expect( title.or( editor.canvas.getByText( 'One Example' ) ) ).toHaveText(
			'One Example'
		);

		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'button', { name: 'Back from One Example' } ).click();
		await settings.getByRole( 'button', { name: `Add card ${ id }` } ).click();

		// The new card is open, and the focus stays in the sidebar.
		const back = settings.getByRole( 'button', { name: 'Back from Card title' } );
		await expect( back ).toBeFocused();
		await back.click();
		await expect( settings.getByRole( 'button', { name: 'Card title' } ) ).toBeFocused();
		await expect( settings.getByText( 'Maximum of 2 items' ) ).toBeVisible();
		await settings.getByRole( 'button', { name: 'One Example' } ).click();
		await expect(
			settings.getByRole( 'button', { name: 'Back from One Example' } )
		).toBeFocused();
	} );

	test( 'has the design controls of blocks in a slot in Design mode only', async ( {
		admin,
		editor,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const { id: postId } = await postFactory.create( {
			title: 'Notes',
			content: `<!-- wp:block {"ref":"e2e/notes-${ id }"} /-->`,
		} );
		await admin.editPost( postId );
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		const typography = settings.getByRole( 'heading', { name: 'Typography' } );
		const note = editor.canvas.getByText( 'A note' );

		await note.click();
		await editor.showBlockToolbar();
		await expect(
			page.getByRole( 'button', { name: 'Bold', exact: true } )
		).toBeVisible();
		await expect( typography ).toBeHidden();
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( 'Another one' );
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toContain( '<p>Another one</p>' );

		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Write' } )
			.click();
		await page.getByRole( 'menuitemradio', { name: /Design/ } ).click();
		await editor.selectBlocks( note );
		await expect( typography ).toBeVisible();
		await requestUtils.resetPreferences();
	} );

	test( 'opens the content of a block to instances', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const { id: postId } = await postFactory.create( {
			title: 'Overrides',
			status: 'publish',
			content: `<!-- wp:block {"ref":"e2e/plain-${ id }"} /-->`,
		} );
		await admin.editPost( postId );
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Pattern' } )
		);
		await editor.clickBlockToolbarButton( 'Edit original' );
		await editor.openDocumentSettingsSidebar();
		await editor.selectBlocks( editor.canvas.getByText( 'Default text' ) );

		const overrides = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'switch', { name: 'Overrides' } );
		await expect( overrides ).not.toBeChecked();
		await overrides.click();
		const enable = page.getByRole( 'dialog', { name: 'Enable overrides' } );
		await enable.getByRole( 'textbox', { name: 'Name' } ).fill( 'Text' );
		await enable.getByRole( 'button', { name: 'Enable' } ).click();
		await expect( overrides ).toBeChecked();

		// Without overrides, instances lose their content, so this asks first.
		await overrides.click();
		await page
			.getByRole( 'dialog', { name: 'Disable overrides' } )
			.getByRole( 'button', { name: 'Disable' } )
			.click();
		await expect( overrides ).not.toBeChecked();

		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		await topBar.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( overrides ).toBeChecked();
		await topBar.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		await admin.editPost( postId );
		// The content opens once the pattern is selected.
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Pattern' } )
		);
		await editor.canvas.getByText( 'Default text' ).click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' and mine' );
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toBe(
				`<!-- wp:block {"ref":"e2e/plain-${ id }","content":{"Text":{"content":"Default text and mine"}}} /-->`
			);
	} );

	test( 'defines an option and a slot in the sidebar', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const { id: postId, link } = await postFactory.create( {
			title: 'Interface',
			status: 'publish',
			content: `<!-- wp:block {"ref":"e2e/plain-${ id }"} /-->`,
		} );
		await admin.editPost( postId );
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Pattern' } )
		);
		await editor.clickBlockToolbarButton( 'Edit original' );

		// The option.
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Group' } ).first()
		);
		const addToPanel = async ( name ) => {
			await settings
				.getByRole( 'button', { name: 'Pattern instances options' } )
				.click();
			await page.getByRole( 'menuitemcheckbox', { name } ).click();
		};
		await addToPanel( 'Options' );
		const dialog = page.getByRole( 'dialog', { name: 'Add option' } );
		await expect( dialog ).toBeVisible();
		await expect(
			page.getByRole( 'menuitemcheckbox', { name: 'Options' } )
		).toBeHidden();
		await dialog.getByRole( 'radio', { name: 'Between designs' } ).click();
		await dialog
			.getByRole( 'textbox', { name: 'Label', exact: true } )
			.fill( 'Tone' );
		await dialog
			.getByRole( 'textbox', { name: 'First choice' } )
			.fill( 'Light' );
		await dialog
			.getByRole( 'textbox', { name: 'Second choice' } )
			.fill( 'Dark' );
		await dialog.getByRole( 'button', { name: 'Add', exact: true } ).click();

		// What changes now belongs to the second choice.
		await expect(
			page
				.getByRole( 'toolbar', { name: 'Block tools' } )
				.getByRole( 'button', { name: 'Design a choice' } )
		).toHaveText( 'Tone: Dark' );
		await expect(
			settings.getByText( 'You are designing “Dark”' )
		).toBeVisible();
		await settings.getByRole( 'button', { name: 'Advanced' } ).click();
		await settings
			.getByRole( 'textbox', { name: 'Additional CSS class' } )
			.fill( 'is-dark' );
		await expect(
			editor.canvas.locator( '.wp-block-group.is-dark' )
		).toBeVisible();

		// The slot. Selecting another block shows the default again.
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Group' } ).nth( 1 )
		);
		await expect(
			editor.canvas.locator( '.wp-block-group.is-dark' )
		).toBeHidden();
		await addToPanel( 'Slot' );
		const slot = settings.getByRole( 'switch', { name: 'Slot' } );
		await expect( slot ).toBeChecked();
		// Each change is a step to undo, although all of them are in the metadata.
		await slot.click();
		await expect( slot ).not.toBeChecked();
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect( slot ).toBeChecked();

		// The sidebar of the pattern lists both blocks.
		await settings.getByRole( 'tab', { name: 'Pattern' } ).click();
		const list = settings
			.locator( '.components-panel__body' )
			.filter( { hasText: 'Pattern instances' } );
		await expect(
			list.locator( '.block-editor-block-quick-navigation__item' )
		).toHaveText( [ 'Group', 'Content' ] );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		// The instance has both.
		await admin.editPost( postId );
		await editor.selectBlocks(
			editor.canvas
				.getByRole( 'document', { name: 'Block: Pattern' } )
				.first()
		);
		await settings.getByRole( 'radio', { name: 'Dark' } ).click();
		await editor.canvas.getByText( 'Default text' ).click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' and mine' );
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toBe( `<!-- wp:block {"ref":"e2e/plain-${ id }","options":{"tone":"dark"}} -->
<!-- wp:slot {"name":"Content"} -->
<!-- wp:paragraph -->
<p>Default text and mine</p>
<!-- /wp:paragraph -->
<!-- /wp:slot -->
<!-- /wp:block -->` );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		await page.goto( link );
		await expect( page.locator( '.wp-block-group.is-dark' ) ).toContainText(
			'Default text and mine'
		);
	} );

	test( 'takes the choices of an option from the theme', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const { id: postId, link } = await postFactory.create( {
			title: 'Presets',
			status: 'publish',
			content: `<!-- wp:block {"ref":"e2e/plain-${ id }"} /-->`,
		} );
		await admin.editPost( postId );
		const instance = editor.canvas.getByRole( 'document', {
			name: 'Block: Pattern',
		} );
		await editor.selectBlocks( instance );
		await editor.clickBlockToolbarButton( 'Edit original' );
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Group' } ).first()
		);
		await settings
			.getByRole( 'button', { name: 'Pattern instances options' } )
			.click();
		await page.getByRole( 'menuitemcheckbox', { name: 'Options' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Add option' } );
		await dialog
			.getByRole( 'radio', { name: `“Surface ${ id }” from the theme` } )
			.click();
		await dialog.getByRole( 'button', { name: 'Add', exact: true } ).click();

		// The pattern only has the name.
		const name = `surface-${ id }`;
		const saved = `"options":{"${ name }":{"preset":"${ name }"}}`;
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toContain( saved );
		const ink = editor.canvas.locator( '.is-ink' );
		await editor.clickBlockToolbarButton( `Surface ${ id }: Paper (design a choice)` );
		await page.getByRole( 'menuitemradio', { name: 'Ink' } ).click();
		await expect( ink ).toHaveCount( 1 );
		expect( await editor.getEditedPostContent() ).toContain( saved );

		await settings.getByRole( 'button', { name: /^Surface/ } ).click();
		await page.getByRole( 'radio', { name: 'Ink' } ).click();
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toContain( `{"preset":"${ name }","default":"ink"}` );
		await page.getByRole( 'radio', { name: 'Paper' } ).click();
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toContain( saved );
		await page.keyboard.press( 'Escape' );

		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		await topBar.getByRole( 'button', { name: 'Save', exact: true } ).click();
		const notice = page
			.getByRole( 'button', { name: 'Dismiss this notice' } )
			.first();
		await expect( notice ).toBeVisible();

		// The instance has the choices of the theme.
		await admin.editPost( postId );
		await editor.selectBlocks( instance );
		await expect( ink ).toHaveCount( 0 );
		await settings.getByRole( 'radio', { name: 'Ink' } ).click();
		await expect( ink ).toHaveCount( 1 );
		await topBar.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( notice ).toBeVisible();
		await page.goto( link );
		await expect( page.locator( '.is-ink' ) ).toHaveCount( 1 );
	} );

	test( 'limits the number of items in a slot', async ( {
		admin,
		editor,
		page,
		pageUtils,
		postFactory,
	} ) => {
		const { id: postId } = await postFactory.create( {
			title: 'Limits',
			status: 'publish',
			content: `<!-- wp:block {"ref":"e2e/plain-${ id }"} /-->`,
		} );
		await admin.editPost( postId );
		const instance = editor.canvas
			.getByRole( 'document', { name: 'Block: Pattern' } )
			.first();
		await editor.selectBlocks( instance );
		await editor.clickBlockToolbarButton( 'Edit original' );
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Group' } ).nth( 1 )
		);
		await settings
			.getByRole( 'button', { name: 'Pattern instances options' } )
			.click();
		await page.getByRole( 'menuitemcheckbox', { name: 'Slot' } ).click();
		await page.keyboard.press( 'Escape' );

		await settings.getByRole( 'radio', { name: 'Repeated items' } ).click();
		const minimum = settings.getByRole( 'spinbutton', { name: 'Minimum' } );
		const maximum = settings.getByRole( 'spinbutton', { name: 'Maximum' } );
		await maximum.fill( '3' );
		await minimum.fill( '4' );
		await maximum.focus();
		await expect(
			settings.getByText( 'More than the maximum.' )
		).toBeVisible();
		await expect( minimum ).toHaveValue( '4' );
		expect( await editor.getEditedPostContent() ).not.toContain( '"min"' );
		await minimum.fill( '2' );
		await maximum.focus();
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toContain( '"slot":{"type":"repeat","min":2,"max":3}' );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		// The pattern has one item, so the instance needs another one.
		await admin.editPost( postId );
		await editor.selectBlocks( instance );
		const notice = settings.getByText( '“Content” needs at least 2 items.' );
		await expect( notice ).toBeVisible();
		const items = editor.canvas.getByText( 'Default text' );
		const add = editor.canvas.getByRole( 'button', {
			name: 'Add paragraph',
		} );
		await add.click();
		await expect( items ).toHaveCount( 2 );
		await editor.selectBlocks( instance );
		await expect( notice ).toBeHidden();
		await add.click();
		await expect( items ).toHaveCount( 3 );
		await expect( add ).toBeHidden();

		// Pasting over all items replaces them, although there is no room for more.
		const replaced = await items.last().getAttribute( 'data-block' );
		await items.last().click();
		// The text first, then all items.
		await pageUtils.pressKeys( 'primary+a', { times: 2 } );
		await pageUtils.pressKeys( 'primary+c' );
		await pageUtils.pressKeys( 'primary+v' );
		await expect(
			editor.canvas.locator( `[data-block="${ replaced }"]` )
		).toHaveCount( 0 );
		await expect( items ).toHaveCount( 3 );

		// Enter would add another item. The text stays, and so does the caret.
		const notices = page.getByRole( 'button', {
			name: 'Dismiss this notice',
		} );
		await items.last().click();
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Enter' );
		await expect(
			notices.filter( { hasText: '“Content” can have 3 items at most.' } )
		).toBeVisible();
		await page.keyboard.type( '!' );
		await expect( items ).toHaveText( [
			'Default text',
			'Default text',
			'Default text!',
		] );

		const openMenuOfLast = async () => {
			await editor.selectBlocks( items.last() );
			await editor.clickBlockToolbarButton( 'Options' );
		};
		const duplicate = page.getByRole( 'menuitem', { name: 'Duplicate' } );
		const remove = page.getByRole( 'menuitem', { name: 'Delete' } );
		await openMenuOfLast();
		await expect( duplicate ).toBeDisabled();
		await expect( duplicate ).toContainText(
			'“Content” can have 3 items at most.'
		);
		await remove.click();
		await expect( items ).toHaveCount( 2 );
		await openMenuOfLast();
		await expect( duplicate ).toBeEnabled();
		await expect( remove ).toBeDisabled();
		await expect( remove ).toContainText(
			'“Content” needs at least 2 items.'
		);
		await page.keyboard.press( 'Escape' );

		// Shortcuts do not go through the menu, so a notice says why nothing happens.
		await editor.selectBlocks( items.last() );
		await pageUtils.pressKeys( 'access+z' );
		await expect(
			notices.filter( { hasText: '“Content” needs at least 2 items.' } )
		).toBeVisible();
		await expect( items ).toHaveCount( 2 );
	} );

	test( 'shares options between the items of an optional slot', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const { id: postId, link } = await postFactory.create( {
			title: 'Shared',
			status: 'publish',
			content: `<!-- wp:block {"ref":"e2e/cards-${ id }"} /-->`,
		} );
		await admin.editPost( postId );
		const instance = editor.canvas
			.getByRole( 'document', { name: 'Block: Pattern' } )
			.first();
		await editor.selectBlocks( instance );
		await editor.clickBlockToolbarButton( 'Edit original' );

		// The author.
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		await editor.selectBlocks( editor.canvas.locator( '.cards' ) );
		await settings.getByRole( 'switch', { name: 'Optional' } ).click();
		await settings
			.getByRole( 'group', { name: 'Shared options' } )
			.getByRole( 'checkbox', { name: 'Tone' } )
			.click();
		await settings
			.getByRole( 'combobox', { name: 'Allowed blocks and patterns' } )
			.fill( 'Category' );
		await page.getByRole( 'option', { name: `Category ${ id }` } ).click();
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toContain(
				`"slot":{"type":"repeat","max":2,"optional":true,"sharedOptions":["tone"],"allowedPatternCategories":["cards-${ id }"]}`
			);
		await topBar
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		// The instance chooses for all cards, also the ones that come later.
		await admin.editPost( postId );
		await editor.selectBlocks( instance );
		await settings.getByRole( 'radio', { name: 'Dark' } ).click();
		const dark = editor.canvas.locator( '.card.is-dark' );
		await expect( dark ).toHaveCount( 1 );
		await editor.canvas
			.getByRole( 'button', { name: `Add card ${ id }` } )
			.click();
		await expect( dark ).toHaveCount( 2 );

		// A card can change it too.
		const cards = editor.canvas.locator( '.cards [data-type="core/block"]' );
		await editor.selectBlocks( cards.last() );
		await expect(
			settings.getByText( 'The same for everything in “Cards”.' )
		).toBeVisible();
		await settings.getByRole( 'radio', { name: 'Light' } ).click();
		await expect( dark ).toHaveCount( 0 );
		await settings.getByRole( 'radio', { name: 'Dark' } ).click();
		await expect( dark ).toHaveCount( 2 );
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toContain(
				`<!-- wp:block {"ref":"e2e/cards-${ id }","options":{"tone":"dark"}} -->`
			);

		const save = async () => {
			await topBar
				.getByRole( 'button', { name: 'Save', exact: true } )
				.click();
			await expect(
				page
					.getByRole( 'button', { name: 'Dismiss this notice' } )
					.first()
			).toBeVisible();
		};
		await save();
		await page.goto( link );
		await expect( page.locator( '.cards .card.is-dark' ) ).toHaveCount( 2 );

		// Without cards, the site has no container.
		await admin.editPost( postId );
		for ( const count of [ 1, 0 ] ) {
			await editor.selectBlocks( cards.last() );
			await editor.clickBlockToolbarButton( 'Options' );
			await page.getByRole( 'menuitem', { name: 'Delete' } ).click();
			await expect( cards ).toHaveCount( count );
		}
		await save();
		await page.goto( link );
		await expect( page.locator( '.entry-content' ) ).toBeEmpty();
	} );

	test( 'only offers to add to the closest slot', async ( {
		admin,
		editor,
		postFactory,
	} ) => {
		const { id: postId } = await postFactory.create( {
			title: 'Board',
			content: `<!-- wp:block {"ref":"e2e/board-${ id }"} /-->`,
		} );
		await admin.editPost( postId );
		const buttons = editor.canvas.locator(
			'.block-editor-pattern-slot-appender'
		);
		const note = editor.canvas.getByText( 'A note' );
		const instances = editor.canvas.locator( '[data-type="core/block"]' );

		// The note is in "Notes", which is in "Board".
		await editor.selectBlocks( note );
		await expect( buttons ).toHaveText( [ 'Add to Notes' ] );
		await editor.selectBlocks( instances.last() );
		await expect( buttons ).toHaveText( [ `Add notes ${ id }` ] );
		await editor.selectBlocks( instances.first() );
		await expect( buttons ).toHaveText( [ `Add notes ${ id }` ] );

		await buttons.click();
		await expect( note ).toHaveCount( 2 );
		await editor.selectBlocks( note.first() );
		await expect( buttons ).toHaveText( [ 'Add to Notes' ] );
	} );

	test( 'gives the blocks in a slot the context of its container', async ( {
		admin,
		editor,
		postFactory,
	} ) => {
		const { id: postId } = await postFactory.create( {
			title: 'Questions',
			content: `<!-- wp:block {"ref":"e2e/questions-${ id }"} /-->`,
		} );
		await admin.editPost( postId );

		const headings = editor.canvas.getByRole( 'document', {
			name: 'Block: Accordion Heading',
		} );
		await expect( headings ).toHaveClass( [ /has-icon-left/ ] );
		await expect( headings ).toContainText( [ '+' ] );
		// The headings store the position of the icon, but nobody changed the slot.
		expect( await editor.getEditedPostContent() ).toBe(
			`<!-- wp:block {"ref":"e2e/questions-${ id }"} /-->`
		);
	} );

	test( 'keeps content when the pattern changes around it', async ( {
		admin,
		editor,
		page,
	} ) => {
		const card = ( title ) =>
			`<!-- wp:block {"ref":"e2e/card-${ id }","content":{"Title":{"content":"${ title }"}}} /-->`;
		await admin.createNewPost( { title: 'Renamed' } );
		await editor.setContent(
			`<!-- wp:block {"ref":"e2e/cards-${ id }","content":{"Headline":{"content":"Hello"}}} -->
<!-- wp:slot {"name":"Items"} -->
${ card( 'One' ) }

${ card( 'Two' ) }
<!-- /wp:slot -->
<!-- /wp:block -->`
		);
		const titles = editor.canvas.getByRole( 'document', {
			name: 'Block: Heading',
		} );
		await expect( titles ).toHaveText( [ 'Example' ] );

		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await editor.selectBlocks(
			editor.canvas
				.getByRole( 'document', { name: 'Block: Pattern' } )
				.first()
		);
		// Nothing in the pattern has overrides, so there is no place for this one.
		await expect( settings.getByText( '“Hello”' ) ).toBeVisible();
		await settings.getByRole( 'button', { name: 'Move to “Cards”' } ).click();
		await expect( titles ).toHaveText( [ 'One', 'Two' ] );
		// The notice is gone, and the focus is on the next one.
		const remove = settings.getByRole( 'button', {
			name: 'Delete',
			exact: true,
		} );
		await expect( remove ).toBeFocused();
		await remove.click();
		await expect( remove ).toBeHidden();

		expect( await editor.getEditedPostContent() ).toBe(
			`<!-- wp:block {"ref":"e2e/cards-${ id }"} -->
<!-- wp:slot {"name":"Cards"} -->
${ card( 'One' ) }

${ card( 'Two' ) }
<!-- /wp:slot -->
<!-- /wp:block -->`
		);
	} );
} );
