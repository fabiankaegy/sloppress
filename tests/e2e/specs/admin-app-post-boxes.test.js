/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

// The places of the boxes belong to the user, so a test has to put them back.
const RESET = `
if ( isset( $_GET['reset_boxes'] ) ) {
	add_action( 'admin_init', function () {
		foreach ( array( 'meta-box-order', 'metaboxhidden', 'closedpostboxes' ) as $key ) {
			delete_user_option( get_current_user_id(), $key . '_e2e_exhibit', true );
		}
	} );
}
`;

const NEW_EXHIBIT = '/wp-admin/post-new.php?post_type=e2e_exhibit';

const getForm = ( page ) => {
	const button = ( name ) =>
		page.getByRole( 'button', { name, exact: true } );
	return {
		title: page.getByRole( 'textbox', { name: 'Title', exact: true } ),
		artist: page.getByRole( 'textbox', { name: 'Artist' } ),
		subtitle: page.getByLabel( 'Subtitle' ),
		lender: page.getByLabel( 'Lender', { exact: true } ),
		room: page.locator( '#room' ),
		wallLabel: page.frameLocator( '#wall_label_ifr' ).locator( 'body' ),
		message: page.getByTestId( 'snackbar' ),
		publish: button( 'Publish' ),
		save: button( 'Save' ),
		saved: button( 'Saved' ),
		addLender: button( 'Add lender' ),
	};
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Meta boxes in the form of a post', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		const plugin = await readFile(
			join( __dirname, '../assets/post-boxes.php' ),
			'utf8'
		);
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_post_boxes',
			plugin.replace( '<?php', '' ) + RESET
		);
	} );

	test( 'are saved together with the fields', async ( { page } ) => {
		await page.goto( NEW_EXHIBIT );
		const form = getForm( page );
		await form.title.fill( 'The Blue Room' );
		await form.artist.fill( 'Ida Berg' );
		await form.subtitle.fill( 'Oil on canvas' );
		await form.addLender.click();
		await form.lender.fill( 'City Museum' );
		await page.getByLabel( 'On display' ).check();
		await page.getByLabel( 'Floor plan' ).setInputFiles( {
			name: 'plan.txt',
			mimeType: 'text/plain',
			buffer: Buffer.from( 'Two doors.' ),
		} );
		// The user can have another tab open since the last time.
		await page.locator( '#wall_label-tmce' ).click();
		await form.wallLabel.click();
		await page.keyboard.type( 'Painted in one winter.' );
		// The error of one box does not change the others.
		await expect( page.locator( '#exhibit-broken' ) ).toContainText(
			'This box does not work right now.'
		);
		// Enter saves, as in a field.
		await form.room.fill( '12' );
		await form.room.press( 'Enter' );
		await expect( form.message ).toHaveText( [ /Draft saved/ ] );
		// The page has loaded again, with what only the server knows.
		await expect( page.locator( '#plan-name' ) ).toHaveText( 'plan.txt' );
		await form.publish.click();
		await expect( form.message ).toHaveText( [ /published/ ] );

		await page.reload();
		await expect( form.title ).toHaveValue( 'The Blue Room' );
		await expect( form.artist ).toHaveValue( 'Ida Berg' );
		await expect( form.subtitle ).toHaveValue( 'Oil on canvas' );
		await expect( form.lender ).toHaveValue( 'City Museum' );
		await expect( form.room ).toHaveValue( '12' );
		await expect( page.getByLabel( 'On display' ) ).toBeChecked();
		await expect( page.locator( '#plan-name' ) ).toHaveText( 'plan.txt' );
		await expect( form.wallLabel ).toHaveText( 'Painted in one winter.' );

		// The button waits for the boxes too. Moving one changes nothing in the post.
		await expect( form.save ).toBeDisabled();
		await page.locator( '#exhibit-broken .postbox-header h2' ).click();
		await expect( form.save ).toBeDisabled();
		await form.addLender.click();
		await expect( form.save ).toBeEnabled();
	} );

	test( 'stay unsaved when a plugin refuses them', async ( { page } ) => {
		await page.goto( NEW_EXHIBIT );
		const form = getForm( page );
		await form.title.fill( 'On loan' );
		await form.addLender.click();
		await form.lender.fill( 'Nobody' );
		await form.publish.click();
		await expect( form.message ).toHaveText( [
			/The fields are saved, but not the boxes below them\. Nobody can not lend anything\./,
		] );

		// Someone who leaves now would lose something.
		const dialogs = [];
		page.on( 'dialog', async ( dialog ) => {
			dialogs.push( dialog.message() );
			await dialog.dismiss();
		} );
		await page
			.getByRole( 'navigation', { name: 'Breadcrumbs' } )
			.getByRole( 'link', { name: 'Exhibits' } )
			.click();
		await expect.poll( () => dialogs.length ).toBe( 1 );
		await expect( form.lender ).toHaveValue( 'Nobody' );

		await form.lender.fill( 'Harbour Museum' );
		await form.save.click();
		await expect( form.message ).toHaveText( [ /updated/ ] );
		await page.reload();
		await expect( form.title ).toHaveValue( 'On loan' );
		await expect( form.lender ).toHaveValue( 'Harbour Museum' );
		expect( dialogs ).toHaveLength( 1 );
	} );

	test( 'are checked by the script of a plugin before every save', async ( {
		page,
	} ) => {
		// The box is below what fits into the window.
		await page.setViewportSize( { width: 390, height: 600 } );
		await page.goto( NEW_EXHIBIT );
		const form = getForm( page );
		const problem = page.getByText( 'There are only 99 rooms.' );
		await form.room.fill( '100' );
		await form.title.fill( 'Checked' );
		await expect( form.room ).not.toBeInViewport();
		await form.publish.click();
		await expect( problem ).toBeVisible();
		await expect( form.room ).toBeInViewport();
		await expect( form.room ).toBeFocused();
		await expect( page ).toHaveURL( /post-new\.php/ );

		await form.room.fill( '7' );
		await form.publish.click();
		await expect( form.message ).toHaveText( [ /published/ ] );
		await expect( form.room ).toHaveValue( '7' );

		await form.room.fill( '101' );
		await form.save.click();
		await expect( problem ).toBeVisible();
		await page.reload();
		await expect( form.room ).toHaveValue( '7' );
	} );

	test( 'stay as they are after a save, with the focus', async ( {
		page,
	} ) => {
		await page.goto( NEW_EXHIBIT );
		const form = getForm( page );
		await form.title.fill( 'In place' );
		await form.publish.click();
		await expect( form.message ).toHaveText( [ /published/ ] );
		await expect( form.saved ).toBeDisabled();
		await page.evaluate( () => ( window.isSamePage = true ) );

		await page.locator( '#exhibit-label .handlediv' ).click();
		await form.addLender.click();
		await page.keyboard.type( 'City Museum' );
		await form.subtitle.focus();
		await page.keyboard.type( 'Oil canvas' );
		for ( let i = 0; i < 'canvas'.length; i++ ) {
			await page.keyboard.press( 'ArrowLeft' );
		}
		await page.keyboard.press( 'Enter' );
		await expect( form.message ).toHaveText( [ /updated/ ] );
		await expect( form.saved ).toBeDisabled();
		// The cursor is where it was.
		await page.keyboard.type( 'on ' );
		await expect( form.subtitle ).toHaveValue( 'Oil on canvas' );
		await expect( form.lender ).toHaveValue( 'City Museum' );
		await expect( page.locator( '#exhibit-label' ) ).toHaveClass(
			/closed/
		);
		expect( await page.evaluate( () => window.isSamePage ) ).toBe( true );

		await form.save.click();
		await expect( form.saved ).toBeDisabled();
		await page.locator( '#exhibit-label .handlediv' ).click();
		await page.reload();
		await expect( form.subtitle ).toHaveValue( 'Oil on canvas' );
		// The list is not longer than before.
		await expect( form.lender ).toHaveCount( 1 );
	} );

	// Plugins with a bar of their own do all of this.
	test( 'fit into the window below what a plugin adds', async ( {
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_post_surroundings',
			`// And a notice on the page, not in the tray.
			add_filter( 'admin_notice_place', static fn() => 'page' );
			add_action( 'in_admin_header', function () {
				echo '<div style="height:60px">Shop</div><style>#wpbody { display: inline-block; width: 100%; }</style>';
			} );
			add_action( 'admin_notices', function () {
				echo '<div style="display:none"><div class="wp-header-end"></div>';
			}, 1 );
			add_action( 'admin_notices', function () {
				wp_admin_notice( 'The prices are old.', array( 'type' => 'warning', 'dismissible' => true ) );
			} );
			add_action( 'admin_notices', function () {
				echo '</div>';
			}, 99 );
			add_action( 'admin_print_footer_scripts', function () {
				wp_print_inline_script_tag( "document.getElementById( 'wpfooter' ).style.cssText = 'visibility:hidden;display:unset';" );
			}, 99 );`
		);
		await page.setViewportSize( { width: 390, height: 844 } );
		await page.goto( NEW_EXHIBIT );
		const form = getForm( page );
		const notice = page
			.locator( '#wp-admin-app-notices .notice' )
			.filter( { visible: true } );
		for ( const width of [ 390, 1440 ] ) {
			await page.setViewportSize( { width, height: 844 } );
			await expect( notice ).toHaveCount( 1 );
			await expect( form.publish ).toBeInViewport( { ratio: 1 } );
			await expect
				.poll( () =>
					page.evaluate( () => {
						const { scrollHeight, scrollWidth } =
							document.documentElement;
						const menu = document.getElementById( 'adminmenuwrap' );
						return [
							// A tall admin menu can scroll.
							scrollHeight <=
								Math.max(
									window.innerHeight,
									menu.offsetHeight + 46
								),
							scrollWidth <= window.innerWidth,
						];
					} )
				)
				.toEqual( [ true, true ] );
		}

		await form.title.fill( 'The Blue Room' );
		await form.artist.fill( 'Ida Berg' );
		await form.publish.click();
		await expect( form.message ).toBeVisible();
		await expect( form.saved ).toBeDisabled();
		await expect( notice ).toHaveCount( 1 );
		await expect(
			notice.getByRole( 'button', { name: 'Dismiss this notice.' } )
		).toBeVisible();
	} );

	test( 'can be moved and hidden, also when they are tall', async ( {
		page,
	} ) => {
		const resetBoxes = () => page.goto( `${ NEW_EXHIBIT }&reset_boxes=1` );
		await resetBoxes();
		const side = page.locator( '#side-sortables' );
		await expect( side.locator( '.postbox' ) ).toHaveCount( 2 );

		const from = page.locator( '#exhibit-label .hndle' );
		await from.scrollIntoViewIfNeeded();
		const start = await from.boundingBox();
		const end = await page
			.locator( '#exhibit-broken .hndle' )
			.boundingBox();
		const isSaved = page.waitForResponse(
			( response ) =>
				!! response
					.request()
					.postData()
					?.includes( 'action=meta-box-order' )
		);
		await page.mouse.move( start.x + 20, start.y + 10 );
		await page.mouse.down();
		await page.mouse.move( start.x + 60, start.y + 20, { steps: 4 } );
		await page.mouse.move( end.x + 40, end.y + 10, { steps: 10 } );
		await page.mouse.up();
		await isSaved;
		await page.goto( NEW_EXHIBIT );
		await expect( side.locator( '#exhibit-label' ) ).toBeVisible();

		await page
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Screen Options' } ).click();
		await page.getByRole( 'checkbox', { name: 'Room' } ).uncheck();
		await expect( page.locator( '#exhibit-room' ) ).toBeHidden();
		await resetBoxes();
	} );
} );
