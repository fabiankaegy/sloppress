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
		await expect(
			row.getByRole( 'button', { name: 'Actions' } )
		).toBeInViewport();
	} );

	test( 'has low rows for short texts', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		await postFactory.create( { title: 'Short', status: 'publish' } );
		await page.setViewportSize( { width: 1280, height: 720 } );
		await admin.visitAdminPage( 'edit.php' );
		const row = page.getByRole( 'row' ).filter( {
			has: page.getByRole( 'link', { name: 'Short', exact: true } ),
		} );
		await expect( row ).toBeVisible();
		expect( ( await getSize( row ) ).height ).toBeLessThan( 60 );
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

	test( 'has an icon for a picture of the user that is gone, also on the site', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_missing_avatar',
			`add_filter( 'get_avatar_url', fn() => home_url( '/wp-includes/images/not-there.png' ) );`
		);
		const picture = page.locator( '#wp-admin-bar-my-account img' ).first();
		await admin.visitAdminPage( 'edit.php' );
		await expect( picture ).toHaveCSS( 'content', /^url\("data:image/ );
		await page.goto( '/' );
		await expect( picture ).toHaveCSS( 'content', /^url\("data:image/ );
	} );

	test( 'shows the screen when the markup of a notice has no end', async ( {
		admin,
		muPlugin,
		page,
		postFactory,
	} ) => {
		await postFactory.create( { title: 'Below', status: 'publish' } );
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_broken_notice',
			`add_action( 'admin_notices', function () {
				echo '</div></div><div class="notice notice-info"><p><b>Broken</p></div><style>.e2e{}</style><!-- The end -';
			} );`
		);
		await admin.visitAdminPage( 'options-general.php' );
		await expect(
			page.getByRole( 'textbox', { name: 'Site Title' } )
		).toBeVisible();
		await expect(
			page.getByText( 'Broken', { exact: true } )
		).toBeVisible();
		await admin.visitAdminPage( 'edit.php' );
		await expect(
			page.getByRole( 'link', { name: 'Below', exact: true } )
		).toBeVisible();
	} );

	test( 'shows the list when a column cuts a character', async ( {
		admin,
		muPlugin,
		page,
		postFactory,
	} ) => {
		await postFactory.create( { title: 'Cut', status: 'publish' } );
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_cut_character',
			`add_filter( 'manage_posts_columns', fn( $columns ) => $columns + array( 'cut' => 'Summary' ) );
			add_action( 'manage_posts_custom_column', function ( $column ) {
				echo 'cut' === $column ? substr( 'Größe', 0, 3 ) : '';
			} );`
		);
		await admin.visitAdminPage( 'edit.php' );
		await expect(
			page
				.locator( '#wp-admin-app' )
				.getByRole( 'row' )
				.filter( { hasText: 'Cut' } )
				.getByText( 'Gr\uFFFD', { exact: true } )
		).toBeVisible();
	} );

	test( 'says when the script of a screen does not load', async ( {
		admin,
		page,
	} ) => {
		let isBroken = true;
		await page.route( /\/admin-app-fonts\./, ( route ) =>
			isBroken ? route.abort() : route.continue()
		);
		await admin.visitAdminPage( 'font-library.php' );
		await expect(
			page.getByText( 'This screen could not be loaded.' )
		).toBeVisible();
		isBroken = false;
		await page.getByRole( 'link', { name: 'Reload' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Fonts', level: 1 } )
		).toBeVisible();
	} );
} );
