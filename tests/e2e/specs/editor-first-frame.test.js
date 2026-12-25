/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/*
 * A click on a post shows it at once, as a picture from the server, until the editor is ready.
 * `editor-canvas.test.js` checks that the picture looks like the editor.
 */

// The other tests are for the classic screens.
test.use( { extraHTTPHeaders: {} } );

const TEXT = 'The harbour is quiet in the morning.';
const CONTENT = `<!-- wp:paragraph --><p>${ TEXT }</p><!-- /wp:paragraph -->
<!-- wp:heading --><h2 class="wp-block-heading">Boats</h2><!-- /wp:heading -->
${ '<!-- wp:paragraph --><p>One more line about boats.</p><!-- /wp:paragraph -->\n'.repeat(
	40
) }`;

const getFrame = ( page ) => page.locator( '#wp-editor-first-frame' );
const getPicture = ( page ) =>
	page.frameLocator( '#wp-editor-first-frame iframe' );
const getEditor = ( page ) =>
	page.frameLocator( 'iframe[name="editor-canvas"]' );

/**
 * Opens an editor, so that this browser knows where its parts are, and then the list.
 *
 * @param {Object} fixtures The fixtures.
 * @param {number} id       The ID of a post.
 */
async function openList( { admin, page }, id ) {
	await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
	await page.evaluate( () =>
		window.wp.data
			.dispatch( 'core/preferences' )
			.set( 'core/edit-post', 'welcomeGuide', false )
	);
	await expect
		.poll( () =>
			page.evaluate( () => localStorage.getItem( 'wp-editor-places' ) )
		)
		.toContain( '"post"' );
	await admin.visitAdminPage( 'edit.php', 'posts_list=app' );
}

/**
 * Keeps the editor from starting until the test says so.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<Function>} Lets it start.
 */
async function holdEditor( page ) {
	let release;
	const released = new Promise( ( resolve ) => ( release = resolve ) );
	await page.route(
		/dist\/edit-post(\.min)?\.js|load-scripts\.php.*wp-edit-post/,
		async ( route ) => {
			await released;
			await route.continue();
		}
	);
	return release;
}

test.describe( 'A post while its editor loads', () => {
	let id;

	test.beforeAll( async ( { requestUtils } ) => {
		( { id } = await requestUtils.createPost( {
			title: 'A quiet harbour',
			content: CONTENT,
			status: 'publish',
		} ) );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/posts/${ id }`,
			params: { force: true },
		} );
	} );

	test( 'shows it where the editor has it, and goes on where the user was', async ( {
		admin,
		page,
	} ) => {
		await openList( { admin, page }, id );
		const release = await holdEditor( page );
		await page
			.getByRole( 'link', { name: 'A quiet harbour' } )
			.first()
			.click( { noWaitAfter: true } );
		await page.waitForURL( /post\.php/, { waitUntil: 'commit' } );

		const picture = getPicture( page );
		const text = picture.getByText( TEXT );
		await expect( text ).toBeVisible();
		await expect( getFrame( page ) ).toHaveAttribute(
			'aria-hidden',
			'true'
		);
		await expect( getFrame( page ).locator( 'button, a' ) ).toHaveCount( 0 );
		const place = await text.boundingBox();

		// At the start of the text.
		await page.mouse.click( place.x + 1, place.y + 10 );
		await page.keyboard.type( 'Look: no' );
		await page.keyboard.press( 'Backspace' );
		await page.keyboard.press( 'Backspace' );

		release();
		await expect( getFrame( page ) ).toHaveCount( 0 );
		const paragraph = getEditor( page ).getByText( TEXT );
		await expect( paragraph ).toHaveText( `Look: ${ TEXT }` );
		const { x, y, width } = await paragraph.boundingBox();
		expect( Math.abs( x - place.x ) ).toBeLessThan( 1 );
		expect( Math.abs( y - place.y ) ).toBeLessThan( 1 );
		expect( Math.abs( width - place.width ) ).toBeLessThan( 1 );

		await page.keyboard.type( 'very ' );
		await expect( paragraph ).toHaveText( `Look: very ${ TEXT }` );
	} );

	test( 'stays where the user scrolled to', async ( { admin, page } ) => {
		await openList( { admin, page }, id );
		const release = await holdEditor( page );
		await page
			.getByRole( 'link', { name: 'A quiet harbour' } )
			.first()
			.click( { noWaitAfter: true } );
		await page.waitForURL( /post\.php/, { waitUntil: 'commit' } );
		const place = await getPicture( page ).getByText( TEXT ).boundingBox();
		await page.mouse.move( place.x + 50, place.y + 50 );
		await page.mouse.wheel( 0, 400 );
		await expect
			.poll( async () => {
				const box = await getPicture( page )
					.getByText( TEXT )
					.boundingBox();
				return Math.round( place.y - box.y );
			} )
			.toBe( 400 );

		release();
		await expect( getFrame( page ) ).toHaveCount( 0 );
		const box = await getEditor( page ).getByText( TEXT ).boundingBox();
		expect( Math.abs( place.y - 400 - box.y ) ).toBeLessThan( 1 );
	} );

	test( 'opens the editor as always when the post could look different', async ( {
		admin,
		page,
	} ) => {
		await openList( { admin, page }, id );
		// What the server says then, see `wpGetEditorCanvas.php`.
		await page.route( /action=canvas/, ( route ) =>
			route.fulfill( {
				contentType: 'text/html',
				body: '<!DOCTYPE html><title></title>',
			} )
		);
		await page
			.getByRole( 'link', { name: 'A quiet harbour' } )
			.first()
			.click( { noWaitAfter: true } );
		await page.waitForURL( /post\.php/, { waitUntil: 'commit' } );
		await expect( getEditor( page ).getByText( TEXT ) ).toBeVisible();
		await expect( getFrame( page ) ).toHaveCount( 0 );
	} );

	test( 'goes away when the user stays on the list', async ( {
		admin,
		page,
	} ) => {
		await openList( { admin, page }, id );
		// The page of the editor needs long, and the user stops it. Playwright waits for the page, so this runs in the browser.
		await page.route( /post\.php\?post=\d+&action=edit/, () => {} );
		await page.evaluate( () => {
			const interval = setInterval( () => {
				const frame = document.getElementById(
					'wp-editor-first-frame'
				);
				if ( frame && 'visible' === frame.style.visibility ) {
					window.wasShown = true;
					// More than once, because the browser ignores it before it has asked for the page.
					window.stop();
				} else if ( window.wasShown ) {
					clearInterval( interval );
				}
			}, 50 );
		} );
		await page
			.getByRole( 'link', { name: 'A quiet harbour' } )
			.first()
			.click( { noWaitAfter: true } );
		await page.waitForFunction( () => window.wasShown );
		await expect( getFrame( page ) ).toHaveCount( 0 );
		await expect(
			page.getByRole( 'link', { name: 'A quiet harbour' } ).first()
		).toBeVisible();
	} );
} );
