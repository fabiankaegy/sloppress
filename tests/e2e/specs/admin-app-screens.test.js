/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

const ASSETS = join( __dirname, '../assets' );

const getApp = ( page ) => page.locator( '#admin-app-wp-admin-app' );

/**
 * Finds the main heading of a screen in the app.
 *
 * @param {Object} page The page.
 * @param {string} name The text of the heading.
 * @return {Object} The locator.
 */
const heading = ( page, name ) =>
	getApp( page ).getByRole( 'heading', { level: 1, name, exact: true } );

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
	await page.getByRole( 'menuitem', { name, exact: true } ).click();
};

/**
 * Marks the page, to notice when it loads again.
 *
 * @param {Object} page The page.
 * @return {Promise<Function>} Checks that it is still the same page.
 */
const markPage = async ( page ) => {
	await page.evaluate( () => ( window.isSameDocument = true ) );
	return async () =>
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Screens in the admin app', () => {
	// Another test may have chosen the classic list, which WordPress remembers
	// in a cookie.
	test.beforeEach( async ( { page } ) => {
		await page.request.get( '/wp-admin/edit.php?posts_list=app' );
	} );

	test( 'runs the script file of a plugin again when a form answers', async ( {
		page,
		admin,
		muPlugin,
	} ) => {
		const name = 'e2e_admin_app_script_file';
		await page
			.context()
			.addCookies( [
				{ name, value: '1', url: test.info().project.use.baseURL },
			] );
		await muPlugin.write(
			`${ name }.php`,
			`<?php
			if ( isset( $_COOKIE['${ name }'] ) ) {
				add_action( 'init', function () {
					if ( isset( $_GET['${ name }'] ) ) {
						header( 'Content-Type: text/javascript' );
						exit( 'document.getElementById( "e2e-team" ).textContent = "Pick a team";' );
					}
				} );
				add_action( 'admin_enqueue_scripts', function ( $hook_suffix ) {
					if ( 'user-new.php' === $hook_suffix ) {
						wp_enqueue_script( '${ name }', home_url( '/?${ name }=1' ), array(), null, true );
					}
				} );
				add_action( 'user_new_form', function () {
					echo '<table class="form-table"><tr><th>Team</th><td><span id="e2e-team"></span> <input type="text" name="team"></td></tr></table>';
				} );
			}`
		);
		await admin.visitAdminPage( 'user-new.php' );
		const app = getApp( page );
		await expect( app.locator( '#e2e-team' ) ).toHaveText( 'Pick a team' );

		await app.getByLabel( 'Username' ).fill( 'admin' );
		await app.getByRole( 'textbox', { name: 'Email' } ).fill( 'someone@example.org' );
		await app.getByRole( 'button', { name: 'Add User' } ).click();
		await expect( app ).toContainText( 'This username is already' );
		await expect( app.getByRole( 'textbox', { name: 'Email' } ) ).toHaveValue(
			'someone@example.org'
		);
		await expect( app.locator( '#e2e-team' ) ).toHaveText( 'Pick a team' );
	} );

	test( 'adds, edits and deletes a category without a page load', async ( {
		admin,
		page,
	} ) => {
		const name = `Category ${ randomUUID() }`;
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		await expect( heading( page, 'Categories' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		await getApp( page )
			.getByRole( 'button', { name: 'Add Category' } )
			.click();
		const dialog = page.getByRole( 'dialog', { name: 'Add Category' } );
		await dialog.getByLabel( 'Name' ).fill( name );
		await dialog.getByRole( 'button', { name: 'Add Category' } ).click();
		await expect( getApp( page ) ).toContainText( 'Category added.' );
		await expect( dialog ).toBeHidden();

		// The same name again is an error, and the form stays.
		await getApp( page )
			.getByRole( 'button', { name: 'Add Category' } )
			.click();
		await dialog.getByLabel( 'Name' ).fill( name );
		await dialog.getByRole( 'button', { name: 'Add Category' } ).click();
		await expect( dialog ).toContainText(
			'A term with the name provided already exists'
		);
		await expect( dialog.getByLabel( 'Name' ) ).toHaveValue( name );
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();

		await getApp( page ).getByRole( 'link', { name } ).click();
		await expect( heading( page, 'Edit Category' ) ).toBeVisible();
		const save = getApp( page ).getByRole( 'button', { name: 'Update' } );
		await expect( save ).toBeDisabled();
		await getApp( page )
			.getByLabel( 'Description' )
			.fill( 'About this category' );
		await save.click();
		await expect( getApp( page ) ).toContainText( 'Category updated.' );

		await page
			.getByRole( 'navigation', { name: 'Main menu' } )
			.getByRole( 'link', { name: 'Categories' } )
			.click();
		await expect( row( page, name ) ).toContainText(
			'About this category'
		);
		await runAction( page, name, 'Delete…' );
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Delete' } )
			.click();
		await expect( getApp( page ) ).toContainText( 'Category deleted.' );
		await expect( row( page, name ) ).toHaveCount( 0 );
		await expectSamePage();
	} );

	test( 'moves between the terms of a taxonomy next to their form', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const run = randomUUID().slice( 0, 8 );
		const [ first ] = await Promise.all(
			[ `${ run } A`, `${ run } B` ].map( ( name ) =>
				requestUtils.rest( {
					method: 'POST',
					path: '/wp/v2/tags',
					data: { name },
				} )
			)
		);
		await admin.visitAdminPage(
			'term.php',
			`taxonomy=post_tag&tag_ID=${ first.id }`
		);
		const expectSamePage = await markPage( page );
		const list = page.getByRole( 'navigation', { name: 'Tags' } );
		await list.getByRole( 'searchbox' ).fill( run );
		await expect( list.getByText( '0 items' ) ).toHaveCount( 2 );
		const open = ( name ) =>
			list.getByRole( 'button', { name: `${ run } ${ name }` } ).click();

		// The list follows a new name.
		const field = getApp( page ).getByLabel( /^Name/ );
		await field.fill( `${ run } C` );
		await getApp( page ).getByRole( 'button', { name: 'Update' } ).click();
		await expect( getApp( page ) ).toContainText( 'Tag updated.' );
		await expect( list ).toContainText( `${ run } C` );

		await open( 'B' );
		await expect( field ).toHaveValue( `${ run } B` );

		// Changes do not get lost without a question.
		await field.fill( 'Something else' );
		page.once( 'dialog', ( question ) => question.dismiss() );
		await open( 'C' );
		await expect( field ).toHaveValue( 'Something else' );
		page.once( 'dialog', ( question ) => question.accept() );
		await open( 'C' );
		await expect( field ).toHaveValue( `${ run } C` );
		await expectSamePage();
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

		await runAction( page, username, 'Change role…' );
		const dialog = page.getByRole( 'dialog', { name: 'Change role' } );
		await dialog.getByRole( 'combobox', { name: 'New role' } ).click();
		await page.getByRole( 'option', { name: 'Editor' } ).click();
		await dialog.getByRole( 'button', { name: 'Change role' } ).click();
		await expect( getApp( page ) ).toContainText( 'Changed roles.' );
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
		const expectSamePage = await markPage( page );
		await getApp( page ).getByRole( 'link', { name: 'Add User' } ).click();
		await expect( heading( page, 'Add User' ) ).toBeVisible();

		await getApp( page ).getByLabel( 'Username' ).fill( username );
		await getApp( page )
			.getByLabel( 'Email', { exact: false } )
			.first()
			.fill( `${ username }@example.org` );
		// WordPress suggests one.
		const password = await page.locator( '#pass1' ).inputValue();
		expect( password.length ).toBeGreaterThan( 12 );
		await getApp( page )
			.getByRole( 'button', { name: 'Add User', exact: true } )
			.click();
		await expect( getApp( page ) ).toContainText( 'New user created.' );
		await expect( row( page, username ) ).toBeVisible();
		await expectSamePage();

		await signIn( loggedOutPage, username, password );
		await expect( heading( loggedOutPage, 'Profile' ) ).toBeVisible();
	} );

	test( 'creates and revokes an application password', async ( {
		loggedOutPage,
		userFactory,
	} ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'subscriber' ],
		} );
		await signIn( loggedOutPage, username, password );
		const app = getApp( loggedOutPage );
		await app.getByLabel( 'New Application Password Name' ).fill( 'Phone' );
		await app
			.getByRole( 'button', { name: 'Add Application Password' } )
			.click();
		await expect( app.getByRole( 'alert' ) ).toContainText(
			'Your new password for Phone is:'
		);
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

		await runAction( page, text, 'Reply…' );
		const dialog = page.getByRole( 'dialog', { name: 'Reply to Reader' } );
		await dialog.getByLabel( 'Your reply' ).fill( `Re: ${ post.id }` );
		await dialog.getByRole( 'button', { name: 'Reply' } ).click();
		await expect( row( page, `Re: ${ post.id }` ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'shows and saves the fields that a plugin adds to a user', async ( {
		page,
		admin,
		muPlugin,
	} ) => {
		const name = 'e2e_admin_app_profile';
		await page
			.context()
			.addCookies( [
				{ name, value: '1', url: test.info().project.use.baseURL },
			] );
		await muPlugin.write(
			`${ name }.php`,
			`<?php
			if ( ! isset( $_COOKIE['${ name }'] ) ) {
				return;
			}
			add_action( 'show_user_profile', function ( $user ) {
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
		await admin.visitAdminPage( 'users.php' );
		const expectSamePage = await markPage( page );
		await page
			.getByRole( 'navigation', { name: 'Main menu' } )
			.getByRole( 'link', { name: 'Profile', exact: true } )
			.click();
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
			.getByRole( 'button', { name: 'Update Profile' } )
			.click();
		await expect( getApp( page ) ).toContainText( 'Profile updated.' );
		await expect( desk ).toHaveValue( `${ value }, Politics` );
		await expectSamePage();
	} );

	test( 'opens from the list of posts, and goes back', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		await page.locator( '#menu-comments > a' ).click();
		await expect( heading( page, 'Comments' ) ).toBeVisible();
		await page.goBack();
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'leads from every screen to the lists of posts, and back', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
		userFactory,
	} ) => {
		// About three seconds for each screen.
		test.setTimeout( 300_000 );
		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'Post' ),
			status: 'publish',
		} );
		await postFactory.createPage( {
			// The list is in alphabetical order.
			title: postFactory.uniqueTitle( '0 Page' ),
			status: 'publish',
		} );
		const comment = await requestUtils.createComment( {
			post: post.id,
			content: 'From every screen',
		} );
		const { user } = await userFactory.create( {
			roles: [ 'author' ],
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/posts/${ post.id }`,
			data: { content: 'Changed' },
		} );
		const [ revision ] = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }/revisions`,
		} );
		const media = await requestUtils.uploadMedia(
			join( ASSETS, 'test-image.jpg' )
		);
		// These need to know what to show.
		const queries = {
			'/comment.php': `action=editcomment&c=${ comment.id }`,
			'/post.php': `post=${ media.id }&action=edit`,
			'/revision.php': `revision=${ revision.id }`,
			'/term.php': 'taxonomy=category&tag_ID=1',
			'/user-edit.php': `user_id=${ user.id }`,
		};

		// The file editors have a warning that shows until the user closes it.
		await page.addLocatorHandler(
			page.getByRole( 'button', { name: 'I understand' } ),
			( button ) => button.click()
		);

		await admin.visitAdminPage( 'edit.php' );
		const files = await page.evaluate( () =>
			Object.keys(
				JSON.parse(
					document.getElementById(
						'wp-script-module-data-@wordpress/boot'
					).textContent
				).adminApp.files
			)
		);
		expect( files.length ).toBeGreaterThan( 5 );

		// WordPress only has links when a plugin turns them on.
		for ( const file of files.filter(
			( name ) => ! name.startsWith( '/link' )
		) ) {
			await test.step( file, async () => {
				await admin.visitAdminPage( file.slice( 1 ), queries[ file ] );
				const title = getApp( page ).getByRole( 'heading', {
					level: 1,
				} );
				await expect( title ).toBeVisible();
				const name = await title.textContent();

				for ( const [ menu, list ] of [
					[ '#menu-posts', 'Posts' ],
					[ '#menu-pages', 'Pages' ],
				] ) {
					const expectSamePage = await markPage( page );
					await page.locator( `${ menu } > a` ).click();
					await expect( heading( page, list ) ).toBeVisible();
					await expect(
						getApp( page )
							.getByRole( 'row' )
							.getByRole( 'button', {
								name: 'Actions',
								exact: true,
							} )
							.first()
					).toBeVisible();
					await expectSamePage();
					await page.goBack();
					await expect( heading( page, name ) ).toBeVisible();
				}
			} );
		}
	} );

	test( 'saves settings, with the ones of a plugin', async ( {
		page,
		admin,
		muPlugin,
		requestUtils,
	} ) => {
		const name = 'e2e_admin_app_settings';
		await page
			.context()
			.addCookies( [
				{ name, value: '1', url: test.info().project.use.baseURL },
			] );
		await muPlugin.write(
			`${ name }.php`,
			`<?php
			if ( ! isset( $_COOKIE['${ name }'] ) ) {
				return;
			}
			add_action( 'admin_init', function () {
				register_setting( 'reading', 'e2e_teaser', 'sanitize_text_field' );
				add_settings_section( 'e2e', 'Paywall', function () {
					echo '<p>What visitors see without a subscription.</p>';
				}, 'reading' );
				add_settings_field( 'e2e_teaser', 'Teaser', function () {
					printf( '<input type="text" id="e2e_teaser" name="e2e_teaser" value="%s">', esc_attr( get_option( 'e2e_teaser' ) ) );
				}, 'reading', 'e2e', array( 'label_for' => 'e2e_teaser' ) );
			} );`
		);
		// The settings only offer a static page when there is one.
		await requestUtils.createPage( { title: 'Front', status: 'publish' } );
		const { posts_per_page: old } = await requestUtils.getSiteSettings();
		try {
			await admin.visitAdminPage( 'options-general.php' );
			const app = getApp( page );
			await expect( heading( page, 'General Settings' ) ).toBeVisible();
			const expectSamePage = await markPage( page );
			await page
				.getByRole( 'navigation', { name: 'Main menu' } )
				.getByRole( 'link', { name: 'Reading' } )
				.click();
			await expect( heading( page, 'Reading Settings' ) ).toBeVisible();
			const save = app.getByRole( 'button', { name: 'Save Changes' } );
			await expect( save ).toBeDisabled();

			await expect( app.getByLabel( 'Posts page' ) ).toBeHidden();
			await app.getByLabel( 'A static page' ).click();
			await expect( app.getByLabel( 'Posts page' ) ).toBeVisible();
			await app.getByLabel( 'Your latest posts' ).click();

			await app.getByLabel( 'Blog pages show at most' ).fill( '7' );
			const paywall = app.getByRole( 'region', { name: 'Paywall' } );
			await expect( paywall ).toContainText( 'without a subscription' );
			await paywall.getByLabel( 'Teaser' ).fill( 'Read on' );
			await save.click();
			await expect( app ).toContainText( 'Settings saved.' );
			await expect( save ).toBeDisabled();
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

	test( 'turns plugins on and off, and lets one ask first', async ( {
		page,
		admin,
		muPlugin,
		requestUtils,
	} ) => {
		const name = 'e2e_admin_app_plugins';
		await page
			.context()
			.addCookies( [
				{ name, value: '1', url: test.info().project.use.baseURL },
			] );
		// Like the plugins that ask why. Hello Dolly prints a line when it is on.
		await muPlugin.write(
			`${ name }.php`,
			`<?php
			add_action( 'admin_footer-plugins.php', function () {
				if ( isset( $_COOKIE['${ name }'] ) && function_exists( 'hello_dolly' ) ) {
					?>
					<script>
						jQuery( 'tr[data-slug="hello-dolly"] .deactivate a' ).on( 'click', function ( event ) {
							if ( ! window.e2eAsked ) {
								event.preventDefault();
								window.e2eAsked = true;
							}
						} );
					</script>
					<?php
				}
			} );`
		);
		await requestUtils.deactivatePlugin( 'hello-dolly' );
		await admin.visitAdminPage( 'plugins.php' );
		const app = getApp( page );
		const toggle = app.getByRole( 'switch', {
			name: 'Hello Dolly is active',
		} );
		await expect( toggle ).not.toBeChecked();
		const expectSamePage = await markPage( page );

		await toggle.click();
		await expect( app ).toContainText( 'Plugin activated.' );
		await expect( toggle ).toBeChecked();

		await toggle.click();
		await expect
			.poll( () => page.evaluate( () => window.e2eAsked ) )
			.toBe( true );
		await expect( toggle ).toBeEnabled();
		await expect( toggle ).toBeChecked();

		await toggle.click();
		await expect( toggle ).not.toBeChecked();
		await expectSamePage();
	} );

	test( 'shows, activates and searches themes', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
		await admin.visitAdminPage( 'themes.php' );
		const app = getApp( page );
		await expect( heading( page, 'Themes' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		await app.getByRole( 'searchbox' ).fill( 'Twenty Twenty-Two' );
		await app.getByText( 'Twenty Twenty-Two', { exact: true } ).click();
		await expect( page ).toHaveURL( /theme=twentytwentytwo/ );
		const dialog = page.getByRole( 'dialog', {
			name: 'Twenty Twenty-Two',
		} );
		await dialog.getByRole( 'button', { name: 'Activate' } ).click();
		await expect( dialog ).toBeHidden();
		await expect( app ).toContainText( 'New theme activated.' );
		await expectSamePage();
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test( 'keeps the scripts of the file editor', async ( { page, admin } ) => {
		await admin.visitAdminPage(
			'plugin-editor.php',
			'plugin=hello.php&file=hello.php'
		);
		const app = getApp( page );
		// WordPress only warns a user once.
		await page.addLocatorHandler(
			page.getByRole( 'button', { name: 'I understand' } ),
			( button ) => button.click()
		);
		await expect( app.locator( '.CodeMirror' ) ).toBeVisible();
		await app.getByRole( 'button', { name: 'Update File' } ).click();
		await expect( app.locator( '.editor-notices' ) ).toContainText(
			'File edited successfully.'
		);
	} );

	test( 'opens the tools, and downloads an export', async ( {
		page,
		admin,
		postFactory,
	} ) => {
		// WordPress prints a warning in the export of a site without any posts.
		await postFactory.create( { title: 'App export', status: 'publish' } );
		await admin.visitAdminPage( 'tools.php' );
		const app = getApp( page );
		await expect( app ).toContainText( 'Categories and Tags Converter' );
		const expectSamePage = await markPage( page );

		await app
			.getByRole( 'link', { name: 'Open Export', exact: true } )
			.click();
		await expect( heading( page, 'Export' ) ).toBeVisible();
		await expect( app.locator( '#post-filters' ) ).toBeHidden();
		await app.getByLabel( 'Posts', { exact: true } ).check();
		await expect( app.locator( '#post-filters' ) ).toBeVisible();
		const download = page.waitForEvent( 'download' );
		await app
			.getByRole( 'button', { name: 'Download Export File' } )
			.click();
		expect( ( await download ).suggestedFilename() ).toMatch( /\.xml$/ );

		await page
			.getByRole( 'navigation', { name: 'Main menu' } )
			.getByRole( 'link', { name: /^Site Health/ } )
			.click();
		const passed = app.getByRole( 'button', { name: 'Passed tests' } );
		await passed.click();
		await expect(
			app.locator( '#health-check-issues-good' )
		).toBeVisible();
		await expectSamePage();
	} );

	test( 'keeps the widgets of the dashboard as the user puts them', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		const expectSamePage = await markPage( page );
		await page.locator( '#menu-dashboard > a' ).click();
		await expect( heading( page, 'Dashboard' ) ).toBeVisible();

		const app = getApp( page );
		const glance = app.locator( '#dashboard_right_now' );
		const toggle = async () => {
			const response = page.waitForResponse( /admin-ajax\.php/ );
			await glance.hover();
			await glance
				.getByRole( 'button', { name: 'Show or hide panel' } )
				.click();
			await response;
		};
		await expect( glance.locator( '.inside' ) ).toBeVisible();
		await toggle();
		await expect( glance.locator( '.inside' ) ).toBeHidden();

		await app
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Screen options' } ).click();
		const option = page.getByRole( 'dialog' ).getByLabel( 'Activity' );
		await option.uncheck();
		await expect( app.locator( '#dashboard_activity' ) ).toBeHidden();
		await option.check();
		await expect( app.locator( '#dashboard_activity' ) ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expectSamePage();

		// The URL without a file is the dashboard as well.
		await page.goto( '/wp-admin/' );
		await expect( heading( page, 'Dashboard' ) ).toBeVisible();
		await expect( glance.locator( '.inside' ) ).toBeHidden();
		await toggle();
		await expect( glance.locator( '.inside' ) ).toBeVisible();
	} );

	test( 'saves a menu, and asks before changes to it get lost', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const name = `Menu ${ randomUUID() }`;
		await requestUtils.activateTheme( 'twentytwentyone' );
		await admin.visitAdminPage( 'nav-menus.php', 'action=edit&menu=0' );
		await expect( heading( page, 'Menus' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		const app = getApp( page );
		await app.getByLabel( 'Menu Name' ).fill( name );
		await app.getByRole( 'button', { name: 'Create Menu' } ).click();
		await expect(
			app.getByRole( 'button', { name: 'Save Menu' } )
		).toBeVisible();

		await app.getByRole( 'button', { name: 'Custom Links' } ).click();
		await app.getByLabel( 'URL' ).fill( 'https://example.org/' );
		await app.getByLabel( 'Link Text' ).fill( 'Harbour' );
		await app
			.locator( '#add-custom-links' )
			.getByRole( 'button', { name: 'Add to Menu' } )
			.click();
		const item = app.locator( '#menu-to-edit .menu-item-title' );
		await expect( item ).toHaveText( 'Harbour' );

		page.once( 'dialog', ( dialog ) => dialog.dismiss() );
		await page.locator( '#menu-posts > a' ).click();
		await expect( item ).toBeVisible();
		await expect( page.locator( '#menu-appearance' ) ).toHaveClass(
			/wp-has-current-submenu/
		);

		await app.getByRole( 'button', { name: 'Save Menu' } ).click();
		await expect( app ).toContainText( `${ name } has been updated.` );
		await expect( item ).toHaveText( 'Harbour' );
		await page.locator( '#menu-posts > a' ).click();
		await expect( heading( page, 'Posts' ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'compares the revisions of a post', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			title: 'Opening hours',
			content: 'Open until five.',
			status: 'publish',
		} );
		for ( const content of [ 'Open until six.', 'Open until seven.' ] ) {
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/posts/${ post.id }`,
				data: { content },
			} );
		}
		const [ { id } ] = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }/revisions`,
		} );

		await admin.visitAdminPage( 'revision.php', `revision=${ id }` );
		await expect(
			heading( page, 'Compare Revisions of “Opening hours”' )
		).toBeVisible();
		const app = getApp( page );
		await expect(
			app.getByRole( 'cell', { name: 'Added: Open until seven.' } )
		).toBeVisible();
		await app.getByRole( 'button', { name: 'Previous' } ).click();
		await expect(
			app.getByRole( 'cell', { name: 'Added: Open until six.' } )
		).toBeVisible();
	} );

	test( 'shows what is new, and who made it', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'about.php' );
		const expectSamePage = await markPage( page );
		const app = getApp( page );
		await app.getByRole( 'link', { name: 'Freedoms' } ).click();
		await expect( heading( page, 'The Four Freedoms' ) ).toBeVisible();
		await expect(
			app.getByRole( 'heading', { name: 'The 1st Freedom' } )
		).toBeVisible();
		await expectSamePage();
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

	test( 'uploads, describes and deletes media files', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const name = `app-media-${ randomUUID() }`;
		await admin.visitAdminPage( 'upload.php', `s=${ name }` );
		const app = getApp( page );
		await expect( heading( page, 'Media Library' ) ).toBeVisible();
		const expectSamePage = await markPage( page );

		const chooser = page.waitForEvent( 'filechooser' );
		await app.getByRole( 'button', { name: 'Upload files' } ).click();
		await (
			await chooser
		).setFiles( [
			{
				name: `${ name }.jpg`,
				mimeType: 'image/jpeg',
				buffer: await readFile( join( ASSETS, 'test-image.jpg' ) ),
			},
			{
				name: `${ name }-sound.wav`,
				mimeType: 'audio/wav',
				buffer: await readFile( join( ASSETS, 'test-audio.wav' ) ),
			},
		] );
		await expect( app ).toContainText( '2 files uploaded.' );
		const files = app.locator( '.dataviews-view-grid__card' );
		await expect( files ).toHaveCount( 2 );

		// The details save by themselves.
		await app.getByRole( 'link', { name, exact: true } ).click();
		const details = app.getByRole( 'region', { name, exact: true } );
		await details.getByLabel( 'Alt text' ).fill( 'A red square' );
		await details.getByRole( 'button', { name: 'Close' } ).click();
		await expect( details ).toBeHidden();
		await expect
			.poll( async () => {
				const media = await requestUtils.rest( {
					path: '/wp/v2/media',
					params: { search: name, media_type: 'image' },
				} );
				return media[ 0 ].alt_text;
			} )
			.toBe( 'A red square' );

		await app.getByRole( 'button', { name: 'Add filter' } ).click();
		await page.getByRole( 'menuitem', { name: 'Type' } ).click();
		await page.getByLabel( 'Audio', { exact: true } ).click();
		await expect( page ).toHaveURL( /post_mime_type=audio/ );
		await expect( files ).toHaveCount( 1 );
		await page.keyboard.press( 'Escape' );

		await files.hover();
		await files.getByRole( 'button', { name: 'Actions' } ).click();
		await page
			.getByRole( 'menuitem', { name: 'Delete Permanently' } )
			.click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Delete Permanently' } )
			.click();
		await expect( app ).toContainText( 'Media file permanently deleted.' );
		await expect( files ).toHaveCount( 0 );
		await expectSamePage();
	} );

	test( 'opens a media file, with the meta boxes of plugins', async ( {
		admin,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		// The plugin only works in this browser, because other tests share the site.
		await page.context().addCookies( [
			{
				name: 'e2e_admin_app_media',
				value: '1',
				url: test.info().project.use.baseURL,
			},
		] );
		const php = await readFile(
			join( ASSETS, 'admin-app-media.php' ),
			'utf8'
		);
		await muPlugin.write(
			'admin-app-media.php',
			php.replace(
				'<?php',
				"<?php if ( ! isset( $_COOKIE['e2e_admin_app_media'] ) ) { return; }"
			)
		);
		const { id } = await requestUtils.uploadMedia(
			join( ASSETS, 'test-image.jpg' )
		);
		await admin.visitAdminPage( 'upload.php', `item=${ id }` );
		const app = getApp( page );
		const expectSamePage = await markPage( page );
		await app.getByRole( 'link', { name: 'Edit image' } ).click();
		await expect( page ).toHaveURL( new RegExp( `post=${ id }&` ) );
		await expect( heading( page, 'test-image' ) ).toBeVisible();

		await app.getByRole( 'tab', { name: 'More settings' } ).click();
		await app.getByLabel( 'Photographer' ).fill( 'Ada' );
		await app.getByLabel( 'License' ).fill( 'CC BY' );
		await app.getByRole( 'button', { name: 'Save settings' } ).click();
		await expect( app ).toContainText( 'Media file updated.' );
		await expect( app.getByLabel( 'Photographer' ) ).toHaveValue( 'Ada' );
		await expect( app.getByLabel( 'License' ) ).toHaveValue( 'CC BY' );

		await app.getByRole( 'link', { name: 'Media Library' } ).click();
		await expect( heading( page, 'Media Library' ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'uploads on the screen for it', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'media-new.php' );
		const app = getApp( page );
		await expect( heading( page, 'Upload Media' ) ).toBeVisible();
		const expectSamePage = await markPage( page );
		const chooser = page.waitForEvent( 'filechooser' );
		await app.getByRole( 'button', { name: 'Select Files' } ).click();
		await ( await chooser ).setFiles( join( ASSETS, 'test-image.jpg' ) );
		await app.getByRole( 'link', { name: 'Edit', exact: true } ).click();
		await expect( heading( page, 'test-image' ) ).toBeVisible();
		await expectSamePage();
	} );
} );
