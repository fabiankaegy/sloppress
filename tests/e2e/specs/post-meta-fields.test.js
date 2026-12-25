/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const POST_TYPE = 'e2e_event';

const PLUGIN = `<?php
add_action( 'init', function () {
	register_post_type( '${ POST_TYPE }', array(
		'label'        => 'Events',
		'public'       => true,
		'show_in_rest' => true,
		'rewrite'      => false,
		'supports'     => array(
			'title',
			'editor' => array( 'default-view' => 'fields' ),
			'custom-fields',
		),
	) );
	$object = function ( $properties ) {
		return array( 'type' => 'object', 'properties' => $properties );
	};
	$meta = array(
		'e2e_format'   => array(
			'label' => 'Format',
			'field' => array( 'elements' => array(
				array( 'value' => 'venue', 'label' => 'At a venue' ),
				array( 'value' => 'online', 'label' => 'Online' ),
			) ),
		),
		'e2e_venue'    => array(
			'label'        => 'Venue',
			'type'         => 'object',
			'show_in_rest' => array( 'schema' => $object( array( 'city' => array( 'type' => 'string' ) ) ) ),
			'field'        => array( 'visibleWhen' => array( 'field' => 'meta.e2e_format', 'value' => 'venue' ) ),
		),
		'e2e_speakers' => array(
			'label'        => 'Speakers',
			'type'         => 'array',
			'show_in_rest' => array( 'schema' => array( 'items' => $object( array(
				'name' => array( 'type' => 'string', 'required' => true ),
				'role' => array( 'type' => 'string' ),
			) ) ) ),
			'field'        => array( 'Edit' => array( 'addLabel' => 'Add speaker' ) ),
		),
		'e2e_host'     => array(
			'label' => 'Host',
			'type'  => 'integer',
			'field' => array( 'Edit' => array( 'control' => 'relation', 'kind' => 'root', 'name' => 'user' ) ),
		),
		'e2e_intro'    => array(
			'label' => 'Introduction',
			'field' => array( 'Edit' => 'richText' ),
		),
		'e2e_note'     => array(
			'label'         => 'Internal note',
			'show_in_rest'  => false,
			'field'         => array( 'Edit' => 'textarea' ),
			'auth_callback' => function () { return current_user_can( 'edit_others_posts' ); },
		),
	);
	foreach ( $meta as $key => $args ) {
		register_post_meta( '${ POST_TYPE }', $key, $args + array(
			'single'       => true,
			'type'         => 'string',
			'show_in_rest' => true,
		) );
	}
} );
add_action( 'add_meta_boxes_${ POST_TYPE }', function () {
	add_meta_box( 'e2e-permit', 'Permit', function ( $post ) {
		printf( '<label>Permit number <input name="e2e_permit" value="%s"></label>', esc_attr( get_post_meta( $post->ID, '_e2e_permit', true ) ) );
	} );
} );
add_action( 'save_post_${ POST_TYPE }', function ( $id ) {
	if ( isset( $_POST['e2e_permit'] ) && current_user_can( 'edit_post', $id ) ) {
		update_post_meta( $id, '_e2e_permit', sanitize_text_field( wp_unslash( $_POST['e2e_permit'] ) ) );
	}
} );
`;

test.describe( 'Fields for registered meta', () => {
	test( 'cover lists, groups, relations and private meta, next to a meta box', async ( {
		admin,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await muPlugin.write( 'post-meta-fields.php', PLUGIN );
		const path = `/wp/v2/${ POST_TYPE }`;
		const { id } = await requestUtils.rest( {
			method: 'POST',
			path,
			data: { title: 'Harbour Days', status: 'publish' },
		} );
		const open = async () => {
			await admin.visitAdminPage(
				'post.php',
				`post=${ id }&action=edit`
			);
			await page.waitForFunction( () =>
				window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
			);
			await page.evaluate( () =>
				window.wp.data
					.dispatch( 'core/preferences' )
					.set( 'core/edit-post', 'welcomeGuide', false )
			);
		};
		await open();

		const form = page.getByRole( 'form', { name: 'Fields' } );
		const save = page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } );
		const city = form.getByRole( 'textbox', { name: 'City' } );
		const name = form.getByRole( 'textbox', { name: 'Name' } );

		// A field only shows when it applies.
		await expect(
			form.getByRole( 'button', { name: 'Add speaker' } )
		).toBeVisible();
		await expect( city ).toBeHidden();
		await form
			.getByRole( 'combobox', { name: 'Format' } )
			.selectOption( 'venue' );
		await city.fill( 'Rotterdam' );

		const host = form.getByRole( 'combobox', { name: 'Host' } );
		await host.click();
		await page.getByRole( 'option', { name: 'admin' } ).click();

		await form.getByRole( 'textbox', { name: 'Introduction' } ).click();
		await page.keyboard.type( 'Two days' );
		await form
			.getByRole( 'textbox', { name: 'Internal note' } )
			.fill( 'Bring the keys.' );

		// The problem of an item shows at its field.
		await form.getByRole( 'button', { name: 'Add speaker' } ).click();
		await expect( name ).toBeFocused();
		await form.getByRole( 'textbox', { name: 'Role' } ).fill( 'Captain' );
		await save.click();
		await expect(
			page.getByText( 'Not saved. Check the marked fields.' ).first()
		).toBeVisible();
		await expect( name ).toBeFocused();
		await name.fill( 'Mara Lind' );

		await page.getByRole( 'button', { name: 'Meta Boxes' } ).focus();
		await page.keyboard.press( 'Enter' );
		await page
			.getByRole( 'textbox', { name: 'Permit number' } )
			.fill( 'P-12' );
		await save.click();
		await expect(
			page
				.getByRole( 'button', { name: 'Dismiss this notice' } )
				.filter( { hasText: 'Post updated.' } )
		).toBeVisible();

		const { meta } = await requestUtils.rest( {
			path: `${ path }/${ id }`,
			params: { context: 'edit' },
		} );
		expect( meta ).toMatchObject( {
			e2e_format: 'venue',
			e2e_venue: { city: 'Rotterdam' },
			e2e_speakers: [ { name: 'Mara Lind', role: 'Captain' } ],
			e2e_intro: 'Two days',
			e2e_note: 'Bring the keys.',
		} );
		expect( meta.e2e_host ).toBeGreaterThan( 0 );

		// Meta that is not in the REST API stays out of public responses.
		const post = await requestUtils.rest( { path: `${ path }/${ id }` } );
		expect( post.meta ).not.toHaveProperty( 'e2e_note' );
		expect( post.meta.e2e_format ).toBe( 'venue' );

		await open();
		await expect(
			page.locator( 'input[name="e2e_permit"]' )
		).toHaveValue( 'P-12' );
		await expect(
			form.getByRole( 'button', { name: 'Mara Lind' } )
		).toBeVisible();

		await requestUtils.rest( {
			method: 'DELETE',
			path: `${ path }/${ id }`,
			params: { force: true },
		} );
	} );
} );
