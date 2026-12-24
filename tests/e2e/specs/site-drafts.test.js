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

	test( 'should save from the live page to a new site draft', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage(
			'post.php',
			`post=${ hours.id }&action=edit`
		);
		await editor.setPreferences( 'core/edit-post', {
			welcomeGuide: false,
			fullscreenMode: false,
		} );
		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		const arrow = topBar.getByRole( 'button', {
			name: 'Save to a site draft',
		} );
		await expect(
			topBar.getByRole( 'button', { name: 'Save', exact: true } )
		).toBeVisible();
		await expect( arrow ).toBeDisabled();

		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( 'Closed in summer' );
		await arrow.click();
		await expect(
			page.getByRole( 'menuitem', { name: 'Christmas' } )
		).toBeVisible();
		await page.getByRole( 'menuitem', { name: 'New site draft…' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'New site draft' } );
		await dialog.getByRole( 'textbox', { name: 'Name' } ).fill( 'Summer' );
		await dialog
			.getByRole( 'button', { name: 'Save to site draft' } )
			.click();

		// The editor is in the site draft now, and says so.
		await page.waitForURL( /site-draft=/ );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor content' } )
				.getByText( 'You are editing the site draft “Summer”' )
				.first()
		).toBeVisible();
		await expect(
			topBar.getByRole( 'button', { name: 'Save to site draft' } )
		).toBeVisible();
		await expect(
			editor.canvas.getByRole( 'textbox', { name: 'Add title' } )
		).toHaveText( 'Closed in summer' );
		expect( await getTitle( requestUtils, hours ) ).toBe( 'Hours' );

		const id = new URL( page.url() ).searchParams.get( 'site-draft' );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/site-drafts/${ id }`,
		} );
	} );

	test( 'should review, choose a version, publish, and undo', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// The title also changes on the live site.
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ hours.id }`,
			data: { title: 'Hours in winter' },
		} );
		await admin.visitAdminPage(
			'index.php',
			`page=site-drafts&draft=${ draft.id }`
		);
		await expect( page.getByText( 'Before: Prices' ) ).toBeVisible();

		// "Publish" shows what is missing.
		const publish = page.getByRole( 'button', {
			name: 'Publish',
			exact: true,
		} );
		await publish.click();
		await expect(
			page.getByText( 'This also changed on the live site.' )
		).toBeVisible();
		expect( await getTitle( requestUtils, prices ) ).toBe( 'Prices' );
		await page
			.getByRole( 'button', { name: 'Write another version' } )
			.click();
		await page
			.getByRole( 'textbox', { name: 'Another version' } )
			.fill( 'Christmas in winter' );
		await page.getByRole( 'button', { name: 'Use this version' } ).click();
		await expect( page.getByText( 'Also changed live' ) ).toBeHidden();

		await publish.click();
		await expect(
			page.getByTestId( 'snackbar' ).getByText( '2 changes published.' )
		).toBeVisible();
		expect( await getTitle( requestUtils, hours ) ).toBe(
			'Christmas in winter'
		);
		expect( await getTitle( requestUtils, prices ) ).toBe(
			'Christmas Prices'
		);

		// Also later.
		await page.reload();
		await expect( page.getByText( /^Published on / ) ).toBeVisible();
		await page
			.getByRole( 'button', { name: 'Undo', exact: true } )
			.first()
			.click();
		await expect( page.getByText( 'Published and undone' ) ).toBeVisible();
		expect( await getTitle( requestUtils, hours ) ).toBe(
			'Hours in winter'
		);
		expect( await getTitle( requestUtils, prices ) ).toBe( 'Prices' );
	} );

	test( 'should mark the live page in the list', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );
		await expect(
			page.getByRole( 'row', { name: /Prices/ } ).first()
		).toContainText( 'Changed in Christmas' );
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
