/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const asset = ( name ) =>
	readFile( join( __dirname, '../assets', name ), 'utf8' );
const paragraph = ( text ) =>
	`<!-- wp:paragraph --><p>${ text }</p><!-- /wp:paragraph -->`;
const long =
	'The harbour wakes up long before the town does and the first boats come back at five.';

/**
 * Checks that a pin is next to the top of its block.
 *
 * @param {import('@playwright/test').Locator} pin   The pin.
 * @param {import('@playwright/test').Locator} block The block.
 */
async function expectNextTo( pin, block ) {
	await expect( async () => {
		const [ a, b ] = [ await pin.boundingBox(), await block.boundingBox() ];
		expect( Math.abs( a.y - b.y ) ).toBeLessThan( 2 );
		expect( a.x ).toBeGreaterThan( b.x );
	} ).toPass( { timeout: 5000 } );
}

test.describe( 'Marks in the canvas', () => {
	test( 'should stay on their block and their text', async ( {
		admin,
		editor,
		muPlugin,
		page,
		pageUtils,
		requestUtils,
	} ) => {
		await muPlugin.write(
			'long-sentences.php',
			await asset( 'long-sentences.php' )
		);
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
			content: [ 'Short one.', `Short. ${ long }`, 'Last one.' ]
				.map( paragraph )
				.join( '' ),
		} );
		await admin.editPost( id );
		const pins = editor.canvas.getByRole( 'button', {
			name: 'Long sentence',
		} );
		const block = editor.canvas.getByText( long );
		const highlightedText = () =>
			block.evaluate( ( { ownerDocument } ) =>
				[ ...ownerDocument.defaultView.CSS.highlights ]
					.flatMap( ( [ , highlight ] ) => [ ...highlight ] )
					.map( String )
					.join()
			);

		await expect( pins ).toHaveCount( 1 );
		await expectNextTo( pins, block );
		await expect.poll( highlightedText ).toBe( long );

		// Writing.
		await editor.canvas.getByText( 'Short one.' ).click();
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( 'New.' );
		await expectNextTo( pins, block );
		await block.click( { position: { x: 5, y: 5 } } );
		await page.keyboard.type( 'Hi. ' );
		await expect.poll( highlightedText ).toBe( long );

		// Moving, and the size of the canvas.
		await pageUtils.pressKeys( 'secondary+t' );
		await expectNextTo( pins, block );
		await expect.poll( highlightedText ).toBe( long );
		for ( const device of [ 'Mobile', 'Desktop' ] ) {
			await page.evaluate(
				( type ) =>
					window.wp.data
						.dispatch( 'core/editor' )
						.setDeviceType( type ),
				device
			);
			await expectNextTo( pins, block );
		}

		// The keyboard.
		await pageUtils.pressKeys( 'access+m' );
		await expect( pins ).toBeFocused();
		await page.keyboard.press( 'Enter' );
		const popover = page.getByText( /This sentence has \d+ words/ );
		await expect( popover ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( popover ).toBeHidden();
		await expect( pins ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( pins ).not.toBeFocused();
		await page.keyboard.type( 'So: ' );
		await expect.poll( highlightedText ).toBe( long );
		await expect(
			editor.canvas.locator( '[data-type="core/paragraph"]' )
		).toHaveCount( 4 );

		// Shortening the sentence removes the mark.
		await block.click( { clickCount: 3 } );
		await page.keyboard.type( 'Short.' );
		await expect( pins ).toHaveCount( 0 );
	} );

	test( 'should mark blocks while the content is locked', async ( {
		admin,
		editor,
		muPlugin,
		page,
		pageUtils,
		requestUtils,
	} ) => {
		await muPlugin.write(
			'review-lock.php',
			await asset( 'review-lock.php' )
		);
		const content = paragraph( 'First.' ) + paragraph( 'Second.' );
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
			content,
		} );
		await page.setViewportSize( { width: 1440, height: 900 } );
		await admin.editPost( id );
		const getContent = () =>
			page.evaluate( () =>
				window.wp.data
					.select( 'core/editor' )
					.getEditedPostContent()
					.replace( /\n/g, '' )
			);
		const second = editor.canvas.getByText( 'Second.' );
		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		const toggle = topBar.getByRole( 'button', {
			name: 'Review',
			exact: true,
		} );
		await second.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' More' );
		await toggle.click();
		const lockedContent = await getContent();

		await second.click();
		await page.keyboard.type( 'No' );
		await page.keyboard.press( 'Backspace' );
		await page.keyboard.press( 'Enter' );
		await pageUtils.pressKeys( 'primary+z' );
		expect( await getContent() ).toBe( lockedContent );
		await expect(
			topBar.getByRole( 'button', { name: 'Undo' } )
		).toHaveAttribute( 'aria-disabled', 'true' );
		await expect(
			topBar.getByRole( 'button', { name: 'Block Inserter' } )
		).toBeDisabled();

		await topBar.getByRole( 'button', { name: 'Mark block' } ).click();
		const pin = editor.canvas.getByRole( 'button', { name: 'Comment 1' } );
		await expectNextTo( pin, second );

		await toggle.click();
		await second.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' Yes' );
		expect( await getContent() ).toContain( 'More Yes' );
		await expectNextTo( pin, second );
	} );
} );
