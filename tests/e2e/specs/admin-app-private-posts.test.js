/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const PLUGIN = `
add_action( 'init', function () {
	register_taxonomy( 'e2e_room', 'e2e_repair', array( 'label' => 'Rooms', 'hierarchical' => true, 'show_in_rest' => false ) );
	register_taxonomy( 'e2e_tool', 'e2e_repair', array( 'label' => 'Tools', 'show_in_rest' => false ) );
	register_post_type( 'e2e_repair', array(
		'labels'       => array( 'name' => 'Repairs', 'edit_item' => 'Edit repair', 'add_new_item' => 'Add repair' ),
		'public'       => true,
		'show_in_rest' => false,
		'rewrite'      => false,
		'supports'     => array( 'title', 'editor', 'custom-fields', 'revisions' ),
	) );
	register_post_meta( 'e2e_repair', 'e2e_cost', array( 'label' => 'Cost', 'type' => 'number', 'single' => true, 'show_in_rest' => true ) );
	if ( ! term_exists( 'Kitchen', 'e2e_room' ) ) {
		wp_insert_term( 'Kitchen', 'e2e_room' );
		wp_insert_term( 'Garden & shed', 'e2e_room' );
	}
} );
// The post type has no excerpt, but the plugin stores something in it. WordPress has escaped it here.
add_action( 'edit_form_after_title', function ( $post ) {
	if ( 'e2e_repair' === $post->post_type ) {
		echo '<label>Summary <textarea name="excerpt">' . $post->post_excerpt . '</textarea></label>';
	}
} );
add_action( 'admin_print_footer_scripts', function () {
	?>
	<script>
	{
		const title = document.querySelector( '.post-type-e2e_repair #title' );
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.textContent = 'Name it';
		button.addEventListener( 'click', () => ( title.value = 'Dripping "tap"' ) );
		title?.after( button );
	}
	</script>
	<?php
} );
`;

test.use( { extraHTTPHeaders: {} } );

test( 'The form of a post works for a post type that is not in the REST API', async ( {
	muPlugin,
	page,
} ) => {
	await addPagePlugin( page, muPlugin, 'e2e_private_posts', PLUGIN );
	const button = ( name ) =>
		page.getByRole( 'button', { name, exact: true } );
	const title = page.getByRole( 'textbox', { name: 'Title', exact: true } );
	const code = page.locator( '#content' );
	const summary = page.getByRole( 'textbox', { name: 'Summary' } );
	const message = page.getByTestId( 'snackbar' );
	const choose = async ( label, text ) => {
		await button( `Edit ${ label }` ).click();
		await page.getByRole( 'combobox', { name: 'Add item' } ).fill( text );
		await page.keyboard.press( 'Enter' );
		await button( 'Close' ).click();
		await expect( page.locator( '#poststuff' ) ).toContainText( text );
	};
	let id;

	await test.step( 'everything is published', async () => {
		await page.goto( '/wp-admin/post-new.php?post_type=e2e_repair' );
		// Not the button of the toolbar, which has the same name.
		await page.locator( '#content-html' ).click();
		// A button that a plugin puts next to the title.
		await button( 'Name it' ).click();
		await expect( title ).toHaveValue( 'Dripping "tap"' );
		await summary.fill( 'Ask for the "blue" valve.' );
		await code.fill( 'It <em>drips</em> \\ at night.' );
		await page.getByRole( 'spinbutton', { name: 'Cost' } ).fill( '12.5' );
		await choose( 'Rooms', 'Garden & shed' );
		await choose( 'Tools', "Plumber's wrench" );
		await button( 'Publish' ).click();
		await expect( message ).toHaveText( [ /published/ ] );
		id = new URL( page.url() ).searchParams.get( 'post' );
	} );

	await test.step( 'the preview has the changes', async () => {
		await code.fill( 'It <em>pours</em> at night.' );
		const [ preview ] = await Promise.all( [
			page.waitForEvent( 'popup' ),
			button( 'Preview' ).click(),
		] );
		await expect( preview.getByText( 'It pours at night.' ) ).toBeVisible();
		await preview.goto( `/?p=${ id }&post_type=e2e_repair` );
		await expect(
			preview.getByText( 'It drips \\ at night.' )
		).toBeVisible();
		await preview.close();
	} );

	await test.step( 'the classic screen has what the form saved', async () => {
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await page.goto(
			`/wp-admin/post.php?post=${ id }&action=edit&admin_screen=classic`
		);
		await expect( page.locator( '#title' ) ).toHaveValue(
			'Dripping "tap"'
		);
		await expect( code ).toHaveValue( 'It <em>drips</em> \\ at night.' );
		await expect( summary ).toHaveValue( 'Ask for the "blue" valve.' );
		await expect(
			page.getByRole( 'checkbox', { name: 'Garden & shed' } ).first()
		).toBeChecked();
		await expect( page.locator( '#tagsdiv-e2e_tool' ) ).toContainText(
			"Plumber's wrench"
		);
		// The user has chosen it by that.
		await page
			.getByRole( 'link', { name: 'Switch to the new screen' } )
			.click();
		await expect( title ).toHaveValue( 'Dripping "tap"' );
	} );

	await test.step( 'nothing of it is in the REST API', async () => {
		for ( const path of [ '', `/${ id }`, `/${ id }/autosaves` ] ) {
			const response = await page.request.get(
				`/?rest_route=/wp/v2/e2e_repair${ path }`
			);
			expect( await response.json() ).toMatchObject( {
				code: 'rest_no_route',
			} );
		}
	} );
} );
