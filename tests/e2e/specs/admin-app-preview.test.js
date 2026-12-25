/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

// The other tests are for the classic screens.
test.use( { extraHTTPHeaders: {} } );

/**
 * Opens the list with a preview, of a post type that only one test uses. The layout is a
 * preference of the user, and other tests have the same user.
 *
 * @param {Object} fixtures The fixtures.
 * @param {string} postType The post type.
 */
async function openPreviews( { admin, page, muPlugin }, postType ) {
	await addPagePlugin(
		page,
		muPlugin,
		postType,
		`add_action( 'init', function () {
			register_post_type( '${ postType }', array( 'label' => 'Tales', 'public' => true, 'rewrite' => false, 'show_in_rest' => true, 'supports' => array( 'title', 'editor', 'author', 'thumbnail' ) ) );
			$run = '${ randomUUID() }';
			if ( $run !== get_option( '${ postType }_run' ) ) {
				update_option( '${ postType }_run', $run );
				foreach ( get_posts( array( 'post_type' => '${ postType }', 'post_status' => 'any', 'numberposts' => -1 ) ) as $post ) {
					wp_delete_post( $post->ID, true );
				}
				$key         = $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences';
				$preferences = (array) get_user_meta( 1, $key, true );
				unset( $preferences['core/views']['dataviews-postType-${ postType }-admin'] );
				update_user_meta( 1, $key, $preferences );
				foreach ( array( 'A tale' => 'publish', 'B tale' => 'draft', 'C tale' => 'private' ) as $title => $status ) {
					wp_insert_post( array( 'post_type' => '${ postType }', 'post_title' => $title, 'post_content' => "The text of $title.", 'post_status' => $status, 'post_author' => 1 ) );
				}
			}
		} );`
	);
	await admin.visitAdminPage(
		'edit.php',
		`post_type=${ postType }&posts_list=app`
	);
	await page.getByRole( 'button', { name: 'Layout' } ).click();
	await page.getByRole( 'menuitemradio', { name: 'List' } ).click();
}

const getRow = ( page, name ) =>
	page
		.getByRole( 'grid' )
		.getByRole( 'row', { name } )
		.getByRole( 'button', { name } );

test.describe( 'The list of posts with a preview', () => {
	test( 'shows the selected post as it is on the site', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await page.setViewportSize( { width: 1440, height: 900 } );
		await openPreviews( { admin, page, muPlugin }, 'app_tale' );
		const preview = page.frameLocator( 'iframe[title="Preview"]' );

		// There is always one. The newest is the first.
		await expect(
			preview.getByText( 'The text of C tale.' )
		).toBeVisible();
		await expect( preview.locator( '#wpadminbar' ) ).toHaveCount( 0 );
		const steps = await page.evaluate( () => window.history.length );

		await page
			.locator( 'iframe[title="Preview"]' )
			.evaluate( ( frame ) => ( frame.isSame = true ) );
		await getRow( page, 'B tale' ).click();
		await expect(
			preview.getByText( 'The text of B tale.' )
		).toBeVisible();
		await expect( page ).toHaveURL( /[?&]post=\d+/ );
		await getRow( page, 'A tale' ).click();
		await expect(
			preview.getByText( 'The text of A tale.' )
		).toBeVisible();
		expect(
			await page
				.locator( 'iframe[title="Preview"]' )
				.evaluate( ( frame ) => frame.isSame )
		).toBe( true );
		expect( await page.evaluate( () => window.history.length ) ).toBe(
			steps
		);

		// The layout and the post stay.
		await page.reload();
		await expect(
			preview.getByText( 'The text of A tale.' )
		).toBeVisible();

		await preview.getByText( 'The text of A tale.' ).click();
		await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );
	} );

	test( 'keeps a click from before it is ready', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await page.setViewportSize( { width: 1440, height: 900 } );
		await addPagePlugin(
			page,
			muPlugin,
			'app_tale_slow',
			`add_action( 'wp_footer', function () {
				echo '<img src="/never-there.png" alt="">';
			} );`
		);
		await openPreviews( { admin, page, muPlugin }, 'app_tale_early' );
		const preview = page.frameLocator( 'iframe[title="Preview"]' );
		await expect(
			preview.getByText( 'The text of C tale.' )
		).toBeVisible();

		// The post is there, but one of its images is not.
		await page.route( '**/never-there.png', () => {} );
		await page.reload( { waitUntil: 'commit' } );
		await expect(
			preview.getByText( 'The text of C tale.' )
		).toBeVisible();
		await preview
			.getByText( 'The text of C tale.' )
			.click( { noWaitAfter: true } );
		await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );
	} );

	test( 'remembers the width of the list', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await page.setViewportSize( { width: 1440, height: 900 } );
		await openPreviews( { admin, page, muPlugin }, 'app_tale_width' );
		const divider = page.getByRole( 'separator', {
			name: 'Width of the list',
		} );
		const getWidth = () =>
			page
				.locator( '.admin-app__panel.is-list' )
				.evaluate( ( { offsetWidth } ) => offsetWidth );
		await expect( divider ).toBeVisible();
		expect( await getWidth() ).toBe( 420 );

		const { x, width } = await divider.boundingBox();
		const start = x + width / 2;
		await page.mouse.move( start, 400 );
		await page.mouse.down();
		// The pointer is above the page in the preview then.
		await page.mouse.move( start + 100, 400, { steps: 4 } );
		// Only the line moves until the end.
		expect( await getWidth() ).toBe( 420 );
		expect( ( await divider.boundingBox() ).x ).toBeCloseTo( x + 100, 0 );
		await page.mouse.up();
		await expect.poll( getWidth ).toBe( 520 );

		await divider.focus();
		await page.keyboard.press( 'ArrowLeft' );
		await expect.poll( getWidth ).toBe( 500 );
		await expect( divider ).toHaveAttribute( 'aria-valuenow', '500' );

		// The page has it, so the first look is right.
		const html = await ( await page.request.get( page.url() ) ).text();
		expect( html ).toMatch( /"listWidth":\{[^}]*"value":500/ );
		await page.reload();
		expect( await getWidth() ).toBe( 500 );

		await divider.dblclick();
		await expect.poll( getWidth ).toBe( 420 );
		await page.reload();
		expect( await getWidth() ).toBe( 420 );
	} );

	// Chromium crashes when they run in a frame while the next page opens.
	test( 'has no view transitions, whatever the theme does', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await page.setViewportSize( { width: 1440, height: 900 } );
		await addPagePlugin(
			page,
			muPlugin,
			'app_tale_transitions',
			`add_action( 'wp_head', function () {
				echo '<style>@view-transition { navigation: auto; }</style>';
				echo '<script>addEventListener( "pagereveal", ( event ) => { document.documentElement.dataset.moves = !! event.viewTransition; } );</script>';
			} );`
		);
		await openPreviews( { admin, page, muPlugin }, 'app_tale_moves' );
		const preview = page.frameLocator( 'iframe[title="Preview"]' );
		await expect(
			preview.getByText( 'The text of C tale.' )
		).toBeVisible();
		for ( const name of [ 'B tale', 'A tale' ] ) {
			await getRow( page, name ).click();
			await expect(
				preview.getByText( `The text of ${ name }.` )
			).toBeVisible();
			await expect( preview.locator( 'html' ) ).toHaveAttribute(
				'data-moves',
				'false'
			);
		}
	} );

	test( 'opens the preview in place of the list on a phone', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await openPreviews( { admin, page, muPlugin }, 'app_tale_phone' );
		const panel = page.getByRole( 'region', { name: 'Preview' } );
		const row = getRow( page, 'B tale' );
		await expect( row ).toBeVisible();
		await expect( panel ).toBeHidden();

		await row.click();
		await expect(
			page
				.frameLocator( 'iframe[title="Preview"]' )
				.getByText( 'The text of B tale.' )
		).toBeVisible();
		await expect( row ).toBeHidden();
		await expect(
			panel.getByRole( 'link', { name: 'Edit' } )
		).toHaveAttribute( 'href', /post\.php\?post=\d+&action=edit/ );

		await panel.getByRole( 'button', { name: 'Back' } ).click();
		await expect( row ).toBeVisible();
		await expect( panel ).toBeHidden();
	} );
} );
