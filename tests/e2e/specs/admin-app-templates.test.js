/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { BLOCK_THEME, useBlockTheme } from '../fixtures/block-theme';
import { addPagePlugin } from '../fixtures/page-plugin';
import { openWithoutRequests } from '../utils/admin-app';

const PARTS = 'page=templates&type=wp_template_part';

/**
 * Finds a template in the list.
 *
 * @param {Object} page The page.
 * @param {string} name Its name.
 */
const getCard = ( page, name ) =>
	page.locator( '#wp-admin-app .dataviews-view-grid__card', {
		has: page.getByRole( 'link', { name, exact: true } ),
	} );

/**
 * Finds the preview of a template, which only loads when it is almost on the screen.
 *
 * @param {Object} card The card of the template.
 */
const getPreview = async ( card ) => {
	await card.scrollIntoViewIfNeeded();
	return card.locator( 'iframe' ).contentFrame();
};

/**
 * Opens an action of a template.
 *
 * @param {Object} page   The page.
 * @param {string} name   The name of the template.
 * @param {string} action The name of the action.
 */
const openAction = async ( page, name, action ) => {
	const card = getCard( page, name );
	await card.hover();
	await card.getByRole( 'button', { name: 'Actions' } ).click();
	await page.getByRole( 'menuitem', { name: action } ).click();
};

const getMessage = ( page, text ) =>
	page.locator( '.components-snackbar' ).getByText( text );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Templates in the admin app', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		await useBlockTheme( page, muPlugin );
	} );

	// The site has another theme, so only this browser gets them from the REST API.
	test.afterEach( async ( { page } ) => {
		await page.goto( '/wp-admin/index.php' );
		await page.waitForFunction( () => window.wp?.apiFetch );
		await page.evaluate( async () => {
			const { apiFetch } = window.wp;
			for ( const path of [ '/wp/v2/templates', '/wp/v2/template-parts' ] ) {
				for ( const { id, source } of await apiFetch( { path } ) ) {
					if ( source === 'custom' ) {
						await apiFetch( {
							path: `${ path }/${ id }?force=true`,
							method: 'DELETE',
						} );
					}
				}
			}
		} );
	} );

	test( 'opens from the menu, and searches without a request', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.createPost( {
			title: 'A post for the preview',
			status: 'publish',
		} );
		await admin.visitAdminPage( 'users.php' );
		await page.evaluate( () => ( window.isSamePage = true ) );
		await page.locator( '#menu-appearance > a' ).hover();
		await page
			.locator( '#menu-appearance .wp-submenu' )
			.getByRole( 'link', { name: 'Templates' } )
			.click();
		await expect(
			page.getByRole( 'heading', { name: 'Templates', level: 1 } )
		).toBeVisible();

		// The preview is the site, with a real post.
		const preview = await getPreview( getCard( page, 'Single Posts' ) );
		await expect( preview.locator( 'main h1' ) ).toHaveText(
			'A post for the preview'
		);
		await expect(
			preview.locator( '#wpadminbar, script, [rel=modulepreload]' )
		).toHaveCount( 0 );

		await page.getByRole( 'searchbox', { name: 'Search templates' } ).fill( 'archives' );
		await expect( getCard( page, 'All Archives' ) ).toBeVisible();
		await expect( getCard( page, 'Pages' ) ).toBeHidden();
		await expect( page ).toHaveURL( /page=templates&s=archives$/ );
		expect( await page.evaluate( () => window.isSamePage ) ).toBe( true );

		await page.reload();
		await expect( getCard( page, 'All Archives' ) ).toBeVisible();
		await expect( getCard( page, 'Pages' ) ).toBeHidden();
	} );

	test( 'has a menu on every card, also of a template from the theme', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'themes.php', 'page=templates' );
		const card = getCard( page, 'All Archives' );
		await card.getByRole( 'button', { name: 'Actions' } ).click();
		await page.getByRole( 'menuitem', { name: 'Edit' } ).click();
		await expect( page ).toHaveURL( /post\.php\?post_type=wp_template&template=/ );
	} );

	test( 'adds a template for one item, and deletes it', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.visitAdminPage( 'themes.php', 'page=templates' );
		await page.getByRole( 'button', { name: 'Add template' } ).click();
		const dialog = page.getByRole( 'dialog' );
		await dialog.getByRole( 'button', { name: 'Category Archives' } ).click();
		await dialog.getByRole( 'button', { name: 'Category', exact: true } ).click();
		await dialog.getByRole( 'searchbox' ).fill( 'uncat' );
		await dialog.getByRole( 'button', { name: 'Uncategorized' } ).click();

		await page.waitForURL( /post\.php/ );
		expect( new URL( page.url() ).searchParams.get( 'template' ) ).toBe(
			`${ BLOCK_THEME }//category-uncategorized`
		);
		await page.getByRole( 'button', { name: 'Skip' } ).click();
		await expect( editor.canvas.locator( 'body' ) ).toBeVisible();
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'link', { name: 'View Templates' } )
			.click();

		// It is not offered again.
		await page.getByRole( 'button', { name: 'Add template' } ).click();
		await dialog.getByRole( 'button', { name: 'Category Archives' } ).click();
		await dialog.getByRole( 'button', { name: 'Category', exact: true } ).click();
		await dialog.getByRole( 'searchbox' ).fill( 'uncat' );
		await expect( dialog.getByText( 'No categories found.' ) ).toBeVisible();
		await page.keyboard.press( 'Escape' );

		await openAction( page, 'Category: Uncategorized By admin', 'Delete' );
		await page.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( getMessage( page, 'deleted.' ) ).toBeVisible();
		await expect(
			getCard( page, 'Category: Uncategorized By admin' )
		).toHaveCount( 0 );
	} );

	test( 'copies, renames and filters template parts', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'themes.php', `${ PARTS }&area=footer` );
		await expect( getCard( page, 'Footer Columns' ) ).toBeVisible();
		await expect( getCard( page, 'Header' ) ).toHaveCount( 0 );

		await openAction( page, 'Footer Columns', 'Duplicate' );
		await page.getByRole( 'button', { name: 'Duplicate' } ).click();
		await expect(
			getMessage( page, '"Footer Columns (Copy)" duplicated.' )
		).toBeVisible();

		await openAction( page, 'Footer Columns (Copy) By admin', 'Rename' );
		await page.getByRole( 'textbox', { name: 'Name' } ).fill( 'Shop footer' );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( getCard( page, 'Shop footer By admin' ) ).toBeVisible();
		const preview = await getPreview( getCard( page, 'Shop footer By admin' ) );
		await expect(
			preview.locator( '.wp-block-site-title' ).first()
		).toBeVisible();
	} );

	test( 'has groups for what templates are for', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e-template-groups',
			`add_action( 'init', function () {
				register_block_template( 'e2e-events//page-tickets', array( 'title' => 'Tickets', 'content' => '' ) );
				wp_register_block_template_group( 'e2e/events', array( 'label' => 'Events', 'slugs' => array( 'page-tickets' ) ) );
			} );`
		);
		await admin.visitAdminPage( 'themes.php', 'page=templates' );
		await expect(
			page.locator( '.dataviews-view-grid__group-header' )
		).toHaveText( [ 'Pages', 'Blog', 'Events', 'General' ] );
	} );

	test( 'resets a template that someone changed', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'index.php' );
		await page.waitForFunction( () => window.wp?.apiFetch );
		await page.evaluate(
			( path ) =>
				window.wp.apiFetch( {
					path,
					method: 'POST',
					data: {
						content:
							'<!-- wp:paragraph --><p>Changed by someone</p><!-- /wp:paragraph -->',
					},
				} ),
			`/wp/v2/templates/${ BLOCK_THEME }//index`
		);

		await admin.visitAdminPage( 'themes.php', 'page=templates' );
		const card = getCard( page, 'Everything else Customized' );
		await expect(
			( await getPreview( card ) ).getByText( 'Changed by someone' )
		).toBeVisible();
		await openAction( page, 'Everything else Customized', 'Reset' );
		await page.getByRole( 'button', { name: 'Reset' } ).click();
		await expect( getMessage( page, '"Everything else" reset.' ) ).toBeVisible();
		const preview = await getPreview( getCard( page, 'Everything else' ) );
		await expect(
			preview.locator( '.wp-block-site-title' ).first()
		).toBeVisible();
	} );

	test( 'loads a preview when it is almost on the screen', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 1280, height: 400 } );
		await admin.visitAdminPage( 'themes.php', 'page=templates' );
		const cards = page.locator( '#wp-admin-app .dataviews-view-grid__card' );
		await expect( cards.first().locator( 'iframe' ) ).toBeAttached();
		await expect( cards.last().locator( 'iframe' ) ).toHaveCount( 0 );
		await cards.last().scrollIntoViewIfNeeded();
		await expect( cards.last().locator( 'iframe' ) ).toBeAttached();
	} );

	test( 'has the fields and actions of plugins', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e-templates',
			`add_action( 'rest_api_init', function () {
				register_rest_field( 'wp_template', 'review', array(
					'get_callback' => fn( $template ) => 'home' === $template['slug'] ? 'Approved' : 'Open',
				) );
			} );
			add_action( 'wp_entity_fields_api_init', function () {
				wp_register_entity_fields( 'e2e-templates', 'postType', 'wp_template', array(
					array( 'id' => 'review', 'label' => 'Review', 'type' => 'text' ),
				) );
			} );
			add_action( 'wp_entity_actions_api_init', function () {
				wp_unregister_entity_actions( 'postType', 'wp_template_part', array( 'duplicate-template-part' ) );
			} );
			add_filter( 'get_entity_view_config_posttype_wp_template', function ( $data ) {
				$data->merge( array( 'default_view' => array( 'fields' => array( 'review' ) ) ), 1 );
				return $data;
			} );`
		);
		await admin.visitAdminPage( 'themes.php', 'page=templates' );
		await expect(
			getCard( page, 'Latest posts Homepage' ).getByText( 'Approved' )
		).toBeVisible();

		await admin.visitAdminPage( 'themes.php', PARTS );
		// The plugin takes out the action to duplicate.
		await getCard( page, 'Header' ).getByRole( 'button', { name: 'Actions' } ).click();
		await expect( page.getByRole( 'menuitem', { name: 'Edit', exact: true } ) ).toBeVisible();
		await expect( page.getByRole( 'menuitem', { name: 'Duplicate', exact: true } ) ).toHaveCount( 0 );
	} );

	test( 'shows the list without a request', async ( { page } ) => {
		await openWithoutRequests(
			page,
			'/wp-admin/themes.php?page=templates&s=archives',
			async () => {
				await expect( getCard( page, 'All Archives' ) ).toBeVisible();
				await expect( getCard( page, 'Pages' ) ).toHaveCount( 0 );
			}
		);
	} );
} );
