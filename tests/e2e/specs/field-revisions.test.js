/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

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
} );
