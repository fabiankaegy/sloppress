/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { signIn } from '../fixtures/user';
import { openWithoutRequests } from '../utils/admin-app';

const PLUGIN = `
add_action( 'init', function () {
	register_post_type( 'e2e_form_book', array(
		'labels'       => array( 'name' => 'Form books', 'edit_item' => 'Edit form book', 'add_new_item' => 'Add form book', 'view_item' => 'View form book' ),
		'public'       => true,
		'show_in_rest' => true,
		'rewrite'      => false,
		'supports'     => array( 'title', 'custom-fields' ),
	) );
	$meta = array(
		'e2e_isbn'  => array( 'label' => 'ISBN' ),
		'e2e_pages' => array(
			'label'        => 'Pages',
			'type'         => 'integer',
			'show_in_rest' => array( 'schema' => array( 'minimum' => 1 ) ),
		),
		'e2e_stock' => array( 'label' => 'Stock note', 'auth_callback' => '__return_false' ),
	);
	foreach ( $meta as $key => $args ) {
		register_post_meta( 'e2e_form_book', $key, $args + array(
			'single'       => true,
			'type'         => 'string',
			'show_in_rest' => true,
		) );
	}
} );
add_action( 'wp_entity_fields_api_init', function () {
	wp_update_entity_fields( 'e2e', 'postType', 'e2e_form_book', array(
		array( 'id' => 'meta.e2e_isbn', 'isValid' => array( 'required' => true ) ),
	) );
} );
// A rule that only the server knows.
add_filter( 'rest_pre_insert_e2e_form_book', function ( $post, $request ) {
	return '404' === ( $request['meta']['e2e_isbn'] ?? '' )
		? new WP_Error( 'e2e_isbn', 'Nobody knows this ISBN.', array( 'status' => 400, 'params' => array( 'meta.e2e_isbn' => 'Nobody knows this ISBN.' ) ) )
		: $post;
}, 10, 2 );
if ( isset( $_GET['e2e_meta_box'] ) ) {
	add_action( 'add_meta_boxes', function () {
		add_meta_box( 'e2e_rating', 'Rating', '__return_empty_string' );
	} );
}
`;

const getForm = ( page ) => ( {
	heading: page.getByRole( 'heading', { level: 1 } ),
	title: page.getByRole( 'textbox', { name: 'Title' } ),
		isbn: page.getByRole( 'textbox', { name: 'ISBN (required)' } ),
	pages: page.getByRole( 'spinbutton', { name: 'Pages' } ),
	save: page.getByRole( 'button', { name: 'Save', exact: true } ),
	saved: page.getByRole( 'button', { name: 'Saved', exact: true } ),
	publish: page.getByRole( 'button', { name: 'Publish', exact: true } ),
} );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Form of a post type without an editor', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		await addPagePlugin( page, muPlugin, 'e2e_post_form', PLUGIN );
	} );

	/** Publishes a book, and leaves its form open. */
	const publishBook = async ( page, title ) => {
		await page.goto( '/wp-admin/post-new.php?post_type=e2e_form_book' );
		const form = getForm( page );
		await form.title.fill( title );
		await form.isbn.fill( '9781234567897' );
		await form.publish.click();
		await expect( form.saved ).toBeDisabled();
		await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );
		return form;
	};

	test( 'saves a draft, publishes, and clears a field', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/post-new.php?post_type=e2e_form_book' );
		const { heading, title, isbn, pages, save, saved, publish } =
			getForm( page );
		await expect( heading ).toHaveText( 'Add form book' );
		await title.fill( 'Harbour Lights' );
		await pages.fill( '240' );

		// The user cannot edit this field.
		await expect( page.getByText( 'Stock note' ) ).toBeVisible();
		await expect(
			page.getByRole( 'textbox', { name: 'Stock note' } )
		).toHaveCount( 0 );

		// A post needs its required fields, and a draft does not.
		await publish.click();
		await expect( isbn ).toBeFocused();
		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );
		await expect( heading ).toHaveText( 'Harbour Lights' );

		await isbn.fill( '' );
		await publish.click();
		const messages = page.getByTestId( 'snackbar' );
		await expect( messages ).toHaveText( [ /^Not saved\./ ] );
		await isbn.fill( '9781234567897' );
		await publish.click();
		await expect( saved ).toBeDisabled();
		// The problem is gone, so its message is too.
		await expect( messages ).toHaveText( [ /published/ ] );
		await expect(
			messages.getByRole( 'link', { name: 'View form book' } )
		).toBeVisible();
		// With the keyboard, the button comes after the fields.
		await saved.focus();
		await page.keyboard.press( 'Shift+Tab' );
		await expect(
			page.getByRole( 'button', { name: 'Preview' } )
		).toBeFocused();
		await page.keyboard.press( 'Shift+Tab' );
		await expect(
			page.getByRole( 'button', { name: 'Move to trash' } )
		).toBeFocused();
		await page.keyboard.press( 'Shift+Tab' );
		await expect(
			page.locator( '.admin-post-form__content :focus' )
		).toBeVisible();

		await pages.fill( '' );
		await save.click();
		await expect( saved ).toBeDisabled();

		await page.reload();
		await expect( title ).toHaveValue( 'Harbour Lights' );
		await expect( isbn ).toHaveValue( '9781234567897' );
		await expect( pages ).toHaveValue( '' );
		await expect( page.getByText( 'Published' ).first() ).toBeVisible();
	} );

	test( 'has the values in the page, and a classic form without JavaScript', async ( {
		page,
		browser,
	} ) => {
		const { title, isbn } = await publishBook( page, 'Slack Water' );
		await openWithoutRequests( page, page.url(), async () => {
			await expect( title ).toHaveValue( 'Slack Water' );
			await expect( isbn ).toHaveValue( '9781234567897' );
		} );

		const context = await browser.newContext( {
			storageState: await page.context().storageState(),
		} );
		const response = await context.request.get( page.url() );
		const html = await response.text();
		const [ , url ] = html.match( /<noscript>.*?url=([^"]+)"/ );
		const classic = await context.request.get(
			url.replaceAll( '&#038;', '&' )
		);
		const classicHtml = await classic.text();
		expect( classicHtml ).toContain( 'id="titlewrap"' );
		expect( classicHtml ).not.toContain( 'http-equiv="refresh"' );
		await context.close();
	} );

	test( 'shows a save at once, and takes it back when the server refuses', async ( {
		page,
	} ) => {
		const { heading, title, isbn, save, saved } = await publishBook(
			page,
			'Fog'
		);
		let answer;
		await page.route( '**/post.php?*', async ( route ) => {
			if ( route.request().method() === 'POST' ) {
				await new Promise( ( resolve ) => {
					answer = resolve;
				} );
			}
			await route.continue();
		} );
		await title.fill( 'A Field Guide to Fog' );
		await isbn.fill( '404' );
		await save.click();
		await expect( heading ).toHaveText( 'A Field Guide to Fog' );
		// What someone types meanwhile stays.
		await title.fill( 'A Field Guide to Fog and Rain' );
		answer();

		await expect(
			page.getByText( 'Nobody knows this ISBN.' ).first()
		).toBeVisible();
		await expect( heading ).toHaveText( 'Fog' );
		await expect( title ).toHaveValue( 'A Field Guide to Fog and Rain' );
		await expect( isbn ).toHaveValue( '404' );

		await page.unroute( '**/post.php?*' );
		await isbn.fill( '9780000000001' );
		await save.click();
		await expect( heading ).toHaveText( 'A Field Guide to Fog and Rain' );
		await expect( saved ).toBeDisabled();
	} );

	test( 'asks before unsaved changes are lost', async ( { page } ) => {
		const { title, save, saved } = await publishBook( page, 'Low Tide' );
		const link = page
			.getByRole( 'navigation', { name: 'Breadcrumbs' } )
			.getByRole( 'link', { name: 'Form books' } );
		const dialogs = [];
		page.on( 'dialog', async ( dialog ) => {
			dialogs.push( dialog.message() );
			await dialog.dismiss();
		} );

		await title.fill( 'High Tide' );
		await link.click();
		await expect.poll( () => dialogs.length ).toBe( 1 );
		await expect( title ).toHaveValue( 'High Tide' );

		await save.click();
		await expect( saved ).toBeDisabled();
		await link.click();
		await expect(
			page.getByRole( 'row' ).filter( { hasText: 'High Tide' } ).first()
		).toBeVisible();
		expect( dialogs ).toHaveLength( 1 );
	} );

	test( 'lets only one person edit', async ( {
		page,
		loggedOutPage,
		userFactory,
	} ) => {
		const form = await publishBook( page, 'Knots' );
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await loggedOutPage
			.context()
			.addCookies(
				( await page.context().cookies() ).filter(
					( { name } ) => name === 'e2e_post_form'
				)
			);
		await signIn( loggedOutPage, username, password );
		await loggedOutPage.waitForURL( /wp-admin/ );
		await loggedOutPage.goto( page.url() );
		const otherForm = getForm( loggedOutPage );
		await expect(
			loggedOutPage.getByText( 'is editing this now.' ).first()
		).toBeVisible();
		await expect( otherForm.title ).toHaveCount( 0 );

		await loggedOutPage
			.getByRole( 'button', { name: 'Take over' } )
			.click();
		await otherForm.title.fill( 'Knots and splices' );
		await otherForm.save.click();
		await expect( otherForm.saved ).toBeDisabled();

		// Nothing of the other person is lost.
		await form.title.fill( 'Mine' );
		await form.save.click();
		await expect(
			page.getByText( `${ username } is editing this now.` ).first()
		).toBeVisible();
		await page.getByRole( 'button', { name: 'Take over' } ).click();
		await expect( form.title ).toHaveValue( 'Knots and splices' );
	} );

	test( 'has one row of buttons on a phone, and the preview in the menu', async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await page.goto( '/wp-admin/post-new.php?post_type=e2e_form_book' );
		await page
			.getByRole( 'textbox', { name: 'Title', exact: true } )
			.fill( 'Small boats' );
		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		const getTop = async ( name ) =>
			( await page.getByRole( 'button', { name } ).boundingBox() ).y;
		await expect(
			page.getByRole( 'button', { name: 'Move to trash' } )
		).toBeVisible();
		expect( await getTop( 'Move to trash' ) ).toBe(
			await getTop( 'Save draft' )
		);
		await expect(
			page.getByRole( 'button', { name: 'Preview' } )
		).toBeHidden();
		await page
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		const [ preview ] = await Promise.all( [
			page.waitForEvent( 'popup' ),
			page.getByRole( 'menuitem', { name: 'Preview' } ).click(),
		] );
		await expect( preview ).toHaveTitle( /Small boats/ );
	} );

	test( 'moves a post to the trash', async ( { page } ) => {
		await publishBook( page, 'Regrets' );
		await page
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		await page.getByRole( 'button', { name: 'Move to trash' } ).click();
		await expect( page ).toHaveURL( /edit\.php\?post_type=e2e_form_book/ );
		await expect(
			page.getByText( '1 post moved to the Trash.' ).first()
		).toBeVisible();
	} );

	test( 'has the meta box of a plugin below its fields', async ( {
		page,
	} ) => {
		await page.goto(
			'/wp-admin/post-new.php?post_type=e2e_form_book&e2e_meta_box=1'
		);
		await expect( getForm( page ).isbn ).toBeVisible();
		await expect( page.locator( '#e2e_rating' ) ).toBeVisible();
	} );
} );
