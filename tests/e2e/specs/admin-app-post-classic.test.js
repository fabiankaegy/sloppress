/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin, deletePosts } from '../fixtures/page-plugin';

test.use( { extraHTTPHeaders: {} } );

test.afterAll( ( { requestUtils } ) =>
	deletePosts( requestUtils, 'e2e_ticket' )
);

test( 'The form of a post has what plugins add to the boxes of WordPress', async ( {
	muPlugin,
	page,
	requestUtils,
} ) => {
	await addPagePlugin(
		page,
		muPlugin,
		'e2e_tickets',
		await readFile( join( __dirname, '../assets/tickets.php' ), 'utf8' ),
		{ isForRequests: true }
	);
	const message = page.getByTestId( 'snackbar' );
	const save = page.locator( '#publish' );
	const open = async () => {
		await page.goto( '/wp-admin/post-new.php?post_type=e2e_ticket' );
		return page.locator( '#post_ID' ).inputValue();
	};

	const id = await open();
	await page
		.getByRole( 'textbox', { name: 'Title', exact: true } )
		.fill( 'Balcony' );
	// The plugin has space around the editor, but all fields have the same left edge.
	const getEdge = async ( locator ) =>
		Math.round( ( await locator.boundingBox() ).x );
	const edge = await getEdge( page.getByText( 'Title', { exact: true } ) );
	for ( const id of [ '#wp-content-wrap', '#post-status-info' ] ) {
		expect( await getEdge( page.locator( id ) ) ).toBe( edge );
	}
	await page.getByRole( 'textbox', { name: 'Seat' } ).fill( '12' );
	let loads = 0;
	page.on( 'load', () => loads++ );

	// The boxes of WordPress, with the settings of the plugin.
	await page.locator( '#pageparentdiv' ).getByLabel( 'Row' ).fill( 'C' );
	await page.locator( '#menu_order' ).fill( '3' );
	await page.locator( '#postimagediv' ).getByLabel( 'Small image' ).check();

	// The message of the plugin, with its link.
	await save.click();
	await expect( message ).toContainText( 'The ticket is on sale.' );
	await expect(
		message.getByRole( 'link', { name: 'Open the ticket' } )
	).toHaveAttribute( 'href', new RegExp( `(p=${ id }|balcony)` ) );
	await expect( save ).not.toHaveClass( /is-busy/ );
	// The plugin has stored a custom field, but nobody sees them yet.
	expect( loads ).toBe( 0 );
	const { meta, ...post } = await requestUtils.rest( {
		path: `/wp/v2/e2e_ticket/${ id }`,
		params: { context: 'edit' },
	} );
	expect( meta.seat ).toBe( '12' );
	expect( post.menu_order ).toBe( 3 );

	// WordPress has a box for them, which someone has to ask for.
	const customFields = page.locator( '#postcustom' );
	await expect( customFields ).toBeHidden();
	await page.reload();
	await expect( page.getByLabel( 'Small image' ) ).toBeChecked();
	await expect( page.getByLabel( 'Row' ) ).toHaveValue( 'C' );
	await page.getByRole( 'button', { name: 'Options', exact: true } ).click();
	await page.getByRole( 'menuitem', { name: 'Screen Options' } ).click();
	const settings = page.getByRole( 'dialog' );
	await settings.getByLabel( 'Custom Fields' ).check();
	await settings.getByLabel( 'Send Trackbacks' ).check();
	await page.keyboard.press( 'Escape' );
	await expect(
		customFields.locator( 'input[value="ticket_number"]' )
	).toBeVisible();
	// It has a field already.
	await expect( customFields.locator( 'input[value="seat"]' ) ).toHaveCount(
		0
	);

	// Adding one stores it right away, like on the classic screen.
	await customFields.locator( '#enternew' ).click();
	await customFields.locator( '#metakeyinput' ).fill( 'gate' );
	await customFields.locator( '#metavalue' ).fill( 'North' );
	await customFields.locator( '#newmeta-submit' ).click();
	const gate = customFields.locator( 'textarea', { hasText: 'North' } );
	await expect( gate ).toBeVisible();
	await gate.fill( 'South' );
	await page
		.getByRole( 'textbox', { name: 'Send trackbacks to' } )
		.fill( 'https://example.com/trackback' );
	await page.getByRole( 'textbox', { name: 'Seat' } ).fill( '14' );
	await save.click();
	await expect( message ).toContainText( 'The ticket is up to date.' );
	await expect( save ).not.toHaveClass( /is-busy/ );
	await page.reload();
	await expect(
		customFields.locator( 'textarea', { hasText: 'South' } )
	).toBeVisible();
	await expect( page.getByRole( 'textbox', { name: 'Seat' } ) ).toHaveValue(
		'14'
	);

	// Other screens are one click away.
	await expect(
		page.getByRole( 'link', { name: /^\d+ revisions$/ } )
	).toHaveAttribute( 'href', /revision\.php\?revision=\d+/ );
	await requestUtils.rest( {
		method: 'POST',
		path: '/wp/v2/comments',
		data: { post: Number( id ), content: 'Is it still free?' },
	} );
	await page.reload();
	await page.getByRole( 'link', { name: '1 comment' } ).click();
	await expect( page.getByText( 'Is it still free?' ) ).toBeVisible();
} );
