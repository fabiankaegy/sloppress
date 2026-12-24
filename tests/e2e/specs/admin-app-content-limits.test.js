/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

// The other tests are for the classic screens.
test.use( { extraHTTPHeaders: {} } );

const TITLE =
	'The complete and unabridged history of a very small village near the sea, told by the people who live there, with all of their names and stories';

const getSize = ( locator ) =>
	locator.evaluate( ( element ) => {
		const { top, bottom, left, right, width, height } =
			element.getBoundingClientRect();
		return { top, bottom, left, right, width, height };
	} );

test.describe( 'The admin with more content than expected', () => {
	test( 'has a menu for the items of the toolbar without room', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_long_toolbar',
			`add_action( 'admin_bar_menu', function ( $bar ) {
				foreach ( range( 1, 9 ) as $number ) {
					$bar->add_node( array( 'id' => "tool-$number", 'title' => "Tool number $number", 'href' => "#tool-$number" ) );
				}
				$bar->add_node( array( 'id' => 'tool-9-more', 'parent' => 'tool-9', 'title' => 'Inside', 'href' => '#inside' ) );
			}, 500 );`
		);
		await page.setViewportSize( { width: 1100, height: 800 } );
		await admin.visitAdminPage( 'edit.php' );
		const bar = page.locator( '#wpadminbar' );
		const more = bar.getByRole( 'menuitem', { name: 'More', exact: true } );
		const last = bar.getByRole( 'menuitem', { name: 'Tool number 9' } );

		await expect( more ).toBeVisible();
		await expect( last ).toBeHidden();
		// What WordPress has stays, in one line.
		for ( const id of [ 'site-name', 'new-content', 'my-account' ] ) {
			const box = await getSize(
				page.locator( `#wp-admin-bar-${ id }` )
			);
			expect( box.top ).toBe( 0 );
			expect( box.right ).toBeLessThanOrEqual( 1100 );
		}

		await more.focus();
		await page.keyboard.press( 'Enter' );
		await expect( last ).toBeVisible();

		// The next screen has the same ones, and each of them once.
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Tools', exact: true } )
			.click();
		await expect(
			page.getByRole( 'heading', { name: 'Tools', exact: true } )
		).toBeVisible();
		await expect( page.locator( '#wp-admin-bar-tool-9' ) ).toHaveCount( 1 );
		await expect( more ).toBeVisible();

		await page.setViewportSize( { width: 2560, height: 800 } );
		await expect( more ).toBeHidden();
		await expect( last ).toBeVisible();
		expect(
			await bar
				.locator( '#wp-admin-bar-root-default > li[id*="-tool-"]' )
				.evaluateAll( ( items ) => items.map( ( { id } ) => id ) )
		).toEqual(
			Array.from(
				{ length: 9 },
				( _, index ) => `wp-admin-bar-tool-${ index + 1 }`
			)
		);
	} );

	test( 'has room for the list below many notices', async ( {
		admin,
		muPlugin,
		page,
		postFactory,
	} ) => {
		await postFactory.create( { title: 'Below', status: 'publish' } );
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_many_notices',
			`add_action( 'admin_notices', function () {
				foreach ( range( 1, 12 ) as $number ) {
					wp_admin_notice( "Notice number $number" );
				}
			} );`
		);
		await page.setViewportSize( { width: 1280, height: 720 } );
		await admin.visitAdminPage( 'edit.php' );
		const list = page.locator( '.dataviews-wrapper' );
		expect( ( await getSize( list ) ).height ).toBeGreaterThanOrEqual(
			320
		);
		await page
			.getByRole( 'link', { name: 'Below', exact: true } )
			.click( { trial: true } );
	} );

	test( 'shows long titles in one line, and in two on a phone', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		await postFactory.create( { title: TITLE, status: 'publish' } );
		await page.setViewportSize( { width: 1280, height: 720 } );
		await admin.visitAdminPage( 'edit.php' );
		const title = page.getByText( TITLE, { exact: true } ).first();
		await expect( title ).toBeVisible();
		expect( ( await getSize( title ) ).height ).toBeLessThan( 30 );
		// The column with the date is in view.
		expect(
			await page
				.locator( '.dataviews-wrapper' )
				.evaluate(
					( element ) => element.scrollWidth - element.clientWidth
				)
		).toBeLessThanOrEqual( 0 );
		await title.hover();
		await expect(
			page.getByTitle( TITLE, { exact: true } ).first()
		).toBeVisible();

		await page.setViewportSize( { width: 390, height: 844 } );
		const { height } = await getSize( title );
		expect( height ).toBeGreaterThan( 30 );
		expect( height ).toBeLessThan( 60 );
		const row = page.getByRole( 'row' ).filter( { has: title } );
		await expect( row.locator( 'time' ) ).toBeVisible();
		await expect(
			row.getByRole( 'button', { name: 'Actions' } )
		).toBeVisible();
	} );

	test( 'has a short button for a long action on a phone', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_long_labels',
			`add_action( 'init', function () {
				register_post_type( 'long_label', array(
					'show_ui' => true,
					'show_in_rest' => true,
					'labels' => array(
						'name' => 'Reports about the state of all buildings',
						'add_new_item' => 'Add a report about the state of a building',
					),
				) );
			} );`
		);
		await page.setViewportSize( { width: 390, height: 844 } );
		await admin.visitAdminPage( 'edit.php', 'post_type=long_label' );
		const button = page.locator( '#wp-admin-app' ).getByRole( 'link', {
			name: 'Add a report about the state of a building',
		} );
		const box = await getSize( button.first() );
		expect( box.width ).toBeLessThan( 45 );
		expect( box.right ).toBeLessThanOrEqual( 390 );
	} );
} );
