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

const row = ( page, text ) =>
	getApp( page ).getByRole( 'row' ).filter( { hasText: text } );

const box = ( page, name ) => getApp( page ).getByRole( 'region', { name } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const waitForReact = ( page ) =>
	page.waitForFunction( () =>
		Object.keys( document.querySelector( '#wp-admin-app h1' ) ).some(
			( key ) => key.startsWith( '__reactFiber' )
		)
	);

const address = ( page ) =>
	page.getByRole( 'textbox', { name: 'Web address' } );

const open = async ( page, path ) => {
	await page.goto( `/wp-admin/${ path }` );
	await waitForReact( page );
};

/**
 * Marks the page, to notice when it loads again.
 *
 * @param {Object} page The page.
 * @return {Promise<Function>} Checks that it is still the same page.
 */
const markPage = async ( page ) => {
	await page.evaluate( () => ( window.isSameDocument = true ) );
	return async () =>
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Links in the admin app', () => {
	let page;
	let ids;
	let errors;

	test.beforeEach( async ( { loggedOutPage, muPlugin, userFactory } ) => {
		page = loggedOutPage;
		errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		await page.setViewportSize( { width: 1440, height: 1000 } );
		const plugin = await readFile(
			'tests/e2e/assets/admin-app-links.php',
			'utf8'
		);
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_links',
			plugin.replace( '<?php', '' )
		);
		const { username, password } = await userFactory.create( {
			roles: [ 'administrator' ],
		} );
		await signIn( page, username, password );
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Dashboard' } )
		).toBeVisible();
		ids = await page.evaluate( async () =>
			( await fetch( 'admin-ajax.php?action=e2e_links' ) ).json()
		);
	} );

	test.afterEach( () => {
		expect( errors ).toEqual( [] );
	} );

	test( 'lists the links, with what plugins add', async () => {
		await waitForReact( page );
		const checkPage = await markPage( page );
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Links', exact: true } )
			.click();
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Links' } )
		).toBeVisible();
		await expect( getApp( page ).getByText( '3 links' ) ).toBeVisible();
		await expect(
			getApp( page ).getByRole( 'columnheader', { name: 'Icon' } )
		).toBeVisible();
		await expect( row( page, 'Bus Map' ) ).toContainText( 'None' );

		await getApp( page ).getByRole( 'searchbox' ).fill( 'diaries' );
		await expect( row( page, 'Bus Map' ) ).toBeHidden();
		await expect( row( page, 'Depot Diaries' ) ).toBeVisible();
		await getApp( page ).getByRole( 'searchbox' ).fill( '' );
		await expect( row( page, 'Bus Map' ) ).toBeVisible();

		// A category is a filter.
		await row( page, 'Bus Map' )
			.getByRole( 'link', { name: 'Friends' } )
			.click();
		await expect( row( page, 'Depot Diaries' ) ).toBeHidden();
		await expect( row( page, 'Bus Map' ) ).toBeVisible();
		await expect( page ).toHaveURL( /cat_id=\d+/ );
		await checkPage();

		await open( page, 'link-manager.php' );
		for ( const name of [ 'Bus Map', 'Timetables' ] ) {
			await row( page, name ).getByRole( 'checkbox' ).click();
		}
		await getApp( page )
			.getByRole( 'button', { name: 'Check with Acme' } )
			.click();
		await expect(
			getApp( page ).getByText( 'Acme checked 2 links.' )
		).toBeVisible();
	} );

	test( 'deletes links right away, and brings them back when that does not work', async () => {
		await open( page, 'link-manager.php' );
		const deleteRow = async ( name ) => {
			await row( page, name )
				.getByRole( 'button', { name: 'Actions' } )
				.click();
			await page.getByRole( 'menuitem', { name: 'Delete' } ).click();
			const dialog = page.getByRole( 'dialog' );
			await dialog.getByRole( 'button', { name: 'Delete' } ).click();
		};

		// Offline.
		await page.route( '**/link-manager.php?*action=delete*', ( route ) =>
			route.abort()
		);
		await deleteRow( 'Bus Map' );
		await expect(
			snackbar( page, 'The server could not be reached.' )
		).toBeVisible();
		await expect( row( page, 'Bus Map' ) ).toBeVisible();
		await page.unrouteAll();

		// With a nonce that is too old.
		await page.route(
			'**/link-manager.php?*action=delete*',
			( route, request ) =>
				route.continue( {
					url: request
						.url()
						.replace( /_wpnonce=\w+/, '_wpnonce=old' ),
				} )
		);
		await deleteRow( 'Bus Map' );
		await expect(
			snackbar( page, 'The link you followed has expired.' )
		).toBeVisible();
		await expect( row( page, 'Bus Map' ) ).toBeVisible();
		await page.unrouteAll();

		// The row goes before the server has answered.
		let answer;
		await page.route(
			'**/link-manager.php?*action=delete*',
			async ( route ) => {
				await new Promise( ( resolve ) => ( answer = resolve ) );
				await route.continue();
			}
		);
		await deleteRow( 'Bus Map' );
		await expect( row( page, 'Bus Map' ) ).toBeHidden();
		await expect( getApp( page ).getByText( '2 links' ) ).toBeVisible();
		await expect.poll( () => typeof answer ).toBe( 'function' );
		answer();
		await expect( snackbar( page, '1 link deleted.' ) ).toBeVisible();
		await page.unrouteAll();
		await page.reload();
		await expect( row( page, 'Depot Diaries' ) ).toBeVisible();
		await expect( row( page, 'Bus Map' ) ).toBeHidden();
	} );

	test( 'has the form in the first HTML, and the classic one without JavaScript', async ( {
		browser,
	} ) => {
		const html = await (
			await page.request.get(
				`/wp-admin/link.php?action=edit&link_id=${ ids[ 'Bus Map' ] }`
			)
		).text();
		const app = html.slice( html.indexOf( 'id="wp-admin-app"' ) );
		expect( app ).toContain( 'value="https://bus-map.example/"' );
		expect( app ).toContain( 'id="acme-icon-field"' );
		expect( app ).toContain( 'Acme has checked it.' );

		const context = await browser.newContext( {
			baseURL: test.info().project.use.baseURL,
			javaScriptEnabled: false,
			storageState: await page.context().storageState(),
		} );
		const classicPage = await context.newPage();
		await classicPage.goto(
			`/wp-admin/link.php?action=edit&link_id=${ ids[ 'Bus Map' ] }`
		);
		await classicPage.getByLabel( 'Description' ).fill( 'Without scripts' );
		await classicPage
			.getByRole( 'button', { name: 'Update Link' } )
			.click();
		await expect(
			classicPage.getByRole( 'link', { name: 'Edit “Bus Map”' } )
		).toBeVisible();
		await context.close();
		// WordPress remembers that the classic screen was open.
		await open(
			page,
			`link.php?action=edit&link_id=${ ids[ 'Bus Map' ] }&admin_screen=app`
		);
		await expect( page.getByLabel( 'Description' ) ).toHaveValue(
			'Without scripts'
		);
	} );

	test( 'adds and edits a link', async () => {
		await open( page, 'link-manager.php' );
		const checkPage = await markPage( page );
		await getApp( page ).getByRole( 'link', { name: 'Add Link' } ).click();
		const name = page.getByLabel( 'Name', { exact: true } );
		const save = getApp( page ).getByRole( 'button', { name: 'Save' } );
		await expect( name ).toBeVisible();
		await expect( save ).toBeDisabled();

		// The script of the plugin follows the name.
		await expect( box( page, 'Acme Preview' ) ).toContainText(
			'The link is new.'
		);
		await name.fill( 'Night Buses' );
		await expect( box( page, 'Acme Preview' ) ).toContainText(
			'The link is Night Buses.'
		);
		await expect( save ).toBeEnabled();

		// The address is missing.
		await save.click();
		await expect( address( page ) ).toBeFocused();
		await address( page ).fill( 'https://night-buses.example/' );

		// A new category.
		const categories = box( page, 'Categories' );
		await categories
			.getByRole( 'button', { name: 'Add category' } )
			.click();
		await categories.getByLabel( 'New category' ).fill( 'Reading' );
		await page.keyboard.press( 'Enter' );
		await expect( categories.getByRole( 'alert' ) ).toHaveText(
			'No category was added. It may exist already.'
		);
		await categories.getByLabel( 'New category' ).fill( 'Night' );
		await page.keyboard.press( 'Enter' );
		await expect(
			categories.getByRole( 'checkbox', { name: 'Night' } )
		).toBeChecked();

		await box( page, 'Target' )
			.getByRole( 'radio', { name: 'New window or tab' } )
			.click();
		const relationship = box( page, 'Link Relationship (XFN)' );
		await relationship.getByRole( 'checkbox', { name: 'Friend' } ).click();
		await relationship.getByRole( 'checkbox', { name: 'Contact' } ).click();
		await relationship
			.getByRole( 'checkbox', { name: 'Met in person' } )
			.click();
		await expect(
			relationship.getByLabel( 'Value of the rel attribute' )
		).toHaveValue( 'contact met' );
		await getApp( page )
			.getByRole( 'switch', { name: 'Keep this link private' } )
			.click();
		await page.getByLabel( 'Icon', { exact: true } ).fill( 'Moon' );
		await save.click();

		// WordPress stays here, for the next one.
		await expect( getApp( page ).getByText( 'Link added.' ) ).toBeVisible();
		await expect( name ).toHaveValue( '' );
		await expect(
			getApp( page ).getByRole( 'switch', {
				name: 'Keep this link private',
			} )
		).not.toBeChecked();
		await expect(
			categories.getByRole( 'checkbox', { name: 'Night' } )
		).not.toBeChecked();
		await expect( save ).toBeDisabled();

		await page
			.locator( '#adminmenu .wp-has-current-submenu .wp-submenu' )
			.getByRole( 'link', { name: 'All Links' } )
			.click();
		const link = row( page, 'Night Buses' );
		await expect( link ).toContainText( 'Night' );
		await expect( link ).toContainText( 'contact met' );
		await expect( link ).toContainText( 'No' );
		await expect( link ).toContainText( 'Moon' );

		await link.getByRole( 'link', { name: 'Night Buses' } ).click();
		await expect( address( page ) ).toHaveValue(
			'https://night-buses.example/'
		);
		await expect(
			box( page, 'Target' ).getByRole( 'radio', {
				name: 'New window or tab',
			} )
		).toBeChecked();
		await expect( page.getByLabel( 'Icon', { exact: true } ) ).toHaveValue(
			'Moon'
		);
		await expect( save ).toBeDisabled();
		await box( page, 'Advanced' )
			.getByRole( 'combobox', { name: 'Rating' } )
			.click();
		await page.getByRole( 'option', { name: '7' } ).click();
		await expect( save ).toBeEnabled();
		await save.click();
		await expect( snackbar( page, 'Link updated.' ) ).toBeVisible();
		await expect( row( page, 'Night Buses' ) ).toContainText( '7' );

		// Delete it in the form.
		await row( page, 'Night Buses' )
			.getByRole( 'link', { name: 'Night Buses' } )
			.click();
		await getApp( page ).getByRole( 'button', { name: 'Delete' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Delete link' } )
			.click();
		await expect(
			getApp( page ).getByText( '1 link deleted.' )
		).toBeVisible();
		await expect( row( page, 'Depot Diaries' ) ).toBeVisible();
		await expect( row( page, 'Night Buses' ) ).toBeHidden();
		await checkPage();
	} );

	test( 'keeps what someone typed when the server does not save it', async () => {
		await open(
			page,
			`link.php?action=edit&link_id=${ ids[ 'Bus Map' ] }`
		);
		const description = page.getByLabel( 'Description' );
		const save = getApp( page ).getByRole( 'button', { name: 'Save' } );
		await description.fill( 'All stops' );
		await page.getByLabel( 'Icon', { exact: true } ).fill( 'Bus' );

		for ( const [ message, answer ] of Object.entries( {
			'The server could not be reached.': ( route ) => route.abort(),
			'The link you followed has expired.': ( route, request ) =>
				route.continue( {
					postData: request
						.postDataBuffer()
						.toString( 'latin1' )
						.replace( /(name="_wpnonce"\s+)\w+/, '$1old' ),
				} ),
		} ) ) {
			await page.route( '**/link.php', answer );
			await save.click();
			await expect( snackbar( page, message ) ).toBeVisible();
			await expect( description ).toHaveValue( 'All stops' );
			await expect(
				page.getByLabel( 'Icon', { exact: true } )
			).toHaveValue( 'Bus' );
			await expect( save ).toBeEnabled();
			await page.unrouteAll();
		}

		// It asks before that is lost.
		let question;
		page.once( 'dialog', ( dialog ) => {
			question = dialog.type();
			void dialog.dismiss();
		} );
		await page
			.locator( '#adminmenu .wp-has-current-submenu .wp-submenu' )
			.getByRole( 'link', { name: 'All Links' } )
			.click();
		await expect.poll( () => question ).toBeTruthy();
		await expect( description ).toHaveValue( 'All stops' );

		await save.click();
		await expect( snackbar( page, 'Link updated.' ) ).toBeVisible();
		await expect( row( page, 'Bus Map' ) ).toContainText( 'Bus' );
	} );

	test( 'moves, closes and hides the boxes', async () => {
		const path = `link.php?action=edit&link_id=${ ids[ 'Bus Map' ] }`;
		await open( page, path );
		const icon = page.getByLabel( 'Icon', { exact: true } );
		await icon.fill( 'Not saved yet' );
		const getOrder = ( context ) =>
			page
				.locator( `#${ context }-sortables .postbox:visible` )
				.evaluateAll( ( boxes ) => boxes.map( ( { id } ) => id ) );
		expect( await getOrder( 'side' ) ).toEqual( [ 'acme-icon' ] );
		expect( await getOrder( 'normal' ) ).toEqual( [
			'acme-preview',
			'linkcategorydiv',
			'linktargetdiv',
			'linkxfndiv',
			'linkadvanceddiv',
		] );

		const runOption = async ( name, option ) => {
			const saved = page.waitForResponse( '**/admin-ajax.php' );
			await page
				.getByRole( 'button', { name: `Options for ${ name }` } )
				.click();
			await page.getByRole( 'menuitem', { name: option } ).click();
			await saved;
		};
		await runOption( 'Categories', 'Move to the next column' );
		expect( await getOrder( 'side' ) ).toEqual( [
			'acme-icon',
			'linkcategorydiv',
		] );
		await runOption( 'Target', 'Hide from this screen' );
		await expect( box( page, 'Target' ) ).toBeHidden();
		const closed = page.waitForResponse( '**/admin-ajax.php' );
		await page
			.getByRole( 'button', { name: 'Collapse Acme Preview' } )
			.click();
		await closed;
		await expect( box( page, 'Acme Preview' ).locator( 'p' ) ).toBeHidden();
		await expect( icon ).toHaveValue( 'Not saved yet' );

		// It is the same after a page load, and on the classic screen.
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await open( page, path );
		expect( await getOrder( 'side' ) ).toEqual( [
			'acme-icon',
			'linkcategorydiv',
		] );
		await expect( box( page, 'Target' ) ).toBeHidden();
		await expect( box( page, 'Acme Preview' ).locator( 'p' ) ).toBeHidden();
		await page.goto( `/wp-admin/${ path }&admin_screen=classic` );
		await expect(
			page.locator( '#side-sortables > .postbox' )
		).toHaveCount( 3 );
		await expect( page.locator( '#linktargetdiv' ) ).toBeHidden();
		await expect( page.locator( '#acme-preview' ) ).toHaveClass( /closed/ );

		// Show it again, and see what happens without a connection.
		await open( page, `${ path }&admin_screen=app` );
		await page
			.getByRole( 'button', { name: 'Show on this screen' } )
			.click();
		await page.route( '**/admin-ajax.php', ( route ) => route.abort() );
		await page.getByRole( 'menuitemcheckbox', { name: 'Target' } ).click();
		await expect(
			snackbar( page, 'The boxes are as they were before.' )
		).toBeVisible();
		await expect( box( page, 'Target' ) ).toBeHidden();
		await page.unrouteAll();
		const target = page.getByRole( 'menuitemcheckbox', { name: 'Target' } );
		if ( ! ( await target.isVisible() ) ) {
			await page
				.getByRole( 'button', { name: 'Show on this screen' } )
				.click();
		}
		await target.click();
		await page.keyboard.press( 'Escape' );
		await expect( box( page, 'Target' ) ).toBeVisible();
	} );

	test( 'shows one panel at a time on a phone, also when something is missing', async () => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await open( page, 'link-add.php' );
		await page.getByLabel( 'Name', { exact: true } ).fill( 'Night Buses' );
		await getApp( page ).getByRole( 'button', { name: 'Details' } ).click();
		const save = getApp( page ).getByRole( 'button', { name: 'Save' } );
		await expect( save ).toBeVisible();
		await save.click();
		await expect( address( page ) ).toBeVisible();
		await expect( address( page ) ).toBeFocused();
	} );
} );
