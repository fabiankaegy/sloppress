/**
 * External dependencies
 */
import { readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { markPage } from '../utils/admin-app';

/** The screens: from WordPress and made for the app, with a list, a form and widgets. */
const SCREENS = [
	[ 'index.php', 'Dashboard' ],
	[ 'edit-comments.php', 'Comments' ],
	[ 'users.php', 'Users' ],
	[ 'options-general.php', 'General' ],
	[ 'options-general.php?page=site-facts', 'Site facts' ],
];

test.use( { extraHTTPHeaders: {} } );

test.describe( 'The actions of plugins in the header of a screen', () => {
	const getHeader = ( page ) =>
		page.locator( '.is-main .admin-app__page-header' );
	const getMenuButton = ( page ) =>
		getHeader( page ).getByRole( 'button', { name: 'Options' } );
	const getItem = ( page, name ) =>
		page.locator( '[role=menu]' ).getByRole( 'menuitem', { name } );
	const getMessage = ( page, text ) =>
		page.locator( '.components-snackbar' ).getByText( text );

	test.beforeEach( async ( { page, muPlugin } ) => {
		const asset = join( __dirname, '../assets/admin-app-header-actions' );
		const php = await readFile( `${ asset }.php`, 'utf8' );
		const file = await addPagePlugin(
			page,
			muPlugin,
			'e2e_header_actions',
			php.replace( '<?php', '' )
		);
		await writeFile(
			file.replace( /php$/, 'js' ),
			await readFile( `${ asset }.js` )
		);
	} );

	for ( const [ url, title ] of SCREENS ) {
		test( `are in the menu and next to it: ${ title }`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( ...url.split( '?' ) );
			await expect(
				page.getByRole( 'heading', { level: 1, name: title } )
			).toBeVisible();
			const html = await page.content();
			expect( html ).not.toContain( 'Forbidden' );
			expect( html ).not.toContain( 'Unsafe' );

			// With the keyboard, and the focus is back at the button after it.
			await getMenuButton( page ).press( 'Enter' );
			await expect( getItem( page, 'Automate…' ) ).toBeVisible();
			await expect( getItem( page, 'Report' ) ).toHaveCount( 0 );
			await page.keyboard.press( 'c' );
			await expect( getItem( page, 'Clean up' ) ).toBeFocused();
			await page.keyboard.press( 'Enter' );
			await expect( getMessage( page, 'All clean.' ) ).toBeVisible();
			await expect( getMenuButton( page ) ).toBeFocused();

			await getMenuButton( page ).click();
			await getItem( page, 'Automate…' ).click();
			const dialog = page.getByRole( 'dialog', { name: 'Automate…' } );
			await dialog.getByRole( 'button', { name: 'Start' } ).click();
			await expect( dialog ).toBeHidden();

			// It is a link, and never the main button of the screen.
			const expectSamePage = await markPage( page );
			const report = getHeader( page ).getByRole( 'link', {
				name: 'Report',
			} );
			// The lines of the icon, and not only its place.
			await expect( report.locator( 'path' ).first() ).toHaveCSS(
				'stroke',
				/^rgb\(/
			);
			await expect( report ).toHaveCSS(
				'background-color',
				'rgba(0, 0, 0, 0)'
			);
			await report.click();
			await expect( page ).toHaveURL( /tools\.php\?from=acme$/ );
			await expect(
				getHeader( page ).getByRole( 'link', { name: 'Report' } )
			).toHaveCount( 0 );
			await expectSamePage();
		} );
	}

	test( 'are all in the menu on a phone', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 390, height: 800 } );
		for ( const [ url ] of SCREENS ) {
			await admin.visitAdminPage( ...url.split( '?' ) );
			await expect( getMenuButton( page ) ).toBeVisible();
			await expect(
				getHeader( page ).getByRole( 'link', { name: 'Report' } )
			).toBeHidden();
			await getMenuButton( page ).click();
			await expect( getItem( page, 'Automate…' ) ).toBeVisible();
			await expect( getItem( page, 'Report' ) ).toHaveAttribute(
				'href',
				'tools.php?from=acme'
			);
		}
	} );

	test( 'work after a click from another screen', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'tools.php' );
		const expectSamePage = await markPage( page );
		await page
			.locator( '#adminmenu a[href="users.php"]' )
			.last()
			.dispatchEvent( 'click' );
		await expect(
			page.getByRole( 'heading', { level: 1, name: 'Users' } )
		).toBeVisible();
		await getMenuButton( page ).click();
		await getItem( page, 'Clean up' ).click();
		await expect( getMessage( page, 'All clean.' ) ).toBeVisible();
		await expectSamePage();
	} );

	for ( const [ url, title ] of [
		[ 'edit-comments.php', 'Comments' ],
		[ 'users.php', 'Users' ],
		[ 'plugins.php', 'Plugins' ],
	] ) {
		test( `can still be a link with the class of WordPress: ${ title }`, async ( {
			admin,
			page,
			postFactory,
			requestUtils,
		} ) => {
			// The hook only runs for a table with rows.
			const { id } = await postFactory.create( {
				title: 'A post',
				status: 'publish',
			} );
			await requestUtils.createComment( { content: 'Hello', post: id } );
			await admin.visitAdminPage( url );
			const link = page.getByRole( 'link', { name: 'Old link' } );
			await expect( link ).toHaveCount( 1 );
			await expect( getHeader( page ).locator( link ) ).toBeVisible();
			await link.click();
			await expect( page ).toHaveURL( /tools\.php\?from=link$/ );
		} );
	}
} );
