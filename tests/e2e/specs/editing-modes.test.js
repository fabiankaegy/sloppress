/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const card = ( name ) => `<!-- wp:group {"metadata":{"name":"Person"},"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">${ name }</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>About ${ name }</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->`;

const CONTENT = `<!-- wp:group {"metadata":{"patternName":"test/hero","name":"Hero"},"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:cover {"customOverlayColor":"#000000","isUserOverlayColor":true} -->
<div class="wp-block-cover"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-100 has-background-dim" style="background-color:#000000"></span><div class="wp-block-cover__inner-container"><!-- wp:spacer -->
<div style="height:100px" aria-hidden="true" class="wp-block-spacer"></div>
<!-- /wp:spacer --></div></div>
<!-- /wp:cover --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading -->
<h2 class="wp-block-heading">Hero title</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Hero text</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"patternName":"test/team","name":"Team"},"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:heading -->
<h2 class="wp-block-heading">Our team</h2>
<!-- /wp:heading -->

<!-- wp:group {"layout":{"type":"grid","columnCount":3}} -->
<div class="wp-block-group">${ card( 'Ada' ) }

${ card( 'Grace' ) }</div>
<!-- /wp:group --></div>
<!-- /wp:group -->`;

// The mode is remembered for the user, whom all of these tests share.
test.describe.configure( { mode: 'serial' } );

test.describe( 'Write and Design modes', () => {
	test.beforeEach( async ( { admin, editor } ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.setPreferences( 'core', { editingMode: 'write' } );
		await editor.setContent( CONTENT );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.resetPreferences();
	} );

	test( 'adds any content to a text column, but not to a decorative one', async ( {
		editor,
		page,
	} ) => {
		await editor.canvas.getByText( 'Hero text' ).click();
		await editor.canvas
			.getByRole( 'document', { name: 'Block: Column (2 of 2)' } )
			.getByRole( 'button', { name: 'Add block' } )
			.click();
		await page.getByRole( 'searchbox', { name: 'Search' } ).fill( 'Buttons' );
		await page.getByRole( 'option', { name: 'Buttons', exact: true } ).click();
		await page.keyboard.type( 'Read more' );
		await expect(
			editor.canvas
				.getByRole( 'document', { name: 'Block: Column (2 of 2)' } )
				.getByText( 'Read more' )
		).toBeVisible();

		const canInsertIntoCover = await page.evaluate( () => {
			const { canInsertBlockType, getBlocksByName } =
				window.wp.data.select( 'core/block-editor' );
			return canInsertBlockType(
				'core/paragraph',
				getBlocksByName( 'core/cover' )[ 0 ]
			);
		} );
		expect( canInsertIntoCover ).toBe( false );
	} );

	test( 'finds, adds, moves and removes cards', async ( {
		editor,
		page,
	} ) => {
		const names = editor.canvas.getByRole( 'document', {
			name: 'Block: Heading 3',
		} );
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );

		await editor.openDocumentSettingsSidebar();
		await editor.canvas.getByText( 'Our team' ).click();
		await sidebar.getByRole( 'button', { name: 'Grace' } ).click();
		await expect(
			sidebar.getByRole( 'button', { name: 'Back from Grace' } )
		).toBeFocused();

		await editor.canvas
			.getByRole( 'button', { name: 'Add person' } )
			.click();
		await expect( names ).toHaveText( [ 'Ada', 'Grace', 'Grace' ] );

		await sidebar.getByRole( 'button', { name: 'Add person' } ).click();
		await expect( names ).toHaveCount( 4 );
		await expect(
			sidebar.getByRole( 'button', { name: 'Back from Grace' } )
		).toBeFocused();
		await editor.clickBlockOptionsMenuItem( 'Delete' );
		await expect( names ).toHaveCount( 3 );

		await names.nth( 2 ).fill( 'Katherine' );
		await editor.clickBlockToolbarButton( 'Select parent block: Group' );
		await editor.clickBlockToolbarButton( 'Move left' );
		await expect( names ).toHaveText( [ 'Ada', 'Katherine', 'Grace' ] );

		await editor.clickBlockOptionsMenuItem( 'Delete' );
		await expect( names ).toHaveText( [ 'Ada', 'Grace' ] );
	} );

	test( 'puts the cursor in any text with one click', async ( {
		editor,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createBlock( {
			title: 'Banner',
			status: 'publish',
			content: `<!-- wp:group -->
<div class="wp-block-group"><!-- wp:heading {"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} -->
<h2 class="wp-block-heading">Banner title</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>The same everywhere</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->`,
		} );
		await editor.setContent( `${ CONTENT }

<!-- wp:block {"ref":${ id }} /-->` );

		// By position, like a person, because Playwright waits for blocks that
		// cannot be edited to change.
		const clickText = async ( element ) => {
			await element.scrollIntoViewIfNeeded();
			const { x, y, width, height } = await element.boundingBox();
			await page.mouse.click( x + width / 2, y + height / 2 );
		};

		// Counts how often someone has to click a text until they can type in it.
		const countClicks = async ( text ) => {
			await page.evaluate( () =>
				window.wp.data
					.dispatch( 'core/block-editor' )
					.clearSelectedBlock()
			);
			const element = editor.canvas.getByText( text, { exact: true } );
			for ( let clicks = 1; clicks <= 4; clicks++ ) {
				await clickText( element );
				const isEditing = await element.evaluate(
					( node ) =>
						node.isContentEditable &&
						node.contains(
							node.ownerDocument.getSelection().anchorNode
						)
				);
				if ( isEditing ) {
					return clicks;
				}
			}
			return Infinity;
		};

		const clicks = {};
		for ( const text of [ 'Hero text', 'Ada', 'Banner title' ] ) {
			clicks[ text ] = await countClicks( text );
		}
		expect( clicks ).toEqual( {
			'Hero text': 1,
			Ada: 1,
			'Banner title': 1,
		} );

		// What is the same everywhere selects the pattern.
		await clickText( editor.canvas.getByText( 'The same everywhere' ) );
		await expect
			.poll( () =>
				page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getSelectedBlock()?.name
				)
			)
			.toBe( 'core/block' );
	} );

	test( 'switches with the keyboard and with a command', async ( {
		editor,
		page,
		pageUtils,
	} ) => {
		const tools = page.getByRole( 'toolbar', { name: 'Document tools' } );
		await editor.canvas.getByText( 'Hero text' ).click();
		await pageUtils.pressKeys( 'access+e' );
		await expect(
			tools.getByRole( 'button', { name: 'Mode: Design' } )
		).toBeVisible();

		await pageUtils.pressKeys( 'primary+k' );
		await page
			.getByRole( 'combobox', { name: 'Search commands and settings' } )
			.fill( 'Write' );
		await page.getByRole( 'option', { name: 'Switch to Write' } ).click();
		await expect(
			tools.getByRole( 'button', { name: 'Mode: Write' } )
		).toBeVisible();
	} );

	test( 'opens the whole page in Design mode, and remembers it', async ( {
		admin,
		editor,
		page,
	} ) => {
		const tools = page.getByRole( 'toolbar', { name: 'Document tools' } );
		const spacer = editor.canvas.getByRole( 'document', {
			name: 'Block: Spacer',
		} );
		const getSpacerMode = () =>
			page.evaluate( () => {
				const { getBlockEditingMode, getBlocksByName } =
					window.wp.data.select( 'core/block-editor' );
				return getBlockEditingMode(
					getBlocksByName( 'core/spacer' )[ 0 ]
				);
			} );

		expect( await getSpacerMode() ).toBe( 'disabled' );
		await tools.getByRole( 'button', { name: 'Mode: Write' } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Design' } ).click();
		await expect( spacer ).toBeVisible();
		expect( await getSpacerMode() ).toBe( 'default' );

		// Preferences are saved with a delay.
		await page.waitForResponse(
			( response ) =>
				response.url().includes( 'users' ) &&
				response.request().method() !== 'GET'
		);
		await admin.createNewPost( { postType: 'page' } );
		await editor.setContent( CONTENT );
		await expect(
			tools.getByRole( 'button', { name: 'Mode: Design' } )
		).toBeVisible();
	} );

	test( 'keeps the place on the page when the selected block closes', async ( {
		editor,
		page,
	} ) => {
		const tools = page.getByRole( 'toolbar', { name: 'Document tools' } );
		await tools.getByRole( 'button', { name: 'Mode: Write' } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Design' } ).click();
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', { name: 'Block: Columns' } )
		);

		await tools.getByRole( 'button', { name: 'Mode: Design' } ).click();
		await page.getByRole( 'menuitemradio', { name: 'Write' } ).click();
		await expect(
			tools.getByRole( 'button', { name: 'Mode: Write' } )
		).toBeFocused();
		await expect
			.poll( () =>
				page.evaluate( () => {
					const { getSelectedBlock } =
						window.wp.data.select( 'core/block-editor' );
					return getSelectedBlock()?.attributes.metadata?.name;
				} )
			)
			.toBe( 'Hero' );

		await editor.openDocumentSettingsSidebar();
		await expect(
			page.getByText( 'Edit the pattern to change its layout.' )
		).toBeVisible();
	} );

	test( 'is in the Options menu on a phone', async ( { page } ) => {
		await page.setViewportSize( { width: 375, height: 700 } );
		await expect(
			page.getByRole( 'button', { name: /^Mode:/ } )
		).toBeHidden();
		const options = page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Options' } );
		await options.click();
		await page.getByRole( 'menuitemradio', { name: 'Design' } ).click();
		await options.click();
		await expect(
			page.getByRole( 'menuitemradio', { name: 'Design' } )
		).toBeChecked();
	} );

	test( 'has no switcher without patterns', async ( { editor, page } ) => {
		const tools = page.getByRole( 'toolbar', { name: 'Document tools' } );
		const switcher = tools.getByRole( 'button', { name: 'Mode: Write' } );
		await expect( switcher ).toBeVisible();
		await editor.setContent(
			'<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->'
		);
		await expect( switcher ).toBeHidden();
	} );

	test( 'keeps people in Write mode when a site does not let them switch', async ( {
		editor,
		muPlugin,
		page,
	} ) => {
		await muPlugin.write(
			'lock-editing-mode.php',
			`<?php
			add_filter( 'block_editor_settings_all', static function ( $settings ) {
				if ( isset( $_GET['lock-editing-mode'] ) ) {
					$settings['canSwitchEditingMode'] = false;
				}
				return $settings;
			} );`
		);
		await page.goto(
			'/wp-admin/post-new.php?post_type=page&lock-editing-mode=1'
		);
		await editor.setPreferences( 'core/edit-post', { welcomeGuide: false } );
		await editor.setPreferences( 'core', { editingMode: 'design' } );
		await editor.setContent( CONTENT );
		await editor.openDocumentSettingsSidebar();
		await editor.canvas.getByText( 'Our team' ).click();

		await expect(
			page.getByRole( 'button', { name: 'Edit pattern' } )
		).toBeHidden();
		await expect(
			page
				.getByRole( 'toolbar', { name: 'Document tools' } )
				.getByRole( 'button', { name: /^Mode:/ } )
		).toBeHidden();
	} );
} );
