/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { PLUGINS, UPGRADER } from '../utils/locks';
import { markPage, waitForReact } from '../utils/admin-app';

const PLUGIN = 'e2e-files/e2e-files';
const EDITOR = `plugin=${ PLUGIN }.php`;

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const getTree = ( page ) => getApp( page ).getByRole( 'tree' );

const getFile = ( page, name ) =>
	getTree( page ).getByRole( 'treeitem', { name, exact: true } );

const getPanel = ( page, path ) =>
	getApp( page ).getByRole( 'region', { name: path, exact: true } );

const getSave = ( page ) =>
	getApp( page ).getByRole( 'button', { name: 'Save' } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const getCode = ( page ) =>
	page.evaluate(
		() =>
			document.querySelector( '.CodeMirror' )?.CodeMirror.getValue() ??
			document.querySelector( '#newcontent' ).value
	);

/**
 * Types at the start of a line of the code.
 *
 * @param {Object} page The page.
 * @param {number} line The line. The first one is 0.
 * @param {string} text The text.
 */
const type = async ( page, line, text ) => {
	await expect( getApp( page ).locator( '.CodeMirror' ) ).toBeVisible();
	await page.evaluate( ( number ) => {
		const { CodeMirror } = document.querySelector( '.CodeMirror' );
		CodeMirror.focus();
		CodeMirror.setCursor( number, 0 );
	}, line );
	await page.keyboard.insertText( text );
};

const getSavedFile = async ( page, file ) => {
	const response = await page.request.get(
		`/wp-admin/plugin-editor.php?${ EDITOR }&file=${ file }`,
		{ headers: { 'X-E2E-Classic-Screens': '1' } }
	);
	const html = await response.text();
	return page.evaluate(
		( text ) =>
			new DOMParser()
				.parseFromString( text, 'text/html' )
				.querySelector( '#newcontent' ).value,
		html
	);
};

test.use( { extraHTTPHeaders: {} } );

test.describe(
	'The editors for files in the admin app',
	{ lock: [ PLUGINS, UPGRADER ] },
	() => {
		let errors;

		test.beforeEach( async ( { muPlugin, page } ) => {
			errors = [];
			page.on( 'pageerror', ( { message } ) => errors.push( message ) );
			const plugin = String(
				await readFile( 'tests/e2e/assets/admin-app-file-editors.php' )
			);
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_file_editors',
				plugin.replace( '<?php', '' )
			);
			const response = await page.request.get(
				'/wp-admin/index.php?e2e-files=create'
			);
			expect( await response.text() ).toContain( 'Done.' );
			await page.request.post( '/wp-admin/admin-ajax.php', {
				form: {
					action: 'dismiss-wp-pointer',
					pointer: 'plugin_editor_notice',
				},
			} );
		} );

		test.afterEach( async ( { page, requestUtils } ) => {
			await page.context().setOffline( false );
			await requestUtils.rest( {
				method: 'PUT',
				path: `/wp/v2/plugins/${ PLUGIN }`,
				data: { status: 'inactive' },
			} );
			await page.request.get( '/wp-admin/index.php?e2e-files=delete' );
			expect( errors ).toEqual( [] );
		} );

		test( 'opens from the menu, and saves a file', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'users.php' );
			await expect(
				getApp( page ).getByRole( 'heading', { level: 1 } )
			).toHaveText( 'Users' );
			const expectSamePage = await markPage( page );
			await page.locator( '#menu-plugins > a' ).hover();
			await page
				.locator( '#menu-plugins' )
				.getByRole( 'link', { name: 'Plugin File Editor' } )
				.click();
			const app = getApp( page );
			await expect( app.getByRole( 'heading', { level: 1 } ) ).toHaveText(
				'Edit plugins'
			);

			await app
				.getByRole( 'combobox', { name: 'Select plugin to edit' } )
				.click();
			await page.getByRole( 'option', { name: 'E2E Files' } ).click();
			await expect( app ).toContainText( 'Editing E2E Files (inactive)' );
			await expect( getFile( page, 'e2e-files.php' ) ).toHaveAttribute(
				'aria-current',
				'page'
			);

			await getTree( page ).getByText( 'includes' ).click();
			await getFile( page, 'functions.php' ).click();
			await expect(
				getPanel( page, 'e2e-files/includes/functions.php' )
			).toBeVisible();
			await expect( page ).toHaveURL(
				/file=e2e-files%2Fincludes%2Ffunctions\.php/
			);
			await expect( getSave( page ) ).toBeDisabled();

			await type( page, 1, '// Changed.\n' );
			await expect( getSave( page ) ).toBeEnabled();
			await getSave( page ).click();
			await expect(
				snackbar( page, 'File edited successfully.' )
			).toBeVisible();
			await expect( getSave( page ) ).toBeDisabled();
			await expectSamePage();
			expect(
				await getSavedFile( page, 'e2e-files/includes/functions.php' )
			).toBe( '<?php\n// Changed.\n// The functions.\n' );

			// With the keyboard, and what is on the server after going back.
			await type( page, 1, '// Twice.\n' );
			await expect( getSave( page ) ).toBeEnabled();
			const saved = page.waitForResponse( '**/admin-ajax.php' );
			await page.keyboard.press( 'ControlOrMeta+s' );
			await saved;
			await expect( getSave( page ) ).toBeDisabled();
			await expect( getSave( page ) ).not.toHaveClass( /is-busy/ );
			await getFile( page, 'e2e-files.php' ).click();
			await expect(
				getPanel( page, 'e2e-files/e2e-files.php' )
			).toBeVisible();
			await page.goBack();
			await expect(
				getPanel( page, 'e2e-files/includes/functions.php' )
			).toBeVisible();
			await expect
				.poll( () => getCode( page ) )
				.toBe( '<?php\n// Twice.\n// Changed.\n// The functions.\n' );
			await expectSamePage();
		} );

		test( 'takes back a change that breaks the site, and says so', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await requestUtils.rest( {
				method: 'PUT',
				path: `/wp/v2/plugins/${ PLUGIN }`,
				data: { status: 'active' },
			} );
			await admin.visitAdminPage(
				'plugin-editor.php',
				`${ EDITOR }&file=e2e-files/e2e-files.php`
			);
			const panel = getPanel( page, 'e2e-files/e2e-files.php' );
			await expect( panel ).toContainText(
				'Making changes to active plugins is not recommended.'
			);
			const before = await getCode( page );
			// Only breaks the requests that WordPress checks the file with.
			await type(
				page,
				6,
				"if ( isset( $_GET['wp_scrape_key'] ) ) {\n\te2e_missing();\n}\n"
			);
			await getSave( page ).click();
			await expect( panel ).toContainText(
				'Your PHP code changes were not applied due to an error on line 8'
			);
			await expect( panel ).toContainText( 'e2e_missing' );
			// The change is still there, to correct it.
			expect( await getCode( page ) ).toContain( 'e2e_missing' );
			await expect( getSave( page ) ).toBeEnabled();
			expect(
				await getSavedFile( page, 'e2e-files/e2e-files.php' )
			).toBe( before );
		} );

		test( 'says when a file was not saved', async ( { admin, page } ) => {
			await admin.visitAdminPage(
				'plugin-editor.php',
				`${ EDITOR }&file=e2e-files/includes/functions.php`
			);
			const panel = getPanel( page, 'e2e-files/includes/functions.php' );
			await type( page, 1, '// Changed.\n' );

			await page.context().setOffline( true );
			await getSave( page ).click();
			await expect( panel ).toContainText( /connection|offline/i );
			await page.context().setOffline( false );

			await page.route( '**/admin-ajax.php', ( route ) => {
				const data = new URLSearchParams( route.request().postData() );
				data.set( 'nonce', 'old' );
				return route.continue( { postData: data.toString() } );
			} );
			await getSave( page ).click();
			await expect( panel ).toContainText( 'This page is out of date.' );
			await page.unroute( '**/admin-ajax.php' );

			await page.route( '**/admin-ajax.php', ( route ) => {
				const data = new URLSearchParams( route.request().postData() );
				data.set( 'plugin', 'e2e-missing.php' );
				return route.continue( { postData: data.toString() } );
			} );
			await getSave( page ).click();
			await expect( panel ).toContainText(
				'An error occurred while saving your changes.'
			);
			await page.unroute( '**/admin-ajax.php' );

			expect( await getCode( page ) ).toContain( '// Changed.' );
			await getSave( page ).click();
			await expect(
				snackbar( page, 'File edited successfully.' )
			).toBeVisible();
			await expect( panel ).not.toContainText( 'An error occurred' );
		} );

		test( 'asks before changes are lost', async ( { admin, page } ) => {
			await admin.visitAdminPage(
				'plugin-editor.php',
				`${ EDITOR }&file=e2e-files/includes/functions.php`
			);
			await type( page, 1, '// Changed.\n' );
			await expect( getSave( page ) ).toBeEnabled();

			const messages = [];
			page.once( 'dialog', ( dialog ) => {
				messages.push( dialog.message() );
				void dialog.dismiss();
			} );
			await getFile( page, 'e2e-files.php' ).click();
			await expect
				.poll( () => messages )
				.toEqual( [ expect.stringContaining( 'unsaved changes' ) ] );
			expect( await getCode( page ) ).toContain( '// Changed.' );

			page.once( 'dialog', ( dialog ) => dialog.accept() );
			await getFile( page, 'e2e-files.php' ).click();
			await expect(
				getPanel( page, 'e2e-files/e2e-files.php' )
			).toBeVisible();

			// The next file waits for one that is being saved, and the message shows there too.
			await type( page, 1, '// Late.\n' );
			await expect( getSave( page ) ).toBeEnabled();
			let answer;
			await page.route( '**/admin-ajax.php', async ( route ) => {
				await new Promise( ( resolve ) => ( answer = resolve ) );
				await route.continue();
			} );
			await getSave( page ).click();
			page.once( 'dialog', ( dialog ) => dialog.accept() );
			await getFile( page, 'functions.php' ).click();
			await expect.poll( () => typeof answer ).toBe( 'function' );
			answer();
			await expect(
				getPanel( page, 'e2e-files/includes/functions.php' )
			).toBeVisible();
			await expect(
				snackbar( page, 'File edited successfully.' )
			).toBeVisible();
			await page.unroute( '**/admin-ajax.php' );
			await getFile( page, 'e2e-files.php' ).click();
			await expect.poll( () => getCode( page ) ).toContain( '// Late.' );

			// Nothing to ask about when the change is taken back.
			await type( page, 1, '// Changed.\n' );
			await expect( getSave( page ) ).toBeEnabled();
			await page.keyboard.press( 'ControlOrMeta+z' );
			await expect( getSave( page ) ).toBeDisabled();
			await getFile( page, 'functions.php' ).click();
			await expect(
				getPanel( page, 'e2e-files/includes/functions.php' )
			).toBeVisible();
		} );

		test( 'finds mistakes, and saves them only when asked', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage(
				'plugin-editor.php',
				`${ EDITOR }&file=e2e-files/assets/script.js`
			);
			const panel = getPanel( page, 'e2e-files/assets/script.js' );
			await type( page, 1, '' );
			await page.keyboard.type( 'const = 1;' );
			// It would only be in the way while someone types.
			await expect(
				getApp( page )
					.locator( '.CodeMirror-lint-marker-error' )
					.first()
			).toBeVisible();
			await getSave( page ).click();
			await expect( panel ).toContainText(
				'which must be fixed before you can update this file.'
			);
			await expect( getSave( page ) ).toBeDisabled();
			await panel
				.getByRole( 'checkbox', { name: /^Update anyway/ } )
				.check();
			await getSave( page ).click();
			await expect(
				snackbar( page, 'File edited successfully.' )
			).toBeVisible();
		} );

		test( 'shows large files, and those that nobody can change', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage(
				'plugin-editor.php',
				`${ EDITOR }&file=e2e-files/assets/large.css`
			);
			await expect(
				getApp( page ).locator( '.CodeMirror' )
			).toBeVisible();
			expect( ( await getCode( page ) ).length ).toBe( 380000 );

			await getTree( page ).getByText( 'includes' ).click();
			await getFile( page, 'read-only.php' ).click();
			const panel = getPanel( page, 'e2e-files/includes/read-only.php' );
			await expect( panel ).toContainText(
				'You need to make this file writable before you can save your changes.'
			);
			await expect( getSave( page ) ).toHaveCount( 0 );
			await type( page, 1, 'No' );
			expect( await getCode( page ) ).toBe(
				'<?php\n// Nobody can change this.\n'
			);
		} );

		test( 'works with the keyboard', async ( { admin, page } ) => {
			await admin.visitAdminPage(
				'plugin-editor.php',
				`${ EDITOR }&file=e2e-files/e2e-files.php`
			);
			await expect(
				getApp( page ).locator( '.CodeMirror' )
			).toBeVisible();
			await getFile( page, 'e2e-files.php' ).focus();
			await page.keyboard.press( 'i' );
			const folder = getFile( page, 'includes' );
			await expect( folder ).toBeFocused();
			await expect( folder ).toHaveAttribute( 'aria-expanded', 'false' );
			await page.keyboard.press( 'ArrowRight' );
			await expect( folder ).toHaveAttribute( 'aria-expanded', 'true' );
			await page.keyboard.press( 'ArrowRight' );
			await expect( getFile( page, 'functions.php' ) ).toBeFocused();
			await page.keyboard.press( 'ArrowDown' );
			await expect( getFile( page, 'read-only.php' ) ).toBeFocused();
			// The folders are after the files.
			await page.keyboard.press( 'ArrowDown' );
			await expect( getFile( page, 'admin' ) ).toBeFocused();
			await page.keyboard.press( 'ArrowLeft' );
			await expect( folder ).toBeFocused();
			await page.keyboard.press( 'f' );
			await page.keyboard.press( 'Enter' );
			await expect(
				getPanel( page, 'e2e-files/includes/functions.php' )
			).toBeVisible();

			// The Tab key belongs to the code, until the Escape key.
			await type( page, 1, '' );
			await page.keyboard.press( 'Tab' );
			expect( await getCode( page ) ).toBe(
				'<?php\n\t// The functions.\n'
			);
			await page.keyboard.press( 'Escape' );
			await page.keyboard.press( 'Tab' );
			await expect( getSave( page ) ).toBeFocused();
		} );

		test( 'finds the documentation of a function', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage(
				'plugin-editor.php',
				`${ EDITOR }&file=e2e-files/e2e-files.php`
			);
			const app = getApp( page );
			const lookUp = app.getByRole( 'button', { name: 'Look Up' } );
			await expect( lookUp ).toBeDisabled();
			await app
				.getByRole( 'combobox', { name: 'Documentation' } )
				.click();
			await page.getByRole( 'option', { name: 'add_filter()' } ).click();
			await page
				.context()
				.route( 'https://api.wordpress.org/**', ( route ) =>
					route.fulfill( { body: 'Documentation' } )
				);
			const opened = page.waitForEvent( 'popup' );
			await lookUp.click();
			const popup = await opened;
			expect( popup.url() ).toMatch(
				/^https:\/\/api\.wordpress\.org\/core\/handbook\/1\.0\/\?.*function=add_filter/
			);
			await popup.close();
		} );

		test( 'warns before the first use, and knows child themes', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'users.php' );
			await admin.visitAdminPage(
				'theme-editor.php',
				'theme=e2e-files-theme'
			);
			const app = getApp( page );
			const dialog = page.getByRole( 'dialog', { name: 'Heads up!' } );
			await expect( dialog ).toContainText(
				'You appear to be making direct edits to your theme'
			);
			await expect(
				dialog.getByRole( 'link', { name: 'Go back' } )
			).toHaveAttribute( 'href', /\/wp-admin\// );
			const dismissed = page.waitForResponse( '**/admin-ajax.php' );
			await dialog
				.getByRole( 'button', { name: 'I understand' } )
				.click();
			await dismissed;
			await expect( dialog ).toBeHidden();

			await expect( app ).toContainText(
				'This child theme inherits templates from a parent theme, Twenty Twenty-One.'
			);
			await expect(
				getTree( page ).getByRole( 'treeitem', {
					name: /^functions\.php/,
				} )
			).toContainText( 'Theme Functions' );

			await page.reload();
			await expect( app.locator( '.CodeMirror' ) ).toBeVisible();
			await expect( dialog ).toBeHidden();

			const expectSamePage = await markPage( page );
			await app
				.getByRole( 'link', { name: 'Twenty Twenty-One' } )
				.click();
			await expect( app ).toContainText( 'Editing Twenty Twenty-One' );
			await expectSamePage();
		} );

		test( 'shows the files or the code on a phone', async ( {
			admin,
			page,
		} ) => {
			await page.setViewportSize( { width: 390, height: 844 } );
			await admin.visitAdminPage( 'plugin-editor.php', EDITOR );
			const app = getApp( page );
			const code = app.locator( '.CodeMirror' );
			await expect( getFile( page, 'e2e-files.php' ) ).toBeVisible();
			await expect( code ).toBeHidden();
			await waitForReact( page );
			await getFile( page, 'e2e-files.php' ).click();
			await expect( code ).toBeVisible();
			await expect( getTree( page ) ).toBeHidden();
			await expect( code ).toContainText( 'Plugin Name: E2E Files' );
			await getPanel( page, 'e2e-files/e2e-files.php' )
				.getByRole( 'button', { name: 'Back' } )
				.click();
			await expect( getFile( page, 'e2e-files.php' ) ).toBeFocused();
		} );

		test( 'works for people who turned off the colors of the syntax', async ( {
			admin,
			muPlugin,
			page,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_no_colors',
				`add_filter( 'get_user_metadata', fn( $value, $user, $key ) => 'syntax_highlighting' === $key ? array( 'false' ) : $value, 10, 3 );`
			);
			await admin.visitAdminPage(
				'plugin-editor.php',
				`${ EDITOR }&file=e2e-files/includes/functions.php`
			);
			const code = getApp( page ).getByRole( 'textbox', {
				name: 'Selected file content: e2e-files/includes/functions.php',
			} );
			await expect( getSave( page ) ).toBeDisabled();
			await code.fill( '<?php\n// Changed.\n' );
			await getSave( page ).click();
			await expect(
				snackbar( page, 'File edited successfully.' )
			).toBeVisible();
			await expect( getSave( page ) ).toBeDisabled();
			await expect( getApp( page ).locator( '.CodeMirror' ) ).toHaveCount(
				0
			);
			expect(
				await getSavedFile( page, 'e2e-files/includes/functions.php' )
			).toBe( '<?php\n// Changed.\n' );
		} );

		test( 'is in the first HTML, and works without JavaScript', async ( {
			browser,
			page,
		} ) => {
			const url = `/wp-admin/plugin-editor.php?${ EDITOR }`;
			const html = await ( await page.request.get( url ) ).text();
			const app = html.slice( html.indexOf( 'id="wp-admin-app"' ) );
			expect( app ).toContain( 'admin-app__files' );
			expect( app ).toContain( '* Plugin Name: E2E Files' );

			const context = await browser.newContext( {
				javaScriptEnabled: false,
				storageState: await page.context().storageState(),
			} );
			const classic = await context.newPage();
			await classic.goto(
				new URL(
					`${ url }&file=e2e-files/includes/functions.php`,
					test.info().project.use.baseURL
				).href
			);
			await classic
				.locator( '#newcontent' )
				.fill( '<?php\n// Without JavaScript.\n' );
			await classic.getByRole( 'button', { name: 'Update File' } ).click();
			await expect( classic.locator( '#message' ) ).toContainText(
				'File edited successfully.'
			);
			await context.close();
			// WordPress remembers that this user had the classic screen.
			await page.request.get( `${ url }&admin_screen=app` );
			await page.goto( url );
			await expect( getTree( page ) ).toBeVisible();
		} );
	}
);
