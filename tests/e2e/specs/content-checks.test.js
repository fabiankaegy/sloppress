/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const IMAGE = join( __dirname, '../assets/test-image.jpg' );

const paragraph = ( text ) =>
	`<!-- wp:paragraph --><p>${ text }</p><!-- /wp:paragraph -->`;
const image = ( { id, source_url: url } ) =>
	`<!-- wp:image {"id":${ id }} --><figure class="wp-block-image"><img src="${ url }" alt="" class="wp-image-${ id }"/></figure><!-- /wp:image -->`;
const emptyImage =
	'<!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->';
const button =
	'<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Buy a ticket</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
const link = ( { id, link: url }, text ) =>
	`<a href="${ url }" data-type="post" data-id="${ id }">${ text }</a>`;

test.describe( 'Checks of the content', () => {
	test( 'should mark problems next to the block, with a fix', async ( {
		admin,
		attachments,
		editor,
		page,
		requestUtils,
	} ) => {
		const media = await attachments.upload( IMAGE );
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
			content: [
				paragraph( 'It is early.' ),
				image( media ),
				image( media ),
				emptyImage,
				button,
			].join( '' ),
		} );
		await admin.editPost( id );

		const marks = editor.canvas.getByRole( 'group', { name: 'Marks' } );
		const altMarks = marks.getByRole( 'button', {
			name: /has no alternative text/,
		} );
		const buttonMark = marks.getByRole( 'button', {
			name: 'The button “Buy a ticket” has no link.',
		} );
		await expect( marks.getByRole( 'button' ) ).toHaveCount( 4 );

		await test.step( 'the text for the image is written in place', async () => {
			await altMarks.first().click();
			const dialog = page.getByRole( 'dialog', {
				name: /has no alternative text/,
			} );
			await dialog
				.getByRole( 'textbox', { name: 'Alternative text' } )
				.fill( 'Boats in the harbour' );
			await dialog.getByRole( 'button', { name: 'Apply' } ).click();
			await expect( altMarks ).toHaveCount( 1 );
			await expect(
				editor.canvas.locator( '[data-type="core/image"]' ).first()
			).toBeFocused();
		} );

		await test.step( 'an image can be decorative on purpose', async () => {
			await altMarks.click();
			await page
				.getByRole( 'button', { name: 'Mark as decorative' } )
				.click();
			await expect( altMarks ).toHaveCount( 0 );
		} );

		await test.step( 'a mark is quiet while someone works on its block', async () => {
			await expect( buttonMark ).toBeVisible();
			await editor.canvas
				.getByRole( 'textbox', { name: 'Button text' } )
				.click();
			await expect( buttonMark ).toBeHidden();
			await editor.canvas.getByText( 'It is early.' ).click();
			await expect( buttonMark ).toBeVisible();
		} );

		await test.step( 'the link is added in place', async () => {
			await buttonMark.click();
			await page
				.getByRole( 'combobox', { name: 'Search or type URL' } )
				.fill( 'example.org' );
			await page.keyboard.press( 'Enter' );
			await expect( buttonMark ).toBeHidden();
		} );

		const attributes = ( await editor.getBlocks() ).map(
			( block ) => block.attributes
		);
		expect( attributes[ 1 ].alt ).toBe( 'Boats in the harbour' );
		expect( attributes[ 2 ].isDecorative ).toBe( true );
		expect( await editor.getEditedPostContent() ).toContain(
			'href="https://example.org"'
		);
	} );

	test( 'should mark links that visitors cannot open', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const [ draft, trashed, published ] = await Promise.all(
			[ 'Prices', 'Old prices', 'Opening hours' ].map( ( title ) =>
				requestUtils.createPost( {
					title,
					status: title === 'Prices' ? 'draft' : 'publish',
				} )
			)
		);
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/posts/${ trashed.id }`,
		} );
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
			content: paragraph(
				`See ${ link( published, 'when' ) }, ${ link( draft, 'our prices' ) } and ${ link( trashed, 'last year' ) }.`
			),
		} );
		await admin.editPost( id );

		const marks = editor.canvas
			.getByRole( 'group', { name: 'Marks' } )
			.getByRole( 'button' );
		await expect( marks ).toHaveText( [
			'This link doesn’t work for visitors until “Prices” is published.',
			'This link doesn’t work, because “Old prices” is in the trash.',
		] );
		await expect
			.poll( () =>
				editor.canvas
					.locator( 'body' )
					.evaluate( ( { ownerDocument } ) =>
						[ ...ownerDocument.defaultView.CSS.highlights ]
							.flatMap( ( [ , highlight ] ) => [ ...highlight ] )
							.map( String )
					)
			)
			.toEqual( [ 'our prices', 'last year' ] );

		// The marks of one block overlap until someone uses them.
		await marks.first().press( 'Enter' );
		await expect(
			page.getByRole( 'link', { name: 'Edit “Prices”' } )
		).toHaveAttribute( 'href', new RegExp( `post=${ draft.id }` ) );
		await page.keyboard.press( 'Escape' );

		await marks.last().press( 'Enter' );
		await page.getByRole( 'button', { name: 'Remove link' } ).click();
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toContain( 'and last year.' );
	} );

	test( 'should list everything before publishing', async ( {
		admin,
		attachments,
		editor,
		page,
		requestUtils,
	} ) => {
		const media = await attachments.upload( IMAGE );
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
			content: [ image( media ), emptyImage, button ].join( '' ),
		} );
		await admin.editPost( id );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Publish', exact: true } )
			.click();
		const panel = page.getByRole( 'region', { name: 'Editor publish' } );
		await expect(
			panel.getByRole( 'button', { name: '3 things to check' } )
		).toBeVisible();

		await panel
			.getByRole( 'button', { name: /has no alternative text/ } )
			.click();
		await panel
			.getByRole( 'textbox', { name: 'Alternative text' } )
			.fill( 'Boats in the harbour' );
		await panel.getByRole( 'button', { name: 'Apply' } ).click();
		await expect(
			panel.getByRole( 'button', { name: '2 things to check' } )
		).toBeVisible();
		// The next one has the focus, so that the keyboard can go on.
		await expect(
			panel.getByRole( 'button', { name: /This image is empty/ } )
		).toBeFocused();
		await page.keyboard.press( 'Enter' );
		await panel.getByRole( 'button', { name: 'Remove block' } ).click();
		await expect(
			panel.getByRole( 'button', { name: '1 thing to check' } )
		).toBeVisible();

		// What is left does not stop anyone.
		await panel
			.getByRole( 'button', { name: 'Publish', exact: true } )
			.click();
		await expect( page.getByTestId( 'snackbar' ) ).toContainText(
			'published'
		);
		expect( await editor.getEditedPostContent() ).toContain(
			'alt="Boats in the harbour"'
		);
	} );
} );
