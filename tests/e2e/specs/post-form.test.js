/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const POST_TYPE = 'e2e_form_book';

const PLUGIN = `<?php
add_action( 'init', function () {
	register_post_type( '${ POST_TYPE }', array(
		'label'        => 'Form books',
		'public'       => true,
		'show_in_rest' => true,
		'rewrite'      => false,
		'supports'     => array( 'title', 'custom-fields' ),
	) );
	$meta = array(
		'e2e_isbn'  => array( 'label' => 'ISBN' ),
		'e2e_pages' => array(
			'label'        => 'Pages',
			'type'         => 'integer',
			'show_in_rest' => array( 'schema' => array( 'minimum' => 1 ) ),
		),
		'e2e_stock' => array( 'label' => 'Stock note', 'auth_callback' => '__return_false' ),
	);
	foreach ( $meta as $key => $args ) {
		register_post_meta( '${ POST_TYPE }', $key, $args + array(
			'single'       => true,
			'type'         => 'string',
			'show_in_rest' => true,
		) );
	}
} );
add_action( 'wp_entity_fields_api_init', function () {
	wp_update_entity_fields( 'e2e', 'postType', '${ POST_TYPE }', array(
		array( 'id' => 'meta.e2e_isbn', 'isValid' => array( 'required' => true ) ),
	) );
} );
if ( isset( $_GET['e2e_meta_box'] ) ) {
	add_action( 'add_meta_boxes', function () {
		add_meta_box( 'e2e_rating', 'Rating', '__return_empty_string' );
	} );
}
`;

test.describe( 'Form of a post type without an editor', () => {
	test.beforeEach( async ( { muPlugin } ) => {
		await muPlugin.write( 'post-form.php', PLUGIN );
	} );

	test( 'saves a draft, publishes, and clears a field', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage(
			'post-new.php',
			`post_type=${ POST_TYPE }`
		);
		const isbn = page.getByRole( 'textbox', { name: 'ISBN' } );
		const pages = page.getByRole( 'spinbutton', { name: 'Pages' } );
		await page
			.getByRole( 'textbox', { name: 'Title' } )
			.fill( 'Harbour Lights' );
		await pages.fill( '240' );

		// The user cannot edit this field.
		await expect( page.getByText( 'Stock note' ) ).toBeVisible();
		await expect(
			page.getByRole( 'textbox', { name: 'Stock note' } )
		).toHaveCount( 0 );

		// A post needs its required fields, and a draft does not.
		await page.getByRole( 'button', { name: 'Publish' } ).click();
		await expect( isbn ).toBeFocused();
		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );

		await isbn.fill( '9781234567897' );
		await page.getByRole( 'button', { name: 'Publish' } ).click();
		const save = page.getByRole( 'button', { name: 'Save', exact: true } );
		await expect( save ).toBeDisabled();

		await pages.fill( '' );
		await save.click();
		await expect( save ).toBeDisabled();

		await page.reload();
		await expect( isbn ).toHaveValue( '9781234567897' );
		await expect( pages ).toHaveValue( '' );

		const post = await requestUtils.rest( {
			path: `/wp/v2/${ POST_TYPE }/${ new URL(
				page.url()
			).searchParams.get( 'post' ) }`,
			params: { context: 'edit' },
		} );
		expect( post.status ).toBe( 'publish' );
		expect( post.title.raw ).toBe( 'Harbour Lights' );
		expect( post.meta.e2e_pages ).toBeNull();
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/${ POST_TYPE }/${ post.id }`,
			params: { force: true },
		} );
	} );

	test( 'opens over the list, and updates it', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const name = postFactory.uniqueTitle( 'Low Tide' );
		const post = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ POST_TYPE }`,
			data: {
				title: name,
				status: 'publish',
				meta: { e2e_isbn: '9781234567897' },
			},
		} );
		await admin.visitAdminPage(
			'edit.php',
			`post_type=${ POST_TYPE }&posts_list=app`
		);

		// A page load would remove this.
		await page.evaluate( () => ( window.isSameDocument = true ) );
		await page.getByRole( 'link', { name } ).click();
		await expect( page.getByRole( 'dialog', { name } ) ).toBeVisible();
		const title = page.getByRole( 'textbox', { name: 'Title' } );
		await expect( title ).toBeFocused();
		await expect( page ).toHaveURL( new RegExp( `edit=${ post.id }` ) );

		await title.fill( `${ name } again` );
		await page.keyboard.press( 'Escape' );
		await page.getByRole( 'button', { name: 'Keep editing' } ).click();
		await expect( title ).toHaveValue( `${ name } again` );

		const save = page.getByRole( 'button', { name: 'Save', exact: true } );
		await save.click();
		await expect( save ).toBeDisabled();
		await page.keyboard.press( 'Escape' );
		await expect( page.getByRole( 'dialog' ) ).toHaveCount( 0 );
		await expect(
			page.getByRole( 'link', { name: `${ name } again` } )
		).toBeVisible();

		await page.goBack();
		await expect( title ).toHaveValue( `${ name } again` );
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/${ POST_TYPE }/${ post.id }`,
			params: { force: true },
		} );
	} );

	test( 'keeps the classic screen when a plugin adds a meta box', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage(
			'post-new.php',
			`post_type=${ POST_TYPE }&e2e_meta_box=1`
		);
		await expect( page.locator( '#e2e_rating' ) ).toBeVisible();
	} );
} );
