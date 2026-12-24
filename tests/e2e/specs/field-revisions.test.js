/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const POST_TYPE = 'e2e_job';

const PLUGIN = `<?php
add_action( 'init', function () {
	register_post_type( '${ POST_TYPE }', array(
		'label'        => 'Jobs',
		'public'       => true,
		'show_in_rest' => true,
		'rewrite'      => false,
		'supports'     => array( 'title', 'editor' => array( 'default-view' => 'fields' ), 'custom-fields', 'revisions' ),
	) );
	register_post_meta( '${ POST_TYPE }', 'e2e_client', array(
		'label'        => 'Client',
		'single'       => true,
		'type'         => 'string',
		'show_in_rest' => true,
	) );
	register_block_template( 'e2e//single-${ POST_TYPE }', array(
		'title'      => 'Job',
		'post_types' => array( '${ POST_TYPE }' ),
		'content'    => '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"e2e_client"}}}}} --><p></p><!-- /wp:paragraph -->',
	) );
} );
`;

// A plugin that keeps one value of its meta box in revisions, like Advanced Custom Fields does, and one not.
const BOX_PLUGIN = `
add_action( 'add_meta_boxes_post', function () {
	add_meta_box( 'e2e-crew', 'Crew', function ( $post ) {
		foreach ( array( 'captain', 'note' ) as $name ) {
			printf( '<label>%s <input name="e2e_%s" value="%s"></label>', ucfirst( $name ), $name, esc_attr( get_post_meta( $post->ID, "_e2e_$name", true ) ) );
		}
	} );
} );
add_action( 'save_post_post', function ( $id ) {
	if ( isset( $_POST['e2e_captain'] ) ) {
		update_post_meta( $id, '_e2e_captain', $_POST['e2e_captain'] );
		update_post_meta( $id, '_e2e_note', $_POST['e2e_note'] );
		update_metadata( 'post', wp_get_latest_revision_id_and_total_count( $id )['latest_id'], '_e2e_captain', $_POST['e2e_captain'] );
	}
} );
add_action( 'wp_restore_post_revision', function ( $id, $revision_id ) {
	update_post_meta( $id, '_e2e_captain', get_metadata( 'post', $revision_id, '_e2e_captain', true ) );
}, 10, 2 );
`;

test.describe( 'Fields in autosaves and revisions', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	test( 'are compared, brought back, and in the preview', async ( {
		admin,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await muPlugin.write( 'field-revisions.php', PLUGIN );
		const path = `/wp/v2/${ POST_TYPE }`;
		const { id, link } = await requestUtils.rest( {
			method: 'POST',
			path,
			data: {
				title: 'Pier',
				status: 'publish',
				meta: { e2e_client: 'Atomic' },
			},
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: `${ path }/${ id }`,
			data: { content: 'Text' },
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
		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		const client = page
			.getByRole( 'form', { name: 'Fields' } )
			.getByRole( 'textbox', { name: 'Client' } );
		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );

		await test.step( 'the comparison names the field', async () => {
			await client.fill( 'Studio' );
			const save = topBar.getByRole( 'button', {
				name: 'Save',
				exact: true,
			} );
			await save.click();
			await expect( save ).toBeDisabled();
			await editor.openDocumentSettingsSidebar();
			await settings
				.getByRole( 'button', {
					name: 'Open revisions screen: 2 revisions',
				} )
				.click();
			await expect(
				settings.getByRole( 'button', { name: 'Fields' } )
			).toHaveAttribute( 'aria-expanded', 'true' );
			await expect( settings.getByText( 'Client' ) ).toBeVisible();
			await expect(
				settings.getByRole( 'deletion' ).getByText( 'Atomic' )
			).toBeVisible();
			await expect(
				settings.getByRole( 'insertion' ).getByText( 'Studio' )
			).toBeVisible();
		} );

		await test.step( 'a revision brings the value back', async () => {
			await page.getByRole( 'slider', { name: 'Revision' } ).focus();
			await page.keyboard.press( 'Home' );
			await topBar.getByRole( 'button', { name: 'Restore' } ).click();
			await expect( client ).toHaveValue( 'Atomic' );
			await expect
				.poll( async () => {
					const { meta } = await requestUtils.rest( {
						path: `${ path }/${ id }`,
						params: { context: 'edit' },
					} );
					return meta.e2e_client;
				} )
				.toBe( 'Atomic' );
		} );

		await test.step( 'the preview has the change, and the page does not', async () => {
			await client.fill( 'Studio' );
			await topBar
				.getByRole( 'button', { name: 'View', exact: true } )
				.click();
			const [ preview ] = await Promise.all( [
				page.waitForEvent( 'popup' ),
				page.getByRole( 'menuitem', { name: /^Preview/ } ).click(),
			] );
			await expect( preview.getByText( 'Studio' ) ).toBeVisible();
			await preview.goto( link );
			await expect( preview.getByText( 'Atomic' ) ).toBeVisible();
			await preview.close();
		} );
	} );

	test( 'are compared in the editor when a post has meta boxes too', async ( {
		admin,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await addPagePlugin( page, muPlugin, 'e2e_crew_box', BOX_PLUGIN );
		const { id } = await requestUtils.createPost( {
			title: 'Voyage',
			content: 'By sail',
			status: 'publish',
		} );
		await admin.editPost( id );
		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		const captain = page.getByLabel( 'Captain' );
		const note = page.getByLabel( 'Note' );
		const save = async () => {
			await topBar
				.getByRole( 'button', { name: 'Save', exact: true } )
				.click();
			// The boxes are saved after the post.
			await page.waitForResponse( ( response ) =>
				response.url().includes( 'meta-box-loader=1' )
			);
		};
		const change = ( content ) =>
			page.evaluate(
				( value ) =>
					window.wp.data
						.dispatch( 'core/editor' )
						.editPost( { content: value, blocks: undefined } ),
				content
			);

		await page.getByRole( 'button', { name: 'Meta Boxes' } ).focus();
		if ( ! ( await captain.isVisible() ) ) {
			await page.keyboard.press( 'Enter' );
		}
		await captain.fill( 'Ada' );
		await note.fill( 'First' );
		await change( 'By steam' );
		await save();
		await captain.fill( 'Grace' );
		await note.fill( 'Second' );
		await change( 'By rail' );
		await save();

		await editor.openDocumentSettingsSidebar();
		await page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'button', { name: /^Open revisions screen/ } )
			.click();
		const slider = page.getByRole( 'slider', { name: 'Revision' } );
		await expect( slider ).toBeVisible();
		await slider.focus();
		await page.keyboard.press( 'ArrowLeft' );
		await expect( page ).toHaveURL( /post\.php\?.*revision=\d+/ );
		await topBar.getByRole( 'button', { name: 'Restore' } ).click();

		await expect(
			page
				.getByTestId( 'snackbar' )
				.filter( { hasText: 'Revision restored.' } )
		).toBeVisible();
		await expect( slider ).toHaveCount( 0 );
		// The plugin has brought back its value, and the box shows it. The other one is not in the revision.
		await expect( captain ).toHaveValue( 'Ada' );
		await expect( note ).toHaveValue( 'Second' );
		expect(
			await page.evaluate( () =>
				window.wp.data.select( 'core/editor' ).getEditedPostContent()
			)
		).toContain( 'By steam' );
	} );
} );
