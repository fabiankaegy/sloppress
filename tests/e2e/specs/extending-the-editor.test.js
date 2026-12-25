/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import { rmSync } from 'node:fs';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { buildPlugins, readPlugins } from '../utils/documented-plugins';

const GUIDE = join(
	__dirname,
	'../../../gutenberg/docs/how-to-guides/extending-the-editor.md'
);
const FOLDER = `extending-the-editor-${ randomUUID() }`;
const DIRECTORY = join(
	process.cwd(),
	process.env.LOCAL_DIR ?? 'src',
	'wp-content/plugins',
	FOLDER
);
const COOKIE = 'documented_plugin';
const MAX_LINES = 17;

const [ setup, ...plugins ] = readPlugins( GUIDE );

const paragraph = ( text ) =>
	`<!-- wp:paragraph --><p>${ text }</p><!-- /wp:paragraph -->`;

// The guide is the only copy of its examples. These tests run the code in it.
test.describe( 'Examples in the guide "Extending the editor"', () => {
	// One worker builds the plugins once.
	test.describe.configure( { mode: 'default' } );

	test.beforeAll( () => {
		buildPlugins( plugins, setup.blocks[ 0 ].code, DIRECTORY );
	} );

	test.afterAll( () => {
		rmSync( DIRECTORY, { recursive: true, force: true } );
	} );

	/**
	 * Activates an example only for the browser of this test.
	 */
	const activate = async ( title, { baseURL, context, muPlugin } ) => {
		const { slug } = plugins.find( ( plugin ) => plugin.title === title );
		await muPlugin.write(
			'documented-plugin.php',
			`<?php
$file = WP_PLUGIN_DIR . '/${ FOLDER }/${ slug }/plugin.php';
if ( '${ slug }' === ( $_COOKIE['${ COOKIE }'] ?? '' ) && file_exists( $file ) ) {
	require $file;
}`
		);
		await context.addCookies( [
			{ name: COOKIE, value: slug, url: baseURL },
		] );
	};

	for ( const { title, blocks } of plugins ) {
		test( `should be short: ${ title }`, () => {
			for ( const { code } of blocks ) {
				const lines = code
					.replace( /^import .*?;$/gms, '' )
					.split( '\n' )
					.filter( ( line ) => line && ! line.startsWith( '//' ) );
				expect( lines.length ).toBeLessThanOrEqual( MAX_LINES );
			}
		} );
	}

	test( 'should add a control to a block', async ( {
		admin,
		baseURL,
		context,
		editor,
		muPlugin,
		page,
	} ) => {
		await activate( "Add a control to a block's panel", {
			baseURL,
			context,
			muPlugin,
		} );
		await admin.createNewPost( { title: 'Sponsored' } );
		await editor.insertBlock( {
			name: 'core/buttons',
			innerBlocks: [
				{
					name: 'core/button',
					attributes: { text: 'Buy', url: 'https://example.org' },
				},
			],
		} );
		await editor.selectBlocks(
			editor.canvas.locator( '[data-type="core/button"]' )
		);
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );
		const control = settings.getByRole( 'checkbox', {
			name: 'Sponsored link',
		} );
		await settings.getByRole( 'button', { name: 'Advanced' } ).click();
		await control.check();

		const postId = await editor.publishPost();
		await page.goto( `/?p=${ postId }` );
		await expect(
			page.getByRole( 'link', { name: 'Buy' } )
		).toHaveAttribute( 'rel', /(^| )sponsored$/ );
	} );

	test( 'should add a step before publishing', async ( {
		admin,
		baseURL,
		context,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await activate( 'Add a step before publishing', {
			baseURL,
			context,
			muPlugin,
		} );
		const { id } = await requestUtils.createPost( {
			title: 'Story',
			status: 'draft',
		} );
		await admin.editPost( id );
		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		await expect(
			topBar.getByRole( 'button', { name: 'Publish', exact: true } )
		).toBeVisible();
		await topBar
			.getByRole( 'button', { name: 'Submit for review' } )
			.click();
		await expect(
			page
				.getByRole( 'region', { name: 'Editor settings' } )
				.getByText( 'Needs review' )
		).toBeVisible();

		await expect(
			topBar.getByRole( 'button', { name: 'Saved' } )
		).toBeVisible();

		await admin.visitAdminPage(
			'edit.php',
			'post_status=needs-review&posts_list=classic'
		);
		await expect(
			page
				.locator( `#post-${ id }` )
				.getByText( 'Story', { exact: true } )
				.first()
		).toBeVisible();
	} );

	test( 'should show the state of a post', async ( {
		admin,
		baseURL,
		context,
		muPlugin,
		page,
	} ) => {
		await activate( 'Show the state of a post', {
			baseURL,
			context,
			muPlugin,
		} );
		await admin.createNewPost( { title: 'Harbour' } );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor settings' } )
				.getByText( 'No featured image' )
		).toBeVisible();
	} );

	test( 'should add a switch to the header', async ( {
		admin,
		baseURL,
		context,
		muPlugin,
		page,
	} ) => {
		await activate( 'Add a switch to the header', {
			baseURL,
			context,
			muPlugin,
		} );
		await admin.createNewPost( { title: 'Harbour' } );
		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		const badge = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByText( '500 words' );
		await expect( badge ).toBeHidden();
		await topBar.getByRole( 'button', { name: 'Word goal' } ).click();
		await expect( badge ).toBeVisible();
	} );

	test( 'should mark text', async ( {
		admin,
		baseURL,
		context,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await activate( 'Mark a block or its text', {
			baseURL,
			context,
			muPlugin,
		} );
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
			content: [ 'It is <em>ve</em>ry early.', 'It is late.' ]
				.map( paragraph )
				.join( '' ),
		} );
		await admin.editPost( id );
		const pins = editor.canvas.getByRole( 'button', { name: 'Weak word' } );
		const highlightedText = () =>
			editor.canvas.locator( 'body' ).evaluate( ( { ownerDocument } ) =>
				[ ...ownerDocument.defaultView.CSS.highlights ]
					.flatMap( ( [ , highlight ] ) => [ ...highlight ] )
					.map( String )
					.join()
			);
		await expect( pins ).toHaveCount( 1 );
		await expect.poll( highlightedText ).toBe( 'very' );

		await editor.canvas.getByText( 'It is late.' ).click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' A very long night.' );
		await expect( pins ).toHaveCount( 2 );
		await expect.poll( highlightedText ).toBe( 'very,very' );
		await page.keyboard.press( 'ControlOrMeta+A' );
		await page.keyboard.type( 'Gone.' );
		await expect( pins ).toHaveCount( 1 );
	} );

	test( 'should check the content', async ( {
		admin,
		baseURL,
		context,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await activate( 'Check the content', { baseURL, context, muPlugin } );
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
			content:
				'<!-- wp:heading --><h2 class="wp-block-heading">Boats are back!!</h2><!-- /wp:heading -->',
		} );
		await admin.editPost( id );
		const mark = editor.canvas.getByRole( 'button', {
			name: 'This heading shouts.',
		} );
		await mark.click();
		await page.getByRole( 'button', { name: 'Say it calmly' } ).click();
		await expect(
			editor.canvas.getByText( 'Boats are back.', { exact: true } )
		).toBeFocused();
		await expect( mark ).toBeHidden();
	} );

	test( 'should stop changes during a review', async ( {
		admin,
		baseURL,
		context,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await activate( 'Stop changes during a review', {
			baseURL,
			context,
			muPlugin,
		} );
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'pending',
			content: paragraph( 'It is early.' ),
		} );
		await admin.editPost( id );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor content' } )
				.getByText( 'This post is in review.' )
		).toBeVisible();
		await editor.canvas.getByText( 'It is early.' ).click();
		await page.keyboard.type( 'x' );
		await expect(
			editor.canvas.getByText( 'It is early.', { exact: true } )
		).toBeVisible();
	} );

	test( 'should open and describe revisions', async ( {
		admin,
		baseURL,
		context,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await activate( 'Open and describe revisions', {
			baseURL,
			context,
			muPlugin,
		} );
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'draft',
			content: paragraph( 'One.' ),
		} );
		for ( const text of [ 'Two.', 'Three.' ] ) {
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/posts/${ id }`,
				data: { content: paragraph( text ) },
			} );
		}
		await admin.editPost( id );
		await page.getByRole( 'button', { name: 'See what changed' } ).click();
		await expect(
			page.getByText( 'Check the facts again.' )
		).toBeVisible();
	} );

	test( 'should add a button to a field', async ( {
		admin,
		baseURL,
		context,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await activate( 'Add a button to a field', {
			baseURL,
			context,
			muPlugin,
		} );
		const { id } = await requestUtils.createPost( {
			title: 'THE Harbour Wakes Up',
			status: 'draft',
		} );
		await admin.editPost( id );
		const title = editor.canvas.getByRole( 'textbox', {
			name: 'Add title',
		} );
		await title.click();
		await page.getByRole( 'button', { name: 'Use sentence case' } ).click();
		await expect( title ).toHaveText( 'The harbour wakes up' );
	} );

	test( 'should keep data about an image', async ( {
		admin,
		baseURL,
		context,
		editor,
		muPlugin,
		page,
	} ) => {
		await activate( 'Keep data about an image', {
			baseURL,
			context,
			muPlugin,
		} );
		await admin.createNewPost( { title: 'Harbour' } );
		await editor.insertBlock( { name: 'core/image' } );
		await editor.canvas
			.locator( '[data-type="core/image"] input[type="file"]' )
			.setInputFiles( join( __dirname, '../assets/test-image.jpg' ) );
		await expect(
			editor.canvas.locator( '[data-type="core/image"] img[src^="http"]' )
			// The browser makes all sizes of the image first.
		).toBeVisible( { timeout: 30000 } );
		const { id } = ( await editor.getBlocks() )[ 0 ].attributes;
		const color = await page.evaluate(
			async ( mediaId ) =>
				(
					await window.wp.apiFetch( {
						path: `/wp/v2/media/${ mediaId }`,
					} )
				).media_details.average_color,
			id
		);
		expect( color ).toEqual( {
			red: expect.any( Number ),
			green: expect.any( Number ),
			blue: expect.any( Number ),
			alpha: 1,
		} );
	} );
} );
