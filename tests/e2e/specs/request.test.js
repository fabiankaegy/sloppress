/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

// The page is a screen of the admin app.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'The page about a request', () => {
	let post;
	let run;

	test.beforeEach( async ( { muPlugin, requestUtils } ) => {
		await muPlugin.write(
			'request.php',
			await readFile(
				new URL( '../assets/request.php', import.meta.url ),
				'utf8'
			)
		);
		post = await requestUtils.createPost( {
			title: 'Old opening hours',
			status: 'draft',
		} );
		run = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/runs',
			data: {
				type: 'test/request',
				input: { post: post.id },
				title: 'Update our opening hours',
			},
		} );
	} );

	const open = ( admin ) =>
		admin.visitAdminPage( 'admin.php', `page=request&id=${ run.id }` );

	test( 'says what waits, what changed and how it ended', async ( {
		admin,
		page,
	} ) => {
		await open( admin );
		await expect(
			page.getByRole( 'heading', { name: 'Update our opening hours' } )
		).toBeVisible();

		// To tell something is another thing than to agree.
		await expect(
			page.getByText( 'When do you open on Sunday?' )
		).toBeVisible();
		const answer = page.getByRole( 'button', {
			name: 'Answer',
			exact: true,
		} );
		await expect( answer ).toBeDisabled();
		await expect(
			page.getByRole( 'link', { name: 'New opening hours' } )
		).toBeVisible();
		await page.getByRole( 'button', { name: 'We are closed' } ).click();
		await answer.click();

		await page.getByRole( 'button', { name: 'Publish' } ).click();
		await expect(
			page.getByText( 'Sunday: We are closed' )
		).toBeVisible();

		// The same after a reload.
		await open( admin );
		await expect(
			page.getByRole( 'heading', { name: 'Your decisions' } )
		).toBeVisible();
		await expect(
			page.getByText( 'Publish “New opening hours”?' )
		).toBeVisible();

		await page.getByRole( 'button', { name: 'Undo everything' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Undo everything' } )
			.click();
		await expect(
			page.getByRole( 'link', { name: 'Old opening hours' } )
		).toBeVisible();
		await expect(
			page.getByText( 'Undone', { exact: true } )
		).toBeVisible();
	} );

	test( 'opens from a revision, and says when there is none', async ( {
		admin,
		page,
	} ) => {
		await open( admin );
		await expect(
			page.getByText( 'When do you open on Sunday?' )
		).toBeVisible();
		await admin.editPost( post.id );
		await page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'tab', { name: 'Post' } )
			.click();
		await page.getByRole( 'button', { name: /revisions?$/i } ).click();
		await expect(
			page.getByRole( 'link', { name: /Open the request/ } )
		).toHaveAttribute( 'href', new RegExp( run.id ) );

		await admin.visitAdminPage( 'admin.php', 'page=request&id=x' );
		await expect(
			page.getByText( 'This request is not here' )
		).toBeVisible();
	} );
} );
