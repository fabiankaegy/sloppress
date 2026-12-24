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
import { markPage } from '../utils/admin-app';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const row = ( page, text ) =>
	getApp( page )
		.locator( '.dataviews-view-table tr' )
		.filter( { hasText: text } );

const runRowAction = async ( page, text, name ) => {
	await row( page, text ).getByRole( 'button', { name: 'Actions' } ).click();
	await page.getByRole( 'menuitem', { name } ).click();
};

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const quickEdit = ( page ) => page.locator( '.inline-editor' );

test.use( { extraHTTPHeaders: {} } );

/*
 * The app has the records of most post types. For the others, it shows the table that
 * WordPress prints, with everything that plugins do to it.
 */
test.describe( 'Lists of posts with a table of a plugin in the admin app', () => {
	let page;
	let errors;

	const expectSamePage = async () =>
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);

	test.beforeEach( async ( { loggedOutPage, muPlugin, userFactory } ) => {
		page = loggedOutPage;
		errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		await page.setViewportSize( { width: 1280, height: 1000 } );
		const plugin = await readFile(
			'tests/e2e/assets/posts-table.php',
			'utf8'
		);
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_posts_table',
			plugin.replace( '<?php', '' )
		);
		const { username, password } = await userFactory.create( {
			roles: [ 'administrator' ],
		} );
		await signIn( page, username, password );
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Dashboard' } )
		).toBeVisible();
		await markPage( page );
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Teas', exact: true } )
			.first()
			.click();
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Teas', exact: true } )
		).toBeVisible();
	} );

	test.afterEach( () => {
		expect( errors ).toEqual( [] );
	} );

	test( 'has the columns of the plugin, searches and filters', async () => {
		await expect( row( page, 'Sencha' ) ).toContainText( 'Draft' );
		await expect( row( page, 'Oolong' ) ).toContainText( '€' );

		await getApp( page )
			.getByRole( 'link', { name: /^Draft/ } )
			.click();
		await expect( row( page, 'Oolong' ) ).toHaveCount( 0 );
		await expect( row( page, 'Sencha' ) ).toBeVisible();
		await getApp( page ).getByRole( 'link', { name: /^All/ } ).click();
		await expect( row( page, 'Oolong' ) ).toBeVisible();
		await getApp( page ).getByRole( 'searchbox' ).fill( 'oolong' );
		await expect( page ).toHaveURL( /s=oolong/ );
		await expect( row( page, 'Assam' ) ).toHaveCount( 0 );
		await expect( row( page, 'Oolong' ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'edits a post in a panel, with the field of the plugin', async () => {
		await runRowAction( page, 'Oolong', 'Quick Edit' );
		await expect( quickEdit( page ) ).toBeVisible();
		await expect(
			quickEdit( page ).getByLabel( 'Title', { exact: true } )
		).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( quickEdit( page ) ).toBeHidden();

		await runRowAction( page, 'Oolong', 'Quick Edit' );
		const price = String( 13 + ( Date.now() % 80 ) );
		await expect( quickEdit( page ).getByLabel( 'Price' ) ).toHaveValue(
			/\d/
		);
		await quickEdit( page ).getByLabel( 'Price' ).fill( price );
		await quickEdit( page )
			.getByRole( 'button', { name: 'Update' } )
			.click();
		await expect( row( page, 'Oolong' ) ).toContainText( `${ price } €` );
		await expect( quickEdit( page ) ).toBeHidden();
		await expect( snackbar( page, 'Changes saved.' ) ).toBeVisible();
		await expectSamePage();

		// The script of the form also works with the new version of the list.
		await runRowAction( page, 'Oolong', 'Quick Edit' );
		await expect( quickEdit( page ).getByLabel( 'Price' ) ).toHaveValue(
			price
		);
	} );

	test( 'edits several posts at once', async () => {
		for ( const name of [ 'Oolong', 'Assam' ] ) {
			await row( page, name ).getByRole( 'checkbox' ).click();
		}
		await getApp( page )
			.getByRole( 'button', { name: 'Quick Edit' } )
			.click();
		await expect( quickEdit( page ) ).toContainText( 'Oolong' );
		await expect( quickEdit( page ) ).toContainText( 'Assam' );
		await quickEdit( page )
			.getByLabel( 'Status' )
			.selectOption( 'pending' );
		await quickEdit( page )
			.getByRole( 'button', { name: 'Update' } )
			.click();
		await expect( row( page, 'Oolong' ) ).toContainText( 'Pending' );
		await expect( row( page, 'Assam' ) ).toContainText( 'Pending' );
		await expect( quickEdit( page ) ).toBeHidden();
		await expect( snackbar( page, '2 posts updated.' ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'asks before a change in the form is lost', async () => {
		await runRowAction( page, 'Oolong', 'Quick Edit' );
		await quickEdit( page ).getByLabel( 'Price' ).fill( '99' );
		const question = page.waitForEvent( 'dialog' );
		const click = getApp( page )
			.getByRole( 'link', { name: /^Draft/ } )
			.click();
		const dialog = await question;
		expect( dialog.message() ).toContain( 'unsaved changes' );
		await dialog.dismiss();
		await click;
		await expect( quickEdit( page ).getByLabel( 'Price' ) ).toHaveValue(
			'99'
		);
	} );

	test( 'moves a post to the trash and back', async () => {
		await runRowAction( page, 'Assam', 'Trash' );
		await expect( row( page, 'Assam' ) ).toHaveCount( 0 );
		await snackbar( page, 'moved to the Trash' )
			.getByText( 'Undo' )
			.click();
		await expect( row( page, 'Assam' ) ).toBeVisible();

		await runRowAction( page, 'Assam', 'Trash' );
		await getApp( page )
			.getByRole( 'link', { name: /^Trash/ } )
			.click();
		await expect( row( page, 'Assam' ) ).toBeVisible();
		await getApp( page )
			.getByRole( 'button', { name: 'Empty Trash' } )
			.click();
		await page
			.getByRole( 'alertdialog' )
			.or( page.getByRole( 'dialog' ) )
			.getByRole( 'button', { name: /Empty Trash|Delete/ } )
			.click();
		await expect( row( page, 'Assam' ) ).toHaveCount( 0 );
		await expectSamePage();
	} );

	test( 'shows the posts of others to an author', async ( {
		loggedOutPage,
		postFactory,
		userFactory,
	} ) => {
		const title = postFactory.uniqueTitle( 'App of others' );
		await postFactory.create( { title, status: 'publish' } );
		const { username, password } = await userFactory.create( {
			roles: [ 'author' ],
		} );
		await loggedOutPage.context().clearCookies();
		await signIn( loggedOutPage, username, password );
		await loggedOutPage.goto( `/wp-admin/edit.php?s=${ title }` );
		await expect( row( loggedOutPage, title ) ).toBeVisible();
		await expect(
			row( loggedOutPage, title ).getByRole( 'checkbox' )
		).toHaveCount( 0 );
	} );

	test( 'lists patterns, and moves them between sites as files', async ( {}, testInfo ) => {
		const title = `Quote ${ Date.now() }`;
		await page.goto( '/wp-admin/edit.php?post_type=wp_block' );
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Patterns' } )
		).toBeVisible();
		const importFile = async ( name, content ) => {
			const chooser = page.waitForEvent( 'filechooser' );
			await getApp( page )
				.getByRole( 'button', { name: 'Options', exact: true } )
				.click();
			await page
				.getByRole( 'menuitem', { name: 'Import from JSON' } )
				.click();
			await (
				await chooser
			).setFiles( {
				name,
				mimeType: 'application/json',
				buffer: Buffer.from( JSON.stringify( content ) ),
			} );
		};
		await importFile( 'other.json', { title } );
		await expect(
			page.getByText( 'This file is not a pattern.' ).first()
		).toBeVisible();
		await importFile( 'pattern.json', {
			__file: 'wp_block',
			title,
			content: '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
			syncStatus: 'unsynced',
		} );
		await expect( row( page, title ) ).toBeVisible();
		await expect(
			snackbar( page, `"${ title }" imported.` )
		).toBeVisible();

		const download = page.waitForEvent( 'download' );
		await runRowAction( page, title, 'Export as JSON' );
		const path = testInfo.outputPath( 'export.json' );
		await ( await download ).saveAs( path );
		expect( JSON.parse( await readFile( path, 'utf8' ) ) ).toMatchObject( {
			title,
			syncStatus: 'unsynced',
		} );

		await runRowAction( page, title, 'Trash' );
		await expect( row( page, title ) ).toHaveCount( 0 );
	} );
} );
