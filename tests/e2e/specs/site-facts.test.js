/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { waitForFunction } from '../utils/admin-app';

// The screen is a screen of the admin app.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'Site facts', () => {
	let id;

	test.beforeEach( async ( { muPlugin } ) => {
		id = randomUUID().slice( 0, 8 );
		// Sites count their content in the background. The tests don't wait for it. The file stays after the
		// tests, also while someone installs WordPress again and there are no tables.
		await muPlugin.write(
			'count-uses.php',
			"<?php add_action( 'init', function () { do { $is_done = WP_Uses_Index::count_next(); } while ( ! $is_done && ! $GLOBALS['wpdb']->last_error ); } );"
		);
	} );

	const getParts = ( page ) => ( {
		name: page.getByLabel( 'Name', { exact: true } ),
		value: page.getByLabel( 'Value', { exact: true } ),
		row: ( name ) => page.getByRole( 'row' ).filter( { hasText: name } ),
		footer: page.locator( '.admin-app__panel-footer' ),
	} );

	// Not what screen readers get, which is the same text.
	const getMessage = ( page, text ) =>
		page.locator( '.components-snackbar', { hasText: text } );

	const visit = ( admin, fact ) =>
		admin.visitAdminPage(
			'options-general.php',
			`page=site-facts&fact=${ fact }`
		);

	const addFact = async ( page, label, value ) => {
		const parts = getParts( page );
		await parts.name.fill( label );
		await parts.value.fill( value );
		await parts.value.press( 'Enter' );
		await expect( getMessage( page, 'Fact added.' ) ).toBeVisible();
	};

	test( 'changes a value in every text that uses it', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const label = `Phone ${ id }`;
		await visit( admin, 'new' );
		await addFact( page, label, '555 <0100> & more' );
		const url = page.url();

		const title = postFactory.uniqueTitle( 'Contact' );
		const post = await postFactory.create( {
			title,
			status: 'publish',
			content:
				'<!-- wp:paragraph -->\n<p>Call</p>\n<!-- /wp:paragraph -->',
		} );
		await admin.editPost( post.id );
		const paragraph = editor.canvas.getByRole( 'document', {
			name: 'Block: Paragraph',
		} );
		await paragraph.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' //' );
		// The facts of the site come before everything else.
		await expect( page.getByRole( 'option', { name: label } ) ).toBeVisible();
		await page.keyboard.type( label );
		await page.getByRole( 'option', { name: label } ).click();
		await page.keyboard.type( ' now' );
		await expect( paragraph ).toContainText( 'Call 555 <0100> & more now' );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).filter( {
				hasText: 'Post updated',
			} )
		).toBeVisible();

		// The form says where it is used.
		await page.goto( url );
		const { value, footer, row } = getParts( page );
		await expect( page.getByRole( 'link', { name: title } ) ).toBeVisible();
		await value.fill( '555 0199' );
		await footer.getByRole( 'button', { name: 'Save' } ).click();
		await expect( row( label ) ).toContainText( '555 0199' );
		await expect(
			footer.getByRole( 'button', { name: 'Saved' } )
		).toBeVisible();

		await page.goto( post.link );
		await expect( page.getByText( 'Call 555 0199 now' ) ).toBeVisible();

		// Deleting it asks, and the text stays as it is.
		await page.goto( url );
		await footer.getByRole( 'button', { name: 'Delete' } ).click();
		const dialog = page.getByRole( 'dialog', { name: `“${ label }”` } );
		await expect( dialog ).toContainText( 'It is used by 1 post.' );
		await expect( dialog ).toContainText( 'keep “555 0199”' );
		await dialog.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( row( label ) ).toBeHidden();
		await expect(
			page.getByRole( 'button', { name: 'Undo' } )
		).toBeVisible();
		await page.goto( post.link );
		await expect( page.getByText( 'Call 555 0199 now' ) ).toBeVisible();
	} );

	test( 'works with the keyboard, and shows changes right away', async ( {
		admin,
		page,
	} ) => {
		await visit( admin, 'new' );
		const { name, value, footer, row } = getParts( page );
		await page.getByRole( 'button', { name: 'Add fact' } ).first().press( 'Enter' );
		await expect( name ).toBeFocused();
		await page.keyboard.type( `Price ${ id }` );
		await page.keyboard.press( 'Enter' );
		await expect( value ).toBeFocused();
		await page.keyboard.type( '€14' );

		// It has its row before the server has answered.
		let answer;
		const isAllowed = new Promise( ( resolve ) => ( answer = resolve ) );
		const isChange = ( route ) => route.request().method() === 'POST';
		await page.route( '**/options-general.php?**', async ( route ) => {
			if ( isChange( route ) ) {
				await isAllowed;
			}
			await route.continue();
		} );
		await page.keyboard.press( 'Enter' );
		await expect( row( `Price ${ id }` ) ).toContainText( '€14' );
		// Someone who is faster than the server can save again.
		await value.fill( '€13' );
		await value.press( 'Enter' );
		answer();
		await expect( row( `Price ${ id }` ) ).toContainText( '€13' );
		await expect( getMessage( page, 'Fact saved.' ) ).toBeVisible();
		await page.unroute( '**/options-general.php?**' );

		// The server refuses a value that is empty without its spaces.
		await page.getByRole( 'button', { name: 'Add fact' } ).first().click();
		await name.fill( `Other ${ id }` );
		await value.fill( '  ' );
		await value.press( 'Enter' );
		await expect( page.getByText( 'Enter a value.' ) ).toBeVisible();
		await expect( value ).toBeFocused();
		await expect( row( `Other ${ id }` ) ).toBeHidden();
		await value.fill( '€15' );
		await value.press( 'Enter' );
		await expect( getMessage( page, 'Fact added.' ) ).toBeVisible();

		// When the server can not be reached, what someone typed stays.
		await page.route( '**/options-general.php?**', ( route ) =>
			isChange( route ) ? route.abort() : route.continue()
		);
		await value.fill( '€16' );
		await value.press( 'Enter' );
		await expect(
			getMessage( page, 'The fact could not be saved.' )
		).toBeVisible();
		await expect( value ).toHaveValue( '€16' );
		await expect( row( `Other ${ id }` ) ).toContainText( '€15' );
		await page.unroute( '**/options-general.php?**' );
		await footer.getByRole( 'button', { name: 'Save' } ).click();
		await expect( row( `Other ${ id }` ) ).toContainText( '€16' );

		// Nothing uses it, so there is no question, but "Undo".
		await footer.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( row( `Other ${ id }` ) ).toBeHidden();
		// The row is back before the server answers.
		const restored = waitForFunction( page, 'site-facts/save' );
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( row( `Other ${ id }` ) ).toContainText( '€16' );
		await restored;
		await page.reload();
		await expect( row( `Other ${ id }` ) ).toContainText( '€16' );
	} );
} );
