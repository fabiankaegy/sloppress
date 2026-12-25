/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { markPage, waitForApp } from '../utils/admin-app';

const IMAGE = 'tests/e2e/assets/test-image.jpg';
const SOUND = 'tests/e2e/assets/test-audio.wav';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const heading = ( page, name ) =>
	getApp( page ).getByRole( 'heading', { level: 1, name, exact: true } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const getDetails = ( page ) =>
	getApp( page ).locator( '.admin-app__panel.is-details' );

const getFile = ( page, name ) =>
	page
		.locator( '.admin-app__list' )
		.getByRole( 'link', { name, exact: true } );

/**
 * Chooses files in the dialog that a button opens.
 *
 * @param {Object} page   The page.
 * @param {string} button The name of the button.
 * @param {*}      files  The files.
 */
const chooseFiles = async ( page, button, files ) => {
	const chooser = page.waitForEvent( 'filechooser' );
	await getApp( page ).getByRole( 'button', { name: button } ).click();
	await ( await chooser ).setFiles( files );
};

/**
 * Uploads an image with a name of its own.
 *
 * @param {Object} attachments The fixture for attachments.
 * @param {Object} requestUtils The fixture for requests.
 * @return {Promise<Object>} The ID and the title.
 */
const addImage = async ( attachments, requestUtils ) => {
	const { id } = await attachments.upload( IMAGE );
	const title = `Media ${ randomUUID() }`;
	await requestUtils.rest( {
		method: 'POST',
		path: `/wp/v2/media/${ id }`,
		data: { title },
	} );
	return { id, title };
};

test.use( { extraHTTPHeaders: {} } );

// WordPress remembers the layout for the user, and all tests have the same one.
test.describe(
	'Media in the admin app',
	{ lock: [ 'media-library-mode' ] },
	() => {
		test( 'uploads, describes and deletes files', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const name = `app-media-${ randomUUID() }`;
			await admin.visitAdminPage( 'upload.php', `mode=grid&s=${ name }` );
			await expect( heading( page, 'Media library' ) ).toBeVisible();
			const expectSamePage = await markPage( page );

			await chooseFiles( page, 'Add media', [
				{
					name: `${ name }.jpg`,
					mimeType: 'image/jpeg',
					buffer: await readFile( IMAGE ),
				},
				{
					name: `${ name }-sound.wav`,
					mimeType: 'audio/wav',
					buffer: await readFile( SOUND ),
				},
			] );
			await expect( snackbar( page, '2 files uploaded.' ) ).toBeVisible();
			const files = getApp( page ).locator(
				'.dataviews-view-grid__card'
			);
			await expect( files ).toHaveCount( 2 );

			// The details save by themselves.
			await getFile( page, name ).click();
			const details = getDetails( page );
			await details
				.getByLabel( 'Alternative text' )
				.fill( 'A field of flowers' );
			await expect( details ).toContainText( 'Saved' );
			const media = await requestUtils.rest( {
				path: '/wp/v2/media',
				params: { search: name, media_type: 'image' },
			} );
			expect( media[ 0 ].alt_text ).toBe( 'A field of flowers' );

			await getApp( page )
				.getByRole( 'button', { name: 'Type', exact: true } )
				.click();
			await page.getByRole( 'option', { name: 'Audio' } ).click();
			await expect( page ).toHaveURL( /post_mime_type.*audio/ );
			await expect( files ).toHaveCount( 1 );
			await page.keyboard.press( 'Escape' );

			await getFile( page, `${ name }-sound` ).click();
			await details
				.getByRole( 'button', { name: 'Delete permanently' } )
				.click();
			await page
				.getByRole( 'dialog' )
				.getByRole( 'button', { name: 'Delete' } )
				.click();
			await expect( files ).toHaveCount( 0 );
			await expect( details ).toBeHidden();
			await expect(
				snackbar( page, 'Media file permanently deleted.' )
			).toBeVisible();
			await expectSamePage();
		} );

		test( 'filters by date, also on another page', async ( {
			admin,
			attachments,
			muPlugin,
			page,
			requestUtils,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_media_page',
				`add_filter( 'upload_per_page', fn() => 1 );`
			);
			// A library with fewer files has no filters.
			for ( let count = 1; count < 10; count++ ) {
				await addImage( attachments, requestUtils );
			}
			const { title } = await addImage( attachments, requestUtils );
			await admin.visitAdminPage( 'upload.php', 'mode=grid&paged=2' );
			const app = getApp( page );
			const file = getFile( page, title );
			const files = app.locator( '.dataviews-view-grid__card' );
			await expect( files ).toHaveCount( 1 );
			await expect( file ).toBeHidden();
			const expectSamePage = await markPage( page );

			await app
				.getByRole( 'button', { name: 'Date', exact: true } )
				.click();
			await page.getByRole( 'option' ).first().click();
			await expect( page ).toHaveURL( /[?&]m=\d{6}/ );
			await expect( page ).not.toHaveURL( /paged/ );
			await expect( file ).toBeVisible();
			await expect( files ).toHaveCount( 1 );
			await expectSamePage();
		} );

		test( 'shows the details with the keyboard, next to the library or instead of it', async ( {
			admin,
			attachments,
			page,
			requestUtils,
		} ) => {
			const { title } = await addImage( attachments, requestUtils );
			await admin.visitAdminPage(
				'upload.php',
				`mode=grid&s=${ title }`
			);
			const app = getApp( page );
			const details = getDetails( page );
			const file = getFile( page, title );
			// Before React is there, the file is an ordinary link.
			await waitForApp( page );
			await file.focus();
			await page.keyboard.press( 'Enter' );
			await expect(
				details.getByRole( 'heading', { name: title } )
			).toBeVisible();
			await expect( file ).toBeFocused();
			await details.getByLabel( 'Caption' ).focus();
			await page.keyboard.press( 'Escape' );
			await expect( details ).toBeHidden();
			await expect( file ).toBeFocused();

			// Without a file they are empty, and only show when someone wants that.
			await page.reload();
			await expect( file ).toBeVisible();
			await expect( details ).toBeHidden();
			await app.getByRole( 'button', { name: 'Show details' } ).click();
			await expect( details ).toContainText( 'Click a file' );
			await page.reload();
			await expect( details ).toContainText( 'Click a file' );

			await page.setViewportSize( { width: 390, height: 844 } );
			await expect( details ).toBeHidden();
			await file.click();
			await expect( details ).toBeVisible();
			await expect( file ).toBeHidden();
			await expect( details ).toBeFocused();
			await details
				.getByRole( 'button', { name: 'Back', exact: true } )
				.click();
			await expect( file ).toBeVisible();
			await expect( details ).toBeHidden();
		} );

		test( 'opens a file, with the fields and the meta boxes of plugins', async ( {
			admin,
			attachments,
			muPlugin,
			page,
			requestUtils,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_media_fields',
				`add_filter( 'attachment_fields_to_edit', function ( $fields, $post ) {
					$fields['photographer'] = array(
						'label' => 'Photographer',
						'value' => get_post_meta( $post->ID, 'photographer', true ),
					);
					return $fields;
				}, 10, 2 );
				add_filter( 'attachment_fields_to_save', function ( $post, $data ) {
					if ( isset( $data['photographer'] ) ) {
						update_post_meta( $post['ID'], 'photographer', sanitize_text_field( $data['photographer'] ) );
					}
					return $post;
				}, 10, 2 );
				add_action( 'add_meta_boxes_attachment', function () {
					add_meta_box( 'license', 'License', function ( $post ) {
						printf( '<label>Name of the license <input type="text" name="license" value="%s" /></label>', esc_attr( get_post_meta( $post->ID, 'license', true ) ) );
					} );
				} );
				add_action( 'edit_attachment', function ( $id ) {
					if ( isset( $_POST['license'] ) ) {
						update_post_meta( $id, 'license', sanitize_text_field( wp_unslash( $_POST['license'] ) ) );
					}
				} );`
			);
			const { id, title } = await addImage( attachments, requestUtils );
			await admin.visitAdminPage(
				'upload.php',
				`mode=grid&s=${ title }&item=${ id }`
			);
			const expectSamePage = await markPage( page );
			const details = getDetails( page );

			// In the library, a field saves when it changes.
			const isSaved = page.waitForResponse( ( response ) =>
				response
					.request()
					.postData()
					?.includes( 'save-attachment-compat' )
			);
			await details.getByLabel( 'Photographer' ).fill( 'Ada' );
			await page.keyboard.press( 'Tab' );
			await isSaved;

			await details
				.getByRole( 'link', { name: 'Edit', exact: true } )
				.click();
			await expect( heading( page, title ) ).toBeVisible();
			await expect( details.getByLabel( 'Photographer' ) ).toHaveValue(
				'Ada'
			);
			await expect(
				details.getByRole( 'heading', { name: 'License' } )
			).toBeVisible();

			const comments = details.getByLabel( 'Allow comments' );
			await expect( comments ).toBeChecked();
			await comments.click();
			await details.getByLabel( 'Caption' ).fill( 'Near the river' );
			await details.getByLabel( 'Name of the license' ).fill( 'CC BY' );
			await details.getByRole( 'button', { name: 'Save' } ).click();
			await expect(
				snackbar( page, 'Media file updated.' )
			).toBeVisible();
			await expect( comments ).not.toBeChecked();
			await expect( details.getByLabel( 'Caption' ) ).toHaveValue(
				'Near the river'
			);
			await expectSamePage();
			await page.reload();
			await expect( comments ).not.toBeChecked();
			await expect(
				details.getByLabel( 'Name of the license' )
			).toHaveValue( 'CC BY' );
		} );

		test( 'edits an image on top of the library, and goes back to it', async ( {
			admin,
			attachments,
			page,
			requestUtils,
		} ) => {
			const { id, title } = await addImage( attachments, requestUtils );
			await admin.visitAdminPage( 'upload.php', `mode=grid&s=${ title }` );
			const expectSamePage = await markPage( page );
			const details = getDetails( page );
			await getFile( page, title ).click();
			await expect( details ).toContainText( '640 × 480 px' );

			const editButton = details.getByRole( 'button', {
				name: 'Edit image',
			} );
			const editor = page.getByRole( 'dialog', { name: 'Edit image' } );
			await editButton.click();
			await expect( page ).toHaveURL(
				new RegExp( `item=${ id }&mode=edit` )
			);
			await editor.getByRole( 'button', { name: 'Rotate right' } ).click();
			await editor.getByRole( 'button', { name: 'Save image' } ).click();
			await expect( snackbar( page, 'Image saved.' ) ).toBeVisible();
			await expect( editor ).toHaveCount( 0 );
			await expect( details ).toContainText( '480 × 640 px' );
			await expect( page ).not.toHaveURL( /mode=/ );
			await expect( editButton ).toBeFocused();
			await expectSamePage();

			// The address of the classic grid.
			await admin.visitAdminPage( 'upload.php', `item=${ id }&mode=edit` );
			await editor
				.getByRole( 'button', { name: 'Restore original' } )
				.click();
			await page
				.getByRole( 'dialog', { name: 'Restore original' } )
				.getByRole( 'button', { name: 'Restore original' } )
				.click();
			await expect(
				snackbar( page, 'Original image restored.' )
			).toBeVisible();
			await expect( editor ).toHaveCount( 0 );
			await expect( details ).toContainText( '640 × 480 px' );

			// WordPress still remembers the grid.
			await admin.visitAdminPage( 'upload.php', `s=${ title }` );
			await expect(
				getApp( page ).locator( '.dataviews-view-grid__card' )
			).toHaveCount( 1 );
		} );

		test( 'changes an image, and keeps what is not saved yet', async ( {
			admin,
			attachments,
			page,
			requestUtils,
		} ) => {
			const { id, title } = await addImage( attachments, requestUtils );
			await admin.visitAdminPage(
				'post.php',
				`post=${ id }&action=edit&post_type=attachment`
			);
			const app = getApp( page );
			const details = getDetails( page );
			const expectSamePage = await markPage( page );
			await expect( heading( page, title ) ).toBeVisible();
			await expect( app ).toContainText( '640 × 480 px' );
			const update = details.getByRole( 'button', { name: 'Save' } );
			await expect( update ).toBeDisabled();
			await details.getByLabel( 'Caption' ).fill( 'Not saved' );
			await expect( update ).toBeEnabled();

			await app.getByRole( 'button', { name: 'Edit image' } ).click();
			await expect( page ).toHaveURL( /image-editor/ );
			await app.getByRole( 'button', { name: 'Rotate right' } ).click();
			await app.getByRole( 'button', { name: 'Save image' } ).click();
			await expect( snackbar( page, 'Image saved.' ) ).toBeVisible();
			await expect( app ).toContainText( '480 × 640 px' );

			await app
				.getByRole( 'button', { name: 'Options', exact: true } )
				.click();
			await page
				.getByRole( 'menuitem', { name: 'Restore original' } )
				.click();
			await page
				.getByRole( 'dialog' )
				.getByRole( 'button', { name: 'Restore original' } )
				.click();
			await expect(
				snackbar( page, 'Original image restored.' )
			).toBeVisible();
			await expect( app ).toContainText( '640 × 480 px' );
			await expect( details.getByLabel( 'Caption' ) ).toHaveValue(
				'Not saved'
			);

			// Asks before the caption is lost.
			const question = page.waitForEvent( 'dialog' );
			const click = app
				.getByRole( 'navigation', { name: 'Breadcrumbs' } )
				.getByRole( 'link', { name: 'Media library' } )
				.click();
			await ( await question ).accept();
			await click;
			await expect( heading( page, 'Media library' ) ).toBeVisible();
			await expectSamePage();
		} );

		test( 'has one button in the header on a phone, and the others in its menu', async ( {
			admin,
			attachments,
			page,
			requestUtils,
		} ) => {
			const { id } = await addImage( attachments, requestUtils );
			await admin.visitAdminPage(
				'post.php',
				`post=${ id }&action=edit&post_type=attachment`
			);
			const app = getApp( page );
			const edit = app.getByRole( 'button', { name: 'Edit image' } );
			const options = app.getByRole( 'button', {
				name: 'Options',
				exact: true,
			} );
			const editInMenu = page.getByRole( 'menuitem', {
				name: 'Edit image',
			} );
			await expect( edit ).toBeVisible();
			await options.click();
			await expect(
				page.getByRole( 'menu', { name: 'Options' } )
			).toBeVisible();
			await expect( editInMenu ).toHaveCount( 0 );
			await page.keyboard.press( 'Escape' );

			await page.setViewportSize( { width: 390, height: 844 } );
			await expect(
				app.getByRole( 'button', { name: 'Details' } )
			).toBeVisible();
			await expect( edit ).toBeHidden();
			await options.click();
			await editInMenu.click();
			await expect(
				app.getByRole( 'button', { name: 'Rotate right' } )
			).toBeVisible();
		} );

		test( 'has the columns and the actions of plugins, and attaches files', async ( {
			admin,
			attachments,
			muPlugin,
			page,
			postFactory,
			requestUtils,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_media_list',
				`add_filter( 'manage_media_columns', function ( $columns ) {
					return $columns + array( 'rights' => 'Rights' );
				} );
				add_action( 'manage_media_custom_column', function ( $column ) {
					echo 'rights' === $column ? 'All rights reserved' : '';
				} );
				add_filter( 'media_row_actions', function ( $actions, $post ) {
					$actions['credit'] = '<a href="upload.php?credited=' . $post->ID . '">Credit</a>';
					return $actions;
				}, 10, 2 );
				add_filter( 'bulk_actions-upload', function ( $actions ) {
					return $actions + array( 'e2e_archive' => 'Archive' );
				} );
				add_filter( 'handle_bulk_actions-upload', function ( $url, $action, $ids ) {
					return 'e2e_archive' === $action ? add_query_arg( 'archived', count( $ids ), $url ) : $url;
				}, 10, 3 );
				add_action( 'admin_notices', function () {
					if ( isset( $_GET['archived'] ) ) {
						printf( '<div class="notice notice-success"><p>%d file archived.</p></div>', (int) $_GET['archived'] );
					}
				} );`
			);
			const { title } = await addImage( attachments, requestUtils );
			const post = await postFactory.create( {
				title: `Parent ${ randomUUID() }`,
				status: 'publish',
			} );
			await admin.visitAdminPage(
				'upload.php',
				`mode=list&s=${ title }`
			);
			const app = getApp( page );
			const row = app.getByRole( 'row' ).filter( { hasText: title } );
			await expect( row ).toContainText( 'All rights reserved' );
			await expect( row ).toContainText( '(Unattached)' );
			const expectSamePage = await markPage( page );

			const openMenu = () =>
				row.getByRole( 'button', { name: 'Actions' } ).click();
			await openMenu();
			await expect(
				page.getByRole( 'menuitem', { name: 'Credit' } )
			).toBeVisible();
			await page
				.getByRole( 'menuitem', { name: 'Attach to a post' } )
				.click();
			const dialog = page.getByRole( 'dialog' );
			await dialog.getByLabel( 'Search posts' ).fill( post.title.raw );
			await dialog.getByRole( 'radio', { name: post.title.raw } ).click();
			await dialog
				.getByRole( 'button', { name: 'Attach', exact: true } )
				.click();
			await expect( row ).toContainText( post.title.raw );

			await openMenu();
			await page.getByRole( 'menuitem', { name: 'Detach' } ).click();
			await expect( row ).toContainText( '(Unattached)' );

			await expectSamePage();

			// The app does not know what this one does, so it loads the page.
			await row.getByRole( 'checkbox' ).click();
			await app
				.getByRole( 'button', { name: 'Archive', exact: true } )
				.click();
			await expect( page.getByText( '1 file archived.' ) ).toBeVisible();
		} );

		test( 'uploads on the screen for it', async ( {
			admin,
			attachments,
			page,
		} ) => {
			await admin.visitAdminPage( 'media-new.php' );
			await expect( heading( page, 'Upload media' ) ).toBeVisible();
			const app = getApp( page );
			const expectSamePage = await markPage( page );
			await chooseFiles( page, 'Select files', [
				{
					name: 'empty.jpg',
					mimeType: 'image/jpeg',
					buffer: Buffer.from( '' ),
				},
				{
					name: 'test-image.jpg',
					mimeType: 'image/jpeg',
					buffer: await readFile( IMAGE ),
				},
			] );
			await expect( app ).toContainText( '1 uploaded · 1 failed' );
			await expect( app.getByRole( 'alert' ) ).toContainText(
				'This file is empty.'
			);
			await app.getByRole( 'button', { name: 'Dismiss' } ).click();
			await expect( app.getByRole( 'alert' ) ).toHaveCount( 0 );

			await app
				.getByRole( 'link', { name: 'Edit', exact: true } )
				.click();
			await expect( heading( page, 'test-image' ) ).toBeVisible();
			attachments.track(
				Number( new URL( page.url() ).searchParams.get( 'post' ) )
			);
			await expectSamePage();
		} );

		test( 'shows what the app does not support on the classic screen', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage(
				'upload.php',
				'mode=list&admin_screen=classic'
			);
			await expect( page.locator( '.wp-list-table' ) ).toBeVisible();
			await page
				.getByRole( 'link', { name: 'Switch to the new screen' } )
				.click();
			await expect( heading( page, 'Media library' ) ).toBeVisible();
		} );
	}
);

test( 'has the files without JavaScript', async ( {
	attachments,
	browser,
	requestUtils,
} ) => {
	const { id, title } = await addImage( attachments, requestUtils );
	const { baseURL, storageState } = test.info().project.use;
	const context = await browser.newContext( {
		baseURL,
		javaScriptEnabled: false,
		storageState,
	} );
	const page = await context.newPage();
	const library = `/wp-admin/upload.php?s=${ title }`;
	const file = `/wp-admin/post.php?post=${ id }&action=edit&post_type=attachment`;
	try {
		await page.goto( library );
		await expect(
			page.locator( '.wp-list-table' ).getByText( title ).first()
		).toBeVisible();
		await page.goto( file );
		await expect( page.locator( '#title' ) ).toHaveValue( title );
	} finally {
		// WordPress remembers that the classic screens were open.
		for ( const url of [ library, file ] ) {
			await context.request.get( `${ url }&admin_screen=app` );
		}
		await context.close();
	}
} );
