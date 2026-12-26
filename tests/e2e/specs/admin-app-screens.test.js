/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { signIn } from '../fixtures/user';
import { markPage, waitForApp } from '../utils/admin-app';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

/**
 * Finds the main heading of a screen in the app.
 *
 * @param {Object} page The page.
 * @param {string} name The text of the heading.
 * @return {Object} The locator.
 */
const heading = ( page, name ) =>
	getApp( page ).getByRole( 'heading', { level: 1, name, exact: true } );

/** What a screen reader reads out when the screen shows the result already. */
const status = ( page, text ) =>
	page.locator( '#a11y-speak-polite' ).filter( { hasText: text } );

/** @param {Object} page The page. */
const snackbars = ( page ) => page.getByTestId( 'snackbar' ).last();

const row = ( page, text ) =>
	getApp( page ).getByRole( 'row' ).filter( { hasText: text } );

/**
 * Runs an action from the menu of a row.
 *
 * @param {Object} page The page.
 * @param {string} text The text of the row.
 * @param {string} name The name of the action.
 * @return {Promise<void>}
 */
const runAction = async ( page, text, name ) => {
	await row( page, text )
		.getByRole( 'button', { name: 'Actions', exact: true } )
		.click();
	// An action with a dialog has an ellipsis.
	await page
		.getByRole( 'menuitem', { name: new RegExp( `^${ name }…?$` ) } )
		.click();
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Screens in the admin app', () => {
	let category;

	test.beforeEach( () => {
		category = `Category ${ randomUUID() }`;
	} );

	test.afterEach( async ( { requestUtils } ) => {
		const terms = await requestUtils.rest( {
			path: '/wp/v2/categories',
			params: { search: category },
		} );
		for ( const { id } of terms ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/categories/${ id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'adds and deletes a category without a page load', async ( {
		admin,
		page,
	} ) => {
		const name = category;
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		await expect( heading( page, 'Categories' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		const field = getApp( page ).getByLabel( 'Name', { exact: true } );
		const add = getApp( page ).getByRole( 'button', {
			name: 'Add category',
		} );
		await field.fill( name );
		await add.click();
		await expect( snackbars( page ) ).toContainText( 'Category added.' );
		await expect( row( page, name ) ).toBeVisible();
		await expect( field ).toHaveValue( '' );
		// The form has the new category, too.
		await expect(
			getApp( page )
				.getByLabel( 'Parent category' )
				.getByRole( 'option', { name } )
		).toHaveCount( 1 );

		// The same name again is an error, and the form keeps what is in it.
		await field.fill( name );
		await add.click();
		await expect( snackbars( page ) ).toContainText(
			'A term with the name provided already exists'
		);
		await expect( field ).toHaveValue( name );

		await runAction( page, name, 'Delete' );
		await page
			.getByRole( 'dialog', { name: `Delete “${ name }”?` } )
			.getByRole( 'button', { name: 'Delete' } )
			.click();
		await expect( snackbars( page ) ).toContainText( 'Category deleted.' );
		await expect( row( page, name ) ).toHaveCount( 0 );
		await expectSamePage();
	} );

	test( 'edits a category', async ( { admin, page, requestUtils } ) => {
		const name = category;
		const { id } = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/categories',
			data: { name },
		} );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		const expectSamePage = await markPage( page );
		await getApp( page ).getByRole( 'link', { name, exact: true } ).click();
		await expect( heading( page, name ) ).toBeVisible();
		await getApp( page )
			.getByLabel( 'Description' )
			.fill( 'About this category' );
		await getApp( page ).getByRole( 'button', { name: 'Save' } ).click();
		await expect( getApp( page ) ).toContainText( 'Category updated.' );
		// Without room for the list, the title leads back to it.
		await page.setViewportSize( { width: 700, height: 800 } );
		await getApp( page )
			.getByRole( 'navigation', { name: 'Breadcrumbs' } )
			.getByRole( 'link', { name: 'Categories' } )
			.click();
		await expect( heading( page, 'Categories' ) ).toBeVisible();
		await expectSamePage();
		const { description } = await requestUtils.rest( {
			path: `/wp/v2/categories/${ id }`,
		} );
		expect( description ).toBe( 'About this category' );
	} );

	test( 'moves between the terms next to the form of one', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const run = randomUUID().slice( 0, 8 );
		for ( const letter of [ 'A', 'B', 'C' ] ) {
			await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/tags',
				data: { name: `${ run } ${ letter }` },
			} );
		}
		await admin.visitAdminPage(
			'edit-tags.php',
			`taxonomy=post_tag&s=${ run }`
		);
		const expectSamePage = await markPage( page );
		await getApp( page )
			.getByRole( 'link', { name: `${ run } A`, exact: true } )
			.click();
		const field = getApp( page ).getByRole( 'textbox', { name: 'Name' } );
		await expect( field ).toHaveValue( `${ run } A` );

		// The list is the one from before, with its search.
		const list = page.locator( '.admin-app__terms' );
		const term = ( letter ) =>
			list
				.getByRole( 'row' )
				.filter( { hasText: `${ run } ${ letter }` } );
		await expect( list.getByRole( 'row' ) ).toHaveCount( 3 );
		await expect( list.getByRole( 'searchbox' ) ).toHaveValue( run );
		await term( 'B' ).click();
		await expect( field ).toHaveValue( `${ run } B` );
		await expect( term( 'B' ) ).toHaveClass( /is-selected/ );
		await page.keyboard.press( 'ArrowDown' );
		await expect( field ).toHaveValue( `${ run } C` );
		await page.keyboard.press( 'Enter' );
		await expect( field ).toBeFocused();

		// It follows a new name.
		await field.fill( `${ run } D` );
		await getApp( page ).getByRole( 'button', { name: 'Save' } ).click();
		await expect( term( 'D' ) ).toBeVisible();
		await expect( term( 'C' ) ).toHaveCount( 0 );

		// Changes do not get lost without a question.
		await field.fill( 'Something else' );
		page.once( 'dialog', ( question ) => question.dismiss() );
		await term( 'A' ).click();
		await expect( field ).toHaveValue( 'Something else' );
		await expect( term( 'D' ) ).toHaveClass( /is-selected/ );
		page.once( 'dialog', ( question ) => question.accept() );
		await term( 'A' ).click();
		await expect( field ).toHaveValue( `${ run } A` );
		await expectSamePage();

		// A narrow window only has the form.
		await page.setViewportSize( { width: 700, height: 800 } );
		await expect( list ).toBeHidden();
		await expect( heading( page, `${ run } A` ) ).toBeVisible();
	} );

	test( 'searches the users, and changes the role of one', async ( {
		admin,
		page,
		userFactory,
	} ) => {
		const username = `e2e-app-${ randomUUID() }`;
		await userFactory.create( { username, roles: [ 'subscriber' ] } );
		await admin.visitAdminPage( 'users.php' );
		const expectSamePage = await markPage( page );

		await getApp( page ).getByRole( 'searchbox' ).fill( username );
		await expect( page ).toHaveURL( new RegExp( `s=${ username }` ) );
		await expect( row( page, username ) ).toContainText( 'Subscriber' );

		await runAction( page, username, 'Change role' );
		const dialog = page.getByRole( 'dialog', { name: 'Change role' } );
		await dialog.getByRole( 'combobox', { name: 'New role' } ).click();
		await page.getByRole( 'option', { name: 'Editor' } ).click();
		await dialog.getByRole( 'button', { name: 'Change' } ).click();
		await expect( snackbars( page ) ).toContainText( 'Changed roles.' );
		await expect( row( page, username ) ).toContainText( 'Editor' );
		await expectSamePage();
	} );

	test( 'adds a user who can log in', async ( {
		admin,
		page,
		loggedOutPage,
		userFactory,
	} ) => {
		const username = `e2e-app-${ randomUUID() }`;
		await userFactory.adopt( username );
		await admin.visitAdminPage( 'users.php' );
		await getApp( page ).getByRole( 'link', { name: 'Add user' } ).click();
		await expect( heading( page, 'Add user' ) ).toBeVisible();

		await getApp( page ).getByLabel( 'Username' ).fill( username );
		await getApp( page )
			.getByLabel( 'Email', { exact: false } )
			.first()
			.fill( `${ username }@example.org` );
		// WordPress suggests one.
		await expect( page.locator( '#pass1' ) ).toHaveValue( /.{12,}/ );
		const password = await page.locator( '#pass1' ).inputValue();
		await getApp( page )
			.getByRole( 'button', { name: 'Add user', exact: true } )
			.click();
		await expect( getApp( page ) ).toContainText( 'New user created.' );
		await expect( row( page, username ) ).toBeVisible();

		await signIn( loggedOutPage, username, password );
		await expect( heading( loggedOutPage, 'Profile' ) ).toBeVisible();
	} );

	test( 'leaves the form for a new user without a question', async ( {
		admin,
		page,
	} ) => {
		const questions = [];
		page.on( 'dialog', ( dialog ) => {
			questions.push( dialog.message() );
			return dialog.dismiss();
		} );
		// The form gets its first password when this is there.
		let load;
		const canLoad = new Promise( ( resolve ) => ( load = resolve ) );
		await page.route( '**/zxcvbn.min.js*', async ( route ) => {
			await canLoad;
			await route.continue();
		} );
		await admin.visitAdminPage( 'user-new.php' );
		await markPage( page );
		const password = page.locator( '#pass1' );
		await expect( password ).toHaveValue( '' );
		load();
		await expect( password ).not.toHaveValue( '' );

		const users = page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'All Users' } );
		await users.click();
		await expect( heading( page, 'Users' ) ).toBeVisible();
		expect( questions ).toEqual( [] );

		// A change still asks.
		await page.goBack();
		await page.getByLabel( 'First Name' ).fill( 'Ada' );
		await users.click();
		await expect.poll( () => questions ).toHaveLength( 1 );
	} );

	test( 'creates and revokes an application password', async ( {
		loggedOutPage,
		userFactory,
	} ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'subscriber' ],
		} );
		await signIn( loggedOutPage, username, password );
		// The form belongs to a classic script.
		await loggedOutPage.waitForLoadState();
		const app = getApp( loggedOutPage );
		await app.getByLabel( 'New application password name' ).fill( 'Phone' );
		await app
			.getByRole( 'button', { name: 'Add application password' } )
			.click();
		// WordPress has to know that it is them.
		await app.locator( '#new_application_password_code' ).fill( 'wrong' );
		await app
			.getByRole( 'button', { name: 'Add application password' } )
			.click();
		await expect( app ).toContainText( 'This password is not correct.' );
		await app.locator( '#new_application_password_code' ).fill( password );
		await loggedOutPage.keyboard.press( 'Enter' );
		await expect( app ).toContainText( 'Your new password for Phone is:' );
		const phone = app.getByRole( 'row' ).filter( { hasText: 'Phone' } );
		loggedOutPage.on( 'dialog', ( dialog ) => dialog.accept() );
		await phone.getByRole( 'button', { name: /^Revoke/ } ).click();
		await expect( phone ).toHaveCount( 0 );
	} );

	test( 'approves a comment, and replies to it', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'With comments' ),
			status: 'publish',
		} );
		const text = `Comment ${ randomUUID() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/comments',
			data: {
				post: post.id,
				content: text,
				status: 'hold',
				author_name: 'Reader',
				author_email: 'reader@example.org',
			},
		} );
		await admin.visitAdminPage( 'edit-comments.php', `p=${ post.id }` );
		await expect( row( page, text ) ).toContainText( 'Pending' );
		const expectSamePage = await markPage( page );

		await runAction( page, text, 'Approve' );
		await expect( row( page, text ) ).not.toContainText( 'Pending' );

		await runAction( page, text, 'Reply' );
		const dialog = page.getByRole( 'dialog', { name: 'Reply to Reader' } );
		await dialog.getByLabel( 'Your reply' ).fill( `Re: ${ post.id }` );
		await dialog.getByRole( 'button', { name: 'Reply' } ).click();
		await expect( row( page, `Re: ${ post.id }` ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'empties the spam', async ( { admin, page, requestUtils } ) => {
		const content = `Cheap pills ${ randomUUID() }`;
		const post = await requestUtils.createPost( {
			title: 'App with spam',
			status: 'publish',
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/comments',
			data: {
				post: post.id,
				content,
				status: 'spam',
				// WordPress keeps what arrived since the list opened.
				date_gmt: '2026-01-01T10:00:00',
			},
		} );
		await admin.visitAdminPage(
			'edit-comments.php',
			'comment_status=spam'
		);
		const expectSamePage = await markPage( page );
		await expect( row( page, content ) ).toBeVisible();
		await getApp( page )
			.getByRole( 'button', { name: 'Empty spam' } )
			.click();
		await page
			.getByRole( 'dialog', { name: 'Empty spam?' } )
			.getByRole( 'button', { name: 'Empty spam' } )
			.click();
		await expect( snackbars( page ) ).toContainText(
			'permanently deleted.'
		);
		await expect( row( page, content ) ).toHaveCount( 0 );
		await expectSamePage();
	} );

	test( 'shows and saves the fields that a plugin adds to a user', async ( {
		page,
		admin,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_profile',
			`add_action( 'show_user_profile', function ( $user ) {
				?>
				<h2>Newsroom</h2>
				<table class="form-table"><tr>
					<th><label for="e2e_desk">Desk</label></th>
					<td><input type="text" name="e2e_desk" id="e2e_desk" value="<?php echo esc_attr( $user->e2e_desk ); ?>"></td>
				</tr><tr class="e2e-beats">
					<th>Beats</th>
					<td><input type="text" name="e2e_beats" id="e2e_beats"> <button type="button" id="e2e-button">Suggest</button></td>
				</tr></table>
				<script>jQuery( '#e2e-button' ).on( 'click', () => jQuery( '#e2e_beats' ).val( 'Politics' ).trigger( 'change' ) );</script>
				<?php
			} );
			add_action( 'personal_options_update', function ( $user_id ) {
				update_user_meta( $user_id, 'e2e_desk', sanitize_text_field( $_POST['e2e_desk'] . ', ' . $_POST['e2e_beats'] ) );
			} );`
		);
		await admin.visitAdminPage( 'profile.php' );
		const expectSamePage = await markPage( page );
		await expect( heading( page, 'Profile' ) ).toBeVisible();
		await expect(
			getApp( page ).getByRole( 'region', { name: 'Newsroom' } )
		).toBeVisible();

		const desk = getApp( page ).getByLabel( 'Desk' );
		const value = `Desk ${ randomUUID() }`;
		await desk.fill( value );
		// The field stays the same while its form changes.
		const beats = getApp( page ).locator( '#e2e_beats' );
		await beats.click();
		await page.keyboard.type( 'Pol' );
		await expect( beats ).toHaveValue( 'Pol' );
		await getApp( page ).getByRole( 'button', { name: 'Suggest' } ).click();
		await getApp( page )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect( status( page, 'Profile updated.' ) ).toHaveCount( 1 );
		await expect( desk ).toHaveValue( `${ value }, Politics` );
		await expectSamePage();
	} );

	test( 'says once how many items a list has', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'users.php' );
		const header = page.locator( '.admin-app__count' );
		const footer = page.locator( '.dataviews-footer' );
		await expect( header ).toBeVisible();
		await expect( footer ).toBeHidden();

		// There is no room in the header, and the views have the numbers. Screen readers still
		// say it after a search, which they would not with `display: none`.
		await page.setViewportSize( { width: 390, height: 844 } );
		await expect( header ).toHaveCSS( 'clip-path', 'inset(50%)' );
		await expect( header ).toHaveCSS( 'width', '1px' );
		await expect( header ).not.toHaveCSS( 'display', 'none' );
		await expect( footer ).toBeHidden();
	} );

	test( 'opens from the list of posts, and goes back', async ( {
		admin,
		page,
	} ) => {
		// The tests of the classic list switch to it for the same user.
		await admin.visitAdminPage( 'edit.php', 'posts_list=app' );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		await page.locator( '#menu-comments > a' ).click();
		await expect( heading( page, 'Comments' ) ).toBeVisible();
		await page.locator( '#menu-users > a' ).click();
		await expect( heading( page, 'Users' ) ).toBeVisible();
		await page.goBack();
		await expect( heading( page, 'Comments' ) ).toBeVisible();
		await page.goBack();
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'opens an item of a menu that the app has opened, with the first click', async ( {
		admin,
		page,
	} ) => {
		// The menu is at the end of the window here, where its submenu would move up if it was closed.
		await page.setViewportSize( { width: 1280, height: 600 } );
		await admin.visitAdminPage( 'users.php' );
		const expectSamePage = await markPage( page );
		const menu = page.locator( '#menu-settings' );
		await menu.locator( '> a' ).click();
		await expect( heading( page, 'General' ) ).toBeVisible();

		const link = menu.getByRole( 'link', {
			name: 'Permalinks',
			exact: true,
		} );
		await link.focus();
		await expect( menu.locator( '.wp-submenu' ) ).toHaveCSS(
			'margin-top',
			'0px'
		);
		await link.click();
		await expect( heading( page, 'Permalinks' ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'opens forms without a page load, and their scripts work', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_form_scripts',
			`add_action( 'admin_footer', function () {
				echo '<script>window.everyScreen = ( window.everyScreen || 0 ) + 1;</script>';
			} );
			add_action( 'admin_footer-options-reading.php', function () {
				echo '<script>
					document.addEventListener( "DOMContentLoaded", () => {
						document.querySelector( "#posts_per_page" ).insertAdjacentHTML( "afterend", "<output>" + location.pathname + "</output>" );
					} );
					jQuery( document ).on( "click", "output", () => { window.outputClicks = ( window.outputClicks || 0 ) + 1; } );
				</script>';
			} );`
		);
		const app = getApp( page );
		const open = async ( name ) => {
			await page
				.locator( '#adminmenu .wp-has-current-submenu .wp-submenu' )
				.getByRole( 'link', { name, exact: true } )
				.click();
			await expect( heading( page, name ) ).toBeVisible();
		};
		await admin.visitAdminPage( 'users.php' );
		await expect( heading( page, 'Users' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		await page.locator( '#menu-settings > a' ).click();
		await expect( heading( page, 'General' ) ).toBeVisible();
		await app.locator( '#date_format_custom' ).fill( '\\t\\e\\s\\t' );
		await expect( app.locator( '.example' ).first() ).toHaveText( 'test' );

		// The browser would ask before it leaves the page, too.
		const question = page.waitForEvent( 'dialog' );
		await page
			.locator( '#adminmenu .wp-has-current-submenu .wp-submenu' )
			.getByRole( 'link', { name: 'Reading', exact: true } )
			.click( { noWaitAfter: true } );
		await ( await question ).dismiss();
		await expect( heading( page, 'General' ) ).toBeVisible();
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await open( 'Reading' );
		await expect( app.locator( 'output' ) ).toHaveText(
			/options-reading\.php$/
		);
		await app.locator( 'output' ).click();

		await open( 'Permalinks' );
		const useYear = async () => {
			// The field is only there for a structure that is not in the list.
			await app.locator( '#custom_selection' ).check();
			await app.locator( '#permalink_structure' ).fill( '' );
			await app.getByText( '%year%', { exact: true } ).click();
			await expect( app.locator( '#permalink_structure' ) ).toHaveValue(
				'/%year%/'
			);
		};
		await useYear();
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await open( 'Reading' );
		await expect( app.locator( 'output' ) ).toHaveCount( 1 );
		await app.locator( 'output' ).click();
		// The listener of the first time is gone.
		expect( await page.evaluate( () => window.outputClicks ) ).toBe( 2 );

		await page.goBack();
		await expect( heading( page, 'Permalinks' ) ).toBeVisible();
		await useYear();
		await expectSamePage();
	} );

	test( 'runs the file of a plugin again when nothing of it is left', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_repeated_file',
			`
			add_action( 'init', function () {
				if ( isset( $_GET['e2e-script'] ) ) {
					header( 'Content-Type: text/javascript' );
					echo 'jQuery( window ).on( "load", () => jQuery( "form [name=description]" ).after( "<output>Added</output>" ) );
						jQuery( document ).on( "click", "output", () => { window.outputClicks = ( window.outputClicks || 0 ) + 1; } );';
					exit( 'timer' === $_GET['e2e-script'] ? 'setInterval( () => {}, 1000 );' : '' );
				}
			} );
			add_action( 'admin_enqueue_scripts', function ( $file ) {
				if ( in_array( $file, array( 'edit-tags.php', 'term.php' ), true ) ) {
					wp_enqueue_script( 'e2e-terms', home_url( '/?e2e-script=' . ( 'post_tag' === get_current_screen()->taxonomy ? 'timer' : '1' ) ), array( 'jquery' ), '1', true );
				}
			} );`
		);
		const app = getApp( page );
		const output = app.locator( 'output' );
		const openTerm = () =>
			app.locator( '.dataviews-view-table tbody a' ).first().click();
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		await expect( output ).toHaveCount( 1 );
		const expectSamePage = await markPage( page );
		for ( const clicks of [ 1, 2 ] ) {
			await openTerm();
			await expect(
				app.getByRole( 'navigation', { name: 'Breadcrumbs' } )
			).toBeVisible();
			await expect( output ).toHaveCount( 1 );
			await output.click();
			// The listeners from before are gone.
			expect( await page.evaluate( () => window.outputClicks ) ).toBe(
				clicks
			);
			await page
				.locator( '#adminmenu' )
				.getByRole( 'link', { name: 'Categories', exact: true } )
				.click();
			await expect( heading( page, 'Categories' ) ).toBeVisible();
			await expect( output ).toHaveCount( 1 );
		}
		await expectSamePage();
	} );

	test( 'opens the first screen in a new browser, with a script of a plugin on every screen', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_first_screen',
			`
			add_action( 'init', function () {
				if ( isset( $_GET['e2e-script'] ) ) {
					header( 'Content-Type: text/javascript' );
					exit( 'window.e2eRuns = ( window.e2eRuns || 0 ) + 1;' );
				}
			} );
			add_action( 'admin_enqueue_scripts', function () {
				wp_enqueue_script( 'e2e-everywhere', home_url( '/?e2e-script=1' ), array(), '1', true );
			} );`
		);
		await admin.visitAdminPage( 'index.php' );
		await expect( heading( page, 'Dashboard' ) ).toBeVisible();
		// The app has not seen any other screen here.
		await page.evaluate( () => window.localStorage.clear() );
		await page.reload();
		await expect( heading( page, 'Dashboard' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		for ( const [ link, title ] of [
			[ 'Settings', 'General' ],
			[ 'Reading', 'Reading' ],
		] ) {
			await page
				.locator( '#adminmenu' )
				.getByRole( 'link', { name: link, exact: true } )
				.first()
				.click();
			await expect( heading( page, title ) ).toBeVisible();
			await expectSamePage();
		}
		expect( await page.evaluate( () => window.e2eRuns ) ).toBe( 1 );
	} );

	test( 'loads the page at most once on the first walk in a new browser, with a script of a plugin that can only run once', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_walk',
			`
			add_action( 'init', function () {
				if ( isset( $_GET['e2e-hook'] ) ) {
					header( 'Content-Type: text/javascript' );
					exit( 'window.wp.hooks.addAction( "e2e", "e2e/walk", () => {} ); window.e2eRuns = ( window.e2eRuns || 0 ) + 1;' );
				}
			} );
			add_action( 'admin_enqueue_scripts', function () {
				wp_enqueue_script( 'e2e-hook', home_url( '/?e2e-hook=1' ), array( 'wp-hooks' ), '1', true );
			} );`
		);
		await admin.visitAdminPage( 'index.php' );
		await waitForApp( page );
		const pageLoads = [];
		const requested = [];
		page.on( 'request', ( request ) => {
			if ( request.isNavigationRequest() ) {
				pageLoads.push( request.url() );
			}
			if ( request.headers()[ 'x-wp-admin-app' ] ) {
				requested.push( request.url() );
			}
		} );

		const walk = async () => {
			for ( const [ link, title ] of [
				[ 'Users', 'Users' ],
				[ 'Settings', 'General' ],
				[ 'Posts', 'Posts' ],
				[ 'Comments', 'Comments' ],
				[ 'Plugins', 'Plugins' ],
				[ 'Settings', 'General' ],
				[ 'Dashboard', 'Dashboard' ],
			] ) {
				await page
					.locator( '#adminmenu > li > a' )
					.filter( { hasText: new RegExp( `^\\s*${ link }` ) } )
					.click();
				await expect( heading( page, title ) ).toBeVisible();
				await waitForApp( page );
			}
		};
		// The app does not know yet which scripts all screens have.
		await walk();
		expect( pageLoads.length ).toBeLessThanOrEqual( 1 );
		// Otherwise, the app did not open them either.
		expect( requested.length ).toBeGreaterThanOrEqual( 5 );

		pageLoads.length = 0;
		await walk();
		expect( pageLoads ).toEqual( [] );
		expect( await page.evaluate( () => window.e2eRuns ) ).toBe( 1 );
	} );

	test( 'goes back to the first screen with a link', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		// A script removes a style, and the file after it has another address each time.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_first_again',
			`add_action( 'admin_footer', function () {
				if ( 'options-general' === get_current_screen()->id ) {
					printf(
						'<style id="e2e-removed">.e2e { color: red; }</style><link rel="stylesheet" id="e2e-footer" href="%s"><script>document.getElementById( "e2e-removed" )?.remove();</script>',
						esc_url( includes_url( 'css/buttons.css?e2e=' . uniqid() ) )
					);
				}
			} );`
		);
		await admin.visitAdminPage( 'options-general.php' );
		const expectSamePage = await markPage( page );
		for ( const [ link, title ] of [
			[ 'Comments', 'Comments' ],
			[ 'Settings', 'General' ],
			[ 'Comments', 'Comments' ],
			[ 'Settings', 'General' ],
		] ) {
			await page
				.locator( '#adminmenu > li > a' )
				.filter( { hasText: new RegExp( `^\\s*${ link }` ) } )
				.click();
			await expect( heading( page, title ) ).toBeVisible();
			await expectSamePage();
		}
		await expect(
			page.locator( '#e2e-footer:not([media="not all"])' )
		).toHaveCount( 1 );
	} );

	test( 'keeps the buttons in the notices of plugins working', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		// The script is on every screen, and looks for the buttons once.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_notices',
			`// See admin-notifications.test.js for those in the tray.
			add_filter( 'admin_notice_place', static fn() => 'page' );
			add_action( 'admin_notices', function () {
				printf( '<div class="notice is-dismissible" id="e2e-tour"><p>Take the tour <button type="button" class="button">Start</button> <a class="e2e-later" href="%s">Later</a></p></div>', esc_url( wp_nonce_url( add_query_arg( 'e2e-later', '1' ) ) ) );
				if ( 'users' === get_current_screen()->id ) {
					echo '<div class="notice" id="e2e-sync"><p>Users are new <button type="button" class="button">Sync</button></p></div>';
				}
				if ( 'edit-comments' === get_current_screen()->id ) {
					echo '<div class="notice" id="e2e-hint"><p>Read the comments</p></div>';
				}
			} );
			add_action( 'admin_enqueue_scripts', function () {
				wp_enqueue_script( 'e2e-notices', home_url( '/?e2e-notices=1' ), array( 'jquery' ), '1', true );
			} );
			add_action( 'init', function () {
				if ( isset( $_GET['e2e-notices'] ) ) {
					header( 'Content-Type: text/javascript' );
					exit( 'jQuery( function( $ ) { $( ".notice .button" ).on( "click", function() { this.dataset.clicks = ++window.e2eClicks; } ); window.e2eClicks = 0; } );' );
				}
			} );`
		);
		await admin.visitAdminPage( 'index.php' );
		const expectSamePage = await markPage( page );
		const notices = page.locator( '#wp-admin-app-notices' );
		const openScreen = async ( link, title ) => {
			await page
				.locator( '#adminmenu > li > a' )
				.filter( { hasText: new RegExp( `^\\s*${ link }` ) } )
				.click();
			await expect( heading( page, title ) ).toBeVisible();
		};

		await openScreen( 'Comments', 'Comments' );
		await expect( notices.getByText( 'Read the comments' ) ).toBeVisible();
		await notices.getByRole( 'button', { name: 'Start' } ).click();
		await expect( notices.locator( '#e2e-tour .button' ) ).toHaveAttribute(
			'data-clicks',
			'1'
		);
		// The link goes back to this screen, and not to the first one.
		await expect( notices.locator( '.e2e-later' ) ).toHaveAttribute(
			'href',
			/edit-comments\.php/
		);
		await openScreen( 'Dashboard', 'Dashboard' );
		await page.goBack();
		await expect( heading( page, 'Comments' ) ).toBeVisible();
		await notices.locator( '#e2e-tour .button' ).click();
		await expect( notices.locator( '#e2e-tour .button' ) ).toHaveAttribute(
			'data-clicks',
			'2'
		);
		await expectSamePage();

		// The app can not know which script a new button needs.
		await openScreen( 'Users', 'Users' );
		await notices.getByRole( 'button', { name: 'Sync' } ).click();
		await expect( notices.locator( '#e2e-sync .button' ) ).toHaveAttribute(
			'data-clicks',
			'1'
		);
		expect(
			await page.evaluate( () => window.isSameDocument )
		).toBeUndefined();
	} );

	test( 'keeps only the last screens in memory, and goes back to all of them', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		// It tells the screens apart.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_memory',
			`add_action( 'admin_notices', function () {
				echo '<div class="notice"><p>Screen ' . esc_html( $_GET['e2e'] ?? '0' ) . '</p></div>';
			} );`
		);
		await admin.visitAdminPage( 'users.php', 'e2e=0' );
		await waitForApp( page );
		const expectSamePage = await markPage( page );
		const requested = [];
		page.on( 'request', ( request ) => {
			if ( request.headers()[ 'x-wp-admin-app' ] ) {
				requested.push( request.url() );
			}
		} );
		const expectScreen = ( index ) =>
			expect(
				page
					.locator( '.wp-admin-notifications__notice' )
					.getByText( /^Screen/ )
			).toHaveText( `Screen ${ index }` );
		const client = await page.context().newCDPSession( page );
		const countDocuments = async () => {
			await client.send( 'HeapProfiler.collectGarbage' );
			return ( await client.send( 'Memory.getDOMCounters' ) ).documents;
		};

		const count = 30;
		const documents = [];
		for ( let index = 1; index <= count; index++ ) {
			await page.evaluate( ( number ) => {
				const link = document.createElement( 'a' );
				link.href = `${
					number % 2 ? 'edit-comments' : 'users'
				}.php?e2e=${ number }`;
				document.body.append( link );
				link.click();
				link.remove();
			}, index );
			await expectScreen( index );
			if ( index % 15 === 0 ) {
				documents.push( await countDocuments() );
			}
		}
		// It does not grow with the number of screens.
		expect( documents[ 1 ] - documents[ 0 ] ).toBeLessThan( 5 );

		requested.length = 0;
		for ( let index = count - 1; index >= count - 5; index-- ) {
			await page.goBack();
			await expectScreen( index );
		}
		expect( requested ).toEqual( [] );
		await page.evaluate(
			( steps ) => window.history.go( -steps ),
			count - 6
		);
		await expectScreen( 1 );
		expect( requested ).toHaveLength( 1 );
		await expectSamePage();
	} );

	test( 'opens the help and the screen options of the current screen', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_screen_options',
			`add_action( 'init', function () {
				if ( isset( $_POST['e2e_option'] ) ) {
					set_transient( 'e2e_option', $_POST['e2e_option'], MINUTE_IN_SECONDS );
				}
			} );
			add_filter( 'screen_settings', function ( $html, $screen ) {
				return 'users' === $screen->id ? '<label>Option of ' . $screen->id . '<input name="e2e_option" value="' . esc_attr( get_transient( 'e2e_option' ) ) . '" /></label>' . get_submit_button() : $html;
			}, 10, 2 );`
		);
		await admin.visitAdminPage( 'options-general.php' );
		await expect( heading( page, 'General' ) ).toBeVisible();
		const expectSamePage = await markPage( page );
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Users', exact: true } )
			.click();
		await expect( heading( page, 'Users' ) ).toBeVisible();
		await expect( page ).toHaveURL( /\/users\.php$/ );

		const open = async ( name ) => {
			await getApp( page )
				.getByRole( 'button', { name: 'Options', exact: true } )
				.click();
			await page.getByRole( 'menuitem', { name } ).click();
			return page.getByRole( 'dialog', { name } );
		};
		const help = await open( 'Help' );
		await expect(
			help.getByText( 'This screen lists all the existing users' )
		).toBeVisible();
		await help.getByRole( 'link', { name: 'Available Actions' } ).click();
		await expect(
			help.getByText( 'Hovering over a row in the users list' )
		).toBeVisible();
		await expect(
			help.getByText( 'This screen lists all the existing users' )
		).toBeHidden();
		await help.getByRole( 'button', { name: 'Close' } ).click();

		const options = await open( 'Screen Options' );
		await options.getByLabel( 'Option of users' ).fill( 'New value' );
		await options.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( options ).toBeHidden();
		await expect(
			page.locator( '#screen-options-wrap [name="e2e_option"]' )
		).toHaveValue( 'New value' );
		await expectSamePage();
	} );

	test( 'saves settings, with the ones of a plugin', async ( {
		page,
		admin,
		muPlugin,
		requestUtils,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_settings',
			`add_action( 'admin_init', function () {
				register_setting( 'reading', 'e2e_teaser', 'sanitize_text_field' );
				add_settings_section( 'e2e', 'Paywall', function () {
					echo '<p>What visitors see without a subscription.</p>';
				}, 'reading' );
				add_settings_field( 'e2e_teaser', 'Teaser', function () {
					printf( '<input type="text" id="e2e_teaser" name="e2e_teaser" value="%s">', esc_attr( get_option( 'e2e_teaser' ) ) );
				}, 'reading', 'e2e', array( 'label_for' => 'e2e_teaser' ) );
			} );`
		);
		// Without a page, there is no choice of the homepage.
		await requestUtils.createPage( { title: 'Home', status: 'publish' } );
		const { posts_per_page: old } = await requestUtils.getSiteSettings();
		try {
			await admin.visitAdminPage( 'options-reading.php' );
			const app = getApp( page );
			await expect( heading( page, 'Reading' ) ).toBeVisible();
			const expectSamePage = await markPage( page );
			const save = app.locator( '[data-admin-app-save]' );
			await expect( save ).toHaveAccessibleName( 'Save' );
			await expect( save ).toBeDisabled();

			await expect( app.getByLabel( 'Posts page' ) ).toBeHidden();
			await app.getByLabel( 'A static page' ).click();
			await expect( app.getByLabel( 'Posts page' ) ).toBeVisible();
			await app.getByLabel( 'Your latest posts' ).click();

			await app.getByLabel( 'Blog pages show at most' ).fill( '7' );
			const paywall = app.getByRole( 'region', { name: 'Paywall' } );
			await expect( paywall ).toContainText( 'without a subscription' );
			await paywall.getByLabel( 'Teaser' ).fill( 'Read on' );
			await expect( app ).toContainText( 'You have unsaved changes.' );
			await save.focus();
			await page.keyboard.press( 'Enter' );
			await expect( status( page, 'Settings saved.' ) ).toHaveCount( 1 );
			await expect( save ).toHaveAccessibleName( 'Saved' );
			await expect( save ).toBeDisabled();
			await expect( save ).toBeFocused();
			await expect( paywall.getByLabel( 'Teaser' ) ).toHaveValue(
				'Read on'
			);
			expect(
				( await requestUtils.getSiteSettings() ).posts_per_page
			).toBe( 7 );
			await expectSamePage();
		} finally {
			await requestUtils.updateSiteSettings( { posts_per_page: old } );
		}
	} );

	test( 'explains the permalinks, and sees what a script changes', async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage( 'options-permalink.php' );
		const app = getApp( page );
		const save = app.getByRole( 'button', { name: 'Save', exact: true } );
		await expect( save ).toBeDisabled();
		await expect(
			app.getByLabel( 'Day and name' )
		).toHaveAccessibleDescription( /\/\d{4}\/\d\d\/\d\d\/sample-post\// );

		const tag = app.locator( 'button', { hasText: '%category%' } );
		await app.getByLabel( 'Plain' ).check();
		await expect( tag ).toBeHidden();
		await app.getByRole( 'radio', { name: 'Custom structure' } ).check();
		await app
			.getByRole( 'textbox', { name: 'Custom structure' } )
			.fill( '/%postname%/' );
		// It changes the field without an event.
		await tag.click();
		await expect( save ).toBeEnabled();
	} );

	test( 'saves the page with the privacy policy', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const title = `Policy ${ randomUUID() }`;
		const { id } = await requestUtils.createPage( {
			title,
			status: 'publish',
		} );
		await admin.visitAdminPage( 'options-privacy.php' );
		const app = getApp( page );
		const expectSamePage = await markPage( page );
		await expect( app.locator( 'section h2' ) ).toHaveText( [
			'Privacy policy page',
		] );
		await expect(
			app.getByRole( 'button', {
				name: 'Create a privacy policy page',
			} )
		).toBeEnabled();
		const save = app.locator( '[data-admin-app-save]' );
		await expect( save ).toBeDisabled();
		await app.getByLabel( 'Use this page' ).selectOption( String( id ) );
		await save.click();
		await expect( save ).toHaveAccessibleName( 'Saved' );
		await expect( app.getByLabel( 'Use this page' ) ).toHaveValue(
			String( id )
		);
		await expect(
			app.getByRole( 'link', { name: 'view' } )
		).toHaveAttribute( 'href', /./ );
		await expectSamePage();
	} );

	test( 'shows the classic screen when a plugin breaks the app', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_fails',
			`add_filter( 'admin_app_form_layout', function () {
				throw new Error( 'A plugin fails.' );
			} );`
		);
		await admin.visitAdminPage( 'edit-comments.php' );
		await expect( page.locator( '.wp-list-table' ) ).toBeVisible();
		await expect( page.locator( '#replyrow' ) ).toHaveCount( 1 );
		await expect( getApp( page ) ).toHaveCount( 0 );
	} );

	test( 'remembers the choice of the classic screen', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'users.php' );
		await getApp( page )
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		await page
			.getByRole( 'menuitem', { name: 'Switch to the classic screen' } )
			.click();
		await expect( page.locator( '.wp-list-table' ) ).toBeVisible();

		await admin.visitAdminPage( 'users.php' );
		await expect( page.locator( '.wp-list-table' ) ).toBeVisible();
		await page
			.getByRole( 'link', { name: 'Switch to the new screen' } )
			.click();
		await expect( heading( page, 'Users' ) ).toBeVisible();
	} );
} );
