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

		// The question is still there after a reload, and the bell has it. Something else can wait on this site too.
		await open( admin );
		await expect(
			region( page ).getByText( 'When do you open on Sunday?' )
		).toBeVisible();
		const bell = page.getByRole( 'button', { name: /^Notifications/ } );
		const waiting = Number( await bell.textContent() );
		expect( waiting ).toBeGreaterThan( 0 );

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

		// What is different is below the question.
		await expect(
			region( page ).getByText( 'The app “Notebook” asks:' )
		).toBeVisible();
		await expect(
			region( page ).locator( 'del', { hasText: 'Old opening hours' } )
		).toBeVisible();
		await page.getByRole( 'button', { name: 'Publish' } ).click();
		await expect(
			region( page ).getByText( 'Sunday: We are closed' )
		).toBeVisible();

		await expect( bell ).toHaveText( String( waiting - 1 ) );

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

	test( 'keeps an answer when nobody is logged in anymore', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await open( admin );
		const field = region( page ).getByRole( 'textbox' );
		await field.fill( 'At 11' );
		const answer = region( page ).getByRole( 'button', {
			name: 'Answer',
			exact: true,
		} );
		await page.context().clearCookies();
		await answer.click();
		await expect(
			region( page ).getByText( 'You are logged out.' )
		).toBeVisible();

		const login = page.frameLocator( '#wp-auth-check-frame' );
		const { username, password } = requestUtils.user;
		await login.getByLabel( 'Username or Email Address' ).fill( username );
		await login.getByLabel( 'Password', { exact: true } ).fill( password );
		await login.getByRole( 'button', { name: 'Log In' } ).click();
		await expect( page.locator( '#wp-auth-check-frame' ) ).toHaveCount( 0 );

		await expect( field ).toHaveValue( 'At 11' );
		await answer.click();
		// The page follows the request again, and the focus is on the next question.
		await expect(
			region( page ).getByText( 'Publish “New opening hours”?' )
		).toBeVisible();
		await region( page ).getByRole( 'button', { name: 'Stop' } ).click();
		await expect(
			region( page ).getByText( 'Stopped', { exact: true } )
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
		// Another test can have closed it.
		await editor.openDocumentSettingsSidebar();
		await expect(
			page.getByRole( 'link', { name: /Open the request/ } )
		).toHaveAttribute( 'href', new RegExp( run.id ) );

		await admin.visitAdminPage( 'admin.php', 'page=request&id=x' );
		await expect(
			region( page ).getByText( 'This request is not here' )
		).toBeVisible();
	} );

	test( 'asks for more time while it works', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/runs/${ run.id }`,
		} );
		const start = async () => {
			run = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/runs',
				data: { type: 'test/time', title: 'Rewrite the pages' },
			} );
			await open( admin );
			await expect(
				region( page ).getByText( 'Its time is over soon' )
			).toBeVisible();
			await expect(
				region( page ).getByText( 'In progress', { exact: true } )
			).toBeVisible();
		};
		const goOn = region( page ).getByRole( 'button', {
			name: 'Go on for 1 hour more',
		} );

		await start();
		await goOn.click();
		await expect(
			region( page ).getByText( 'All pages are new.' )
		).toBeVisible();
		// It never stopped for that.
		await expect(
			region( page ).getByText( 'The time is over.' )
		).toBeHidden();

		// Nobody answers. The tab can be closed meanwhile.
		await start();
		await admin.visitAdminPage( 'index.php' );
		await expect( async () => {
			await open( admin );
			await expect(
				region( page ).getByText( 'The time is over.' )
			).toBeVisible( { timeout: 1000 } );
		} ).toPass();
		await expect(
			region( page ).getByText( 'The pages 4 and 5.' )
		).toBeVisible();
		await goOn.click();
		await expect(
			region( page ).getByText( 'All pages are new.' )
		).toBeVisible();
	} );
} );
