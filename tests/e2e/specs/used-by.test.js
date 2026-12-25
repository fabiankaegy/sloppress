/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { useBlockTheme } from '../fixtures/block-theme';

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Used by', () => {
	let id;

	test.beforeEach( async ( { muPlugin } ) => {
		id = randomUUID().slice( 0, 8 );
		// Sites count their content in the background. The tests don't wait for it. The file stays after the
		// tests, also while someone installs WordPress again and there are no tables.
		await muPlugin.write(
			'count-uses.php',
			"<?php add_action( 'init', function () { do { $is_done = WP_Uses_Index::count_next(); } while ( ! $is_done && ! $GLOBALS['wpdb']->last_error ); } );"
		);
	} );

	const createPattern = ( requestUtils, title ) =>
		requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/blocks',
			data: {
				title: `${ title } ${ id }`,
				status: 'publish',
				content:
					'<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
			},
		} );

	const createPage = ( requestUtils, title, pattern ) =>
		requestUtils.createPage( {
			title: `${ title } ${ id }`,
			status: 'publish',
			content: `<!-- wp:block {"ref":${ pattern.id }} /-->`,
		} );

	const visitList = async ( admin, page, query ) => {
		await admin.visitAdminPage( 'themes.php', query );
		const list = page.locator( '#wp-admin-app' );
		await list.getByRole( 'searchbox', { name: 'Search' } ).fill( id );
		return list;
	};

	const getCard = ( list, title ) =>
		list
			.locator( '.dataviews-view-grid__card' )
			.filter( { hasText: `${ title } ${ id }` } );

	const openDeleteDialog = async ( page, card ) => {
		await card.getByRole( 'button', { name: 'Actions' } ).click();
		await page.getByRole( 'menuitem', { name: 'Delete' } ).click();
	};

	test( 'a pattern links to the pages that use it', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const pattern = await createPattern( requestUtils, 'Hero' );
		const other = await createPattern( requestUtils, 'Banner' );
		await createPage( requestUtils, 'About', pattern );
		await createPage( requestUtils, 'Services', pattern );
		await createPage( requestUtils, 'Contact', other );

		// WordPress remembers the classic list when another test opened it.
		await admin.visitAdminPage( 'edit.php', 'posts_list=app' );
		const list = await visitList( admin, page, 'page=patterns' );
		await getCard( list, 'Hero' )
			.getByRole( 'link', { name: '2 pages' } )
			.click();

		await expect(
			page
				.getByText( `Only what uses “Hero ${ id }”.` )
				.filter( { visible: true } )
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: `About ${ id }` } ).first()
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: `Services ${ id }` } ).first()
		).toBeVisible();
		await expect( page.getByText( `Contact ${ id }` ) ).toHaveCount( 0 );

		await page.getByRole( 'link', { name: 'Show all' } ).click();
		await expect( page.getByText( /^Only what uses/ ) ).toHaveCount( 0 );
		await expect( page ).not.toHaveURL( /uses=/ );
	} );

	test( 'the closer look has the names', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const pattern = await createPattern( requestUtils, 'Hero' );
		await createPage( requestUtils, 'About', pattern );
		const list = await visitList( admin, page, 'page=patterns' );
		await getCard( list, 'Hero' )
			.getByRole( 'button', { name: 'Actions' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Preview' } ).click();
		await expect(
			page.getByRole( 'link', { name: `About ${ id }` } )
		).toBeVisible();
	} );

	test( 'the filter leaves out what may be used', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await createPattern( requestUtils, 'Free' );
		const used = await createPattern( requestUtils, 'Used' );
		const maybe = await createPattern( requestUtils, 'Unsure' );
		await createPage( requestUtils, 'About', used );
		const trashed = await createPage( requestUtils, 'Old', maybe );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ trashed.id }`,
		} );

		const list = await visitList( admin, page, 'page=patterns' );
		await expect(
			getCard( list, 'Free' ).getByText( 'No uses found' )
		).toBeVisible();

		await getCard( list, 'Unsure' )
			.getByRole( 'button', { name: 'Maybe used' } )
			.click();
		const dialog = page.getByRole( 'dialog' );
		await expect( dialog ).toContainText( `Old ${ id }` );
		await expect( dialog ).toContainText( 'It is in the trash.' );
		await page.keyboard.press( 'Escape' );

		await list.getByRole( 'button', { name: 'Add filter' } ).click();
		await page.getByRole( 'menuitem', { name: 'Uses' } ).click();
		await page.getByRole( 'option', { name: 'No uses found' } ).click();
		await expect(
			list.locator( '.dataviews-view-grid__card' )
		).toHaveCount( 1 );
		await expect( getCard( list, 'Free' ) ).toBeVisible();

		// It is not there anymore the next time.
		await page.reload();
		await expect(
			getCard( list, 'Used' ).or( list.getByRole( 'searchbox' ) ).first()
		).toBeVisible();
		await list.getByRole( 'searchbox', { name: 'Search' } ).fill( id );
		await expect( getCard( list, 'Used' ) ).toBeVisible();
	} );

	test( 'the question before deleting shows the uses first', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const pattern = await createPattern( requestUtils, 'Hero' );
		await createPage( requestUtils, 'About', pattern );

		let answer;
		const isAsked = new Promise( ( resolve ) => {
			answer = resolve;
		} );
		await page.route( /uses-get/, async ( route ) => {
			await isAsked;
			await route.continue();
		} );

		const list = await visitList( admin, page, 'page=patterns' );
		await openDeleteDialog( page, getCard( list, 'Hero' ) );
		const dialog = page.getByRole( 'dialog', {
			name: `Delete “Hero ${ id }”?`,
		} );
		const button = dialog.getByRole( 'button', { name: 'Delete' } );
		await expect( dialog ).toContainText( 'Looking for uses…' );
		await expect( button ).toBeDisabled();

		answer();
		await expect( dialog ).toContainText( 'It disappears from 1 page.' );
		await expect(
			dialog.getByRole( 'link', { name: `About ${ id }` } )
		).toBeVisible();

		await button.click();
		await expect( getCard( list, 'Hero' ) ).toHaveCount( 0 );
	} );

	test( 'a template part shows the templates that use it', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		// Only this browser has a block theme, so it has to create them.
		await useBlockTheme( page, muPlugin );
		await admin.visitAdminPage( 'post-new.php' );
		await page.waitForFunction( () => window.wp?.apiFetch );
		const create = ( type, data ) =>
			page.evaluate( ( request ) => window.wp.apiFetch( request ), {
				method: 'POST',
				path: `/wp/v2/${ type }`,
				data,
			} );
		const part = await create( 'template-parts', {
			slug: `part-${ id }`,
			title: `Part ${ id }`,
			content: '<!-- wp:site-title /-->',
			area: 'header',
		} );
		await create( 'templates', {
			slug: `landing-${ id }`,
			title: `Landing ${ id }`,
			content: `<!-- wp:template-part {"slug":"${ part.slug }"} /-->`,
		} );

		const list = await visitList(
			admin,
			page,
			'page=templates&type=wp_template_part'
		);
		await getCard( list, 'Part' )
			.getByRole( 'button', { name: '1 template' } )
			.click();
		await expect(
			page
				.getByRole( 'dialog' )
				.getByRole( 'link', { name: `Landing ${ id }` } )
		).toBeVisible();
	} );

	test( 'the media library shows the uses of a file', async ( {
		admin,
		attachments,
		page,
		requestUtils,
	} ) => {
		const addImage = async ( name ) => {
			const file = await attachments.upload(
				'tests/e2e/assets/test-image.jpg'
			);
			const title = `${ name } ${ id }`;
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/media/${ file.id }`,
				data: { title },
			} );
			return { id: file.id, title };
		};
		const used = await addImage( 'Harbour' );
		const free = await addImage( 'Bridge' );
		// A library with fewer files has no filters.
		for ( let count = 2; count < 10; count++ ) {
			await addImage( `Boat ${ count }` );
		}
		await requestUtils.createPage( {
			title: `About ${ id }`,
			status: 'publish',
			content: `<!-- wp:image {"id":${ used.id }} --><figure class="wp-block-image"><img class="wp-image-${ used.id }"/></figure><!-- /wp:image -->`,
		} );

		await admin.visitAdminPage( 'upload.php', `mode=grid&s=${ id }` );
		const app = page.locator( '#wp-admin-app' );
		const getFile = ( { title } ) =>
			page
				.locator( '.admin-app__list' )
				.getByRole( 'link', { name: title, exact: true } );
		const details = app.locator( '.admin-app__panel.is-details' );

		await getFile( used ).click();
		await expect( details ).toContainText( 'Used by: 1 page.' );
		await expect(
			details.getByRole( 'link', { name: `About ${ id }` } )
		).toBeVisible();
		await getFile( free ).click();
		await expect( details ).toContainText( 'No uses found.' );
		await expect( details ).not.toContainText( 'Used by' );

		await getFile( used ).click();
		await details
			.getByRole( 'button', { name: 'Delete permanently' } )
			.click();
		const dialog = page.getByRole( 'dialog', {
			name: `Delete “${ used.title }”?`,
		} );
		await expect( dialog ).toContainText( 'It disappears from 1 page.' );
		await expect( dialog ).toContainText( 'About' );
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();

		await app.getByRole( 'button', { name: 'Uses', exact: true } ).click();
		await page.getByRole( 'option', { name: 'No uses found' } ).click();
		await expect( getFile( used ) ).toHaveCount( 0 );
		await expect( getFile( free ) ).toBeVisible();
		await expect( page ).toHaveURL( /uses=none/ );
	} );
} );
