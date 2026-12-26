/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { resolve } from 'node:path';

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
			await readFile( resolve( 'tests/e2e/assets/request.php' ), 'utf8' )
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

	test.afterEach( ( { requestUtils } ) =>
		requestUtils
			.rest( { method: 'DELETE', path: `/wp/v2/runs/${ run.id }` } )
			// It is over already.
			.catch( () => {} )
	);

	const open = ( admin ) =>
		admin.visitAdminPage( 'admin.php', `page=request&id=${ run.id }` );

	// The bell in the toolbar has the same question.
	const region = ( page ) => page.getByRole( 'region', { name: 'Request' } );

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
			region( page ).getByText( 'When do you open on Sunday?' )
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
			region( page ).getByText( 'Sunday: We are closed' )
		).toBeVisible();

		await expect(
			page.getByRole( 'button', { name: /^Notifications/ } )
		).toHaveText( '0' );

		// The same after a reload.
		await open( admin );
		await expect(
			page.getByRole( 'heading', { name: 'Your decisions' } )
		).toBeVisible();
		await expect(
			region( page ).getByText( 'Publish “New opening hours”?' )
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
			region( page ).getByText( 'Undone', { exact: true } )
		).toBeVisible();
	} );

	test( 'opens from a revision, and says when there is none', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await open( admin );
		await expect(
			region( page ).getByText( 'When do you open on Sunday?' )
		).toBeVisible();
		const [ { id: revision } ] = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }/revisions`,
		} );
		await admin.visitAdminPage(
			'post.php',
			`post=${ post.id }&action=edit&revision=${ revision }`
		);
		await editor.setPreferences( 'core/edit-post', {
			welcomeGuide: false,
		} );
		await expect(
			page.getByRole( 'link', { name: /Open the request/ } )
		).toHaveAttribute( 'href', new RegExp( run.id ) );

		await admin.visitAdminPage( 'admin.php', 'page=request&id=x' );
		await expect(
			region( page ).getByText( 'This request is not here' )
		).toBeVisible();
	} );
} );
