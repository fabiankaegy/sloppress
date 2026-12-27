/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { getPlugin } from '../utils/pattern-library';

test.describe( 'Pattern library in the Site Editor', () => {
	let id, text;

	test.beforeEach( async ( { muPlugin } ) => {
		// The plugin stays until the next run, so every test needs its own patterns.
		id = randomUUID();
		text = `Text ${ id }`;
		await muPlugin.write( 'pattern-library.php', getPlugin( id ) );
	} );

	// Filters are stored for the user, whom all tests share. So these stay here.
	const visitPatterns = async ( admin, page ) => {
		await page.route( /users(\/|%2F)me/, ( route ) =>
			route.request().method() === 'GET'
				? route.continue()
				: route.fulfill( { json: {} } )
		);
		await admin.visitSiteEditor( { postType: 'wp_block' } );
		return page.getByRole( 'region', { name: 'All patterns' } );
	};

	test( 'lists favorites in the Site Editor', async ( { admin, page } ) => {
		const all = await visitPatterns( admin, page );
		await all
			.getByRole( 'searchbox', { name: 'Search' } )
			.fill( `Plain ${ id }` );
		await all.getByRole( 'button', { name: 'Clear filters' } ).click();
		await all
			.getByRole( 'gridcell', { name: text } )
			.getByRole( 'button', { name: 'Add to favorites' } )
			.click();
		await page
			.getByRole( 'region', { name: 'Navigation' } )
			.getByRole( 'button', { name: 'Favorites' } )
			.click();
		await expect(
			page
				.getByRole( 'region', { name: 'Favorites' } )
				.getByRole( 'button', { name: text } )
				.first()
		).toBeVisible();
	} );

	test( 'lists patterns from the directory in the Site Editor when asked to', async ( {
		admin,
		page,
	} ) => {
		const all = await visitPatterns( admin, page );
		const items = all.getByRole( 'gridcell' );
		const search = all.getByRole( 'searchbox', { name: 'Search' } );
		await expect(
			all.getByRole( 'button', { name: 'Source' } )
		).toHaveText( /User, Theme & Plugins/ );

		// The third one is from the directory.
		await search.fill( id );
		await expect( items ).toHaveCount( 2 );
		await search.fill( `Plain ${ id }` );
		await expect( all ).toContainText( 'The filters hide 1 pattern.' );
		await all.getByRole( 'button', { name: 'Clear filters' } ).click();
		await expect( items ).toHaveCount( 1 );

		await all.getByRole( 'button', { name: 'Source' } ).click();
		await page.getByRole( 'option', { name: 'Pattern Directory' } ).click();
		await page.keyboard.press( 'Escape' );
		await search.fill( id );
		await expect( items ).toHaveCount( 1 );
		await expect( items ).toContainText( text );
	} );

	test( 'opens a preview of patterns from code in the Site Editor', async ( {
		admin,
		page,
	} ) => {
		const all = await visitPatterns( admin, page );
		await all.getByText( 'Reset', { exact: true } ).click();
		await page
			.getByRole( 'region', { name: 'Navigation' } )
			.getByRole( 'button', { name: 'Text' } )
			.click();
		const content = page.getByRole( 'region', { name: 'Text' } );
		await content.getByRole( 'searchbox', { name: 'Search' } ).fill( id );
		// Cards move while the list gets shorter, so a click could miss it.
		await expect( content.getByRole( 'gridcell' ) ).toHaveCount( 1 );
		await content.getByRole( 'button', { name: text } ).first().click();

		const modal = page.getByRole( 'dialog', { name: 'Preview' } );
		await expect(
			modal.getByRole( 'heading', { name: text } )
		).toBeVisible();
		await expect(
			modal.frameLocator( 'iframe' ).getByText( `Plain ${ id }` )
		).toBeVisible();
		await expect(
			modal.getByRole( 'definition' ).getByText( 'Text', { exact: true } )
		).toBeVisible();
		// There is nothing to edit, since the pattern is in the code.
		await expect(
			modal.getByRole( 'button', { name: 'Edit' } )
		).toBeHidden();
	} );

	test( 'keeps cards in place in the Site Editor while it loads', async ( {
		admin,
		page,
	} ) => {
		// The browser reports what moved from one frame to the next.
		await page.addInitScript( () => {
			window.movedCards = [];
			new window.PerformanceObserver( ( list ) => {
				for ( const { sources } of list.getEntries() ) {
					for ( const { node } of sources ) {
						const element =
							node instanceof window.Element
								? node
								: node?.parentElement;
						if (
							element?.closest( '.dataviews-view-grid__card' )
						) {
							window.movedCards.push( node.textContent );
						}
					}
				}
			} ).observe( { type: 'layout-shift', buffered: true } );
		} );
		await admin.visitSiteEditor( { postType: 'wp_block' } );
		const all = page.getByRole( 'region', { name: 'All patterns' } );
		const preview = all
			.locator( '.block-editor-pattern-thumbnail' )
			.first();
		await expect( preview.locator( 'iframe' ) ).toBeVisible();
		await expect( preview ).not.toHaveClass( /is-loading/ );
		expect( await page.evaluate( () => window.movedCards ) ).toEqual( [] );
	} );

	test( 'shows previews in the Site Editor while nothing else happens', async ( {
		admin,
		page,
	} ) => {
		const all = await visitPatterns( admin, page );
		await all.getByText( 'Reset', { exact: true } ).click();
		const navigation = page.getByRole( 'region', { name: 'Navigation' } );
		// The mouse stays where it is after the click, which used to leave the
		// previews of about every second list empty.
		for ( const name of [ 'Banners', 'Components', 'Text', 'Posts' ] ) {
			await navigation
				.getByRole( 'button', { name: new RegExp( `^${ name }` ) } )
				.click();
			const preview = page
				.getByRole( 'region', { name } )
				.locator( '.block-editor-pattern-thumbnail' )
				.first();
			await expect( preview ).toBeVisible();
			await expect( preview ).not.toHaveClass( /is-loading/ );
		}
	} );

	test( 'adds several patterns to a category in the Site Editor', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const names = [ `One ${ id }`, `Two ${ id }` ];
		await Promise.all(
			names.map( ( title ) =>
				requestUtils.createBlock( {
					title,
					status: 'publish',
					content:
						'<!-- wp:paragraph --><p>Mine</p><!-- /wp:paragraph -->',
				} )
			)
		);
		await admin.visitSiteEditor( { postType: 'wp_block' } );
		const all = page.getByRole( 'region', { name: 'All patterns' } );
		await all.getByRole( 'searchbox', { name: 'Search' } ).fill( id );
		for ( const name of names ) {
			const card = all.getByRole( 'gridcell', { name } );
			await card.hover();
			await card.getByRole( 'checkbox' ).click();
		}
		await all.getByRole( 'button', { name: 'Add to category' } ).click();

		const modal = page.getByRole( 'dialog', { name: 'Add to category' } );
		await modal
			.getByRole( 'combobox', { name: 'Categories' } )
			.fill( `Mine ${ id }` );
		await page.keyboard.press( 'Enter' );
		await modal.getByRole( 'button', { name: 'Add', exact: true } ).click();
		await expect( modal ).toBeHidden();

		await page
			.getByRole( 'region', { name: 'Navigation' } )
			.getByRole( 'button', { name: `Mine ${ id }` } )
			.click();
		await expect(
			page
				.getByRole( 'region', { name: `Mine ${ id }` } )
				.getByRole( 'gridcell' )
		).toHaveCount( 2 );
	} );
} );
