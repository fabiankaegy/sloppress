/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const POST_TYPE = 'e2e_project';

const PLUGIN = `<?php
add_action( 'init', function () {
	register_post_type( '${ POST_TYPE }', array(
		'label'        => 'Projects',
		'public'       => true,
		'show_in_rest' => true,
		'rewrite'      => false,
		'supports'     => array(
			'title',
			'editor' => array( 'default-view' => 'fields' ),
			'custom-fields',
		),
	) );
	foreach ( array( 'e2e_client' => 'string', 'e2e_year' => 'integer' ) as $key => $type ) {
		register_post_meta( '${ POST_TYPE }', $key, array(
			'label'        => 'e2e_year' === $key ? 'Year' : 'Client',
			'single'       => true,
			'type'         => $type,
			'show_in_rest' => true,
		) );
	}
	register_block_template( 'e2e//single-${ POST_TYPE }', array(
		'title'      => 'Project',
		'post_types' => array( '${ POST_TYPE }' ),
		'content'    => '
			<!-- wp:post-title /-->
			<!-- wp:paragraph {"metadata":{"name":"Client","bindings":{"content":{"source":"core/post-meta","args":{"key":"e2e_client"}}}}} -->
			<p></p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph {"metadata":{"name":"Year","bindings":{"content":{"source":"core/post-meta","args":{"key":"e2e_year"}}}}} -->
			<p></p>
			<!-- /wp:paragraph -->
			<!-- wp:post-content /-->',
	) );
} );
add_action( 'wp_entity_fields_api_init', function () {
	wp_update_entity_fields( 'e2e', 'postType', '${ POST_TYPE }', array(
		array( 'id' => 'meta.e2e_client', 'isValid' => array( 'required' => true ) ),
	) );
} );
`;

test.describe( 'Fields of a post with content', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test( 'are edited in a form or in the page, with the same changes', async ( {
		admin,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await muPlugin.write( 'fields-view.php', PLUGIN );
		const path = `/wp/v2/${ POST_TYPE }`;
		const { id } = await requestUtils.rest( {
			method: 'POST',
			path,
			data: {
				title: 'Harbour Office',
				status: 'publish',
				meta: { e2e_client: 'Atomic', e2e_year: 2025 },
			},
		} );
		await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
		await page.waitForFunction( () =>
			window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
		);
		await page.evaluate( () => {
			const { set } = window.wp.data.dispatch( 'core/preferences' );
			set( 'core/edit-post', 'welcomeGuide', false );
			set( 'core', 'welcomeGuideTemplate', false );
		} );

		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		const form = page.getByRole( 'form', { name: 'Fields' } );
		const client = form.getByRole( 'textbox', { name: 'Client' } );
		const year = form.getByRole( 'spinbutton', { name: 'Year' } );
		// The fields are in the menu with the modes, or have a switch of their own.
		const menu = page.getByRole( 'button', { name: /^Mode:/ } );
		const switchTo = async ( name ) => {
			if ( await menu.isVisible() ) {
				await menu.click();
				await page.getByRole( 'menuitemradio', { name } ).click();
			} else {
				await page.getByRole( 'radio', { name } ).click();
			}
		};

		// The post type opens in the form, and the page follows it.
		await expect( form ).toBeVisible();
		await expect( year ).toHaveValue( '2025' );
		await client.fill( 'Atomic Studios' );
		await expect( canvas.getByText( 'Atomic Studios' ) ).toBeVisible();
		await expect( canvas.getByText( '2025' ) ).toBeVisible();

		// The form has what is edited in the page.
		await page
			.getByRole( 'button', { name: 'Open the visual editor' } )
			.click();
		await expect( form ).toBeHidden();
		await canvas.getByText( 'Atomic Studios' ).fill( 'Atomic & Co' );
		await switchTo( 'Fields' );
		await expect( client ).toHaveValue( 'Atomic & Co' );
		await year.fill( '2026' );

		// Saving from the page leads to the field that keeps it from being saved.
		await client.fill( '' );
		await switchTo( /^(Visual|Write)/ );
		await expect( form ).toBeHidden();
		const save = page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } );
		await save.click();
		await expect( form ).toBeVisible();
		await expect( client ).toBeFocused();
		await expect(
			page.getByText( 'Not saved. Check the marked fields.' ).first()
		).toBeVisible();

		await client.fill( 'Atomic & Sons' );
		await save.click();
		await expect( save ).toBeDisabled();
		const post = await requestUtils.rest( {
			path: `${ path }/${ id }`,
			params: { context: 'edit' },
		} );
		expect( post.meta.e2e_client ).toBe( 'Atomic & Sons' );
		expect( post.meta.e2e_year ).toBe( 2026 );

		// What locks the canvas locks the fields too, for example a review.
		await page.evaluate( () =>
			window.wp.data
				.dispatch( 'core/block-editor' )
				.updateSettings( { isPreviewMode: true } )
		);
		await expect( client ).toHaveCount( 0 );
		await expect( form.getByText( 'Atomic & Sons' ) ).toBeVisible();

		await requestUtils.rest( {
			method: 'DELETE',
			path: `${ path }/${ id }`,
			params: { force: true },
		} );
	} );
} );
