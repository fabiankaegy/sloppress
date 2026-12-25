/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const card = ( name, attributes = '' ) => `<!-- wp:group {"metadata":{"name":"Card"},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">${ name }</h3>
<!-- /wp:heading -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button${ attributes } -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.org/${ name.toLowerCase() }">More about ${ name }</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->`;

const CONTENT = `<!-- wp:group {"layout":{"type":"grid","columnCount":3}} -->
<div class="wp-block-group">${ card( 'Bread' ) }

${ card( 'Cake' ) }

${ card( 'Coffee' ) }</div>
<!-- /wp:group -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.org/alone">Alone</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->`;

/**
 * Returns an attribute of all blocks of a type.
 *
 * @param {Object} page      The page.
 * @param {string} name      Name of the block.
 * @param {string} attribute Name of the attribute.
 * @return {Promise<Array>} The values, null for a block without one.
 */
const getValues = ( page, name, attribute ) =>
	page.evaluate(
		( [ blockName, key ] ) => {
			const { getBlocksByName, getBlockAttributes } =
				window.wp.data.select( 'core/block-editor' );
			return getBlocksByName( blockName ).map(
				( id ) => getBlockAttributes( id )[ key ] || null
			);
		},
		[ name, attribute ]
	);

test.describe( 'Matching styles', () => {
	test.beforeEach( async ( { admin, editor } ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.openDocumentSettingsSidebar();
		await editor.setContent( CONTENT );
	} );

	test( 'gives a change to the same block of the other cards', async ( {
		editor,
		page,
		pageUtils,
	} ) => {
		const getStyles = () => getValues( page, 'core/button', 'className' );
		const outline = page.getByRole( 'radio', { name: 'Outline' } );
		const offer = page.getByRole( 'group', { name: 'Matching blocks' } );
		const apply = offer.getByRole( 'button', {
			name: 'Apply to 2 matching blocks',
		} );

		await editor.canvas.getByText( 'More about Bread' ).click();
		await outline.click();
		await expect( apply ).toBeVisible();

		// The pointer on the offer shows the change, without making it.
		const cake = editor.canvas
			.locator( '.wp-block-button' )
			.filter( { hasText: 'More about Cake' } );
		await apply.hover();
		await expect( cake ).toHaveClass( /is-style-outline/ );
		expect( await getStyles() ).toEqual( [
			'is-style-outline',
			null,
			null,
			null,
		] );
		await editor.canvas.getByText( 'Alone' ).hover();
		await expect( cake ).not.toHaveClass( /is-style-outline/ );

		await pageUtils.pressKeys( 'primary+Enter' );
		await expect( offer ).toBeHidden();
		expect( await getStyles() ).toEqual( [
			'is-style-outline',
			'is-style-outline',
			'is-style-outline',
			null,
		] );
		await expect(
			editor.canvas.getByText( 'More about Cake' )
		).toBeVisible();

		// All of them are one step.
		await pageUtils.pressKeys( 'primary+z' );
		await expect
			.poll( getStyles )
			.toEqual( [ 'is-style-outline', null, null, null ] );

		// Escape is for the offer first, and then it does not come back.
		await page.getByRole( 'radio', { name: 'Fill' } ).click();
		await editor.canvas.getByText( 'More about Cake' ).click();
		await outline.click();
		await expect( apply.or( offer ).first() ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( offer ).toBeHidden();
		await page.getByRole( 'radio', { name: 'Fill' } ).click();
		await outline.click();
		// The offer comes 200 ms after a change.
		await page.waitForTimeout( 500 );
		await expect( offer ).toBeHidden();

		// There is none for a block that has no others.
		await editor.canvas.getByText( 'Alone' ).click();
		await outline.click();
		await page.waitForTimeout( 500 );
		await expect( offer ).toBeHidden();
	} );

	test( 'changes styles at the pointer, and with the keyboard', async ( {
		editor,
		page,
		pageUtils,
	} ) => {
		const heading = editor.canvas.getByRole( 'document', {
			name: 'Block: Heading 3',
		} );
		const panel = page.getByRole( 'dialog', { name: /^Styles of/ } );
		const getColors = () => getValues( page, 'core/heading', 'textColor' );

		// At the pointer, for a block that is not selected.
		await editor.canvas.getByText( 'Alone' ).click();
		await heading.nth( 1 ).hover();
		const pointer = await heading.nth( 1 ).boundingBox();
		await pageUtils.pressKeys( 'primaryShift+Enter' );
		await expect( panel ).toBeVisible();
		await expect( heading.nth( 1 ) ).toHaveClass( /is-selected/ );
		const place = await panel.boundingBox();
		expect( place.y ).toBeGreaterThan( pointer.y );
		expect( place.x ).toBeGreaterThan( pointer.x );

		await panel.getByRole( 'option', { name: 'Red', exact: true } ).click();
		await expect.poll( getColors ).toEqual( [ null, 'red', null ] );
		await expect(
			panel.getByRole( 'button', { name: 'Apply to 2 matching blocks' } )
		).toBeVisible();
		await pageUtils.pressKeys( 'primary+Enter' );
		await expect.poll( getColors ).toEqual( [ 'red', 'red', 'red' ] );
		await page.keyboard.press( 'Escape' );
		await expect( panel ).toBeHidden();

		// From the text of a block, where the caret stays.
		await editor.canvas.getByText( 'Coffee', { exact: true } ).click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' a' );
		await pageUtils.pressKeys( 'primaryShift+Enter' );
		await expect( panel ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( panel ).toBeHidden();
		await page.keyboard.type( 'nd tea' );
		await expect( heading.nth( 2 ) ).toHaveText( 'Coffee and tea' );

		// From the menu, for those who do not know the keys.
		await editor.clickBlockOptionsMenuItem( 'Quick styles' );
		await expect( panel ).toBeVisible();
	} );

	test( 'leaves the colors in a card alone that is dark on purpose', async ( {
		editor,
		page,
		pageUtils,
	} ) => {
		await page.evaluate( () => {
			const { select, dispatch } = window.wp.data;
			const { getBlocksByName, getBlockAttributes } =
				select( 'core/block-editor' );
			const cards = getBlocksByName( 'core/group' ).filter(
				( id ) => getBlockAttributes( id ).metadata?.name === 'Card'
			);
			dispatch( 'core/block-editor' ).updateBlockAttributes( cards[ 2 ], {
				backgroundColor: 'black',
				textColor: 'white',
			} );
		} );
		const panel = page.getByRole( 'dialog', { name: /^Styles of/ } );
		const setAttributes = ( attributes ) =>
			page.evaluate( ( newAttributes ) => {
				const { select, dispatch } = window.wp.data;
				dispatch( 'core/block-editor' ).updateBlockAttributes(
					select( 'core/block-editor' ).getSelectedBlockClientId(),
					newAttributes
				);
			}, attributes );

		await editor.canvas.getByText( 'Bread', { exact: true } ).click();
		await editor.clickBlockOptionsMenuItem( 'Quick styles' );
		await panel.getByRole( 'option', { name: 'Red', exact: true } ).click();
		await expect(
			panel.getByRole( 'button', { name: 'Apply to 1 matching block' } )
		).toBeVisible();
		await pageUtils.pressKeys( 'primary+Enter' );
		await expect
			.poll( () => getValues( page, 'core/heading', 'textColor' ) )
			.toEqual( [ 'red', 'red', null ] );

		// The offer moves to the canvas when its panel closes.
		await setAttributes( { fontSize: 'large' } );
		const apply = page.getByRole( 'button', {
			name: 'Apply to 2 matching blocks',
		} );
		await expect( panel.locator( apply ) ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( panel ).toBeHidden();
		await expect( apply ).toBeVisible();
		await apply.click();
		await expect
			.poll( () => getValues( page, 'core/heading', 'fontSize' ) )
			.toEqual( [ 'large', 'large', 'large' ] );
	} );
} );
