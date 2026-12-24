/**
 * External dependencies
 */
import path from 'path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const POST_TYPE = 'e2e_talk';

const bind = ( attribute, property ) =>
	`"metadata":{"bindings":{"${ attribute }":{"source":"core/item","args":{"property":"${ property }"}}}}`;
const list = ( key, content ) =>
	`<!-- wp:repeat {"metadata":{"bindings":{"items":{"source":"core/post-meta","args":{"key":"${ key }"}}}},"layout":{"type":"grid","columnCount":3}} -->${ content }<!-- /wp:repeat -->`;

const PLUGIN = `<?php
add_action( 'init', function () {
	register_post_type( '${ POST_TYPE }', array(
		'label'        => 'Talks',
		'public'       => true,
		'show_in_rest' => true,
		'rewrite'      => false,
		'supports'     => array( 'title', 'editor', 'custom-fields' ),
	) );
	$text = array( 'type' => 'string' );
	$meta = array(
		'e2e_talk_speakers' => array(
			'label' => 'Speakers',
			'items' => array( 'type' => 'object', 'properties' => array(
				'photo' => array( 'type' => 'integer', 'title' => 'Photo' ),
				'name'  => array( 'title' => 'Name' ) + $text,
				'role'  => array( 'title' => 'Role' ) + $text,
			) ),
			'Edit'  => array( 'fields' => array( array( 'id' => 'photo', 'Edit' => array( 'control' => 'image' ) ) ) ),
		),
		'e2e_talk_photos'   => array(
			'label' => 'Photos',
			'items' => array( 'type' => 'integer' ),
			'Edit'  => array( 'control' => 'gallery' ),
		),
	);
	foreach ( $meta as $key => $args ) {
		register_post_meta( '${ POST_TYPE }', $key, array(
			'single'       => true,
			'type'         => 'array',
			'label'        => $args['label'],
			'show_in_rest' => array( 'schema' => array( 'items' => $args['items'] ) ),
			'field'        => array( 'Edit' => $args['Edit'] ),
		) );
	}
	register_block_bindings_source( 'e2e/tickets', array(
		'label'              => 'Tickets',
		'get_value_callback' => fn() => array( array( 'name' => 'Day pass', 'price' => '45 Euro' ), array( 'name' => 'Weekend', 'price' => '80 Euro' ) ),
		'fields'             => array( array(
			'label' => 'Tickets',
			'type'  => 'list',
			'items' => array(
				array( 'label' => 'Name', 'args' => array( 'property' => 'name' ) ),
				array( 'label' => 'Price', 'args' => array( 'property' => 'price' ) ),
			),
		) ),
	) );
	register_block_template( 'e2e//single-${ POST_TYPE }', array(
		'title'      => 'Talk',
		'post_types' => array( '${ POST_TYPE }' ),
		'content'    => '<!-- wp:post-title /-->
			<!-- wp:post-content /-->
			<!-- wp:group {"metadata":{"blockVisibility":{"whenEmpty":false}}} --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Who speaks</h2><!-- /wp:heading -->
			${ list(
				'e2e_talk_speakers',
				`<!-- wp:heading {"level":3,${ bind(
					'content',
					'name'
				) }} --><h3 class="wp-block-heading"></h3><!-- /wp:heading --><!-- wp:paragraph {${ bind(
					'content',
					'role'
				) }} --><p></p><!-- /wp:paragraph -->`
			) }</div><!-- /wp:group -->',
	) );
} );
`;

const SPEAKERS = [
	{ name: 'Ana', role: 'Host' },
	{ name: 'Ben', role: 'Baker' },
	{ name: 'Cleo', role: 'Pilot' },
];

test.describe( 'List of Items', () => {
	let hasPlugin = false;
	test.beforeEach( async ( { muPlugin } ) => {
		if ( ! hasPlugin ) {
			await muPlugin.write( 'list-of-items.php', PLUGIN );
			hasPlugin = true;
		}
	} );

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllMedia();
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	const createPost = ( requestUtils, title, meta = {} ) =>
		requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ POST_TYPE }`,
			data: { title, meta, status: 'publish' },
		} );
	const getMeta = async ( requestUtils, { id } ) =>
		( await requestUtils.rest( { path: `/wp/v2/${ POST_TYPE }/${ id }` } ) )
			.meta;
	const uploadPhoto = async ( requestUtils, alt ) => {
		const { id } = await requestUtils.uploadMedia(
			path.join( __dirname, '../assets/test-image.jpg' )
		);
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/media/${ id }`,
			data: { alt_text: alt, title: alt },
		} );
		return id;
	};
	const setRenderingMode = ( page, mode ) =>
		page.evaluate(
			( name ) =>
				window.wp.data
					.dispatch( 'core/editor' )
					.setRenderingMode( name ),
			mode
		);
	const save = async ( page ) => {
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } )
		).toContainText( 'updated' );
	};

	test( 'shows every item in a template, where people change them in place', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const post = await createPost( requestUtils, 'Bread in space', {
			e2e_talk_speakers: SPEAKERS,
		} );
		await page.goto( post.link );
		await expect(
			page.locator( '.wp-block-repeat' ).getByRole( 'listitem' )
		).toHaveText( [ /Ana\s*Host/, /Ben\s*Baker/, /Cleo\s*Pilot/ ] );

		await admin.editPost( post.id );
		await setRenderingMode( page, 'template-locked' );
		const { canvas } = editor;
		// Editable at once, without a selection of the list.
		await canvas
			.getByRole( 'document', { name: 'Block: Heading' } )
			.and( canvas.getByText( 'Ana' ) )
			.fill( 'Anna' );

		// A click on another item makes it the one that people edit.
		await canvas.getByRole( 'button', { name: 'Edit item 3' } ).click();
		await expect(
			canvas.getByRole( 'button', { name: /^Edit item/ } )
		).toHaveCount( 2 );
		await canvas
			.getByRole( 'document', { name: 'Block: Paragraph' } )
			.and( canvas.getByText( 'Pilot' ) )
			.fill( 'Astronaut' );

		// With the keyboard, the text that can be edited gets the focus.
		await canvas
			.getByRole( 'button', { name: 'Edit item 2' } )
			.press( 'Enter' );
		await expect(
			canvas
				.getByRole( 'document', { name: 'Block: Heading' } )
				.and( canvas.getByText( 'Ben' ) )
		).toBeFocused();

		await save( page );
		expect(
			( await getMeta( requestUtils, post ) ).e2e_talk_speakers
		).toMatchObject( [
			{ name: 'Anna', role: 'Host' },
			{ name: 'Ben', role: 'Baker' },
			{ name: 'Cleo', role: 'Astronaut' },
		] );
	} );

	test( 'starts with a design for the items, for speakers and for a gallery', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const lake = await uploadPhoto( requestUtils, 'A frozen lake' );
		const cabin = await uploadPhoto( requestUtils, 'A red cabin' );
		const post = await createPost( requestUtils, 'Winter', {
			e2e_talk_speakers: [
				{ ...SPEAKERS[ 0 ], photo: lake },
				{ ...SPEAKERS[ 1 ], photo: cabin },
			],
			e2e_talk_photos: [ cabin, lake ],
		} );
		await admin.editPost( post.id );
		await setRenderingMode( page, 'post-only' );
		const { canvas } = editor;

		await editor.insertBlock( { name: 'core/repeat' } );
		await canvas.getByRole( 'button', { name: 'Speakers' } ).click();
		const speakers = canvas.getByRole( 'document', {
			name: 'Block: List of Items',
		} );
		await expect(
			speakers.getByRole( 'img', { name: 'A frozen lake' } )
		).toBeVisible();
		await expect(
			speakers.getByRole( 'button', { name: 'Edit item 2' } )
		).toContainText( 'Ben' );

		// The new photo of a speaker goes into the field.
		await speakers.getByRole( 'button', { name: 'Edit item 2' } ).click();
		await speakers.getByRole( 'img', { name: 'A red cabin' } ).click();
		await editor.clickBlockToolbarButton( 'Replace' );
		await page
			.getByRole( 'menuitem', { name: 'Open Media Library' } )
			.click();
		const dialog = page.getByRole( 'dialog' );
		await dialog.getByRole( 'tab', { name: 'Media Library' } ).click();
		await dialog.getByRole( 'checkbox', { name: 'A frozen lake' } ).click();
		await dialog
			.getByRole( 'button', { name: 'Select', exact: true } )
			.click();
		await expect(
			speakers.getByRole( 'img', { name: 'A frozen lake' } )
		).toHaveCount( 2 );

		// The blocks are one design for all items.
		await editor.selectBlocks(
			speakers
				.getByRole( 'document', { name: 'Block: Paragraph' } )
				.first()
		);
		await editor.clickBlockToolbarButton( 'Align text' );
		await page
			.getByRole( 'menuitemradio', { name: 'Align text center' } )
			.click();

		await editor.insertBlock( { name: 'core/repeat' } );
		await canvas.getByRole( 'button', { name: 'Photos' } ).click();
		const [ first, second ] = await editor.getBlocks();
		expect( first.innerBlocks.map( ( { name } ) => name ) ).toEqual( [
			'core/image',
			'core/heading',
			'core/paragraph',
		] );
		expect( second.innerBlocks.map( ( { name } ) => name ) ).toEqual( [
			'core/image',
		] );

		await save( page );
		await page.goto( post.link );
		const lists = page.locator( '.entry-content .wp-block-repeat' );
		await expect( lists.first().getByRole( 'listitem' ) ).toHaveText( [
			/Ana\s*Host/,
			/Ben\s*Baker/,
		] );
		await expect(
			lists.first().getByRole( 'img', { name: 'A frozen lake' } ).last()
		).toHaveAttribute( 'srcset', /test-image/ );
		for ( const role of [ 'Host', 'Baker' ] ) {
			await expect( lists.first().getByText( role ) ).toHaveCSS(
				'text-align',
				'center'
			);
		}
		await expect( lists.last().getByRole( 'img' ) ).toHaveCount( 2 );
		expect(
			( await getMeta( requestUtils, post ) ).e2e_talk_speakers
		).toMatchObject( [
			{ name: 'Ana', photo: lake },
			{ name: 'Ben', photo: lake },
		] );
		// The items stay in the field, and are not in the content.
		expect(
			await requestUtils
				.rest( {
					path: `/wp/v2/${ POST_TYPE }/${ post.id }?context=edit`,
				} )
				.then( ( { content } ) => content.raw )
		).not.toContain( 'Ana' );
	} );

	test( 'shows nothing for an empty list, and a hint to people who can fill it', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const post = await createPost( requestUtils, 'Nobody yet' );
		await page.goto( post.link );
		await expect(
			page.getByRole( 'heading', { name: 'Nobody yet' } )
		).toBeVisible();
		await expect( page.getByText( 'Who speaks' ) ).toBeHidden();

		await admin.editPost( post.id );
		await setRenderingMode( page, 'post-only' );
		await editor.insertBlock( { name: 'core/repeat' } );
		await editor.canvas.getByRole( 'button', { name: 'Speakers' } ).click();
		await expect(
			editor.canvas.getByText( '“Speakers” is empty.' )
		).toBeVisible();
	} );

	test( 'shows the list of a plugin that has no JavaScript', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const post = await createPost( requestUtils, 'Tickets' );
		await admin.editPost( post.id );
		await setRenderingMode( page, 'post-only' );
		await editor.insertBlock( { name: 'core/repeat' } );
		await editor.canvas.getByRole( 'button', { name: 'Tickets' } ).click();
		await expect(
			editor.canvas.getByRole( 'button', { name: 'Edit item 2' } )
		).toHaveText( /Weekend\s*80 Euro/ );

		await save( page );
		await page.goto( post.link );
		await expect(
			page.locator( '.wp-block-repeat' ).getByRole( 'listitem' )
		).toHaveText( [ /Day pass\s*45 Euro/, /Weekend\s*80 Euro/ ] );
	} );
} );
