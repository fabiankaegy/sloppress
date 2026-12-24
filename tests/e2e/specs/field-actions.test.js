/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const content =
	'<!-- wp:paragraph --><p>The harbour wakes up long before the town does.</p><!-- /wp:paragraph -->';

test.describe( 'Field actions', () => {
	test.beforeEach( async ( { muPlugin } ) => {
		await muPlugin.write(
			'suggest-fields.php',
			await readFile(
				join( __dirname, '../assets/suggest-fields.php' ),
				'utf8'
			)
		);
	} );

	test( 'should set the title from its toolbar', async ( {
		admin,
		editor,
		page,
		pageUtils,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPost( {
			title: 'Draft',
			status: 'draft',
			content,
		} );
		await admin.editPost( id );
		const title = editor.canvas.getByRole( 'textbox', {
			name: 'Add title',
		} );
		const action = page
			.getByRole( 'toolbar', { name: 'Title tools' } )
			.getByRole( 'button', { name: 'Suggest a title' } );

		await expect( action ).toBeHidden();
		await title.click();
		await expect( action ).toBeVisible();

		// Typing hides it. The shortcut of the block toolbar brings it back.
		await page.keyboard.type( 'x' );
		await expect( action ).toBeHidden();
		await pageUtils.pressKeys( 'alt+F10' );
		await expect( action ).toBeFocused();

		await page.keyboard.press( 'Enter' );
		await expect( title ).toHaveText( 'The harbour wakes up long' );
		await expect( page.locator( '#a11y-speak-polite' ) ).toHaveText(
			'Title updated.'
		);
		await expect( action ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( title ).toBeFocused();

		await editor.canvas.getByText( 'before the town does' ).click();
		await expect( action ).toBeHidden();
	} );

	test( 'should list more than two actions of the title in a menu', async ( {
		admin,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPost( {
			title: 'Draft',
			status: 'draft',
			content,
		} );
		await muPlugin.write(
			'change-title.php',
			`<?php
			add_action( 'init', function () {
				// Only for this post, because other tests run with this plugin.
				$module = 'const action = ( id, label ) => ( { id, label, callback: () => label, isEligible: ( item ) => item.id === ${ id } } );'
					. 'export default { title: { actions: [ action( "change-title/short", "Short" ), action( "change-title/long", "Long" ) ] } };';
				wp_register_script_module( 'change-title', 'data:text/javascript,' . rawurlencode( $module ), array(), null );
			} );
			add_action( 'wp_entity_fields_api_init', function () {
				wp_update_entity_fields( 'change-title', 'postType', 'post', array( array( 'id' => 'title' ) ), 'change-title' );
			} );`
		);
		await admin.editPost( id );
		const title = editor.canvas.getByRole( 'textbox', {
			name: 'Add title',
		} );
		await title.click();
		await page.getByRole( 'button', { name: 'Title actions' } ).click();
		await expect(
			page.getByRole( 'menuitem', { name: 'Suggest a title' } )
		).toBeVisible();
		await page.getByRole( 'menuitem', { name: 'Long' } ).click();
		await expect( title ).toHaveText( 'Long' );
	} );

	test.describe( 'in a template', () => {
		test.beforeEach( async ( { requestUtils } ) => {
			await requestUtils.activateTheme( 'twentytwentyfive' );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await requestUtils.activateTheme( 'twentytwentyone' );
		} );

		test( 'should set the title from the toolbar of the Title block', async ( {
			admin,
			editor,
			page,
			requestUtils,
		} ) => {
			const { id } = await requestUtils.createPost( {
				title: 'Draft',
				status: 'draft',
				content,
			} );
			await admin.editPost( id );
			await page
				.getByRole( 'region', { name: 'Editor top bar' } )
				.getByRole( 'button', { name: 'View', exact: true } )
				.click();
			await page
				.getByRole( 'menuitemcheckbox', { name: 'Show template' } )
				.check();
			await page.keyboard.press( 'Escape' );

			// The template also lists other posts, with smaller titles.
			const title = editor.canvas.locator(
				'h1[data-type="core/post-title"]'
			);
			await title.click();
			await page
				.getByRole( 'toolbar', { name: 'Block tools' } )
				.getByRole( 'button', { name: 'Suggest a title' } )
				.click();

			await expect( title ).toHaveText( 'The harbour wakes up long' );
		} );
	} );

	test( 'should set the excerpt and the slug in the sidebar', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPost( {
			title: 'Draft',
			status: 'draft',
			content,
		} );
		await admin.editPost( id );
		await editor.openDocumentSettingsSidebar();

		await page.getByRole( 'button', { name: 'Edit Excerpt' } ).click();
		await page
			.getByRole( 'button', { name: 'Suggest an excerpt' } )
			.click();
		await expect(
			page.getByRole( 'textbox', { name: 'Excerpt' } )
		).toHaveValue( 'The harbour wakes up long before the town does.' );
		await page.keyboard.press( 'Escape' );

		await page.getByRole( 'button', { name: 'Edit Slug' } ).click();
		await page.getByRole( 'button', { name: 'Suggest a slug' } ).click();
		await expect(
			page.getByRole( 'textbox', { name: 'Link' } )
		).toHaveValue( 'the-harbour-wakes-up-long' );
	} );

	test( 'should show why an action failed', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		const message = 'Write some content first.';

		// The title of a new post has the focus.
		await page.getByRole( 'button', { name: 'Suggest a title' } ).click();
		await expect(
			page.getByTestId( 'snackbar' ).filter( { hasText: message } )
		).toBeVisible();

		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'button', { name: 'Edit Excerpt' } ).click();
		await page
			.getByRole( 'button', { name: 'Suggest an excerpt' } )
			.click();
		await expect(
			page.getByRole( 'alert' ).filter( { hasText: message } )
		).toBeVisible();
	} );
} );
