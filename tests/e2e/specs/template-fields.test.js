/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

const POST_TYPE = 'e2e_field_story';

// A separate post type keeps the fields and the template out of other tests.
const PLUGIN = `<?php
add_action( 'init', function () {
	register_post_type( '${ POST_TYPE }', array(
		'public'       => true,
		'show_in_rest' => true,
		'map_meta_cap' => true,
		'rewrite'      => false,
		'supports'     => array( 'title', 'editor', 'author', 'custom-fields' ),
	) );
	foreach ( array( 'e2e_subtitle', 'e2e_reporter', 'e2e_desk_note' ) as $key ) {
		register_post_meta( '${ POST_TYPE }', $key, array(
			'single'        => true,
			'type'          => 'string',
			'show_in_rest'  => true,
			'auth_callback' => function () use ( $key ) {
				return current_user_can( 'e2e_desk_note' === $key ? 'edit_others_posts' : 'edit_posts' );
			},
		) );
	}
	register_block_template( 'e2e//single-${ POST_TYPE }', array(
		'title'      => 'Field story',
		'post_types' => array( '${ POST_TYPE }' ),
		'content'    => '
			<!-- wp:post-title /-->
			<!-- wp:paragraph {"metadata":{"name":"Subtitle","bindings":{"content":{"source":"core/post-meta","args":{"key":"e2e_subtitle"}}}}} -->
			<p></p>
			<!-- /wp:paragraph -->
			<!-- wp:group {"metadata":{"name":"Byline","blockVisibility":{"whenEmpty":false}}} -->
			<div class="wp-block-group"><!-- wp:paragraph -->
			<p>Reported by</p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph {"metadata":{"name":"Reporter","bindings":{"content":{"source":"core/post-meta","args":{"key":"e2e_reporter"}}}}} -->
			<p></p>
			<!-- /wp:paragraph --></div>
			<!-- /wp:group -->
			<!-- wp:group {"metadata":{"name":"Desk note","blockVisibility":{"whenEmpty":false}}} -->
			<div class="wp-block-group"><!-- wp:paragraph -->
			<p>For the desk</p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"e2e_desk_note"}}}}} -->
			<p></p>
			<!-- /wp:paragraph --></div>
			<!-- /wp:group -->
			<!-- wp:post-content /-->',
	) );
} );
`;

test.describe( 'Fields in a template', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test( 'an author fills in a field, and containers without a value stay out of the page', async ( {
		loggedOutPage: page,
		muPlugin,
		requestUtils,
		userFactory,
	} ) => {
		await muPlugin.write( 'template-fields.php', PLUGIN );
		const { user, username, password } = await userFactory.create( {
			roles: [ 'author' ],
		} );
		// Deleting the author also deletes the post.
		const post = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ POST_TYPE }`,
			data: {
				title: 'The harbour ferry returns',
				content:
					'<!-- wp:paragraph -->\n<p>The first boats leave on Monday.</p>\n<!-- /wp:paragraph -->',
				status: 'publish',
				author: user.id,
			},
		} );

		await signIn( page, username, password );
		await expect( page ).toHaveURL( /wp-admin/ );
		await page.goto(
			new URL(
				`wp-admin/post.php?post=${ post.id }&action=edit`,
				requestUtils.baseURL
			).href
		);
		await page.waitForFunction( () =>
			window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
		);
		await page.evaluate( () => {
			const { dispatch } = window.wp.data;
			dispatch( 'core/preferences' ).set(
				'core/edit-post',
				'welcomeGuide',
				false
			);
			dispatch( 'core/editor' ).setRenderingMode( 'template-locked' );
		} );

		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		const textbox = ( name ) =>
			canvas
				.locator( '[data-type="core/paragraph"][contenteditable=true]' )
				.and( canvas.getByLabel( name ) );
		const subtitle = textbox( 'e2e_subtitle' );
		await expect( subtitle ).toBeVisible();
		await expect( textbox( 'e2e_reporter' ) ).toBeVisible();

		// The text of the template stays locked.
		await expect( canvas.getByText( 'Reported by' ) ).toBeVisible();
		await expect( canvas.getByText( 'Reported by' ) ).toHaveAttribute(
			'inert'
		);
		await expect( subtitle ).not.toHaveAttribute( 'inert' );
		// An author cannot fill in this field, so there is nothing to show.
		await expect( canvas.getByText( 'For the desk' ) ).toBeHidden();

		await subtitle.click();
		await page.keyboard.type( 'Nineteen minutes' );
		await expect
			.poll( () =>
				page.evaluate( () =>
					window.wp.data
						.select( 'core' )
						.__experimentalGetDirtyEntityRecords()
						.map( ( { name } ) => name )
				)
			)
			.toEqual( [ POST_TYPE ] );

		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } )
		).toContainText( 'updated' );

		await page.goto( post.link );
		await expect( page.getByText( 'Nineteen minutes' ) ).toBeVisible();
		await expect( page.getByText( 'Reported by' ) ).toHaveCount( 0 );
		await expect( page.getByText( 'For the desk' ) ).toHaveCount( 0 );
	} );
} );
