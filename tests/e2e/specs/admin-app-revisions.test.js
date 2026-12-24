/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { signIn } from '../fixtures/user';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const field = ( page, name ) =>
	getApp( page )
		.locator( '.admin-app__revision-diff section' )
		.filter( { has: page.getByRole( 'heading', { name, exact: true } ) } );

const slider = ( page, name = 'Revision' ) =>
	getApp( page ).getByRole( 'slider', { name, exact: true } );

const compare = ( page ) =>
	getApp( page ).getByRole( 'checkbox', {
		name: 'Compare any two revisions',
	} );

const open = async ( page, id ) => {
	await page.goto( `/wp-admin/revision.php?revision=${ id }` );
	await page.waitForFunction( () =>
		Object.keys( document.querySelector( '#wp-admin-app h1' ) ).some(
			( key ) => key.startsWith( '__reactFiber' )
		)
	);
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Revisions in the admin app', () => {
	let page;
	let errors;

	/**
	 * Creates a post with revisions. Each one has its number in the text.
	 *
	 * @param {number} count How often the post changes.
	 * @param {string} args  More arguments.
	 * @return {Promise<{post_id: number, ids: number[]}>} The post, and its revisions from old to new.
	 */
	const createRevisions = ( count, args = '' ) =>
		page.evaluate(
			async ( query ) =>
				( await fetch( `admin-ajax.php?${ query }` ) ).json(),
			`action=e2e_revisions&count=${ count }${ args }`
		);

	test.beforeEach( async ( { loggedOutPage, muPlugin, userFactory } ) => {
		page = loggedOutPage;
		errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		await page.setViewportSize( { width: 1440, height: 1000 } );
		const plugin = await readFile(
			'tests/e2e/assets/admin-app-revisions.php',
			'utf8'
		);
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_revisions',
			plugin.replace( '<?php', '' )
		);
		const { username, password } = await userFactory.create( {
			roles: [ 'administrator' ],
		} );
		await signIn( page, username, password );
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Dashboard' } )
		).toBeVisible();
	} );

	test.afterEach( () => {
		expect( errors ).toEqual( [] );
	} );

	test( 'goes through the revisions, with the fields of plugins', async () => {
		const { ids } = await createRevisions( 6 );
		const last = ids.length - 1;

		// The first HTML has the difference.
		const html = await (
			await page.request.get(
				`/wp-admin/revision.php?revision=${ ids[ last ] }`
			)
		).text();
		const app = html.slice( html.indexOf( 'id="wp-admin-app"' ) );
		expect( app ).toMatch( /Text <ins>6<\/ins>/ );
		expect( app ).toContain( 'long ago' );

		await open( page, ids[ last ] );
		await expect( field( page, 'Content' ) ).toContainText( 'Text 5' );
		await expect( field( page, 'Content' ) ).toContainText( 'Text 6' );
		await expect( field( page, 'Subtitle' ) ).toContainText(
			'Subtitle of 6'
		);
		await expect(
			getApp( page ).getByText( 'Current', { exact: true } )
		).toBeVisible();
		await expect(
			getApp( page ).getByRole( 'button', {
				name: 'Restore this revision',
			} )
		).toBeDisabled();

		// The slider with the keyboard, the buttons, and the list.
		await slider( page ).focus();
		await page.keyboard.press( 'ArrowLeft' );
		await expect( field( page, 'Content' ) ).toContainText( 'Text 4' );
		await expect( page ).toHaveURL(
			new RegExp( `revision=${ ids[ last - 1 ] }$` )
		);
		await expect( slider( page ) ).toHaveAttribute(
			'aria-valuetext',
			/ by /
		);
		await getApp( page )
			.getByRole( 'button', { name: 'Previous revision' } )
			.click();
		await expect( field( page, 'Content' ) ).toContainText( 'Text 3' );
		await expect(
			field( page, 'Content' ).getByText( 'Text 5' )
		).toBeHidden();
		const radio = getApp( page ).locator(
			'.admin-app__revision-list input:checked'
		);
		await radio.focus();
		// The list has the newest one first.
		await page.keyboard.press( 'ArrowDown' );
		await expect( field( page, 'Content' ) ).toContainText( 'Text 2' );

		// The first one has nothing before it.
		await slider( page ).focus();
		await page.keyboard.press( 'Home' );
		await expect(
			getApp( page ).getByText( 'Nothing. This is the first revision.' )
		).toBeVisible();
		await expect( field( page, 'Title' ) ).toContainText( 'Night bus' );

		// The address opens the same one again.
		await page.reload();
		await expect(
			getApp( page ).getByText( 'Nothing. This is the first revision.' )
		).toBeVisible();
	} );

	test( 'compares any two revisions', async () => {
		const { ids } = await createRevisions( 6 );
		const last = ids.length - 1;
		await open( page, ids[ last ] );
		await compare( page ).click();
		await expect( slider( page, 'Older revision' ) ).toHaveValue(
			String( last - 1 )
		);
		await slider( page, 'Older revision' ).focus();
		await page.keyboard.press( 'ArrowLeft' );
		await page.keyboard.press( 'ArrowLeft' );
		await page.keyboard.press( 'ArrowLeft' );
		await expect( field( page, 'Content' ) ).toContainText( 'Text 2' );
		await expect( field( page, 'Content' ) ).toContainText( 'Text 6' );
		await expect( page ).toHaveURL(
			new RegExp( `from=${ ids[ last - 4 ] }&to=${ ids[ last ] }$` )
		);

		// The older one makes room for the newer one.
		await slider( page, 'Newer revision' ).focus();
		await page.keyboard.press( 'Home' );
		await expect( slider( page, 'Older revision' ) ).toHaveValue( '0' );
		await expect( slider( page, 'Newer revision' ) ).toHaveValue( '1' );

		// The list does the same.
		await getApp( page )
			.getByRole( 'radio', { name: /^Compare to:/ } )
			.nth( 1 )
			.click();
		await expect( slider( page, 'Newer revision' ) ).toHaveValue(
			String( last - 1 )
		);
		await expect( field( page, 'Content' ) ).toContainText( 'Text 5' );

		// The server draws the same from the address.
		await page.reload();
		await expect( compare( page ) ).toBeChecked();
		await expect( slider( page, 'Older revision' ) ).toHaveValue( '0' );
		await expect( field( page, 'Content' ) ).toContainText( 'Text 5' );
		await compare( page ).click();
		await expect( slider( page ) ).toHaveValue( String( last - 1 ) );
	} );

	test( 'loads the revisions around the current one ahead', async () => {
		const { ids } = await createRevisions( 200 );
		const last = ids.length - 1;
		const loaded = page.waitForResponse(
			( response ) =>
				/admin-ajax\.php/.test( response.url() ) &&
				/get-revision-diffs/.test( response.request().postData() ?? '' )
		);
		await open( page, ids[ last ] );
		await loaded;
		await expect(
			getApp( page ).locator( '.admin-app__revision-list li' )
		).toHaveCount( ids.length );

		// They are there without a request.
		await page.route( '**/admin-ajax.php', ( route ) => route.abort() );
		await slider( page ).focus();
		for ( const number of [ 199, 198, 197 ] ) {
			await page.keyboard.press( 'ArrowLeft' );
			await expect( field( page, 'Content' ) ).toContainText(
				`Text ${ number }`
			);
		}

		// One far away needs a request, and says when that fails.
		await slider( page ).fill( '20' );
		await expect(
			getApp( page ).getByText( 'The server could not be reached.' )
		).toBeVisible();
		await page.unrouteAll();
		await getApp( page )
			.getByRole( 'button', { name: 'Try again' } )
			.click();
		await expect( field( page, 'Content' ) ).toContainText( 'Text 20' );
	} );

	test( 'restores a revision and an autosave', async () => {
		const { post_id: id, ids } = await createRevisions( 3 );
		await open( page, ids[ 0 ] );
		const restore = getApp( page ).getByRole( 'button', {
			name: 'Restore this revision',
		} );

		// Offline, and with a nonce that is too old.
		await page.route( '**/revision.php?*action=restore*', ( route ) =>
			route.abort()
		);
		await restore.click();
		await expect(
			page
				.getByTestId( 'snackbar' )
				.filter( { hasText: 'The server could not be reached.' } )
		).toBeVisible();
		await page.unrouteAll();
		await page.route(
			'**/revision.php?*action=restore*',
			( route, request ) =>
				route.continue( {
					url: request
						.url()
						.replace( /_wpnonce=\w+/, '_wpnonce=old' ),
				} )
		);
		await restore.click();
		await expect(
			page
				.getByTestId( 'snackbar' )
				.filter( { hasText: 'The link you followed has expired.' } )
		).toBeVisible();
		await page.unrouteAll();
		await expect( restore ).toBeEnabled();

		await restore.click();
		await page.waitForURL( /post\.php\?.*message=5/ );
		expect( new URL( page.url() ).searchParams.get( 'post' ) ).toBe(
			String( id )
		);
		const getContent = () =>
			page.evaluate(
				( post ) =>
					window.wp.apiFetch( {
						path: `/wp/v2/posts/${ post }?context=edit`,
					} ),
				id
			);
		expect( ( await getContent() ).content.raw ).toBe( 'Text 1' );

		await page.goto( '/wp-admin/index.php' );
		const other = await createRevisions( 2, '&autosave=1' );
		await open( page, other.ids.at( -1 ) );
		await slider( page ).focus();
		await page.keyboard.press( 'End' );
		await expect( field( page, 'Content' ) ).toContainText(
			'Text of the autosave'
		);
		await expect(
			getApp( page ).getByText( /^Autosave by / )
		).toBeVisible();
		await expect(
			getApp( page ).getByRole( 'button', {
				name: 'Restore this autosave',
			} )
		).toBeEnabled();
	} );

	test( 'opens without a page load, and has the list on its own on a phone', async () => {
		const { ids } = await createRevisions( 3 );
		await page.waitForLoadState( 'networkidle' );
		await page.evaluate( ( id ) => {
			window.isSameDocument = true;
			const link = document.createElement( 'a' );
			link.href = `revision.php?revision=${ id }`;
			link.textContent = 'Compare';
			link.style = 'position: fixed; bottom: 0; right: 0';
			document.body.append( link );
		}, ids[ 2 ] );
		await page.getByRole( 'link', { name: 'Compare' } ).click();
		await expect( slider( page ) ).toBeVisible();
		await expect( field( page, 'Content' ) ).toContainText( 'Text 2' );
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);

		await page.setViewportSize( { width: 390, height: 844 } );
		const radio = getApp( page ).getByRole( 'radio' ).last();
		await expect( radio ).toBeHidden();
		await getApp( page )
			.getByRole( 'button', { name: 'All revisions' } )
			.click();
		await expect( radio ).toBeVisible();
	} );

	test( 'shows the classic screen without JavaScript', async ( {
		browser,
	} ) => {
		const { ids } = await createRevisions( 1 );
		const context = await browser.newContext( {
			baseURL: test.info().project.use.baseURL,
			javaScriptEnabled: false,
			storageState: await page.context().storageState(),
		} );
		const classicPage = await context.newPage();
		await classicPage.goto(
			`/wp-admin/revision.php?revision=${ ids[ 0 ] }`
		);
		await expect(
			classicPage.getByRole( 'heading', {
				name: 'Compare Revisions of “Night bus”',
			} )
		).toBeVisible();
		await context.close();
	} );
} );
