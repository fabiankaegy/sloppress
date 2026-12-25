/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { openWithoutRequests } from '../utils/admin-app';

const PLUGIN = `
add_action( 'init', function () {
	register_post_type( 'e2e_list_book', array(
		'labels'       => array( 'name' => 'List books', 'edit_item' => 'Edit list book', 'add_new_item' => 'Add list book' ),
		'public'       => true,
		'show_in_rest' => true,
		'rewrite'      => false,
		'supports'     => array( 'title', 'custom-fields' ),
	) );
	register_post_meta( 'e2e_list_book', 'e2e_author', array(
		'label'        => 'Author',
		'single'       => true,
		'type'         => 'string',
		'show_in_rest' => true,
	) );
} );
// A rule that only the server knows.
add_filter( 'rest_pre_insert_e2e_list_book', function ( $post, $request ) {
	return 'Nobody' === ( $request['meta']['e2e_author'] ?? '' )
		? new WP_Error( 'e2e_author', 'Who is that?', array( 'status' => 400, 'params' => array( 'meta.e2e_author' => 'Who is that?' ) ) )
		: $post;
}, 10, 2 );
// The list has the same books for each test, the last one first.
add_action( 'admin_init', function () {
	if ( empty( $_GET['e2e_books'] ) ) {
		return;
	}
	foreach ( get_posts( array( 'post_type' => 'e2e_list_book', 'post_status' => 'any,trash,auto-draft', 'numberposts' => -1 ) ) as $post ) {
		wp_delete_post( $post->ID, true );
	}
	// And nobody has chosen a layout.
	$key         = $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences';
	$preferences = (array) get_user_meta( get_current_user_id(), $key, true );
	unset( $preferences['core/views']['dataviews-postType-e2e_list_book-admin'] );
	update_user_meta( get_current_user_id(), $key, wp_slash( $preferences ) );
	foreach ( array( 'Fog', 'Low Tide', 'Slack Water' ) as $index => $title ) {
		wp_insert_post( array(
			'post_type'   => 'e2e_list_book',
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_date'   => '2026-01-0' . ( $index + 1 ) . ' 10:00:00',
			'meta_input'  => array( 'e2e_author' => 'Author of ' . $title ),
		) );
	}
	wp_die( 'Ready', '', array( 'response' => 200 ) );
} );
`;

const LIST_URL = '/wp-admin/edit.php?post_type=e2e_list_book';

/** When a post was saved, in an answer of the server. */
const MODIFIED = /"modified_gmt":"[^"]*"/g;

test.use( { extraHTTPHeaders: {} } );

test.describe( 'List with a form next to it', () => {
	let list;
	let form;

	test.beforeEach( async ( { page, muPlugin } ) => {
		await addPagePlugin( page, muPlugin, 'e2e_list_form', PLUGIN );
		await page.goto( `${ LIST_URL }&e2e_books=1` );
		await page.goto( LIST_URL );

		const row = ( title ) =>
			page
				.locator( '.admin-post-list__items' )
				.getByRole( 'row' )
				.filter( { hasText: title } );
		list = {
			row,
			item: ( title ) => row( title ).getByRole( 'button' ).first(),
			search: page.getByRole( 'searchbox' ),
			add: page
				.locator( '#wp-admin-app' )
				.getByRole( 'link', { name: 'Add list book' } ),
		};
		form = {
			heading: page.getByRole( 'heading', { level: 2 } ).first(),
			title: page.getByRole( 'textbox', { name: 'Title' } ),
			author: page.getByRole( 'textbox', { name: 'Author' } ),
			save: page.getByRole( 'button', { name: 'Save', exact: true } ),
			saved: page.getByRole( 'button', {
				name: 'Saved',
				exact: true,
			} ),
			back: page.getByRole( 'button', { name: 'Back', exact: true } ),
		};
	} );

	/** Collects the questions that the browser asks, and answers them. */
	const answerDialogs = ( page ) => {
		const dialogs = { count: 0, isAccepting: false };
		page.on( 'dialog', async ( dialog ) => {
			dialogs.count++;
			await ( dialogs.isAccepting ? dialog.accept() : dialog.dismiss() );
		} );
		return dialogs;
	};

	test( 'opens each item at its own address', async ( { page } ) => {
		// The first one is open, and the address stays as it is.
		await expect( form.heading ).toHaveText( 'Slack Water' );
		await expect( list.row( 'Fog' ) ).toContainText( 'Author of Fog' );
		expect( page.url() ).not.toContain( 'edit=' );

		await list.item( 'Fog' ).click();
		await expect( form.heading ).toHaveText( 'Fog' );
		await expect( form.author ).toHaveValue( 'Author of Fog' );
		await expect( page ).toHaveURL( /&edit=\d+$/ );

		await openWithoutRequests( page, page.url(), async () => {
			await expect( form.heading ).toHaveText( 'Fog' );
			await expect( form.author ).toHaveValue( 'Author of Fog' );
		} );
		await page.goto( '/wp-admin/edit.php?post_type=page' );
		await page.goBack();
		await expect( form.heading ).toHaveText( 'Fog' );
	} );

	test( 'moves with the keyboard', async ( { page } ) => {
		// The arrow keys work once React is there.
		await expect( async () => {
			await list.item( 'Slack Water' ).focus();
			await page.keyboard.press( 'ArrowDown' );
			await expect( list.item( 'Low Tide' ) ).toBeFocused( {
				timeout: 500,
			} );
		} ).toPass();
		await page.keyboard.press( 'ArrowDown' );
		await expect( list.item( 'Fog' ) ).toBeFocused();
		await expect( form.heading ).toHaveText( 'Fog' );
		await expect( list.item( 'Fog' ) ).toBeFocused();

		await page.keyboard.press( 'Enter' );
		await expect( form.title ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( list.item( 'Fog' ) ).toBeFocused();
	} );

	test( 'asks before unsaved changes are lost', async ( { page } ) => {
		const dialogs = answerDialogs( page );
		await form.title.fill( 'Slack Water, again' );

		await list.item( 'Fog' ).click();
		await expect.poll( () => dialogs.count ).toBe( 1 );
		await expect( form.title ).toHaveValue( 'Slack Water, again' );
		await expect( list.row( 'Slack Water' ) ).toHaveClass( /is-selected/ );

		await list.item( 'Slack Water' ).focus();
		await page.keyboard.press( 'ArrowDown' );
		await expect.poll( () => dialogs.count ).toBe( 2 );
		await expect( list.item( 'Slack Water' ) ).toBeFocused();

		// Another part of the list has nothing to do with the form.
		await list.search.fill( 'Fog' );
		await expect( list.row( 'Low Tide' ) ).toHaveCount( 0 );
		await expect( form.title ).toHaveValue( 'Slack Water, again' );
		expect( dialogs.count ).toBe( 2 );

		dialogs.isAccepting = true;
		await list.item( 'Fog' ).click();
		await expect( form.title ).toHaveValue( 'Fog' );
		expect( dialogs.count ).toBe( 3 );

		// Nothing is left of them.
		await list.search.fill( '' );
		await list.item( 'Slack Water' ).click();
		await expect( form.title ).toHaveValue( 'Slack Water' );
		expect( dialogs.count ).toBe( 3 );
	} );

	test( 'shows a save in the list at once, and takes it back when the server refuses', async ( {
		page,
	} ) => {
		const dialogs = answerDialogs( page );
		const requests = [];
		let isWaiting = true;
		await page.route( '**/edit.php**', async ( route ) => {
			if ( isWaiting && route.request().method() === 'POST' ) {
				await new Promise( ( resolve ) => {
					requests.push( resolve );
				} );
			}
			await route.continue();
		} );
		await form.title.fill( 'High Tide' );
		await form.author.fill( 'Nobody' );
		await form.save.click();
		await expect( list.row( 'High Tide' ) ).toBeVisible();

		// The form waits for the answer, because someone has to see a problem.
		await list.item( 'Fog' ).click();
		// To lock the post, to save it, and for the other form.
		await expect.poll( () => requests.length ).toBe( 3 );
		isWaiting = false;
		requests.forEach( ( answer ) => answer() );
		await expect( page.getByText( 'Who is that?' ).first() ).toBeVisible();
		await expect( list.row( 'High Tide' ) ).toHaveCount( 0 );
		await expect( list.row( 'Slack Water' ) ).toHaveClass( /is-selected/ );
		await expect( form.title ).toHaveValue( 'High Tide' );

		await form.author.fill( 'Ada' );
		await form.save.click();
		await expect( list.row( 'High Tide' ) ).toContainText( 'Ada' );
		await list.item( 'Fog' ).click();
		await expect( form.heading ).toHaveText( 'Fog' );
		expect( dialogs.count ).toBe( 0 );
	} );

	test( 'adds an item, and moves it to the trash', async ( { page } ) => {
		await list.add.click();
		await expect( form.heading ).toHaveText( 'Add list book' );
		await expect( form.title ).toBeFocused();
		await form.title.fill( 'Harbour Lights' );
		await page.getByRole( 'button', { name: 'Save draft' } ).click();

		await expect( list.row( 'Harbour Lights' ) ).toContainText( 'Draft' );
		await expect( list.row( 'Harbour Lights' ) ).toHaveClass(
			/is-selected/
		);
		await expect( page ).toHaveURL( /&edit=\d+$/ );

		await page.getByRole( 'button', { name: 'Move to trash' } ).click();
		await expect( list.row( 'Harbour Lights' ) ).toHaveCount( 0 );
		await expect( form.heading ).toHaveText( 'Slack Water' );
		// Nothing asks before that, because it can be undone.
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( list.row( 'Harbour Lights' ) ).toContainText( 'Draft' );
	} );

	test( 'keeps what is saved when the answer about the lock is from before', async ( {
		page,
	} ) => {
		let getTime;
		const time = new Promise( ( resolve ) => ( getTime = resolve ) );
		const isCall = ( request, name ) =>
			request.headers()[ 'x-wp-admin-app-function' ] === name;
		const waitForAnswer = ( name ) =>
			page.waitForResponse( ( response ) =>
				isCall( response.request(), name )
			);
		const locks = new Map();
		await page.route( /edit\.php/, async ( route ) => {
			const request = route.request();
			if ( ! isCall( request, 'posts/lock' ) ) {
				await route.fallback();
				return;
			}
			const response = await route.fetch();
			const body = await response.text();
			locks.set( request.postDataJSON()[ 1 ], request );
			// The time only has seconds.
			await route.fulfill( {
				response,
				body: body.replaceAll( MODIFIED, await time ),
			} );
		} );
		const [ created ] = await Promise.all( [
			waitForAnswer( 'posts/create-form' ),
			list.add.click(),
		] );
		const { id } = ( await created.json() ).result;
		await expect( form.heading ).toHaveText( 'Add list book' );
		await form.title.fill( 'Harbour Lights' );
		await expect.poll( () => locks.has( id ) ).toBe( true );
		const [ saved ] = await Promise.all( [
			waitForAnswer( 'posts/save-form' ),
			page.getByRole( 'button', { name: 'Save draft' } ).click(),
		] );
		await expect( form.heading ).toHaveText( 'Harbour Lights' );
		getTime( ( await saved.text() ).match( MODIFIED ).sort().at( -1 ) );
		await ( await locks.get( id ).response() ).finished();
		// The answer would have shown by then.
		await page.waitForTimeout( 300 );
		await expect( form.heading ).toHaveText( 'Harbour Lights' );
		await expect( form.title ).toHaveValue( 'Harbour Lights' );
	} );

	test( 'shows one at a time in a small window', async ( { page } ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await expect( form.title ).toBeHidden();
		await list.item( 'Low Tide' ).click();
		await expect( form.title ).toHaveValue( 'Low Tide' );
		await expect( list.item( 'Fog' ) ).toBeHidden();

		await form.back.click();
		await expect( form.title ).toBeHidden();
		await expect( list.item( 'Low Tide' ) ).toBeFocused();
	} );

	test( 'opens the same form in a drawer over the table', async ( {
		page,
	} ) => {
		await page.getByRole( 'button', { name: 'Layout' } ).click();
		const answer = page.waitForResponse(
			( response ) => response.request().method() === 'POST'
		);
		await page.getByRole( 'menuitemradio', { name: 'Table' } ).click();
		await answer;
		await page.keyboard.press( 'Escape' );
		await expect( page.getByRole( 'table' ) ).toBeVisible();
		await page.reload();

		const drawer = page.getByRole( 'dialog', { name: 'Edit list book' } );
		await page
			.getByRole( 'table' )
			.getByRole( 'link', { name: 'Low Tide' } )
			.click();
		await expect( form.title ).toBeFocused();
		await form.title.fill( 'High Tide' );
		await form.save.click();
		await expect( form.saved ).toBeDisabled();
		await drawer.getByRole( 'button', { name: 'Close' } ).click();
		await expect( drawer ).toHaveCount( 0 );
		await expect(
			page.getByRole( 'table' ).getByRole( 'link', { name: 'High Tide' } )
		).toBeVisible();
		expect( page.url() ).not.toContain( 'edit=' );
	} );
} );
