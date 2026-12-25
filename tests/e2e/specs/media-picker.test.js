/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import {
	countUploadRequests,
	failMediaCreate,
	supportsDocumentIsolation,
} from '../utils/media-pipeline';

const IMAGE = join( __dirname, '../assets/test-image.jpg' );

const getDialog = ( page ) => page.locator( '.media-upload-modal' );
const getCards = ( page ) => getDialog( page ).getByRole( 'option' );

/**
 * Adds a block, and opens the media library from it.
 *
 * @param {Object} editor The editor.
 * @param {string} name   The name of the block.
 */
const openFrom = async ( editor, name ) => {
	await editor.insertBlock( { name } );
	await editor.canvas
		.getByRole( 'button', { name: 'Media Library' } )
		.click();
};

/**
 * Keeps the file that a block gets.
 *
 * @param {Object} page The page.
 */
const watchChosen = async ( page ) => {
	await page.evaluate( () => {
		const { createElement } = window.wp.element;
		window.wp.hooks.addFilter(
			'editor.MediaUpload',
			'test/chosen',
			( MediaUpload ) => ( props ) =>
				createElement( MediaUpload, {
					...props,
					onSelect: ( file ) => {
						window.chosen = file;
						props.onSelect( file );
					},
				} )
		);
	} );
};

const hasMediaFrames = ( page ) =>
	page.evaluate( () => typeof window.wp.media === 'function' );

/** Enqueues a script in the block editor. */
const getScriptPlugin = ( code ) => `
	add_action( 'enqueue_block_editor_assets', static function () {
		wp_register_script( 'media-test', false, array( 'wp-blocks' ), '1', true );
		wp_enqueue_script( 'media-test' );
		wp_add_inline_script( 'media-test', ${ JSON.stringify( code ) } );
	} );`;

test.describe( 'Choosing media', () => {
	let images;

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllMedia();
		images = [];
		for ( let index = 0; index < 3; index++ ) {
			images.push( await requestUtils.uploadMedia( IMAGE ) );
		}
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllMedia();
	} );

	test( 'inserts an image with a double click, and opens with it', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		expect( await hasMediaFrames( page ) ).toBe( false );
		await openFrom( editor, 'core/image' );
		// The newest one is the first.
		await getCards( page ).nth( 1 ).dblclick();
		await expect( getDialog( page ) ).toBeHidden();
		await expect
			.poll( editor.getBlocks )
			.toMatchObject( [ { attributes: { id: images[ 1 ].id } } ] );

		await page.getByRole( 'button', { name: 'Replace' } ).click();
		await page.getByRole( 'menuitem', { name: /Media Library/ } ).click();
		await expect( getCards( page ).nth( 1 ) ).toHaveAttribute(
			'aria-selected',
			'true'
		);
		await expect(
			getDialog( page ).getByRole( 'button', { name: 'Replace image' } )
		).toBeEnabled();
		await page.keyboard.press( 'Escape' );
		await expect( getDialog( page ) ).toBeHidden();
	} );

	test( 'inserts a gallery in the order of the clicks', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await openFrom( editor, 'core/gallery' );
		await getCards( page ).nth( 2 ).click();
		await getCards( page ).nth( 0 ).click();
		await expect( getCards( page ).nth( 2 ) ).toHaveAccessibleName(
			/1 of 2 selected/
		);
		await page.keyboard.press( 'Enter' );
		await expect( getDialog( page ) ).toBeHidden();
		await expect
			.poll( async () =>
				( await editor.getBlocks() )[ 0 ].innerBlocks.map(
					( { attributes } ) => attributes.id
				)
			)
			.toEqual( [ images[ 0 ].id, images[ 2 ].id ] );
	} );

	test( 'keeps an upload that fails, and saves its text when it works', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost();
		await openFrom( editor, 'core/image' );
		await failMediaCreate( page );
		const dialog = getDialog( page );
		await dialog
			.getByTestId( 'form-file-upload-input' )
			.setInputFiles( IMAGE );
		await expect( getCards( page ) ).toHaveCount( 4 );
		await expect(
			getCards( page ).first().getByText( 'Not uploaded' )
			// The browser makes the sizes first.
		).toBeVisible( { timeout: 30000 } );

		await page.unrouteAll();
		await dialog.getByRole( 'button', { name: 'Try again' } ).click();
		await dialog
			.getByRole( 'textbox', { name: 'Alternative text' } )
			.fill( 'A quiet harbour' );
		await dialog.getByRole( 'button', { name: 'Add image' } ).click();
		await expect( dialog ).toBeHidden( { timeout: 30000 } );
		const [ { attributes } ] = await editor.getBlocks();
		expect( attributes.alt ).toBe( 'A quiet harbour' );
		await expect
			.poll( () =>
				requestUtils
					.rest( { path: `/wp/v2/media/${ attributes.id }` } )
					.then( ( { alt_text: alt } ) => alt )
			)
			.toBe( 'A quiet harbour' );
	} );

	test( 'makes the sizes of an image in the browser', async ( {
		admin,
		browser,
		browserName,
		editor,
		page,
	} ) => {
		test.skip( ! supportsDocumentIsolation( browserName, browser ) );
		await admin.createNewPost();
		await openFrom( editor, 'core/image' );
		const counts = countUploadRequests( page );
		await getDialog( page )
			.getByTestId( 'form-file-upload-input' )
			.setInputFiles( IMAGE );
		await getDialog( page )
			.getByRole( 'button', { name: 'Add image' } )
			.click();
		// It waits until the browser has made all sizes.
		await expect( getDialog( page ) ).toBeHidden( { timeout: 30000 } );
		expect( counts.create ).toBe( 1 );
		expect( counts.sideload ).toBeGreaterThan( 0 );
		expect( counts.finalize ).toBe( 1 );
	} );

	test( 'gives blocks the same properties as wp.media()', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await watchChosen( page );
		const requests = [];
		page.on( 'request', ( request ) =>
			requests.push( request.postData() ?? '' )
		);
		await openFrom( editor, 'core/image' );
		await getCards( page ).first().dblclick();
		await page.waitForFunction( () => window.chosen );
		expect( requests.join() ).not.toContain( 'query-attachments' );
		const [ chosen, expected ] = await page.evaluate( async () => {
			const { chosen: file, wp } = window;
			await wp.loadMediaFrames();
			const { sizes, ...model } = await wp.media
				.attachment( file.id )
				.fetch();
			return [ file, { ...model, sizes } ];
		} );
		for ( const name of [
			'alt',
			'caption',
			'description',
			'filename',
			'filesizeInBytes',
			'height',
			'id',
			'link',
			'mime',
			'orientation',
			'subtype',
			'title',
			'type',
			'uploadedTo',
			'url',
			'width',
		] ) {
			expect( chosen[ name ], name ).toEqual( expected[ name ] );
		}
		expect( chosen.sizes ).toMatchObject( expected.sizes );
	} );

	test( 'gives blocks what a plugin adds to a file', async ( {
		admin,
		editor,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'media-color',
			`add_filter( 'wp_prepare_attachment_for_js', static function ( $file ) {
				$file['color'] = 'teal';
				return $file;
			} );`
		);
		await admin.createNewPost();
		await watchChosen( page );
		await openFrom( editor, 'core/image' );
		await getCards( page ).first().click();
		await getDialog( page )
			.getByRole( 'textbox', { name: 'Alternative text' } )
			.fill( 'A quiet harbour' );
		await getDialog( page )
			.getByRole( 'button', { name: 'Add image' } )
			.click();
		await expect
			.poll( () => page.evaluate( () => window.chosen ) )
			.toMatchObject( { alt: 'A quiet harbour', color: 'teal' } );
	} );

	test( 'loads wp.media() for a plugin that uses it', async ( {
		admin,
		editor,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'media-user',
			getScriptPlugin(
				'window.openOldMedia = () => window.wp.media( { title: "Old" } ).open();'
			)
		);
		await admin.createNewPost();
		expect( await hasMediaFrames( page ) ).toBe( true );
		await page.evaluate( () => {
			window.openOldMedia();
		} );
		await expect(
			page.getByRole( 'heading', { name: 'Old' } )
		).toBeVisible();
		await page.keyboard.press( 'Escape' );

		// Blocks have the new dialog all the same.
		await openFrom( editor, 'core/image' );
		await expect( getCards( page ) ).toHaveCount( 3 );
	} );

	test( 'leaves the dialog to a plugin that changes it', async ( {
		admin,
		editor,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'media-folders',
			getScriptPlugin( `document.addEventListener( 'DOMContentLoaded', () => {
				const Browser = wp.media.view.AttachmentsBrowser;
				wp.media.view.AttachmentsBrowser = Browser.extend( {
					createToolbar() {
						Browser.prototype.createToolbar.apply( this, arguments );
						const folder = document.createElement( 'p' );
						folder.textContent = 'Folder: Harbours';
						this.toolbar.el.prepend( folder );
					},
				} );
			} );` )
		);
		await admin.createNewPost();
		await openFrom( editor, 'core/image' );
		await expect( page.getByText( 'Folder: Harbours' ) ).toBeVisible();
		await expect( getDialog( page ) ).toBeHidden();
	} );

	test( 'loads wp.media() for the Classic block when it opens', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await editor.insertBlock( { name: 'core/freeform' } );
		expect( await hasMediaFrames( page ) ).toBe( false );
		await editor.canvas
			.getByRole( 'button', { name: 'Edit contents' } )
			.click();
		await page.waitForFunction( () => window.wp.media );
		await page.getByRole( 'button', { name: /Add Media/i } ).click();
		await page.getByRole( 'tab', { name: 'Media Library' } ).click();
		await page
			.locator( '.media-modal' )
			.getByRole( 'checkbox' )
			.first()
			.click();
		await page.getByRole( 'button', { name: 'Insert into post' } ).click();
		// The server makes the markup of the image.
		await expect(
			page
				.frameLocator( '.mce-edit-area iframe' )
				.locator( 'img[class*="wp-image-"]' )
		).toBeVisible();
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect
			.poll( editor.getEditedPostContent )
			.toMatch( /wp-image-\d+/ );
	} );
} );
