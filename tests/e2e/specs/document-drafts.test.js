/**
 * External dependencies
 */
import { cpSync, rmSync } from 'node:fs';
import path from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const TOOLS = path.join( __dirname, '../../../tools/slopfork' );
const PLUGINS = path.join(
	process.cwd(),
	process.env.LOCAL_DIR ?? 'src',
	'wp-content/plugins'
);
const FOLDERS = [ 'documents-demo', 'document-drafts' ];

// Only for the browser of these tests, so nobody activates the plugins.
const PLUGIN = `
	foreach ( array( '${ FOLDERS.join( "', '" ) }' ) as $name ) {
		require_once WP_PLUGIN_DIR . "/$name/$name.php";
	}
	add_action( 'init', function () {
		if ( isset( $_GET['e2e-connect'] ) ) {
			wp_connect_connector( 'documents-demo', $_GET['e2e-connect'] );
		}
	}, 100 );`;

test.use( { extraHTTPHeaders: {} } );

/*
 * The example of an import plugin in tools/slopfork/document-drafts/, with the documents of
 * tools/slopfork/documents-demo/.
 */
test.describe( 'The example plugin that makes drafts from documents', () => {
	test.beforeAll( () => {
		FOLDERS.forEach( ( name ) =>
			cpSync( path.join( TOOLS, name ), path.join( PLUGINS, name ), {
				recursive: true,
			} )
		);
	} );

	test.beforeEach( async ( { page, muPlugin } ) => {
		await addPagePlugin( page, muPlugin, 'e2e-document-drafts', PLUGIN );
		await page.request.get( '/?e2e-connect=key' );
	} );

	test.afterEach( async ( { page } ) => {
		await page.request.get( '/?e2e-connect=' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		FOLDERS.forEach( ( name ) =>
			rmSync( path.join( PLUGINS, name ), {
				recursive: true,
				force: true,
			} )
		);
		await requestUtils.deleteAllPosts();
	} );

	const getPreview = ( page ) =>
		page.frameLocator( 'iframe[name="document-drafts-preview"]' );

	test( 'shows a document as it will look, and makes a draft of it', async ( {
		admin,
		page,
		editor,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		await page.getByRole( 'button', { name: 'From a document' } ).click();
		await page.getByRole( 'button', { name: /Why your bowl/ } ).click();

		await expect(
			getPreview( page ).getByRole( 'heading', {
				name: 'It dried too fast',
			} )
		).toBeVisible();
		await expect(
			page.getByText( '2 comments in the document are still open.' )
		).toBeVisible();
		await page.getByText( 'Read the comments' ).click();
		await expect(
			page.getByText( 'Can we show a photo of the rib here?' )
		).toBeVisible();

		await page.getByRole( 'button', { name: 'Create draft' } ).click();
		await expect( page ).toHaveURL( /post\.php\?post=\d+/ );
		await expect(
			editor.canvas.getByRole( 'document', {
				name: 'Block: Heading',
			} )
		).toHaveCount( 4 );
		// Each block is what the editor would have made, so it has nothing to repair.
		const blocks = await editor.getBlocks( { full: true } );
		expect( blocks.every( ( { isValid } ) => isValid ) ).toBe( true );
	} );

	test( 'makes the same blocks as pasting in the editor', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost();
		await page.waitForFunction( () => window.wp?.blocks?.pasteHandler );
		const pasted = await page.evaluate( () =>
			window.wp.blocks.serialize(
				window.wp.blocks.pasteHandler( {
					HTML: '<h2>A</h2><p>One <strong>two</strong> <em>three</em> <a href="https://example.org/">four</a></p><ol><li>a<ul><li>b</li></ul></li><li>c</li></ol><table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td colspan="2">c</td></tr></tbody></table><blockquote><p>q</p></blockquote><hr>',
					mode: 'BLOCKS',
				} )
			)
		);
		// See test_the_same_blocks_as_pasting() in tests/phpunit/tests/document-drafts/documentDrafts.php.
		expect( pasted.replace( /\n/g, '' ) ).toBe(
			'<!-- wp:heading --><h2 class="wp-block-heading">A</h2><!-- /wp:heading --><!-- wp:paragraph --><p>One <strong>two</strong> <em>three</em> <a href="https://example.org/">four</a></p><!-- /wp:paragraph --><!-- wp:list {"ordered":true} --><ol class="wp-block-list"><!-- wp:list-item --><li>a<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>b</li><!-- /wp:list-item --></ul><!-- /wp:list --></li><!-- /wp:list-item --><!-- wp:list-item --><li>c</li><!-- /wp:list-item --></ol><!-- /wp:list --><!-- wp:table --><figure class="wp-block-table"><table class="has-fixed-layout"><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td colspan="2">c</td></tr></tbody></table></figure><!-- /wp:table --><!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:paragraph --><p>q</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote --><!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator -->'
		);
	} );

	test( 'reads a file, and makes several drafts at once', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php', 'page=document-drafts' );
		await page.getByRole( 'checkbox', { name: /Prices 2027/ } ).check();
		await page.getByRole( 'checkbox', { name: /studio manager/ } ).check();
		await page.getByRole( 'button', { name: 'Create 2 drafts' } ).click();
		for ( const title of [ 'Prices 2027', 'Job: studio manager' ] ) {
			await expect(
				page.getByRole( 'listitem' ).filter( { hasText: title } )
			).toContainText( 'Has a draft' );
		}

		const search = page.getByRole( 'searchbox' );
		await search.fill( 'nothing like this' );
		await search.press( 'Enter' );
		await expect(
			page.getByText( 'No document has these words.' )
		).toBeVisible();

		await page.locator( 'input[type="file"]' ).setInputFiles( {
			name: 'notes.docx',
			mimeType: 'application/octet-stream',
			buffer: Buffer.from( 'This is no archive.' ),
		} );
		await expect( page.getByRole( 'alert' ) ).toContainText(
			'This file can not be read.'
		);
		await page.locator( 'input[type="file"]' ).setInputFiles( {
			name: 'notes.md',
			mimeType: 'text/markdown',
			buffer: Buffer.from(
				'# From my computer\n\nA text with **bold**.\n'
			),
		} );
		await expect(
			getPreview( page ).getByRole( 'heading', {
				name: 'From my computer',
			} )
		).toBeVisible();
		await page.getByRole( 'button', { name: 'Create draft' } ).click();
		await expect( page ).toHaveURL( /post\.php\?post=\d+/ );
	} );

	test( 'takes over what has changed in the document, and keeps what was changed here', async ( {
		admin,
		page,
		editor,
	} ) => {
		const createDraft = async ( name ) => {
			await admin.visitAdminPage( 'edit.php', 'page=document-drafts' );
			await page.getByRole( 'button', { name } ).click();
			// Another test can have made one already.
			await page
				.getByRole( 'button', { name: /^Create (another )?draft$/ } )
				.click();
			await expect( page ).toHaveURL( /post\.php\?post=\d+/ );
			await expect(
				editor.canvas.getByRole( 'textbox', { name: 'Add title' } )
			).toBeVisible();
			await editor.setPreferences( 'core/edit-post', {
				welcomeGuide: false,
			} );
		};
		await page.request.get( '/?documents-demo=now' );
		await createDraft( /Prices 2027/ );
		const cancel = editor.canvas
			.getByRole( 'document', { name: 'Block: Paragraph' } )
			.filter( { hasText: 'You can cancel' } );
		await cancel.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' Call us.' );
		await editor.saveDraft();

		await page.request.get( '/?documents-demo=later' );
		await page.reload();
		const marks = editor.canvas.getByRole( 'group', { name: 'Marks' } );
		const table = editor.canvas
			.getByRole( 'document', { name: 'Block: Table' } )
			.first();
		const notice = page.getByText( /changes? in the document since/ );
		await expect( marks.getByRole( 'button' ) ).toHaveCount( 5 );

		// One change, at its place in the page. A table stays a table.
		await marks
			.getByRole( 'button', {
				name: 'Changed in the document',
				exact: true,
			} )
			.click();
		const popover = page.getByRole( 'dialog', {
			name: 'Changed in the document',
		} );
		await expect( popover.locator( 'td del' ).first() ).toHaveText( '€155' );
		await popover
			.getByRole( 'button', { name: 'Use the document' } )
			.click();
		await expect( table ).toContainText( '€165' );
		await expect( marks.getByRole( 'button' ) ).toHaveCount( 4 );
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( table ).toContainText( '€155' );
		await expect( marks.getByRole( 'button' ) ).toHaveCount( 5 );

		// All of them.
		await page
			.getByRole( 'button', { name: 'See all changes' } )
			.first()
			.click();
		const dialog = page.getByRole( 'dialog' );
		await expect( dialog.getByRole( 'checkbox' ) ).toHaveCount( 4 );
		await expect( dialog ).toContainText( 'Also changed here by your team' );
		await expect(
			dialog.getByRole( 'radio', { name: 'Keep ours' } )
		).toBeChecked();
		await dialog
			.getByRole( 'button', { name: 'Take over 4 changes' } )
			.click();
		await expect( table ).toContainText( '€165' );
		await expect( cancel ).toContainText( '14 days' );
		await expect( cancel ).toContainText( 'Call us.' );
		await expect( notice ).toBeHidden();

		// All of it is one step.
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( table ).toContainText( '€155' );
		await expect( notice.first() ).toBeVisible();
		await page.getByRole( 'button', { name: 'Redo' } ).click();
		await editor.saveDraft();
		await page.reload();
		await expect( table ).toContainText( '€165' );
		await expect(
			page.getByRole( 'button', { name: 'Document', exact: true } )
		).toBeVisible();
		await expect( notice ).toBeHidden();

		// A new footnote before the others changes their numbers.
		await page.request.get( '/?documents-demo=now' );
		await createDraft( /Terms for course bookings/ );
		await page.request.get( '/?documents-demo=later' );
		await page.reload();
		await page
			.getByRole( 'button', { name: 'See all changes' } )
			.first()
			.click();
		await expect( dialog ).toContainText(
			'(Footnote: It replaces the version of 1 December 2026.)'
		);
		await page
			.getByRole( 'button', { name: 'Take over 2 changes' } )
			.click();
		await expect( editor.canvas.locator( 'sup.fn' ) ).toHaveText( [
			'1',
			'2',
			'3',
		] );
		await editor.saveDraft();
		await page.goto(
			`/?p=${ new URL( page.url() ).searchParams.get(
				'post'
			) }&preview=true`
		);
		await expect(
			page.locator( '.wp-block-footnotes li' )
		).toContainText( [
			'It replaces the version of 1 December 2026.',
			'Not by phone.',
			'Unless you name someone',
		] );
		await page.request.get( '/?documents-demo=now' );
	} );

	test( 'only offers files without a service', async ( { admin, page } ) => {
		await page.request.get( '/?e2e-connect=' );
		await admin.visitAdminPage( 'edit.php', 'page=document-drafts' );
		await expect(
			page.getByRole( 'link', { name: 'Connect a service' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Upload a file' } )
		).toBeVisible();
	} );
} );
