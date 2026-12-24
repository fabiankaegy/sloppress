/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const toolbar = ( page ) =>
	page.getByRole( 'toolbar', { name: 'Block tools' } );

/**
 * Gets the names of the buttons that people see, in their order.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
const getButtons = ( page ) =>
	toolbar( page ).getByRole( 'button' ).evaluateAll( ( buttons ) =>
		buttons.map(
			( button ) =>
				button.getAttribute( 'aria-label' ) ||
				button.textContent.trim()
		)
	);

/**
 * Goes through the toolbar with the arrow keys, which should only stop on what
 * people see. The focus has to be in the toolbar.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
async function expectKeyboardToFindAllButtons( page ) {
	await page.keyboard.press( 'Home' );
	// The handle is only for the pointer.
	for ( const name of ( await getButtons( page ) ).filter( ( button ) => button !== 'Drag' ) ) {
		await expect( toolbar( page ).getByRole( 'button', { name } ) ).toBeFocused();
		await page.keyboard.press( 'ArrowRight' );
	}
}

/**
 * Chooses an item of the Options menu.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {RegExp|string}                   name The name of the item.
 */
async function choose( page, name ) {
	await toolbar( page ).getByRole( 'button', { name: 'Options' } ).click();
	await page
		.getByRole( 'dialog', { name: 'Options' } )
		.getByRole( 'option', { name } )
		.click();
}

/**
 * Turns the toolbar on in this page. All tests have the same user, so after a
 * reload the preference can be the one of another test.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
async function turnOn( page ) {
	await page.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' )?.getBlockCount() !== undefined );
	await page.evaluate( () =>
		window.wp.data.dispatch( 'core/preferences' ).set( 'core', 'simpleBlockToolbar', true )
	);
}

test.describe( 'Simpler block toolbar', () => {
	test.beforeEach( async ( { admin, editor, page } ) => {
		await admin.createNewPost();
		await turnOn( page );
		await editor.setContent(
			`<!-- wp:paragraph {"metadata":{"name":"What this is all about"}} --><p>One two three</p><!-- /wp:paragraph -->
			<!-- wp:heading --><h2 class="wp-block-heading">Heading</h2><!-- /wp:heading -->
			<!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Inside</p><!-- /wp:paragraph --></div><!-- /wp:group -->
			<!-- wp:paragraph {"className":"with-plugin-tools"} --><p class="with-plugin-tools">Plugin</p><!-- /wp:paragraph -->
			<!-- wp:paragraph {"className":"with-plugin-tools with-many-tools"} --><p class="with-plugin-tools with-many-tools">Many tools</p><!-- /wp:paragraph -->
			<!-- wp:group {"metadata":{"name":"Contact"},"layout":{"type":"constrained"}} --><div class="wp-block-group"><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Write to us</a></div><!-- /wp:button --></div><!-- /wp:buttons --></div><!-- /wp:group -->`
		);
	} );

	test.afterEach( async ( { requestUtils } ) => {
		// The editor saves preferences too late, after the page has closed.
		await requestUtils.resetPreferences();
	} );

	test( 'should have the same few buttons for every block', async ( {
		editor,
		page,
	} ) => {
		await editor.canvas.getByText( 'One two three' ).click();
		await expect(
			toolbar( page ).getByRole( 'button', {
				name: 'What this is all about',
			} )
		).toHaveText( 'What this is all ab…' );
		await editor.canvas.getByText( 'Heading' ).click();
		await expect
			.poll( () => getButtons( page ) )
			.toEqual( [
				'Heading 2',
				'Drag',
				'Move up',
				'Move down',
				'Options',
				'Delete',
			] );
		await editor.canvas.getByText( 'Inside' ).click();
		await toolbar( page )
			.getByRole( 'button', { name: 'Select parent block: Row' } )
			.click();
		await toolbar( page ).getByRole( 'button', { name: 'Layout' } ).click();
		await page
			.getByRole( 'menu', { name: 'Layout' } )
			.getByRole( 'menuitemcheckbox', { name: 'Center' } )
			.click();
		const [ , , row ] = await editor.getBlocks();
		expect( row.attributes.layout.justifyContent ).toBe( 'center' );
		await toolbar( page ).getByRole( 'button', { name: 'Delete' } ).click();
		expect( await editor.getBlocks() ).toHaveLength( 5 );
	} );

	test( 'should start with the levels in the menu of a heading', async ( { editor, page } ) => {
		await editor.canvas.getByText( 'Heading' ).click();
		await toolbar( page ).getByRole( 'button', { name: 'Heading 2' } ).click();
		const levels = page.getByRole( 'menuitemradio', { name: /^Heading/ } );
		await expect( levels ).toHaveText( [ 1, 2, 3, 4, 5, 6 ].map( ( level ) => `Heading ${ level }` ) );
		await expect( page.locator( '.block-editor-block-switcher__popover [role^="menuitem"]' ).first() ).toHaveText(
			'Heading 1'
		);
		await expect( levels.nth( 1 ) ).toBeChecked();
		await levels.nth( 3 ).click();
		await expect( toolbar( page ).getByRole( 'button', { name: 'Heading 4' } ) ).toBeVisible();
	} );

	test( 'should have a menu of all parents, and separate what belongs to the parent', async ( { editor, page } ) => {
		await editor.canvas.getByRole( 'textbox', { name: 'Button text' } ).click();
		await expect( toolbar( page ).getByRole( 'button', { name: 'Link' } ) ).toHaveText( 'Link' );
		await expect( toolbar( page ).getByRole( 'button', { name: 'Layout' } ) ).toBeHidden();
		await choose( page, 'Change items justification' );
		await page.getByRole( 'menuitemcheckbox', { name: 'Right', exact: true } ).click();
		const [ buttons ] = ( await editor.getBlocks() )[ 5 ].innerBlocks;
		expect( buttons.attributes.layout.justifyContent ).toBe( 'right' );

		await toolbar( page ).getByRole( 'button', { name: 'All parent blocks' } ).click();
		const parents = page.getByRole( 'menu', { name: 'Parent blocks' } ).getByRole( 'menuitem' );
		await expect( parents ).toHaveText( [ 'Contact', 'Buttons' ] );
		const outlined = editor.canvas.locator( '.is-highlighted' );
		for ( const [ index, type ] of [ 'core/group', 'core/buttons', 'core/group' ].entries() ) {
			await parents.nth( index % 2 ).hover();
			await expect( outlined ).toHaveAttribute( 'data-type', type );
		}
		await page.keyboard.press( 'ArrowDown' );
		await expect( outlined ).toHaveAttribute( 'data-type', 'core/buttons' );
		await page.keyboard.press( 'ArrowUp' );
		await expect( outlined ).toHaveAttribute( 'data-type', 'core/group' );
		// The focus is back on the button, which stands for the direct parent.
		await page.keyboard.press( 'Escape' );
		await expect( outlined ).toHaveAttribute( 'data-type', 'core/buttons' );
		await toolbar( page ).getByRole( 'button', { name: 'All parent blocks' } ).click();
		await parents.first().click();
		await expect( toolbar( page ).getByRole( 'button', { name: 'Contact' } ) ).toBeVisible();
	} );

	for ( const formatting of [ 'toolbar', 'selection' ] ) {
		test( `should show formatting for selected text, with "${ formatting }"`, async ( { editor, page, pageUtils } ) => {
			await page.evaluate(
				( value ) =>
					window.wp.data
						.dispatch( 'core/block-editor' )
						.updateSettings( { simpleBlockToolbar: { formatting: value } } ),
				formatting
			);
			const tools =
				formatting === 'toolbar' ? toolbar( page ) : page.getByRole( 'toolbar', { name: 'Format tools' } );
			await editor.canvas.getByText( 'One two three' ).click();
			await page.keyboard.press( 'Home' );
			await expect( toolbar( page ).getByRole( 'button', { name: 'Options' } ) ).toBeVisible();
			await expect( tools.getByRole( 'button', { name: 'Bold' } ) ).toBeHidden();
			await pageUtils.pressKeys( 'shift+ArrowRight', { times: 3 } );
			await tools.getByRole( 'button', { name: 'Bold' } ).click();
			await expect
				.poll( async () => ( await editor.getBlocks() )[ 0 ].attributes.content )
				.toBe( '<strong>One</strong> two three' );
			await expect( toolbar( page ).getByRole( 'button', { name: 'Drag' } ) ).toBeVisible( {
				visible: formatting === 'selection',
			} );
			await tools.getByRole( 'button', { name: 'Link' } ).click();
			await expect( page.getByRole( 'combobox', { name: 'Search or type URL' } ) ).toBeFocused();
			await page.keyboard.press( 'Escape' );
			await editor.canvas.getByText( 'Heading' ).click();
			await expect( tools.getByRole( 'button', { name: 'Bold' } ) ).toBeHidden();
		} );
	}

	test( 'should offer all ways to group several blocks', async ( { editor, page } ) => {
		await page.evaluate( () => {
			const { getBlockOrder } = window.wp.data.select( 'core/block-editor' );
			const [ first, second ] = getBlockOrder();
			window.wp.data.dispatch( 'core/block-editor' ).multiSelect( first, second );
		} );
		await choose( page, 'Group' );
		await page.getByRole( 'menuitem', { name: 'Stack' } ).click();
		const [ stack ] = await editor.getBlocks();
		expect( stack.attributes.layout ).toMatchObject( { type: 'flex', orientation: 'vertical' } );
		expect( stack.innerBlocks ).toHaveLength( 2 );
	} );

	test( 'should work with the keyboard, and return to the same place', async ( {
		editor,
		page,
		pageUtils,
	} ) => {
		await editor.canvas.getByText( 'One two three' ).click();
		await page.keyboard.press( 'Home' );
		await pageUtils.pressKeys( 'ArrowRight', { times: 3 } );
		await pageUtils.pressKeys( 'alt+F10' );
		const options = toolbar( page ).getByRole( 'button', {
			name: 'Options',
		} );
		await expect( async () => {
			await page.keyboard.press( 'ArrowRight' );
			await expect( options ).toBeFocused( { timeout: 100 } );
		} ).toPass();
		await page.keyboard.press( 'Enter' );
		await expect(
			page.getByRole( 'combobox', { name: 'Search options' } )
		).toBeFocused();
		await page.keyboard.type( 'center' );
		await expect(
			page.getByRole( 'option', { name: 'Align text: Center' } )
		).toBeVisible();
		await page.keyboard.press( 'Enter' );
		await expect( options ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await page.keyboard.type( '!' );
		const [ paragraph ] = await editor.getBlocks();
		expect( paragraph.attributes.content ).toBe( 'One! two three' );
		expect( paragraph.attributes.style.typography.textAlign ).toBe(
			'center'
		);
	} );

	test( 'should have the controls of plugins that do not know about it', async ( {
		editor,
		muPlugin,
		page,
	} ) => {
		await muPlugin.write(
			'toolbar-controls.php',
			await readFile(
				join( __dirname, '../assets/toolbar-controls.php' ),
				'utf8'
			)
		);
		await editor.saveDraft();
		await page.reload();
		await turnOn( page );
		const getTone = async () =>
			( await editor.getBlocks() )[ 3 ].attributes.metadata?.tone;
		await editor.canvas.getByText( 'Plugin', { exact: true } ).click();

		// It says that one of them is what people do most, and it uses a component of its own.
		await toolbar( page )
			.getByRole( 'button', { name: 'Translate' } )
			.click();
		expect( await getTone() ).toBe( 'Translated' );
		await toolbar( page )
			.getByRole( 'button', { name: 'Readability score' } )
			.click();
		expect( await getTone() ).toBe( 'Score' );

		// A popover next to its button.
		const optionsBox = await toolbar( page ).getByRole( 'button', { name: 'Options' } ).boundingBox();
		await choose( page, 'Editorial notes' );
		await expect(
			page.getByRole( 'textbox', { name: 'Note' } )
		).toBeFocused();
		await expect(
			page.getByRole( 'button', { name: 'Save note' } )
		).toBeVisible();
		const noteBox = await page.locator( '.components-popover', { hasText: 'Note' } ).last().boundingBox();
		expect( noteBox.x ).toBeLessThan( optionsBox.x + optionsBox.width );
		expect( noteBox.x + noteBox.width ).toBeGreaterThan( optionsBox.x );
		await page.keyboard.press( 'Escape' );
		await expect(
			toolbar( page ).getByRole( 'button', { name: 'Options' } )
		).toBeFocused();

		// Nobody can get to the real buttons, only to those that are in view.
		await expect( toolbar( page ).getByRole( 'button', { name: 'Editorial notes' } ) ).toHaveCount( 0 );
		await expectKeyboardToFindAllButtons( page );

		// Three kinds of dropdown menus.
		await choose( page, /^Tone/ );
		await page.getByRole( 'menuitemcheckbox', { name: 'Formal' } ).click();
		expect( await getTone() ).toBe( 'Formal' );
		await choose( page, 'Audience' );
		await page.getByRole( 'menuitem', { name: /^Europe/ } ).click();
		expect( await getTone() ).toBe( 'Europe' );
		await choose( page, 'Schedule' );
		await expect(
			page.getByRole( 'textbox', { name: 'Show from' } )
		).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect(
			page.getByRole( 'dialog', { name: 'Options' } )
		).toBeHidden();

		// An item of the block settings menu, with a dialog.
		await choose( page, 'Share this block' );
		await expect(
			page.getByRole( 'dialog', { name: 'Share' } )
		).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect(
			toolbar( page ).getByRole( 'button', { name: 'Options' } )
		).toBeFocused();
	} );

	test( 'should keep many controls of plugins behind one button', async ( { editor, muPlugin, page } ) => {
		await muPlugin.write(
			'toolbar-controls.php',
			await readFile( join( __dirname, '../assets/toolbar-controls.php' ), 'utf8' )
		);
		await editor.saveDraft();
		await page.reload();
		await turnOn( page );
		await editor.canvas.getByText( 'Many tools' ).click();
		const grammar = toolbar( page ).getByRole( 'button', { name: 'Grammar' } );
		const more = toolbar( page ).getByRole( 'button', { name: 'More tools' } );
		await expect( more ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( grammar ).toBeHidden();
		await expect( toolbar( page ).getByRole( 'button', { name: 'Translate' } ) ).toBeVisible();
		await more.focus();
		await expectKeyboardToFindAllButtons( page );
		await more.click();
		await expectKeyboardToFindAllButtons( page );
		await grammar.click();
		expect( ( await editor.getBlocks() )[ 4 ].attributes.metadata.tone ).toBe( 'Grammar' );
	} );

	test( 'should be off by default, and switch without a reload', async ( {
		editor,
		page,
	} ) => {
		await editor.canvas.getByText( 'Heading' ).click();
		await expect( toolbar( page ) ).toContainText( 'Heading 2' );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Options' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Preferences' } ).click();
		await page.getByRole( 'tab', { name: 'Appearance' } ).click();
		await page
			.getByRole( 'checkbox', { name: 'Simpler block toolbar' } )
			.uncheck();
		await page.keyboard.press( 'Escape' );
		await editor.canvas.getByText( 'Heading' ).click();
		await expect(
			toolbar( page ).getByRole( 'button', { name: 'Align text' } )
		).toBeVisible();
		await expect(
			toolbar( page ).getByRole( 'button', { name: 'Delete' } )
		).toBeHidden();
		await page.reload();
		expect(
			await page.evaluate( () =>
				window.wp.data
					.select( 'core/preferences' )
					.get( 'core', 'simpleBlockToolbar' )
			)
		).toBe( false );
	} );
} );
