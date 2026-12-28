/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

// The screen is a screen of the admin app.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'Changing a value everywhere', () => {
	/** A price that no other test has. */
	let price;
	let next;

	test.beforeEach( () => {
		const number = 10000 + ( parseInt( randomUUID().slice( 0, 6 ), 16 ) % 80000 );
		price = `${ number } €`;
		next = `${ number + 1 } €`;
	} );

	const paragraph = ( text ) =>
		`<!-- wp:paragraph -->\n<p>${ text }</p>\n<!-- /wp:paragraph -->`;
	const visit = ( admin, find ) =>
		admin.visitAdminPage(
			'admin.php',
			`page=change-value&find=${ encodeURIComponent( find ) }`
		);
	const getParts = ( page ) => ( {
		now: page.getByLabel( 'Value now' ),
		next: page.getByLabel( 'New value' ),
		row: ( text ) => page.getByRole( 'row' ).filter( { hasText: text } ),
		footer: page.locator( '.admin-app__panel-footer' ),
		panel: page.locator( '.admin-app__panel.is-details' ),
	} );

	test( 'shows each place, changes the chosen ones, and takes them back', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		const create = ( title, content, more ) =>
			postFactory.create( {
				title: postFactory.uniqueTitle( title ),
				content,
				status: 'publish',
				...more,
			} );
		const course = await create( 'Course', paragraph( `It costs ${ price }.` ) );
		const voucher = await create(
			'Voucher',
			paragraph( `You give ${ price } to a friend.` )
		);
		await create(
			'Guests',
			`<!-- wp:quote -->\n<blockquote class="wp-block-quote">${ paragraph(
				`I paid ${ price } and came back.`
			) }</blockquote>\n<!-- /wp:quote -->`
		);

		await admin.visitAdminPage( 'admin.php', 'page=change-value' );
		const parts = getParts( page );
		await parts.now.fill( price );
		await parts.now.press( 'Enter' );
		await expect( parts.row( 'It costs' ).getByRole( 'checkbox' ) ).toBeChecked();
		// A quote is somebody else's words.
		await expect( parts.row( 'I paid' ).getByRole( 'checkbox' ) ).not.toBeChecked();
		await expect( parts.row( 'I paid' ) ).toContainText( 'It is in a quote.' );
		await expect( parts.panel ).toContainText( 'two times 120 €' );

		// The next step has the focus, and the list shows the new value.
		await expect( parts.next ).toBeFocused();
		// Without a new value, there is nothing to change.
		const change = parts.footer.getByRole( 'button', { name: 'Change 2 places' } );
		await expect( change ).toHaveAttribute( 'aria-disabled', 'true' );
		await page.keyboard.press( 'Enter' );
		await expect( parts.panel ).toContainText( 'Enter the new value.' );
		await page.keyboard.type( price );
		await expect( change ).toHaveAttribute( 'aria-disabled', 'true' );
		await parts.next.fill( next );
		await expect( change ).not.toHaveAttribute( 'aria-disabled', 'true' );
		// In its place in the sentence, with the old one. Screen readers get more than the color.
		await expect( parts.row( 'It costs' ).locator( 'ins' ) ).toHaveText( `Added: ${ next }` );
		await expect( parts.row( 'It costs' ) ).toContainText(
			`It costs Deleted: ${ price } Added: ${ next }.`
		);
		await parts.row( 'to a friend' ).getByRole( 'checkbox' ).click();
		await expect( parts.row( 'to a friend' ).locator( 'ins' ) ).toBeHidden();
		await parts.footer.getByRole( 'button', { name: 'Change 1 place' } ).click();
		await expect( parts.panel ).toContainText( `“${ price }” is “${ next }” now` );

		await page.goto( course.link );
		await expect( page.getByText( `It costs ${ next }.` ) ).toBeVisible();
		await page.goto( voucher.link );
		await expect( page.getByText( `You give ${ price }` ) ).toBeVisible();

		// Somebody who comes back can take it back, too.
		await page.goBack();
		await page.goBack();
		await parts.footer.getByRole( 'button', { name: 'Take it all back' } ).click();
		await expect( parts.panel ).toContainText( 'Everything is as it was before.' );
		await page.goto( course.link );
		await expect( page.getByText( `It costs ${ price }.` ) ).toBeVisible();
	} );

	test( 'works with the keyboard', async ( { admin, page, postFactory } ) => {
		await postFactory.create( {
			title: postFactory.uniqueTitle( 'Prices' ),
			status: 'publish',
			content: [ 'one', 'two', 'three' ]
				.map( ( word ) => paragraph( `Course ${ word } is ${ price }.` ) )
				.join( '\n\n' ),
		} );
		await visit( admin, price );
		const { row, footer } = getParts( page );
		const box = ( word ) => row( `Course ${ word }` ).getByRole( 'checkbox' );
		await expect( box( 'one' ) ).toBeChecked();
		await box( 'one' ).focus();
		await page.keyboard.press( 'Space' );
		await expect( box( 'one' ) ).not.toBeChecked();
		await page.keyboard.press( 'ArrowDown' );
		await expect( box( 'two' ) ).toBeFocused();
		await page.keyboard.press( 'Space' );
		await expect( footer.getByRole( 'button', { name: 'Change 1 place' } ) ).toBeVisible();
		// Enter chooses, and goes on.
		await page.keyboard.press( 'ArrowUp' );
		await page.keyboard.press( 'Enter' );
		await expect( box( 'one' ) ).toBeChecked();
		await expect( box( 'two' ) ).toBeFocused();
		await expect( footer.getByRole( 'button', { name: 'Change 2 places' } ) ).toBeVisible();
	} );

	test( 'says what is missing and what is not there', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=change-value' );
		const { now, footer } = getParts( page );
		await footer.getByRole( 'button', { name: 'Find' } ).click();
		await expect( now ).toBeFocused();
		await now.fill( price );
		await now.press( 'Enter' );
		await expect( page.getByText( `“${ price }” is in no text that you can edit` ) ).toBeVisible();
	} );

	test( 'starts from the command palette and from the editor', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'Prices' ),
			status: 'publish',
			content: paragraph( price ),
		} );
		await admin.visitAdminPage( 'index.php' );
		await page.keyboard.press( 'ControlOrMeta+k' );
		await page.getByRole( 'combobox' ).fill( price );
		await page.getByRole( 'option', { name: `Change “${ price }” everywhere` } ).click();
		await expect( getParts( page ).row( price ).getByRole( 'checkbox' ) ).toBeChecked();

		await admin.editPost( post.id );
		await editor.canvas.getByRole( 'document', { name: 'Block: Paragraph' } ).click();
		await page.keyboard.press( 'ControlOrMeta+a' );
		await editor.showBlockToolbar();
		await page
			.getByRole( 'toolbar', { name: 'Block tools' } )
			.getByRole( 'button', { name: 'More' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Change everywhere' } ).click();
		await expect( getParts( page ).now ).toHaveValue( price );
		await expect( getParts( page ).row( price ).getByRole( 'checkbox' ) ).toBeChecked();
	} );
} );
