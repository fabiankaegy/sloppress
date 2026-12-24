/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

// The other tests are for the classic screens.
test.use( { extraHTTPHeaders: {} } );

const SIZES = [
	{ width: 1440, height: 900 },
	{ width: 390, height: 844 },
];

const SCREENS = [
	[ 'index.php' ],
	[ 'edit.php' ],
	[ 'edit-comments.php' ],
	[ 'upload.php' ],
	[ 'edit-tags.php', 'taxonomy=category' ],
	[ 'users.php' ],
	[ 'user-new.php' ],
	[ 'profile.php' ],
	[ 'plugins.php' ],
	[ 'themes.php' ],
	[ 'tools.php' ],
	[ 'options-general.php' ],
	[ 'options-reading.php' ],
	[ 'options-discussion.php' ],
	[ 'options-permalink.php' ],
];

/**
 * Loads the scripts late, as on a slow connection. The first HTML is what people see until then.
 *
 * @param {Object} page The page.
 */
const loadScriptsLate = ( page ) =>
	page.route( /\.js(\?|$)|load-scripts\.php/, async ( route ) => {
		await new Promise( ( resolve ) => setTimeout( resolve, 300 ) );
		await route.continue();
	} );

/**
 * Remembers what moves without a reason. Chromium does not count what moves within half a second
 * after a click or a key, because the user asked for that.
 *
 * @param {Object} page The page.
 */
const watchShifts = ( page ) =>
	page.addInitScript( () => {
		window.layoutShifts = [];
		new PerformanceObserver( ( list ) => {
			for ( const { hadRecentInput, value, sources, startTime } of list.getEntries() ) {
				if ( hadRecentInput || value < 0.0005 ) {
					continue;
				}
				// The browser can show the first rows of a table for one frame before it has read the
				// others, and only these say how wide the columns are. Waiting for them would show
				// every screen later. Everything else has to be in its place from the first frame.
				const [ { domInteractive } ] = performance.getEntriesByType( 'navigation' );
				if (
					( ! domInteractive || startTime < domInteractive ) &&
					sources.every( ( { node } ) =>
						( node?.nodeType === 3 ? node.parentElement : node )?.closest( 'table' )
					)
				) {
					continue;
				}
				for ( const { node, previousRect, currentRect } of sources ) {
					const element = node?.nodeType === 3 ? node.parentElement : node;
					window.layoutShifts.push(
						`${ element?.tagName.toLowerCase() }#${ element?.id }.${
							element?.className
						} from ${ previousRect.x }, ${ previousRect.y } to ${ currentRect.x }, ${ currentRect.y }`
					);
				}
			}
		} ).observe( { type: 'layout-shift', buffered: true } );
	} );

/**
 * Checks that nothing has moved, after the screen is complete.
 *
 * @param {Object} page The page.
 * @param {string} name What the user did.
 */
const expectNoShifts = async ( page, name ) => {
	await page.waitForLoadState( 'networkidle' );
	// What a script does with an answer.
	await page.waitForTimeout( 300 );
	expect.soft( await page.evaluate( () => window.layoutShifts ), name ).toEqual( [] );
	await page.evaluate( () => ( window.layoutShifts = [] ) );
};

test.describe( 'The admin app holds still', () => {
	test.beforeEach( ( { page } ) => watchShifts( page ) );

	for ( const size of SIZES ) {
		test( `while its screens load, ${ size.width } pixels wide`, async ( {
			admin,
			page,
		} ) => {
			test.slow();
			await page.setViewportSize( size );
			await loadScriptsLate( page );
			for ( const [ file, query ] of SCREENS ) {
				await admin.visitAdminPage( file, query );
				await expect( page.locator( '#wp-admin-app' ) ).toBeVisible();
				await expectNoShifts( page, `${ file } ${ query ?? '' }` );
			}
		} );
	}

	test( 'when the layout of the posts changes', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id: image } = await requestUtils.uploadMedia(
			'tests/e2e/assets/test-image.jpg'
		);
		for ( const title of [ 'A post with a long title', 'Short' ] ) {
			await requestUtils.createPost( {
				title,
				status: 'publish',
				featured_media: image,
			} );
		}
		await admin.visitAdminPage( 'edit.php' );
		await expectNoShifts( page, 'edit.php' );
		// The answer of the server comes when the user is not waiting for a movement anymore.
		await page.route( /edit\.php/, async ( route ) => {
			await new Promise( ( resolve ) => setTimeout( resolve, 900 ) );
			await route.continue();
		} );

		for ( const name of [ 'List', 'Table' ] ) {
			await page.getByRole( 'button', { name: 'Layout', exact: true } ).click();
			await page.getByRole( 'menuitemradio', { name, exact: true } ).click();
			await page.waitForTimeout( 1200 );
			await expectNoShifts( page, name );
		}
	} );

	for ( const mode of [ 'grid', 'list' ] ) {
		test( `while files upload, as a ${ mode }`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const image = 'tests/e2e/assets/test-image.jpg';
			await requestUtils.uploadMedia( image );
			await admin.visitAdminPage( 'upload.php', `mode=${ mode }` );
			await page.route( /async-upload\.php/, async ( route ) => {
				await new Promise( ( resolve ) => setTimeout( resolve, 900 ) );
				await route.continue();
			} );
			const items = page.locator(
				mode === 'grid' ? '.dataviews-view-grid__card' : '.dataviews-view-table tbody tr'
			);
			const count = await items.count();

			await page
				.locator( 'input[type="file"]' )
				.setInputFiles( [ image, image, 'tests/e2e/assets/late-content.php' ] );
			await expect( items ).toHaveCount( count + 3 );
			// They are on the screen now, and this is where all files stay.
			await page.evaluate( () => ( window.layoutShifts = [] ) );
			// The first file that was there before.
			const other = items.nth( 3 );
			const place = await other.boundingBox();
			const failed = items.first();
			await expect( failed.getByRole( 'alert' ) ).toContainText( 'not allowed' );

			await expect(
				page.getByTestId( 'snackbar' ).filter( { hasText: '2 files uploaded.' } )
			).toBeVisible( { timeout: 15000 } );
			await expect( failed.getByRole( 'alert' ) ).toBeVisible();
			// The server does not want this type, so another try can not help.
			await expect( failed.getByRole( 'button', { name: 'Try again' } ) ).toHaveCount( 0 );
			expect( await other.boundingBox() ).toMatchObject( { x: place.x, y: place.y } );
			await expectNoShifts( page, 'uploads' );

			await failed.hover();
			await failed.getByRole( 'button', { name: 'Remove' } ).click();
			await expect( items.getByRole( 'alert' ) ).toHaveCount( 0 );
		} );
	}

	test( 'when plugins add content later', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		const code = await readFile( 'tests/e2e/assets/late-content.php', 'utf8' );
		await addPagePlugin( page, muPlugin, 'late-content', code.replace( '<?php', '' ) );
		await admin.visitAdminPage( 'index.php' );
		await expect( page.locator( '#acme-late span' ) ).toBeVisible();
		// The browser remembers how high the widget is.
		await admin.visitAdminPage( 'edit.php' );
		await expect( page.locator( '#acme-box' ) ).toBeVisible();
		await expectNoShifts( page, 'a box at the end of the screen' );
		expect(
			await page.evaluate( () => {
				const [ list, box ] = [ '.dataviews-wrapper', '#acme-box' ].map(
					( selector ) =>
						document.querySelector( selector ).getBoundingClientRect()
				);
				return box.top >= list.bottom;
			} )
		).toBe( true );

		await admin.visitAdminPage( 'index.php' );
		await expect( page.locator( '#acme-late span' ) ).toBeVisible();
		await expectNoShifts( page, 'a widget' );
	} );
} );
