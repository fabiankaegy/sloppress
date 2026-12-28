/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

/** The screens, with the end of their address and their title. */
const SCREENS = [
	[ 'index.php', 'Dashboard' ],
	[ 'edit.php', 'Posts' ],
	[ 'edit.php?post_type=page', 'Pages' ],
	[ 'upload.php', 'Media' ],
	[ 'users.php', 'Users' ],
	[ 'options-general.php', 'General' ],
	[ 'options-connectors.php', 'Connections' ],
	[ 'admin.php?page=e2e-order', 'Old screen' ],
];

test.use( { extraHTTPHeaders: {} } );

/**
 * Opens a screen with a click on its link in the menu, which can be closed.
 *
 * @param {Object} page   The page.
 * @param {Array}  screen The screen.
 */
const click = async ( page, [ url, title ] ) => {
	await page
		.locator( `#adminmenu a[href="${ url }"]` )
		.last()
		.dispatchEvent( 'click' );
	await expect( page ).toHaveURL( ( { href } ) => href.endsWith( `/${ url }` ) );
	await expect( page.locator( 'h1' ).first() ).toContainText( title );
};

test.describe( 'The styles of a screen in the admin app', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		// On one screen, it has its styles before the ones of WordPress, like some plugins.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e-order',
			`add_action( 'admin_menu', function () {
				add_menu_page( 'Old screen', 'Old screen', 'read', 'e2e-order', function () {
					echo '<div class="wrap"><h1>Old screen</h1><p>Text</p></div>';
				} );
			} );
			$styles = function () {
				wp_register_style( 'e2e-order', false );
				wp_add_inline_style( 'e2e-order', '.e2e-order { padding: 0; }' );
				wp_enqueue_style( 'e2e-order' );
			};
			add_action( 'load-users.php', $styles );
			add_action( 'admin_enqueue_scripts', $styles );`
		);
	} );

	test( 'have the same order after a click as after a reload', async ( {
		admin,
		page,
	} ) => {
		test.slow();
		await admin.visitAdminPage( 'index.php' );

		// What the server prints for each screen.
		const orders = await page.evaluate(
			( urls ) =>
				Promise.all(
					urls.map( async ( url ) => {
						const html = await ( await window.fetch( url ) ).text();
						return Array.from(
							new window.DOMParser()
								.parseFromString( html, 'text/html' )
								.querySelectorAll(
									':is(style, link[rel="stylesheet"])[id]:not([data-wp-hash], noscript *)'
								),
							( { id } ) => id
						);
					} )
				),
			SCREENS.map( ( [ url ] ) => url )
		);
		expect( orders.flat() ).toContain( 'e2e-order-inline-css' );
		const getActive = ( ids ) =>
			page.evaluate(
				( wanted ) =>
					Array.from(
						document.querySelectorAll( 'style, link[rel="stylesheet"]' )
					)
						.filter(
							( { id, media } ) =>
								media !== 'not all' && wanted.includes( id )
						)
						.map( ( { id } ) => id ),
				ids
			);

		// Each row is a walk, and together they open each screen from each other one.
		const count = SCREENS.length;
		const steps = SCREENS.map( ( _, step ) =>
			step % 2 ? ( step + 1 ) / 2 : count - step / 2
		);
		for ( let start = 0; start < count; start++ ) {
			const walk = steps.map( ( step ) => ( start + step ) % count );
			await admin.visitAdminPage( SCREENS[ walk[ 0 ] ][ 0 ] );
			for ( const [ position, index ] of walk.entries() ) {
				if ( position ) {
					await click( page, SCREENS[ index ] );
				}
				await expect
					.poll( () => getActive( orders[ index ] ), {
						message: `${ SCREENS[ index ][ 1 ] } after ${
							SCREENS[ walk[ position - 1 ] ]?.[ 1 ]
						}`,
					} )
					.toEqual( orders[ index ] );
			}
		}
	} );

	test( 'keep the space in the boxes of the Dashboard', async ( {
		admin,
		page,
	} ) => {
		const box = page.locator( '#dashboard_quick_press .inside' );
		await admin.visitAdminPage( 'edit.php' );
		await click( page, SCREENS[ 0 ] );
		const getPadding = () =>
			box.evaluate(
				( element ) => window.getComputedStyle( element ).padding
			);
		const padding = await getPadding();

		await page.reload();
		expect( await getPadding() ).toBe( padding );
		expect( padding ).not.toBe( '0px' );
	} );
} );
