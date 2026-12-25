/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { postRow } from '../utils/admin';
import { signIn } from '../fixtures/user';

/**
 * Returns the parts of the editor that show or change the status of a post.
 *
 * @param {import('@playwright/test').Page} page The editor.
 * @return {Object} The locators.
 */
function editorParts( page ) {
	const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
	const button = ( name ) =>
		topBar.getByRole( 'button', { name, exact: true } );
	return {
		button,
		status: page.getByRole( 'button', { name: /^(Edit|Change) status/i } ),
		saved: ( text ) =>
			page.getByTestId( 'snackbar' ).filter( { hasText: text } ),
	};
}

test.describe( 'Review workflow', () => {
	test( 'should let a plugin add statuses and actions next to the publish button', async ( {
		admin,
		editor,
		loggedOutPage: authorPage,
		muPlugin,
		page,
		requestUtils,
		userFactory,
	} ) => {
		await muPlugin.write(
			'review-workflow.php',
			await readFile(
				join( __dirname, '../assets/review-workflow.php' ),
				'utf8'
			)
		);
		const author = await userFactory.create( { roles: [ 'author' ] } );
		const title = `Story ${ Date.now() }`;
		const { id } = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/story',
			data: { title, status: 'draft', author: author.user.id },
		} );

		await test.step( 'an author submits the story instead of publishing it', async () => {
			await signIn( authorPage, author.username, author.password );
			await authorPage.waitForURL( /\/wp-admin\// );
			await authorPage.goto(
				new URL( `post.php?post=${ id }&action=edit`, authorPage.url() )
					.href
			);
			const { button, saved } = editorParts( authorPage );
			await authorPage.evaluate( () =>
				window.wp.data
					.dispatch( 'core/preferences' )
					.set( 'core/edit-post', 'welcomeGuide', false )
			);
			await expect( button( 'Publish' ) ).toBeHidden();
			await button( 'Submit for review' ).click();
			await expect( saved( 'Story updated.' ) ).toBeVisible();
			await expect( button( 'Submit for review' ) ).toBeDisabled();
			await expect(
				authorPage.getByRole( 'button', { name: 'Open publish panel' } )
			).toHaveCount( 0 );
		} );

		await test.step( 'an editor sees the status, and keeps the publish button', async () => {
			await admin.visitAdminPage(
				'edit.php',
				new URLSearchParams( {
					post_type: 'story',
					posts_list: 'classic',
				} ).toString()
			);
			await expect( postRow( page, id ) ).toContainText( 'In review' );
			await expect(
				page.getByRole( 'link', { name: /^In review \(\d+\)$/ } )
			).toBeVisible();

			await admin.editPost( id );
			// The author still has the story open.
			await page.getByRole( 'link', { name: 'Take over' } ).click();
			await editor.openDocumentSettingsSidebar();
			const { button, status } = editorParts( page );
			await expect( button( 'Publish' ) ).toBeVisible();
			await expect( button( 'Request changes' ) ).toBeVisible();

			await status.click();
			const option = page.getByRole( 'radio', { name: 'In review' } );
			await expect( option ).toBeChecked();
			await expect(
				page.getByRole( 'radio', { name: 'Changes requested' } )
			).toBeVisible();
			await page.keyboard.press( 'Escape' );

			// Only one button fits into the header of a phone.
			const viewport = page.viewportSize();
			await page.setViewportSize( { width: 390, height: 800 } );
			await expect( button( 'Request changes' ) ).toBeHidden();
			await button( 'Options' ).click();
			await expect(
				page.getByRole( 'menuitem', { name: 'Request changes' } )
			).toBeVisible();
			await page.keyboard.press( 'Escape' );
			await page.setViewportSize( viewport );

			await button( 'Request changes' ).click();
			await expect( button( 'Request changes' ) ).toBeHidden();
			await expect(
				page
					.getByRole( 'region', { name: 'Editor settings' } )
					.getByText( 'Changes requested' )
			).toBeVisible();
		} );

		await test.step( 'the story publishes with the current date', async () => {
			await editor.publishPost();
			const story = await requestUtils.rest( {
				path: `/wp/v2/story/${ id }`,
			} );
			expect( story.status ).toBe( 'publish' );
			expect( story.date_gmt ).toBe( story.modified_gmt );
		} );

		await test.step( 'other post types do not offer the statuses', async () => {
			await admin.createNewPost( { title } );
			await editor.openDocumentSettingsSidebar();
			await editorParts( page ).status.click();
			await expect(
				page.getByRole( 'radio', { name: 'Draft' } )
			).toBeVisible();
			await expect(
				page.getByRole( 'radio', { name: 'In review' } )
			).toBeHidden();
		} );
	} );

	test( 'should name a status that the post type does not offer', async ( {
		admin,
		editor,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		await muPlugin.write(
			'pitch.php',
			`<?php
			add_action( 'init', function () {
				register_post_status( 'pitch', array( 'label' => 'Pitched idea', 'protected' => true ) );
			} );`
		);
		const { id } = await requestUtils.createPost( {
			title: 'Harbour',
			status: 'pitch',
		} );
		await admin.editPost( id );
		await editor.openDocumentSettingsSidebar();
		const { status } = editorParts( page );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor settings' } )
				.getByText( 'Pitched idea' )
		).toBeVisible();
		await status.click();
		await expect(
			page.getByRole( 'radio', { name: 'Pitched idea' } )
		).toBeChecked();
	} );
} );
