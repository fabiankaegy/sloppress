/**
 * External dependencies
 */
import path from 'path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const POST_TYPE = 'e2e_trip';

const bind = ( key, property ) =>
	`{"source":"core/post-meta","args":{"key":"${ key }"${
		property ? `,"property":"${ property }"` : ''
	}}}`;
const paragraph = ( name, content ) =>
	`<!-- wp:paragraph {"metadata":{"name":"${ name }","bindings":{"content":${ content }}}} --><p></p><!-- /wp:paragraph -->`;

const PLUGIN = `<?php
add_action( 'init', function () {
	register_post_type( '${ POST_TYPE }', array(
		'label'        => 'Trips',
		'public'       => true,
		'show_in_rest' => true,
		'rewrite'      => false,
		'supports'     => array( 'title', 'editor', 'custom-fields' ),
	) );
	$text = array( 'type' => 'string' );
	$meta = array(
		'e2e_trip_photo'  => array(
			'label' => 'Photo',
			'type'  => 'integer',
			'field' => array( 'Edit' => 'image' ),
		),
		'e2e_trip_place'  => array(
			'label'        => 'Place',
			'type'         => 'object',
			'show_in_rest' => array( 'schema' => array( 'properties' => array(
				'city'    => array( 'title' => 'City' ) + $text,
				'country' => array( 'title' => 'Country' ) + $text,
			) ) ),
		),
		'e2e_trip_season' => array(
			'label' => 'Season',
			'field' => array( 'elements' => array( array( 'value' => 'jan', 'label' => 'Deep winter' ) ) ),
		),
		'e2e_trip_next'   => array(
			'label' => 'Next trip',
			'type'  => 'integer',
			'field' => array( 'Edit' => array( 'control' => 'relation', 'kind' => 'postType', 'name' => '${ POST_TYPE }' ) ),
		),
		'e2e_trip_tags'   => array(
			'label'        => 'Tags',
			'type'         => 'array',
			'show_in_rest' => array( 'schema' => array( 'items' => $text ) ),
		),
	);
	foreach ( $meta as $key => $args ) {
		register_post_meta( '${ POST_TYPE }', $key, $args + array( 'single' => true, 'type' => 'string', 'show_in_rest' => true ) );
	}
	register_block_template( 'e2e//single-${ POST_TYPE }', array(
		'title'      => 'Trip',
		'post_types' => array( '${ POST_TYPE }' ),
		'content'    => '<!-- wp:post-title /-->
			<!-- wp:image {"metadata":{"name":"Photo","bindings":{"url":${ bind(
				'e2e_trip_photo',
				'url'
			) },"id":${ bind( 'e2e_trip_photo' ) },"alt":${ bind(
				'e2e_trip_photo',
				'alt'
			) }}}} --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->
			${ paragraph( 'City', bind( 'e2e_trip_place', 'city' ) ) }
			${ paragraph( 'Season', bind( 'e2e_trip_season', 'label' ) ) }
			${ paragraph( 'Next', bind( 'e2e_trip_next', 'name' ) ) }
			${ paragraph( 'Tags', bind( 'e2e_trip_tags' ) ) }
			<!-- wp:post-content /-->',
	) );
} );
`;

test.describe( 'Parts of a field', () => {
	let hasPlugin = false;
	test.beforeEach( async ( { muPlugin } ) => {
		if ( ! hasPlugin ) {
			await muPlugin.write( 'field-parts.php', PLUGIN );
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

	const createPost = ( requestUtils, title, meta = {}, content = '' ) =>
		requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ POST_TYPE }`,
			data: { title, meta, content, status: 'publish' },
		} );

	const uploadPhoto = async ( requestUtils, alt ) => {
		const { id } = await requestUtils.uploadMedia(
			path.join( __dirname, '../assets/test-image.jpg' )
		);
		return requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/media/${ id }`,
			data: { alt_text: alt, title: alt },
		} );
	};

	test( 'show on the site and in the editor, where people change them in place', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const lake = await uploadPhoto( requestUtils, 'A frozen lake' );
		await uploadPhoto( requestUtils, 'A red cabin' );
		const next = await createPost( requestUtils, 'Lofoten' );
		const post = await createPost( requestUtils, 'Lake Inari', {
			e2e_trip_photo: lake.id,
			e2e_trip_place: { city: 'Inari', country: 'Finland' },
			e2e_trip_season: 'jan',
			e2e_trip_next: next.id,
			e2e_trip_tags: [ 'Snow', 'Sauna' ],
		} );

		await page.goto( post.link );
		await expect(
			page.getByRole( 'img', { name: 'A frozen lake' } )
		).toHaveAttribute( 'srcset', /test-image/ );
		for ( const text of [
			'Inari',
			'Deep winter',
			'Lofoten',
			'Snow and Sauna',
		] ) {
			await expect(
				page.getByText( text, { exact: true } )
			).toBeVisible();
		}

		await admin.editPost( post.id );
		await page.evaluate( () =>
			window.wp.data
				.dispatch( 'core/editor' )
				.setRenderingMode( 'template-locked' )
		);
		const { canvas } = editor;
		await expect(
			canvas.getByRole( 'img', { name: 'A frozen lake' } )
		).toBeVisible();
		await expect(
			canvas.getByText( 'Deep winter', { exact: true } )
		).toBeVisible();
		await expect(
			canvas.getByText( 'Snow and Sauna', { exact: true } )
		).toBeVisible();

		// A field of a group is a text like any other.
		await canvas.getByText( 'Inari', { exact: true } ).fill( 'Ivalo' );

		// The new image brings its address and its alternative text along.
		await canvas.getByRole( 'img', { name: 'A frozen lake' } ).click();
		await editor.clickBlockToolbarButton( 'Replace' );
		// The link belongs to the template.
		await expect(
			page
				.getByRole( 'toolbar', { name: 'Block tools' } )
				.getByRole( 'button', { name: 'Link' } )
		).toBeHidden();
		await page
			.getByRole( 'menuitem', { name: 'Open Media Library' } )
			.click();
		const dialog = page.getByRole( 'dialog' );
		await dialog.getByRole( 'tab', { name: 'Media Library' } ).click();
		await dialog.getByRole( 'checkbox', { name: 'A red cabin' } ).click();
		await dialog
			.getByRole( 'button', { name: 'Select', exact: true } )
			.click();
		await expect(
			canvas.getByRole( 'img', { name: 'A red cabin' } )
		).toBeVisible();

		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } )
		).toContainText( 'updated' );
		await page.goto( post.link );
		await expect(
			page.getByRole( 'img', { name: 'A red cabin' } )
		).toBeVisible();
		await expect(
			page.getByText( 'Ivalo', { exact: true } )
		).toBeVisible();
		const { meta } = await requestUtils.rest( {
			path: `/wp/v2/${ POST_TYPE }/${ post.id }`,
		} );
		expect( meta.e2e_trip_place ).toEqual( {
			city: 'Ivalo',
			country: 'Finland',
		} );
	} );

	test( 'connect an image with its alternative text in one step', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const lake = await uploadPhoto( requestUtils, 'A frozen lake' );
		const post = await createPost(
			requestUtils,
			'Lake Inari',
			{ e2e_trip_photo: lake.id },
			'<!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->'
		);
		await admin.editPost( post.id );
		await editor.canvas.locator( '[data-type="core/image"]' ).click();
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'tab', { name: 'Settings' } ).click();
		await page
			.getByRole( 'button', { name: 'Attributes options' } )
			.click();
		await page
			.getByRole( 'menuitemcheckbox', { name: 'url, show' } )
			.click();
		await page.keyboard.press( 'Escape' );
		await page.getByRole( 'button', { name: /^url/ } ).click();
		await page.getByRole( 'menuitem', { name: 'Post Meta' } ).click();
		await page
			.getByRole( 'menuitemcheckbox', { name: /^Photo/ } )
			.first()
			.click();
		await expect(
			editor.canvas.getByRole( 'img', { name: 'A frozen lake' } )
		).toBeVisible();
		expect(
			( await editor.getBlocks() )[ 0 ].attributes.metadata.bindings
		).toEqual( {
			url: JSON.parse( bind( 'e2e_trip_photo', 'url' ) ),
			id: JSON.parse( bind( 'e2e_trip_photo' ) ),
			alt: JSON.parse( bind( 'e2e_trip_photo', 'alt' ) ),
		} );
	} );
} );
