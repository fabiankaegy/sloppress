/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { BLOCK_THEME, useBlockTheme } from '../fixtures/block-theme';
import { addPagePlugin } from '../fixtures/page-plugin';

const editorUrl = ( slug, type = 'wp_template' ) =>
	new URLSearchParams( {
		post_type: type,
		template: `${ BLOCK_THEME }//${ slug }`,
		action: 'edit',
	} ).toString();

/**
 * Opens a template in the editor.
 *
 * @param {Object} options         Options.
 * @param {Object} options.admin   The admin fixture.
 * @param {Object} options.page    The page.
 * @param {string} options.slug    The slug of the template.
 * @param {string} options.type    The post type.
 */
const openTemplate = async ( { admin, page, slug, type } ) => {
	await admin.visitAdminPage( 'post.php', editorUrl( slug, type ) );
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/editor' ).getCurrentPostId()
	);
};

const deleteTemplate = ( page, path ) =>
	page.evaluate(
		( url ) =>
			window.wp
				.apiFetch( { path: url, method: 'DELETE' } )
				.catch( () => {} ),
		`/wp/v2/${ path }?force=true`
	);

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Templates in the editor of posts', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		await useBlockTheme( page, muPlugin );
	} );

	test( 'opens and saves a template that is a file of the theme', async ( {
		admin,
		editor,
		page,
	} ) => {
		await openTemplate( { admin, page, slug: 'page-no-title' } );
		const route = `templates/${ BLOCK_THEME }//page-no-title`;
		// An earlier run may have left it.
		await deleteTemplate( page, route );

		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on(
			'response',
			( response ) =>
				response.status() >= 400 && errors.push( response.url() )
		);
		await page.reload();

		await expect(
			page
				.getByRole( 'region', { name: 'Editor top bar' } )
				.getByRole( 'heading', { name: /Page No Title/ } )
		).toBeVisible();
		await expect(
			editor.canvas.getByRole( 'document', { name: 'Block: Content' } )
		).toBeVisible();

		await editor.insertBlock( {
			name: 'core/paragraph',
			attributes: { content: 'Below the content' },
		} );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		// With what the server refused, and any other message.
		await expect
			.poll( async () => [
				...errors,
				...( await page
					.getByRole( 'button', { name: 'Dismiss this notice' } )
					.allTextContents() ),
				// With more than the template in it, the editor asks what to save.
				await page.evaluate( () =>
					window.wp.data
						.select( 'core' )
						.__experimentalGetDirtyEntityRecords()
						.map( ( { kind, name, key } ) => [ kind, name, key ].join( '/' ) )
						.join()
				),
				await page.evaluate( () => document.activeElement?.outerHTML.slice( 0, 200 ) ),
			] )
			.toContainEqual( expect.stringMatching( /updated\./ ) );

		// The address has the same ID, although the template is a post now.
		await page.reload();
		await expect( editor.canvas.getByText( 'Below the content' ) ).toBeVisible();
		expect( new URL( page.url() ).searchParams.get( 'template' ) ).toBe(
			`${ BLOCK_THEME }//page-no-title`
		);

		// The number of that post leads there too.
		const id = await page.evaluate(
			( path ) =>
				window.wp.apiFetch( { path } ).then( ( { wp_id } ) => wp_id ),
			`/wp/v2/${ route }?context=edit`
		);
		await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
		expect( new URL( page.url() ).searchParams.get( 'template' ) ).toBe(
			`${ BLOCK_THEME }//page-no-title`
		);

		await page.waitForFunction( () => window.wp?.apiFetch );
		await deleteTemplate( page, route );
		expect( errors ).toEqual( [] );
	} );

	test( 'goes to a template part and back', async ( {
		admin,
		editor,
		page,
	} ) => {
		await openTemplate( { admin, page, slug: 'search' } );
		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		const header = editor.canvas
			.getByRole( 'document', { name: 'Block: header' } )
			.first();
		await editor.selectBlocks( header );
		await editor.clickBlockToolbarButton( 'Edit original' );

		await expect(
			topBar.getByRole( 'heading', { name: /Header/ } )
		).toBeVisible();
		await expect( page ).toHaveURL( /post_type=wp_template_part/ );

		await topBar.getByRole( 'button', { name: 'Back' } ).click();
		await expect(
			topBar.getByRole( 'heading', { name: /Search Results/ } )
		).toBeVisible();
		await expect( page ).toHaveURL( /post_type=wp_template&/ );
	} );

	test( 'opens the template of a page from the toolbar', async ( {
		page,
		postFactory,
	} ) => {
		const { link } = await postFactory.createPage( {
			title: postFactory.uniqueTitle( 'Page with a template' ),
			status: 'publish',
		} );
		await page.goto( link );
		await page
			.getByRole( 'navigation', { name: 'Toolbar' } )
			.getByRole( 'menuitem', { name: 'Edit Site' } )
			.click();

		await expect(
			page
				.getByRole( 'region', { name: 'Editor top bar' } )
				.getByRole( 'heading', { name: /Pages/ } )
		).toBeVisible();
	} );

	test( 'keeps what plugins use of the Site Editor', async ( {
		admin,
		page,
		muPlugin,
		postFactory,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e-old-names',
			`add_action( 'enqueue_block_editor_assets', function () {
				wp_register_script( 'e2e-old-names', 'data:text/javascript,', array( 'wp-edit-site', 'wp-plugins', 'wp-element' ), '1', true );
				wp_add_inline_script( 'e2e-old-names', <<<'JS'
					if ( wp.editSite.PluginTemplateSettingPanel ) {
						wp.plugins.registerPlugin( 'e2e-old-panel', { render: () => wp.element.createElement( wp.editSite.PluginTemplateSettingPanel, null, 'From the panel' ) } );
					}
					wp.plugins.registerPlugin( 'e2e-old-names', { icon: 'smiley', render: () => [ 'editSite', 'editPost' ].map(
						( name ) => wp.element.createElement( wp[ name ].PluginSidebar, { key: name, name, title: 'Sidebar of ' + name }, 'From ' + name )
					) } );
				JS );
				wp_enqueue_script( 'e2e-old-names' );
			} );
			add_filter( 'allowed_block_types_all', function ( $allowed, $context ) {
				return 'core/edit-site' === $context->name && 'wp_template' === $context->post->post_type ? array( 'core/paragraph', 'core/heading' ) : $allowed;
			}, 10, 2 );
			add_action( 'admin_footer', function () {
				printf( '<i id="e2e-screen" hidden>%s %s</i>', get_current_screen()->base, esc_html( $_REQUEST['postId'] ?? '' ) );
			} );`
		);

		const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
		await openTemplate( { admin, page, slug: '404' } );
		await expect( page.getByText( 'From the panel' ) ).toBeVisible();
		await topBar
			.getByRole( 'button', { name: 'Sidebar of editSite' } )
			.click();
		await expect( page.getByText( 'From editSite' ) ).toBeVisible();
		await expect(
			topBar.getByRole( 'button', { name: 'Sidebar of editPost' } )
		).toBeHidden();
		expect(
			await page.evaluate( () => {
				const { select } = window.wp.data;
				return [
					select( 'core/edit-site' ).getEditedPostType(),
					select( 'core/edit-site' ).getEditedPostId(),
					select( 'core/block-editor' ).getSettings()
						.allowedBlockTypes,
				];
			} )
		).toEqual( [
			'wp_template',
			`${ BLOCK_THEME }//404`,
			[ 'core/paragraph', 'core/heading' ],
		] );
		// Plugins check the name of the screen in PHP.
		const screen = page.locator( '#e2e-screen' );
		await expect( screen ).toHaveText(
			`site-editor ${ BLOCK_THEME }//404`
		);

		// In a post, it is the other way around, as before.
		const { id } = await postFactory.create( {
			title: postFactory.uniqueTitle( 'Post' ),
		} );
		await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
		await expect(
			topBar.getByRole( 'button', { name: 'Sidebar of editPost' } )
		).toBeVisible();
		await expect(
			topBar.getByRole( 'button', { name: 'Sidebar of editSite' } )
		).toBeHidden();
		await expect( screen ).toHaveText( /^post\b/ );
	} );
} );
