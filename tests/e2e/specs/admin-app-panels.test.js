/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { markPage } from '../utils/admin-app';

// The other tests are for the classic screens.
test.use( { extraHTTPHeaders: {} } );

const getBoxes = ( page ) =>
	page
		.locator( '.admin-app__panel' )
		.evaluateAll( ( panels ) =>
			panels
				.map( ( panel ) => panel.getBoundingClientRect().toJSON() )
				.filter( ( { width } ) => width )
		);

test.describe( 'Panels of the admin app', () => {
	test( 'are next to each other on the frame, with their headers in line', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 1440, height: 900 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		await expect(
			page.getByRole( 'region', { name: 'Add category' } )
		).toBeVisible();

		const [ list, form ] = await getBoxes( page );
		expect( form.left - list.right ).toBe( 8 );
		expect( form.width ).toBe( 356 );
		expect( form.height ).toBe( list.height );
		const lines = await page
			.locator( '.admin-app__page > :first-child' )
			.evaluateAll( ( headers ) =>
				headers.map(
					( header ) => header.getBoundingClientRect().bottom
				)
			);
		expect( lines[ 0 ] ).toBe( lines[ 1 ] );

		// The form is there already, so nothing has to open it.
		const buttons = page
			.locator( '#wp-admin-app' )
			.getByRole( 'button', { name: 'Add category' } );
		await expect( buttons ).toHaveCount( 1 );
		await expect(
			page.getByRole( 'button', { name: 'Back' } )
		).toBeHidden();
	} );

	test( 'end with the window, also below the bar of a plugin', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_bar',
			`add_action( 'in_admin_header', function () {
				echo '<div style="height:60px">Bar</div>';
			} );`
		);
		await page.setViewportSize( { width: 1440, height: 900 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		const boxes = await getBoxes( page );
		expect( boxes ).toHaveLength( 2 );
		for ( const { top, bottom } of boxes ) {
			expect( top ).toBe( 92 );
			expect( bottom ).toBe( 892 );
		}
		// The toolbar takes its room in two different ways.
		for ( const width of [ 700, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await expect
				.poll( async () => ( await getBoxes( page ) )[ 0 ] )
				.toMatchObject( { top: 106, bottom: 900 } );
		}
	} );

	test( 'stay in view next to a tall menu, with the whole toolbar', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 1440, height: 400 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		const before = await getBoxes( page );
		// Only the menu scrolls.
		const last = page
			.locator( '#adminmenu > li:not( .hidden ) > a' )
			.last();
		await expect( last ).not.toBeInViewport();
		await page
			.locator( '#adminmenu' )
			.hover( { position: { x: 20, y: 60 } } );
		await page.mouse.wheel( 0, 5000 );
		await expect( last ).toBeInViewport();
		expect( await page.evaluate( () => window.scrollY ) ).toBe( 0 );
		expect( await getBoxes( page ) ).toEqual( before );
		await page
			.locator( '#wp-admin-bar-wp-logo > .ab-item' )
			.click( { trial: true } );
	} );

	// Plugins do this. The first `.wrap` of a classic screen is a child of `#wpbody-content`.
	test( 'have a place above them for what scripts of plugins add', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		const errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_place',
			`add_action( 'admin_print_footer_scripts', function () {
				if ( 'edit-category' !== get_current_screen()->id ) {
					return;
				}
				wp_print_inline_script_tag( "( () => {
					const wrap = document.querySelector( '.wrap' );
					const content = document.getElementById( 'wpbody-content' );
					const add = ( text, next ) => {
						const element = document.createElement( 'p' );
						element.style = 'height:20px;margin:0';
						element.textContent = text;
						content.insertBefore( element, next );
					};
					add( 'Before', wrap );
					add( 'After', wrap.nextSibling );
					jQuery( '.wrap' ).append( '<aside>A box</aside>' );
				} )();" );
			}, 99 );`
		);
		await page.setViewportSize( { width: 1440, height: 900 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		const added = page.locator( '#wpbody-content > p' );
		await expect( added ).toHaveText( [ 'Before', 'After' ] );
		// What comes at the end of a classic screen is below the content, and there once.
		const box = page.getByText( 'A box', { exact: true } );
		await expect( box ).toHaveCount( 1 );
		await expect( page.locator( '#wp-admin-app-end' ) ).toHaveText(
			'A box'
		);
		await expect
			.poll( async () => ( await getBoxes( page ) )[ 0 ].top )
			.toBe( 72 );

		// It is the first row of the panel, and other panels have their corners.
		const panel = page.locator( '.admin-app__page' ).first();
		await expect( panel ).toHaveCSS( 'border-top-left-radius', '0px' );
		await expect( panel ).toHaveCSS( 'border-top-width', '1px' );

		// The next screen does not have it, and the first one gets it again.
		await markPage( page );
		const menu = page.locator( '#adminmenu' );
		await menu.getByRole( 'link', { name: 'Tags', exact: true } ).click();
		await expect(
			page.getByRole( 'heading', { level: 1, name: 'Tags' } )
		).toBeVisible();
		await expect( added ).toHaveCount( 0 );
		await expect( box ).toHaveCount( 0 );
		expect( ( await getBoxes( page ) )[ 0 ].top ).toBe( 32 );
		await expect( panel ).toHaveCSS( 'border-top-left-radius', '12px' );
		await expect( panel ).toHaveCSS( 'border-top-width', '0px' );
		await menu
			.getByRole( 'link', { name: 'Categories', exact: true } )
			.click();
		await expect( added ).toHaveText( [ 'Before', 'After' ] );
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
		expect( errors ).toEqual( [] );
	} );

	test( 'show one at a time without room, and keep the focus', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		const list = page.getByRole( 'region', { name: 'Categories' } );
		const form = page.getByRole( 'region', { name: 'Add category' } );
		const open = list.getByRole( 'button', { name: 'Add category' } );
		await expect( open ).toBeVisible();
		await expect( form ).toBeHidden();
		expect( await getBoxes( page ) ).toHaveLength( 1 );

		await open.press( 'Enter' );
		await expect( form ).toBeVisible();
		await expect( list ).toBeHidden();
		await page.keyboard.press( 'Tab' );
		const back = form.getByRole( 'button', { name: 'Back' } );
		await expect( back ).toBeFocused();

		// What someone wrote stays when there is room again.
		await form.getByLabel( 'Name', { exact: true } ).fill( 'A name' );
		await page.setViewportSize( { width: 1440, height: 900 } );
		await expect( list ).toBeVisible();
		await expect( form.getByLabel( 'Name', { exact: true } ) ).toHaveValue(
			'A name'
		);

		await page.setViewportSize( { width: 390, height: 844 } );
		await back.press( 'Enter' );
		await expect( list ).toBeVisible();
		await expect( open ).toBeFocused();
	} );

	test( 'have the footer of a short form at their end', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 1440, height: 1000 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=post_tag' );
		const panel = page.locator(
			'.admin-app__panel:has( .admin-app__side )'
		);
		const footer = panel.locator( '.admin-app__form-footer' );
		await expect( footer ).toBeVisible();
		const [ { bottom }, end ] = await Promise.all(
			[ footer, panel ].map( ( locator ) =>
				locator.evaluate( ( element ) => {
					const box = element.getBoundingClientRect();
					return { bottom: box.bottom, top: box.top };
				} )
			)
		);
		expect( bottom ).toBeCloseTo( end.bottom, 0 );
	} );

	test( 'end with the window, also below a bar of a plugin', async ( {
		admin,
		page,
	} ) => {
		for ( const size of [
			{ width: 1280, height: 800 },
			{ width: 390, height: 800 },
		] ) {
			await page.setViewportSize( size );
			await admin.visitAdminPage( 'options-general.php' );
			const save = page
				.locator( '#wp-admin-app' )
				.getByRole( 'button', { name: 'Save', exact: true } );
			await expect( save ).toBeInViewport( { ratio: 1 } );
			// The toolbar is in the same element.
			await page
				.locator( '#wp-admin-bar-site-name > a' )
				.click( { trial: true } );
			await page.evaluate( () => {
				const bar = document.createElement( 'div' );
				bar.style.height = '60px';
				document.getElementById( 'wpbody' ).before( bar );
			} );
			await expect( save ).toBeInViewport( { ratio: 1 } );
		}
	} );
} );
