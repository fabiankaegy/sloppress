/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { markPage } from '../utils/admin-app';

test.use( { extraHTTPHeaders: {} } );

/**
 * Opens a list with a few posts.
 *
 * @param {Object}   fixtures             The fixtures of the test.
 * @param {Object}   fixtures.page        The page.
 * @param {Object}   fixtures.postFactory Creates the posts.
 * @param {number}   count                How many posts.
 * @return {Promise<Object>} The posts, and what the tests need of the list.
 */
async function openList( { page, postFactory }, count = 1 ) {
	const name = postFactory.uniqueTitle( 'Drawer' );
	const posts = [];
	for ( let index = 0; index < count; index++ ) {
		posts.push(
			await postFactory.create( {
				title: `${ name } ${ index }`,
				status: 'publish',
			} )
		);
	}
	const url = `/wp-admin/edit.php?s=${ encodeURIComponent( name ) }`;
	await page.goto( url );
	const isSamePage = await markPage( page );
	const row = ( index ) =>
		page.getByRole( 'row' ).filter( { hasText: `${ name } ${ index }` } );
	return {
		posts,
		url,
		row,
		isSamePage,
		drawer: page.getByRole( 'dialog', { name: /^(Quick edit:|Edit \d+ items)/ } ),
		async openQuickEdit( index = 0 ) {
			await row( index ).hover();
			await row( index )
				.getByRole( 'button', { name: 'Quick edit' } )
				.click();
		},
	};
}

/**
 * Collects the questions that the browser asks, and answers them.
 *
 * @param {Object} page The page.
 */
function answerQuestions( page ) {
	const questions = { count: 0, isLeaving: false };
	page.on( 'dialog', async ( dialog ) => {
		questions.count++;
		await ( questions.isLeaving ? dialog.accept() : dialog.dismiss() );
	} );
	return questions;
}

test.describe( 'Quick edit in the lists of posts', () => {
	test( 'has the open post in the address', async ( {
		page,
		postFactory,
	} ) => {
		const { posts, drawer, row, isSamePage, openQuickEdit } =
			await openList( { page, postFactory } );
		const title = drawer.getByRole( 'textbox', { name: 'Title' } );
		const listUrl = page.url();
		const steps = await page.evaluate( () => window.history.length );

		await openQuickEdit();
		await expect( title ).toBeFocused();
		await expect( page ).toHaveURL( `${ listUrl }&edit=${ posts[ 0 ].id }` );
		expect( await page.evaluate( () => window.history.length ) ).toBe(
			steps + 1
		);

		// Back closes it, and the list is still the same.
		await page.goBack();
		await expect( drawer ).toBeHidden();
		await expect( page ).toHaveURL( listUrl );
		await expect( row( 0 ) ).toBeVisible();
		await page.goForward();
		await expect( title ).toHaveValue( posts[ 0 ].title.raw );
		await isSamePage();

		// The address works on its own, too.
		await page.reload();
		await expect( title ).toHaveValue( posts[ 0 ].title.raw );
		await drawer.getByRole( 'button', { name: 'Cancel' } ).click();
		await expect( drawer ).toBeHidden();
		await expect( page ).toHaveURL( listUrl );
	} );

	test( 'closes in every way, and the focus goes back to the row', async ( {
		page,
		postFactory,
	} ) => {
		const { drawer, row, openQuickEdit } = await openList(
			{ page, postFactory },
			2
		);
		const ways = {
			cancel: () =>
				drawer.getByRole( 'button', { name: 'Cancel' } ).click(),
			close: () =>
				drawer.getByRole( 'button', { name: 'Close' } ).click(),
			escape: () => page.keyboard.press( 'Escape' ),
			backdrop: () => page.mouse.click( 300, 400 ),
		};
		for ( const [ name, close ] of Object.entries( ways ) ) {
			await test.step( name, async () => {
				await openQuickEdit( 1 );
				await expect(
					drawer.getByRole( 'textbox', { name: 'Title' } )
				).toBeFocused();
				await close();
				await expect( drawer ).toBeHidden();
				await expect( page ).not.toHaveURL( /edit=/ );
				await expect( row( 1 ).locator( ':focus' ) ).toHaveCount( 1 );
			} );
		}
	} );

	test( 'asks before changes are lost', async ( { page, postFactory } ) => {
		const { posts, drawer, openQuickEdit } = await openList( {
			page,
			postFactory,
		} );
		const questions = answerQuestions( page );
		const title = drawer.getByRole( 'textbox', { name: 'Title' } );
		const save = drawer.getByRole( 'button', { name: 'Save' } );

		await openQuickEdit();
		await expect( save ).toBeDisabled();
		await title.fill( 'Not saved' );
		await expect( save ).toBeEnabled();
		const { id } = posts[ 0 ];

		await page.keyboard.press( 'Escape' );
		await expect.poll( () => questions.count ).toBe( 1 );
		await expect( title ).toHaveValue( 'Not saved' );
		await drawer.getByRole( 'button', { name: 'Cancel' } ).click();
		expect( questions.count ).toBe( 2 );
		await page.evaluate( () => window.history.back() );
		await expect.poll( () => questions.count ).toBe( 3 );
		await expect( title ).toHaveValue( 'Not saved' );
		await expect( page ).toHaveURL( new RegExp( `&edit=${ id }$` ) );

		questions.isLeaving = true;
		await page.evaluate( () => window.history.back() );
		await expect( drawer ).toBeHidden();
		await expect( page ).not.toHaveURL( /edit=/ );
		await openQuickEdit();
		await expect( title ).toHaveValue( posts[ 0 ].title.raw );
		await page.keyboard.press( 'Escape' );
		await expect( drawer ).toBeHidden();
		expect( questions.count ).toBe( 4 );
	} );

	test( 'comes back at its address when the server refuses the changes', async ( {
		page,
		postFactory,
	} ) => {
		const { posts, drawer, openQuickEdit } = await openList( {
			page,
			postFactory,
		} );
		const isSaving = ( url ) => url.searchParams.has( 's' );
		const title = drawer.getByRole( 'textbox', { name: 'Title' } );
		await openQuickEdit();
		await title.fill( 'Refused' );
		await page.route( isSaving, ( route ) =>
			route.request().method() === 'POST' ? route.abort() : route.fallback()
		);
		await drawer.getByRole( 'button', { name: 'Save' } ).click();
		await expect( drawer ).toContainText(
			'The server could not be reached.'
		);
		await expect( title ).toHaveValue( 'Refused' );
		await expect( page ).toHaveURL(
			new RegExp( `&edit=${ posts[ 0 ].id }$` )
		);

		await page.unroute( isSaving );
		await drawer.getByRole( 'button', { name: 'Save' } ).click();
		await expect( drawer ).toBeHidden();
		await expect( page ).not.toHaveURL( /edit=/ );
		await expect(
			page.locator( '.components-snackbar' )
		).toContainText( '1 item updated.' );
	} );

	test( 'edits several posts, and going back closes it', async ( {
		page,
		postFactory,
		requestUtils,
	} ) => {
		const { posts, drawer, row, isSamePage } = await openList(
			{ page, postFactory },
			2
		);
		const listUrl = page.url();
		const open = () =>
			page.getByRole( 'button', { name: 'Bulk edit' } ).click();
		await row( 0 ).getByRole( 'checkbox' ).check();
		await row( 1 ).getByRole( 'checkbox' ).check();
		await open();
		await expect(
			drawer.getByRole( 'heading', { name: 'Edit 2 items' } )
		).toBeVisible();
		// The address can not say which posts are selected.
		await expect( page ).toHaveURL( listUrl );
		await page.goBack();
		await expect( drawer ).toBeHidden();
		await expect( page ).toHaveURL( listUrl );
		await isSamePage();

		await open();
		const status = drawer.getByRole( 'combobox', { name: 'Status' } );
		await expect( status.locator( 'option:checked' ) ).toHaveText(
			'No change'
		);
		await drawer
			.getByRole( 'combobox', { name: 'Enable pingbacks & trackbacks' } )
			.selectOption( 'No' );
		await drawer.getByRole( 'button', { name: 'Save' } ).click();
		await expect(
			page.locator( '.components-snackbar' )
		).toContainText( '2 items updated.' );
		for ( const { id } of posts ) {
			const post = await requestUtils.rest( {
				path: `/wp/v2/posts/${ id }`,
				params: { context: 'edit' },
			} );
			expect( post.ping_status ).toBe( 'closed' );
			expect( post.status ).toBe( 'publish' );
			expect( post.comment_status ).toBe( 'open' );
		}
	} );

	test( 'shows the list when nobody can edit the post in the address', async ( {
		page,
		postFactory,
		requestUtils,
	} ) => {
		const { posts, url, row, drawer } = await openList(
			{ page, postFactory },
			2
		);
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/posts/${ posts[ 1 ].id }`,
		} );
		await page.goto( `${ url }&edit=${ posts[ 1 ].id }` );
		await expect(
			page.locator( '.components-snackbar' )
		).toContainText( 'not allowed' );
		await expect( page ).not.toHaveURL( /edit=/ );
		await expect( row( 0 ) ).toBeVisible();
		await expect( drawer ).toBeHidden();
	} );

	test( 'keeps "Save" above the keyboard of a phone', async ( {
		page,
		postFactory,
	} ) => {
		await page.setViewportSize( { width: 390, height: 780 } );
		// The keyboard makes this smaller, and not the window.
		await page.addInitScript( () => {
			const viewport = new window.EventTarget();
			Object.assign( viewport, {
				width: 390,
				height: 780,
				offsetTop: 0,
				offsetLeft: 0,
				scale: 1,
			} );
			Object.defineProperty( window, 'visualViewport', {
				value: viewport,
			} );
		} );
		const { posts, url, drawer } = await openList( { page, postFactory } );
		await page.goto( `${ url }&edit=${ posts[ 0 ].id }` );
		const save = drawer.getByRole( 'button', { name: 'Save' } );
		await expect( save ).toBeInViewport( { ratio: 1 } );

		await page.evaluate( () => {
			Object.assign( window.visualViewport, {
				height: 440,
				offsetTop: 60,
			} );
			window.visualViewport.dispatchEvent( new window.Event( 'resize' ) );
		} );
		await expect
			.poll( async () => {
				const box = await save.boundingBox();
				return box.y + box.height;
			} )
			.toBeLessThan( 500 );
		const box = await drawer.boundingBox();
		expect( Math.round( box.y ) ).toBe( 60 );
		expect( box.width ).toBeLessThanOrEqual( 390 );
	} );
} );
