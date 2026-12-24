/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const paragraph = ( text ) =>
	`<!-- wp:paragraph -->\n<p>${ text }</p>\n<!-- /wp:paragraph -->`;

test.describe( 'Site drafts', () => {
	let hours, prices, draft, param;

	test.beforeEach( async ( { requestUtils } ) => {
		const create = ( title ) =>
			requestUtils.createPage( {
				title,
				content: paragraph( `${ title } text` ),
				status: 'publish',
			} );
		hours = await create( 'Hours' );
		prices = await create( 'Prices' );
		draft = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/site-drafts',
			data: { title: 'Christmas' },
		} );
		param = new URL( draft.link ).searchParams.get( 'site-draft' );
		for ( const page of [ hours, prices ] ) {
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/pages/${ page.id }`,
				params: { 'site-draft': param },
				data: { title: `Christmas ${ page.title.raw }` },
			} );
		}
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/site-drafts/${ draft.id }`,
		} );
		await requestUtils.deleteAllPages();
	} );

	const getTitle = async ( requestUtils, page ) =>
		(
			await requestUtils.rest( {
				path: `/wp/v2/pages/${ page.id }`,
				params: { cache: Math.random() },
			} )
		).title.rendered;

	test( 'should stay in one tab, and only show the live site everywhere else', async ( {
		loggedOutPage: page,
	} ) => {
		await page.goto( `/?page_id=${ hours.id }&site-draft=${ param }` );
		const heading = page.getByRole( 'heading', { name: /Hours/ } ).first();
		await expect( heading ).toHaveText( 'Christmas Hours' );
		await expect(
			page.getByText( '2 changes, not published' )
		).toBeVisible();
		expect( page.url() ).not.toContain( param );

		// An address without the site draft, as after a redirect.
		await page.goto( `/?page_id=${ prices.id }` );
		await page.waitForURL( /site-draft=/ );
		await expect(
			page.getByRole( 'heading', { name: 'Christmas Prices' } ).first()
		).toBeVisible();

		const otherTab = await page.context().newPage();
		await otherTab.goto( `/?page_id=${ hours.id }` );
		await expect(
			otherTab
				.getByRole( 'heading', { name: 'Hours', exact: true } )
				.first()
		).toBeVisible();
		await expect(
			otherTab.getByRole( 'region', { name: 'Site draft' } )
		).toBeHidden();

		await page.getByRole( 'button', { name: 'Leave' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Prices', exact: true } ).first()
		).toBeVisible();
	} );

	test( 'should not let plugins store or publish its texts', async ( {
		loggedOutPage: page,
		muPlugin,
		requestUtils,
	} ) => {
		await muPlugin.write(
			'site-draft-index.php',
			await readFile(
				join( __dirname, '../assets/site-draft-index.php' ),
				'utf8'
			)
		);
		await page.goto( `/?page_id=${ hours.id }` );
		await page.goto( `/?page_id=${ hours.id }&site-draft=${ param }` );
		await expect(
			page.getByText( '2 changes, not published' )
		).toBeVisible();
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ hours.id }`,
			params: { 'site-draft': param },
			data: {
				title: 'Christmas hours again',
				raw_sql: 'Christmas by SQL',
			},
		} );

		const index = await requestUtils.rest( {
			path: '/e2e/v1/index',
			params: { id: hours.id },
		} );
		expect( index ).toEqual( [ 'Hours', 'Hours', 'Hours' ] );
		expect( await getTitle( requestUtils, hours ) ).toBe( 'Hours' );
	} );

	test( 'should save from the editor, publish everything, and undo it', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage(
			'post.php',
			`post=${ hours.id }&action=edit&site-draft=${ draft.id }`
		);
		await editor.setPreferences( 'core/edit-post', {
			welcomeGuide: false,
			fullscreenMode: false,
		} );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor content' } )
				.getByText( 'You are editing the site draft “Christmas”' )
				.first()
		).toBeVisible();
		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( 'Closed on Christmas' );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect( page.getByTestId( 'snackbar' ) ).toContainText(
			'updated'
		);
		expect( await getTitle( requestUtils, hours ) ).toBe( 'Hours' );

		await page.goto( `/?page_id=${ prices.id }&site-draft=${ draft.id }` );
		await page.getByRole( 'button', { name: 'Publish' } ).click();
		await expect( page.getByText( '2 changes published' ) ).toBeVisible();
		expect( await getTitle( requestUtils, hours ) ).toBe(
			'Closed on Christmas'
		);

		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( page.getByText( /^Undone/ ) ).toBeVisible();
		expect( await getTitle( requestUtils, hours ) ).toBe( 'Hours' );
		expect( await getTitle( requestUtils, prices ) ).toBe( 'Prices' );
	} );

	test( 'should refuse to save in a tab after somebody published it', async ( {
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/site-drafts/${ draft.id }/publish`,
		} );
		await expect(
			requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/pages/${ hours.id }`,
				params: { 'site-draft': draft.id },
				data: { title: 'Too late' },
			} )
		).rejects.toMatchObject( { code: 'site_draft_not_open' } );
		expect( await getTitle( requestUtils, hours ) ).toBe(
			'Christmas Hours'
		);
	} );
} );
