/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

const paragraph = ( text ) =>
	`<!-- wp:paragraph -->\n<p>${ text }</p>\n<!-- /wp:paragraph -->`;

/**
 * Runs an ability, like an agent does.
 *
 * @param {Object} requestUtils The request utils.
 * @param {string} name         The ability.
 * @param {Object} input        Its input.
 */
const runAbility = ( requestUtils, name, input ) =>
	requestUtils.rest( {
		method: 'POST',
		path: `/wp-abilities/v1/abilities/core/${ name }/run`,
		data: { input },
	} );

test.describe( 'Suggestions', () => {
	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPages();
		await requestUtils.deleteAllPosts();
	} );

	test( 'should let people decide about each change of an agent', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await requestUtils.createPage( {
			title: 'Hours',
			content: [ 'Open at six.', 'Closed on Sunday.' ]
				.map( paragraph )
				.join( '\n\n' ),
			status: 'publish',
		} );
		const change = {
			where: { type: 'page', id },
			data: {
				title: 'Opening hours',
				content: [ 'Open at seven.', 'Closed on Monday.' ]
					.map( paragraph )
					.join( '\n\n' ),
			},
		};

		// The live page needs a site draft.
		await expect(
			runAbility( requestUtils, 'content-update', change )
		).rejects.toMatchObject( { code: 'content_is_live' } );
		const draft = await runAbility( requestUtils, 'site-draft-create', {
			title: 'New hours',
		} );
		const answer = await runAbility( requestUtils, 'content-update', {
			...change,
			site_draft: draft.id,
		} );
		expect( answer.site_draft.review_url ).toContain( 'page=site-drafts' );
		await runAbility( requestUtils, 'site-draft-suggest', {
			id: draft.id,
		} );

		await admin.visitAdminPage(
			'index.php',
			`page=site-drafts&draft=${ draft.id }`
		);
		const publish = page.getByRole( 'button', {
			name: /^Publish \d accepted$/,
		} );
		await expect( publish ).toHaveText( 'Publish 0 accepted' );
		await expect( publish ).toBeDisabled();
		await expect(
			page.getByRole( 'button', { name: 'Send back' } )
		).toBeHidden();

		// The rows say what changed, and the keys decide.
		const row = ( name ) =>
			page.getByRole( 'button', { name, exact: false } ).first();
		const title = row( /^Title · Changed/ );
		await expect( title.locator( 'ins' ) ).toHaveText( 'Opening hours' );
		await title.focus();
		await page.keyboard.press( 'a' );
		await expect(
			row( /^Paragraph · Changed Open at six\. seven\./ )
		).toBeFocused();
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'r' );
		await page
			.getByRole( 'textbox', { name: 'Reason' } )
			.fill( 'Sunday is right.' );
		await page.keyboard.press( 'Enter' );
		await expect(
			page.getByText( '1 accepted, 1 rejected, of 3' )
		).toBeVisible();
		await expect( row( /^Paragraph · Changed Open at six/ ) ).toBeFocused();
		await expect( row( /^Paragraph · Rejected/ ) ).toBeVisible();

		await publish.click();
		await expect(
			page
				.getByTestId( 'snackbar' )
				.getByText( 'What you accepted is published.' )
		).toBeVisible();
		const live = await requestUtils.rest( {
			path: `/wp/v2/pages/${ id }`,
			params: { context: 'edit' },
		} );
		expect( live.title.raw ).toBe( 'Opening hours' );
		expect( live.content.raw ).toContain( 'Open at six.' );
		expect( live.content.raw ).not.toContain( 'noteId' );

		// The rest goes back, with the reason at its place in the editor.
		await expect(
			page.getByText( '0 accepted, 1 rejected, of 2' )
		).toBeVisible();
		await page.getByRole( 'button', { name: 'Send back' } ).click();
		await expect(
			page.getByTestId( 'snackbar' ).getByText( /^Sent back to/ )
		).toBeVisible();
		await expect( page.getByText( 'Sunday is right.' ) ).toBeVisible();
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/site-drafts/${ draft.id }`,
		} );
	} );

	test( 'should go through the same change on several pages', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const draft = await runAbility( requestUtils, 'site-draft-create', {
			title: 'Closed on Monday',
		} );
		for ( const title of [ 'Shop one', 'Shop two', 'Shop three' ] ) {
			const { id } = await requestUtils.createPage( {
				title,
				content: paragraph( 'Closed on Sunday.' ),
				status: 'publish',
			} );
			await runAbility( requestUtils, 'content-update', {
				where: { type: 'page', id },
				data: { content: paragraph( 'Closed on Monday.' ) },
				site_draft: draft.id,
			} );
		}
		await runAbility( requestUtils, 'site-draft-suggest', {
			id: draft.id,
		} );
		await admin.visitAdminPage(
			'index.php',
			`page=site-drafts&draft=${ draft.id }`
		);

		const rows = page.getByRole( 'button', {
			name: /^Paragraph · /,
		} );
		await expect( rows ).toHaveCount( 3 );
		await rows.first().focus();
		// Faster than the requests are done.
		await page.keyboard.press( 'a' );
		await page.keyboard.press( 'a' );
		await expect( rows.nth( 2 ) ).toBeFocused();
		await expect(
			page.getByRole( 'heading', { name: 'Shop three' } ).first()
		).toBeVisible();
		await expect(
			page
				.frameLocator( 'iframe:not([hidden])' )
				.locator( '[data-wp-site-draft-active]' )
		).toHaveText( 'Closed on Monday.' );
		await page
			.getByRole( 'button', { name: 'Publish 2 accepted' } )
			.click();
		await expect(
			page.getByText( '0 accepted, 0 rejected, of 1' )
		).toBeVisible();
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/site-drafts/${ draft.id }`,
		} );
	} );

	test( 'should keep every decision of two people at the same time', async ( {
		admin,
		context,
		muPlugin,
		page,
		requestUtils,
	} ) => {
		// Two decisions then always overlap, and not only most of the time.
		await muPlugin.write(
			'site-draft-slow-decisions.php',
			await readFile(
				join( __dirname, '../assets/site-draft-slow-decisions.php' ),
				'utf8'
			)
		);
		const numbers = Array.from( { length: 30 }, ( _, index ) => index );
		const getContent = ( price ) =>
			numbers
				.map( ( number ) =>
					paragraph( `Loaf ${ number }: ${ price }` )
				)
				.join( '\n\n' );
		const { id } = await requestUtils.createPage( {
			title: 'Bread',
			content: getContent( 'four' ),
			status: 'publish',
		} );
		const draft = await runAbility( requestUtils, 'site-draft-create', {
			title: 'New prices',
		} );
		await runAbility( requestUtils, 'content-update', {
			where: { type: 'page', id },
			data: { content: getContent( 'five' ) },
			site_draft: draft.id,
		} );
		await runAbility( requestUtils, 'site-draft-suggest', {
			id: draft.id,
		} );

		await admin.visitAdminPage(
			'index.php',
			`page=site-drafts&draft=${ draft.id }`
		);
		const otherPage = await context.newPage();
		await otherPage.goto( page.url() );
		// One accepts the first half, and the other one the second half.
		const decide = async ( reviewer, start ) => {
			const rows = reviewer.getByRole( 'button', {
				name: /^Paragraph · /,
			} );
			await expect( rows ).toHaveCount( 30 );
			await rows.nth( start ).focus();
			return async () => {
				for ( let count = 0; count < 15; count++ ) {
					await reviewer.keyboard.press( 'a' );
				}
			};
		};
		const first = await decide( page, 0 );
		const second = await decide( otherPage, 15 );
		await Promise.all( [ first(), second() ] );

		await expect
			.poll( async () => {
				const { changes } = await requestUtils.rest( {
					path: '/wp-abilities/v1/abilities/core/site-drafts-get/run',
					params: { 'input[id]': draft.id },
				} );
				return changes[ 0 ].parts.filter(
					( { state } ) => state === 'accepted'
				).length;
			} )
			.toBe( 30 );
		await otherPage.close();
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/site-drafts/${ draft.id }`,
		} );
	} );

	test( 'should let an author suggest changes to their own published post', async ( {
		loggedOutPage: page,
		requestUtils,
		userFactory,
	} ) => {
		const { user, username, password } = await userFactory.create( {
			roles: [ 'contributor' ],
		} );
		const own = await requestUtils.createPost( {
			title: 'Sourdough',
			content: paragraph( 'Our starter is 31 years old.' ),
			status: 'publish',
			author: user.id,
		} );
		await signIn( page, username, password );
		await page.waitForURL( /wp-admin/ );
		await page.goto( '/wp-admin/edit.php' );
		const href = await page
			.locator( `a[href*="action=suggest_changes&post=${ own.id }"]` )
			.first()
			.getAttribute( 'href' );
		await page.goto( href );
		await page.waitForURL( /site-draft=/ );

		await page
			.getByRole( 'dialog', { name: 'Welcome to the editor' } )
			.getByRole( 'button', { name: 'Close' } )
			.click();
		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		const title = canvas.getByRole( 'textbox', { name: 'Add title' } );
		await title.fill( 'Sourdough course' );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save to site draft' } )
			.click();
		await expect( page.getByTestId( 'snackbar' ) ).toContainText(
			'Saved to the site draft.'
		);

		await page.goto( '/wp-admin/index.php?page=site-drafts' );
		await expect(
			page.getByRole( 'button', { name: 'Publish', exact: true } )
		).toBeHidden();
		await page
			.getByRole( 'button', { name: 'Suggest', exact: true } )
			.click();
		await expect( page.getByText( /^Suggested by/ ) ).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: /^Accept/ } )
		).toBeHidden();
		const live = await requestUtils.rest( {
			path: `/wp/v2/posts/${ own.id }`,
		} );
		expect( live.title.rendered ).toBe( 'Sourdough' );
	} );
} );
