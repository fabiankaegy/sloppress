/**
 * Proposals: an agent proposes a change to a published page, and a person decides in the editor.
 *
 * What a proposal can hold, and who can decide, is in `tests/phpunit/tests/abilities-api/wpProposals.php`.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const RUN = '/index.php?rest_route=/wp-abilities/v1/abilities/core/content-update/run';

test.describe( 'Admin app: Proposals', () => {
	let password, app;

	test.beforeEach( async ( {
		admin,
		editor,
		page,
		requestUtils,
		playwright,
		baseURL,
	} ) => {
		password = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users/me/application-passwords',
			data: { name: 'Proposing agent' },
		} );
		app = await playwright.request.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${ Buffer.from(
					`admin:${ password.password }`
				).toString( 'base64' ) }`,
			},
		} );

		// Someone allows only proposals for this app.
		await admin.visitAdminPage(
			'options-general.php',
			`page=app-permissions&who=apps:${ password.uuid }`
		);
		const panel = page.locator( '.admin-app__panel' ).last();
		await panel.getByRole( 'combobox', { name: 'Content' } ).click();
		await page.getByRole( 'option', { name: /propose changes/ } ).click();
		await panel.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			panel.getByRole( 'button', { name: 'Saved' } )
		).toBeVisible();

		// The welcome guide would be on top.
		await admin.createNewPost();
		await editor.setPreferences( 'core/edit-post', { welcomeGuide: false } );
		await page.goto( 'about:blank' );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await app.dispose();
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/users/me/application-passwords/${ password.uuid }`,
		} );
		await requestUtils.deleteAllPages();
	} );

	const getContent = ( text ) =>
		`<!-- wp:paragraph -->\n<p>${ text }</p>\n<!-- /wp:paragraph -->`;

	const propose = ( id, text, more = '' ) =>
		app.fetch( RUN, {
			method: 'POST',
			data: {
				input: {
					where: { type: 'page', id },
					data: { content: getContent( text ) + more, title: `${ text }!` },
					reason: 'From the email of Mara',
				},
			},
		} );

	test( 'an agent proposes, and a person publishes or declines', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPage( {
			title: 'Opening hours',
			content: getContent( 'From nine to five.' ),
			status: 'publish',
		} );
		const getText = async () =>
			( await requestUtils.rest( { path: `/wp/v2/pages/${ id }` } ) )
				.content.rendered;
		const update = ( data ) =>
			requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/pages/${ id }`,
				data,
			} );

		const answer = await propose( id, 'From ten to five.' );
		expect( answer.status() ).toBe( 202 );
		const { code, data } = await answer.json();
		expect( code ).toBe( 'proposal_saved' );
		expect( await getText() ).toContain( 'From nine to five.' );

		// The link leads to the page itself, with the changes marked.
		await page.goto( data.url );
		const header = page.getByRole( 'region', { name: 'Editor top bar' } );
		await expect(
			header.getByText( /^Proposed by Proposing agent for / )
		).toBeVisible();
		await expect(
			editor.canvas.locator( 'ins', { hasText: /^ten$/ } )
		).toBeVisible();
		await expect(
			editor.canvas.locator( 'del', { hasText: /^nine$/ } )
		).toBeVisible();
		await expect(
			editor.canvas.locator( 'ins', { hasText: 'From ten to five.!' } )
		).toBeVisible();

		// Somebody else changes the page while this one is open.
		await update( { content: getContent( 'From noon to five.' ) } );
		const publish = header.getByRole( 'button', {
			name: 'Publish',
			exact: true,
		} );
		await publish.click();
		await expect(
			page
				.getByTestId( 'snackbar' )
				.getByText( 'This has changed while you were looking at it.' )
		).toBeVisible();
		expect( await getText() ).toContain( 'From noon to five.' );

		await page
			.getByRole( 'button', { name: 'Show the newest version' } )
			.click();
		await expect(
			editor.canvas.locator( 'del', { hasText: 'noon' } )
		).toBeVisible();
		// It would take back what somebody else did.
		await expect( publish ).toBeHidden();
		await header.getByRole( 'button', { name: 'Publish anyway' } ).click();
		await page
			.getByRole( 'dialog', { name: 'Publish over the newer changes?' } )
			.getByRole( 'button', { name: 'Publish anyway' } )
			.click();
		await expect( page ).toHaveURL( /page=changes/ );
		await expect(
			page.getByText( 'The change to “From ten to five.!” is published.' ).first()
		).toBeVisible();
		expect( await getText() ).toContain( 'From ten to five.' );

		// What was done is there too, with a way back.
		const row = page
			.getByRole( 'article' )
			.filter( { hasText: 'Published by admin' } )
			.first();
		await expect( row ).toContainText( 'Proposing agent for' );
		await row.hover();
		await row.getByRole( 'button', { name: /^Undo/ } ).click();
		await expect(
			page.getByTestId( 'snackbar' ).getByText( /^Undone\./ )
		).toBeVisible();
		await expect.poll( getText ).toContain( 'From noon to five.' );
		const undone = page
			.getByRole( 'article' )
			.filter( { hasText: 'Undone: ' } )
			.first();
		await undone.hover();
		await undone.getByRole( 'button', { name: /^Undo/ } ).click();
		await expect.poll( getText ).toContain( 'From ten to five.' );

		const second = await ( await propose( id, 'From one to two.' ) ).json();
		await admin.visitAdminPage( 'index.php', 'page=changes' );
		// What waits is first, with what it changes. Nothing opens on its own.
		const waiting = page
			.getByRole( 'region', { name: 'Changes' } )
			.getByRole( 'button', { name: 'From ten to five.!' } )
			.first();
		const words = page.getByRole( 'article' ).first();
		await expect( words ).toContainText( '2 places' );
		await expect( page.getByText( 'Choose a change' ) ).toBeVisible();
		await waiting.focus();
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'ArrowUp' );
		await expect( waiting ).toBeFocused();
		await expect( page.getByText( 'Choose a change' ) ).toBeVisible();
		expect( page.url() ).not.toContain( 'proposal=' );
		await page.keyboard.press( 'Enter' );
		await expect(
			page.getByText( '“From the email of Mara”' )
		).toBeVisible();
		await page.getByRole( 'link', { name: 'Show on the page' } ).click();
		await header.getByRole( 'button', { name: 'Decline' } ).click();
		await expect(
			page.getByText( 'Proposal declined.' ).first()
		).toBeVisible();
		expect( await getText() ).toContain( 'From ten to five.' );

		await page.goto( second.data.url );
		await expect( page.getByText( /Declined by admin/ ).first() ).toBeVisible();
	} );

	test( 'a person corrects a proposal and saves it', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPage( {
			title: 'Prices',
			content: getContent( 'Twelve euros.' ),
			status: 'publish',
		} );
		const { data } = await ( await propose( id, 'Ten euros.' ) ).json();
		await page.goto( data.url );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Edit', exact: true } )
			.click();
		const text = editor.canvas.getByText( 'Ten euros.', { exact: true } );
		await text.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' Children are free.' );

		// Until somebody saves, it is still a proposal.
		const getText = async () =>
			( await requestUtils.rest( { path: `/wp/v2/pages/${ id }` } ) )
				.content.rendered;
		expect( await getText() ).toContain( 'Twelve euros.' );
		const isGone = page.waitForResponse( /proposals.+edit/ );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		expect( ( await isGone ).status() ).toBe( 200 );
		expect( await getText() ).toContain( 'Ten euros. Children are free.' );
		await admin.visitAdminPage( 'index.php', 'page=changes' );
		await expect(
			page.getByText( 'Changed and published by admin' ).first()
		).toBeVisible();
	} );

	test( 'a newer proposal of the same app stays, also when a person decides about the first one', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPage( {
			title: 'Prices',
			content: getContent( 'Twelve euros.' ),
			status: 'publish',
		} );
		const { data } = await ( await propose( id, 'Ten euros.' ) ).json();
		await page.goto( data.url );
		const header = page.getByRole( 'region', { name: 'Editor top bar' } );
		const publish = header.getByRole( 'button', {
			name: 'Publish',
			exact: true,
		} );
		await expect( publish ).toBeVisible();

		const next = await ( await propose( id, 'Nine euros.' ) ).json();
		expect( next.data ).toMatchObject( { url: data.url, replaced: true } );
		await publish.click();
		await page
			.getByRole( 'button', { name: 'Show the newest version' } )
			.click();
		await expect(
			page
				.frameLocator( 'iframe[name="editor-canvas"]' )
				.locator( 'ins', { hasText: /^Nine$/ } )
		).toBeVisible();

		// The same while somebody corrects it.
		await header.getByRole( 'button', { name: 'Edit', exact: true } ).click();
		await propose( id, 'Eight euros.' );
		const answer = page.waitForResponse( /proposals.+edit/ );
		await header.getByRole( 'button', { name: 'Save', exact: true } ).click();
		expect( ( await answer ).status() ).toBe( 409 );
		await admin.visitAdminPage( 'index.php', 'page=changes' );
		await expect(
			page.getByRole( 'button', { name: 'Nine euros.!', exact: true } )
		).toHaveCount( 1 );
	} );

	test( 'what the page does not show is no surprise', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPage( {
			title: 'Prices',
			content: getContent( 'Twelve euros.' ),
			status: 'publish',
		} );
		const script = await propose(
			id,
			'Ten euros.',
			'<!-- wp:html -->\n<script>window.x = 1;</script>\n<!-- /wp:html -->'
		);
		expect( ( await script.json() ).code ).toBe( 'unsafe_html' );

		const { data } = await (
			await propose(
				id,
				'Ten euros.',
				'<!-- wp:image -->\n<figure class="wp-block-image"><img src="https://tracker.example/x.png" alt=""/></figure>\n<!-- /wp:image -->'
			)
		).json();
		await admin.visitAdminPage( 'index.php', 'page=changes' );
		await expect(
			page.getByText( 'Has more than the page shows' )
		).toBeVisible();

		await page.goto( data.url );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor settings' } )
				.getByText( 'tracker.example' )
		).toBeVisible();
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Publish', exact: true } )
			.click();
		const question = page.getByRole( 'dialog', {
			name: 'Publish this too?',
		} );
		await expect( question ).toContainText( 'tracker.example' );
		await question.getByRole( 'button', { name: 'Cancel' } ).click();
		const { content } = await requestUtils.rest( {
			path: `/wp/v2/pages/${ id }`,
		} );
		expect( content.rendered ).toContain( 'Twelve euros.' );
	} );

	test( 'the list has the old and the new text, and what is not in the text', async ( {
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPage( {
			title: 'Prices',
			content: getContent( 'Twelve euros.' ),
			status: 'publish',
		} );
		const { data } = await (
			await propose(
				id,
				'Ten euros.',
				'\n\n<!-- wp:paragraph -->\n<p>See <a href="https://other.example/">this</a>.</p>\n<!-- /wp:paragraph -->'
			)
		).json();
		await page.goto( `${ data.url }&view=markup` );
		const panel = page.locator( '.admin-app__panel' ).last();
		const change = panel.getByRole( 'insertion' );
		await expect( change.filter( { hasText: 'Ten' } ).first() ).toBeVisible();
		await expect(
			panel.getByRole( 'deletion' ).filter( { hasText: 'Twelve' } )
		).toHaveCount( 1 );
		await expect( panel.getByText( 'Not in the text:' ) ).toBeVisible();
		await expect( panel.locator( 'code' ) ).toContainText(
			'href="https://other.example/"'
		);

		// A decision only counts for what somebody has seen.
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ id }`,
			data: { content: getContent( 'Eleven euros.' ) },
		} );
		await panel.getByRole( 'button', { name: 'Publish change' } ).click();
		await page
			.getByRole( 'dialog', { name: 'Publish this too?' } )
			.getByRole( 'button', { name: 'Publish change' } )
			.click();
		await expect(
			panel.getByText( 'This has changed while you were looking at it.' )
		).toBeVisible();
		await panel.getByRole( 'button', { name: 'Decline' } ).click();
		await expect(
			page.getByText( /Declined by admin/ ).first()
		).toBeVisible();
	} );

} );
