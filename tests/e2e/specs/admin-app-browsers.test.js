/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { markPage } from '../utils/admin-app';

test.use( { extraHTTPHeaders: {} } );

// The other tests only run in Chromium.
for ( const name of [ 'chromium', 'firefox', 'webkit' ] ) {
	test( `The admin app opens screens without a page load in ${ name }`, async ( {
		playwright,
		baseURL,
		postFactory,
	} ) => {
		await postFactory.create( { title: 'Icons', status: 'publish' } );
		const browser = await playwright[ name ].launch();
		try {
			const page = await browser.newPage();
			const messages = [];
			page.on( 'pageerror', ( error ) => messages.push( error.message ) );
			page.on( 'console', ( message ) => {
				if ( /import map/i.test( message.text() ) ) {
					messages.push( message.text() );
				}
			} );
			await page.goto( new URL( 'wp-admin/edit.php', baseURL ).href );
			await markPage( page );

			const app = page.locator( '#wp-admin-app' );
			const menu = page.locator( '#adminmenu' );
			const title = ( text ) =>
				app.getByRole( 'heading', { level: 1, name: text } );
			await expect( title( 'Posts' ) ).toBeVisible();
			// An icon without a size of its own disappears in WebKit.
			const icon = app.locator( 'tbody .admin-post-list__icon svg' );
			expect( ( await icon.first().boundingBox() ).width ).toBe( 24 );

			await menu.getByRole( 'link', { name: /^Users/ } ).click();
			await expect( title( 'Users' ) ).toBeVisible();

			await menu.getByRole( 'link', { name: /^Settings/ } ).click();
			await expect( title( 'General' ) ).toBeVisible();

			expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
				true
			);
			expect( messages ).toEqual( [] );
		} finally {
			await browser.close();
		}
	} );

	test( `Long texts stay in their place in ${ name }`, async ( {
		playwright,
		baseURL,
		requestUtils,
	} ) => {
		const text = 'The unabridged history of a small village by the sea. ';
		const { id } = await requestUtils.createPost( {
			title: text.repeat( 4 ),
			status: 'publish',
		} );
		await requestUtils.createComment( {
			post: id,
			content: text.repeat( 9 ),
		} );
		const browser = await playwright[ name ].launch();
		try {
			const page = await browser.newPage();
			await page.setViewportSize( { width: 1280, height: 800 } );
			await page.goto( new URL( 'wp-admin/edit.php', baseURL ).href );
			const title = page
				.locator( '#wp-admin-app td' )
				.filter( { hasText: text } )
				.first();
			await expect( title ).toBeVisible();
			// It has room, and does not run into the next column.
			const { cell, end } = await title.evaluate( ( element ) => ( {
				cell: element.getBoundingClientRect(),
				end: Math.max(
					...Array.from(
						element.querySelectorAll( '*' ),
						( child ) => child.getBoundingClientRect().right
					)
				),
			} ) );
			expect( cell.width ).toBeGreaterThan( 200 );
			expect( end ).toBeLessThanOrEqual( cell.right + 1 );

			await page.setViewportSize( { width: 390, height: 800 } );
			// The other columns do not take its room.
			await expect
				.poll( () =>
					title.evaluate( ( { offsetWidth } ) => offsetWidth )
				)
				.toBeGreaterThan( 200 );
			await page.goto(
				new URL( 'wp-admin/edit-comments.php', baseURL ).href
			);
			const comment = page
				.locator( '#wp-admin-app .column-comment' )
				.filter( { hasText: text } )
				.first();
			await expect( comment ).toBeVisible();
			expect(
				await comment.evaluate(
					( element ) => element.getBoundingClientRect().right
				)
			).toBeLessThanOrEqual( 390 );
		} finally {
			await browser.close();
		}
	} );
}
