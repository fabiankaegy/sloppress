/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { useBlockTheme } from '../fixtures/block-theme';
import { addPagePlugin } from '../fixtures/page-plugin';

const SCREEN = '#wp-admin-app';
const MAIN_MENU = [
	'<!-- wp:navigation-link {"label":"News","url":"https://example.org/news"} /-->',
	'<!-- wp:navigation-submenu {"label":"About","url":"https://example.org/about"} -->',
	'<!-- wp:navigation-link {"label":"Team","url":"https://example.org/team"} /-->',
	'<!-- wp:navigation-link {"label":"Jobs","url":"https://example.org/jobs"} /-->',
	'<!-- /wp:navigation-submenu -->',
	'<!-- wp:navigation-link {"label":"Contact","url":"https://example.org/contact"} /-->',
].join( '' );

/**
 * Finds the row of an item.
 *
 * @param {Object} page The page.
 * @param {string} name The name of the item.
 */
const getRow = ( page, name ) =>
	page.locator( `${ SCREEN } .admin-app__menu-item` ).filter( {
		has: page
			.locator( '.admin-app__menu-item-label' )
			.getByText( name, { exact: true } ),
	} );

/**
 * Finds the button that selects an item.
 *
 * @param {Object} page The page.
 * @param {string} name The name of the item.
 */
const getItem = ( page, name ) =>
	getRow( page, name ).locator( '.admin-app__menu-item-main button' );

/**
 * Expects the items with a dash for each level, such as `[ 'About', '- Team' ]`.
 *
 * @param {Object}   page  The page.
 * @param {string[]} items The items.
 */
const expectItems = ( page, items ) =>
	expect
		.poll( () =>
			page
				.locator( `${ SCREEN } .admin-app__menu-item` )
				.evaluateAll( ( rows ) =>
					rows.map(
						( row ) =>
							'- '.repeat( row.ariaLevel - 1 ) +
							row.querySelector( '.admin-app__menu-item-label' )
								.textContent
					)
				)
		)
		.toEqual( items );

/**
 * Runs an action of an item.
 *
 * @param {Object} page   The page.
 * @param {string} name   The name of the item.
 * @param {string} action The action.
 */
const runAction = async ( page, name, action ) => {
	await page.getByRole( 'button', { name: `Actions for ${ name }` } ).click();
	await page.getByRole( 'menuitem', { name: action, exact: true } ).click();
};

const runMenuAction = async ( page, action ) => {
	await page.getByRole( 'button', { name: 'Options', exact: true } ).click();
	await page.getByRole( 'menuitem', { name: action, exact: true } ).click();
};

const getMessage = ( page, text ) =>
	page.locator( '.components-snackbar' ).getByText( text );

const save = async ( page ) => {
	await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
	// The button says it. Only a new menu has a message, because it opens at another address.
	await expect(
		page
			.getByRole( 'button', { name: 'Saved', exact: true } )
			.or( getMessage( page, 'Navigation saved.' ) )
	).toBeVisible();
};

const getPreview = ( page ) =>
	page.frameLocator( `${ SCREEN } iframe` ).first();

/**
 * Opens the site as visitors see it.
 *
 * @param {Object} page The page of the screen.
 */
const openSite = async ( page ) => {
	const site = await page.context().newPage();
	await site.goto( '/' );
	return site;
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Navigation in the admin app', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllMenus();
		await requestUtils.deleteAllPages();
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllMenus();
		await requestUtils.deleteAllPages();
	} );

	test.describe( 'with a block theme', () => {
		test.beforeEach( async ( { page, muPlugin } ) => {
			await useBlockTheme( page, muPlugin );
		} );

		const openMenu = async (
			{ admin, requestUtils },
			content = MAIN_MENU
		) => {
			const menu = await requestUtils.createNavigationMenu( {
				title: 'Main menu',
				content,
			} );
			await admin.visitAdminPage( 'themes.php', 'page=navigation' );
			return menu;
		};

		test( 'adds, moves and removes items, and visitors only see them after saving', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await requestUtils.createPage( {
				title: 'Workshops',
				status: 'publish',
			} );
			await openMenu( { admin, requestUtils } );
			await expect(
				page.locator( '#menu-appearance .current' ).first()
			).toHaveText( 'Navigation' );
			await expectItems( page, [
				'News',
				'About',
				'- Team',
				'- Jobs',
				'Contact',
			] );

			await page.getByRole( 'button', { name: 'Add item' } ).click();
			// Someone who types fast does not wait for the results.
			await page.keyboard.type( 'worksh' );
			await page.keyboard.press( 'Enter' );
			await page.keyboard.type( 'example.com' );
			await page.keyboard.press( 'Enter' );
			// A link only has an address, so its name comes next.
			await expect(
				page.getByRole( 'textbox', { name: 'Name' } )
			).toBeFocused();
			await runAction( page, 'Workshops', 'Move to the top' );
			await runAction( page, 'example.com', 'Move into “Contact”' );
			await getItem( page, 'News' ).focus();
			await page.keyboard.press( 'Delete' );
			const items = [
				'Workshops',
				'About',
				'- Team',
				'- Jobs',
				'Contact',
				'- example.com',
			];
			await expectItems( page, items );
			// The preview has it, but not the site.
			await expect(
				getPreview( page ).getByRole( 'link', {
					name: 'Workshops',
					exact: true,
				} )
			).toHaveCount( 1 );
			const site = await openSite( page );
			const menu = site.locator( 'header nav' );
			await expect( menu ).toContainText( 'News' );
			await expect( menu ).not.toContainText( 'Workshops' );

			await save( page );
			await site.reload();
			await expect( menu ).toContainText( 'Workshops' );
			await expect( menu ).not.toContainText( 'News' );
			await page.reload();
			await expectItems( page, items );
		} );

		test( 'moves an item with the mouse, and takes it back', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await openMenu( { admin, requestUtils } );

			await getItem( page, 'Contact' ).dragTo( getItem( page, 'News' ), {
				targetPosition: { x: 60, y: 2 },
			} );
			await expectItems( page, [
				'Contact',
				'News',
				'About',
				'- Team',
				'- Jobs',
			] );
			// The middle of a row is its submenu.
			await getItem( page, 'News' ).dragTo( getItem( page, 'Contact' ) );
			await expectItems( page, [
				'Contact',
				'- News',
				'About',
				'- Team',
				'- Jobs',
			] );

			await page.keyboard.press( 'ControlOrMeta+z' );
			await page.keyboard.press( 'ControlOrMeta+z' );
			await expectItems( page, [
				'News',
				'About',
				'- Team',
				'- Jobs',
				'Contact',
			] );
			await expect(
				page.getByRole( 'button', { name: 'Save', exact: true } )
			).toBeDisabled();
		} );

		test( 'asks what happens to the items of a submenu', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await openMenu( { admin, requestUtils } );

			await runAction( page, 'About', 'Remove…' );
			await page
				.getByRole( 'dialog' )
				.getByRole( 'button', { name: 'Keep the items' } )
				.click();
			await expectItems( page, [ 'News', 'Team', 'Jobs', 'Contact' ] );

			await getMessage( page, '“About” removed.' )
				.locator( 'xpath=ancestor::*[contains(@class,"snackbar")]' )
				.last()
				.getByRole( 'button', { name: 'Undo' } )
				.click();
			await runAction( page, 'About', 'Remove…' );
			await page
				.getByRole( 'dialog' )
				.getByRole( 'button', { name: 'Remove all' } )
				.click();
			await expectItems( page, [ 'News', 'Contact' ] );
		} );

		test( 'changes several items in one step', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await openMenu( { admin, requestUtils } );

			await getItem( page, 'Team' ).click( {
				modifiers: [ 'ControlOrMeta' ],
			} );
			await getRow( page, 'Contact' )
				.getByRole( 'checkbox' )
				.click( { modifiers: [ 'Shift' ] } );
			const bar = page.getByRole( 'toolbar', {
				name: 'Selected items',
			} );
			await expect( bar ).toContainText( '3' );
			await bar
				.getByRole( 'button', { name: 'Move', exact: true } )
				.click();
			await page.getByRole( 'menuitem', { name: 'To the top' } ).click();
			await expectItems( page, [
				'Team',
				'Jobs',
				'Contact',
				'News',
				'About',
			] );

			await getItem( page, 'Team' ).click( {
				modifiers: [ 'ControlOrMeta' ],
			} );
			await getRow( page, 'Contact' )
				.getByRole( 'checkbox' )
				.click( { modifiers: [ 'Shift' ] } );
			await bar.getByRole( 'button', { name: 'Remove' } ).click();
			await expectItems( page, [ 'News', 'About' ] );
			await page.keyboard.press( 'ControlOrMeta+z' );
			await expectItems( page, [
				'Team',
				'Jobs',
				'Contact',
				'News',
				'About',
			] );
		} );

		test( 'changes an item next to the site', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await openMenu( { admin, requestUtils } );

			await getItem( page, 'Team' ).click();
			await page
				.getByRole( 'textbox', { name: 'Name' } )
				.fill( 'People & places' );
			const link = getPreview( page ).getByText( 'People & places' );
			await expect( link ).toBeVisible();

			await page.getByRole( 'radio', { name: 'Site' } ).click();
			await getPreview( page ).getByText( 'Contact' ).click();
			await expect( getItem( page, 'Contact' ) ).toHaveAttribute(
				'aria-current',
				'true'
			);
			await page.getByRole( 'radio', { name: 'Fields' } ).click();
			await expect(
				page.getByRole( 'textbox', { name: 'Name' } )
			).toHaveValue( 'Contact' );
			await save( page );
		} );

		test( 'adds blocks and folders, and marks what visitors do not see', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const draft = await requestUtils.createPage( {
				title: 'Plans',
				status: 'draft',
			} );
			await openMenu(
				{ admin, requestUtils },
				`<!-- wp:navigation-link {"label":"Plans","type":"page","id":${ draft.id },"url":"/plans","kind":"post-type"} /-->`
			);
			await expect( getRow( page, 'Plans' ) ).toContainText( 'Draft' );

			await page.getByRole( 'button', { name: 'Add item' } ).click();
			await page.keyboard.type( 'Search' );
			await page
				.getByRole( 'option', { name: 'Search Block' } )
				.first()
				.click();
			await page.keyboard.type( 'More' );
			await page
				.getByRole( 'option', { name: /Create folder “More”/ } )
				.click();
			await page.keyboard.press( 'Escape' );
			await expectItems( page, [ 'Plans', 'Search', 'More' ] );
			await expect(
				getPreview( page ).getByRole( 'searchbox' )
			).toHaveCount( 1 );
			await save( page );

			const site = await openSite( page );
			await expect(
				site.locator( 'header' ).getByRole( 'search' )
			).toBeVisible();
			await expect( site.locator( 'header' ) ).not.toContainText(
				'Plans'
			);
		} );

		test( 'creates, switches and deletes menus', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await openMenu( { admin, requestUtils } );

			await runMenuAction( page, 'New menu' );
			await expect( page.locator( 'h1' ) ).toContainText( 'New menu' );
			await expectItems( page, [] );
			await runMenuAction( page, 'Menu settings' );
			await page.getByRole( 'textbox', { name: 'Name' } ).fill( 'Shop' );
			await save( page );
			// The screen starts again, because the menu has an ID now.
			await expect( page ).toHaveURL( /menu=\d+/ );
			// The site still has the other one.
			const site = await openSite( page );
			await expect( site.locator( 'header nav' ) ).toContainText(
				'News'
			);

			await page.locator( '.admin-app__title-menu' ).click();
			await page.getByRole( 'menuitem', { name: 'Main menu' } ).click();
			await expect( getItem( page, 'News' ) ).toBeVisible();
			await page.locator( '.admin-app__title-menu' ).click();
			await page.getByRole( 'menuitem', { name: 'Shop' } ).click();
			await runMenuAction( page, 'Delete menu' );
			await page
				.getByRole( 'dialog' )
				.getByRole( 'button', { name: 'Delete' } )
				.click();
			await expect( getMessage( page, '“Shop” deleted.' ) ).toBeVisible();
			await expect( page.locator( 'h1' ) ).toContainText( 'Main menu' );
		} );

		test( 'does not overwrite the changes of someone else', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const { id } = await openMenu( { admin, requestUtils } );
			await runAction( page, 'News', 'Remove' );
			const path = `/wp/v2/navigation/${ id }`;
			await requestUtils.rest( {
				method: 'POST',
				path,
				data: { content: MAIN_MENU.replace( 'News', 'Theirs' ) },
			} );

			await page
				.getByRole( 'button', { name: 'Save', exact: true } )
				.click();

			await expect(
				getMessage( page, 'Someone else changed this menu.' )
			).toBeVisible();
			const { content } = await requestUtils.rest( {
				path: `${ path }?context=edit`,
			} );
			expect( content.raw ).toContain( 'Theirs' );
			await expect(
				page.getByRole( 'button', { name: 'Save', exact: true } )
			).toBeEnabled();
		} );

		test( 'saves again after an error in a plugin', async ( {
			admin,
			muPlugin,
			page,
			requestUtils,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e-broken-hook',
				`add_action( 'save_post_wp_navigation', function ( $id, $post ) {
					if ( str_contains( $post->post_content, 'Team' ) ) {
						return;
					}
					if ( str_contains( $post->post_content, 'Jobs' ) ) {
						throw new Error( 'Broken.' );
					}
					if ( str_contains( $post->post_content, 'News' ) ) {
						wp_die( 'Stopped.' );
					}
				}, 10, 2 );`
			);
			const { id } = await openMenu( { admin, requestUtils } );
			const saveButton = page.getByRole( 'button', { name: /^Saved?$/ } );

			await runAction( page, 'Team', 'Remove' );
			await saveButton.click();
			await expect(
				getMessage( page, 'caused an error while the menu was saved' )
			).toBeVisible();

			await runAction( page, 'Jobs', 'Remove' );
			await saveButton.click();
			await expect( getMessage( page, 'Stopped.' ) ).toBeVisible();

			await runAction( page, 'News', 'Remove' );
			await save( page );
			const { content } = await requestUtils.rest( {
				path: `/wp/v2/navigation/${ id }?context=edit`,
			} );
			expect( content.raw ).not.toContain( 'News' );
			await expect( saveButton ).toBeDisabled();
		} );

		test( 'creates a new menu once when a plugin fails', async ( {
			admin,
			muPlugin,
			page,
			requestUtils,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e-broken-create',
				`add_action( 'save_post_wp_navigation', function ( $id, $post, $is_update ) {
					if ( ! $is_update ) {
						wp_die( 'Stopped.' );
					}
				}, 10, 3 );`
			);
			await openMenu( { admin, requestUtils } );
			await runMenuAction( page, 'New menu' );
			await expect( page.locator( 'h1' ) ).toContainText( 'New menu' );
			await runMenuAction( page, 'Menu settings' );
			await page
				.getByRole( 'textbox', { name: 'Name' } )
				.fill( 'Footer menu' );
			await page
				.getByRole( 'button', { name: 'Save', exact: true } )
				.click();
			await expect( getMessage( page, 'Stopped.' ) ).toBeVisible();

			await save( page );
			await expect( page.locator( 'h1' ) ).toContainText( 'Footer menu' );
			const menus = await requestUtils.rest( {
				path: '/wp/v2/navigation?context=edit',
			} );
			expect(
				menus.filter( ( { title } ) => title.raw === 'Footer menu' )
			).toHaveLength( 1 );
		} );

		test( 'shows a menu at the end of a page above its fields', async ( {
			admin,
			page,
			requestUtils,
			muPlugin,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e-menu-at-the-end',
				`add_filter( 'render_block_core/template-part', fn( $html, $block ) =>
					'header' === ( $block['attrs']['slug'] ?? '' ) ? '<div style="height: 2000px"></div>' . $html : '', 10, 2 );
				add_filter( 'render_block_core/query', '__return_empty_string' );`
			);
			await openMenu( { admin, requestUtils } );
			await getItem( page, 'Contact' ).click();
			const strip = page.locator( `${ SCREEN } .admin-app__canvas` );
			// The frame is smaller than its page, so the places in it need the same factor.
			const isInside = () =>
				strip.evaluate( ( element ) => {
					const frame = element.querySelector( 'iframe' );
					const box = element.getBoundingClientRect();
					const outer = frame.getBoundingClientRect();
					const link = Array.from(
						frame.contentDocument.querySelectorAll(
							'[data-menu-item] a'
						)
					).find( ( { textContent } ) =>
						textContent.includes( 'Contact' )
					);
					if ( ! link ) {
						return false;
					}
					const { top, bottom } = link.getBoundingClientRect();
					const scale = outer.height / frame.offsetHeight;
					return (
						outer.top + top * scale >= box.top &&
						outer.top + bottom * scale <= box.bottom
					);
				} );
			await expect.poll( isInside ).toBe( true );

			// The whole site starts at its place again.
			await page.getByRole( 'radio', { name: 'Site' } ).click();
			await expect
				.poll( () =>
					strip
						.locator( 'iframe' )
						.evaluate( ( frame ) => frame.offsetTop )
				)
				.toBe( 0 );
		} );

		test( 'shows no old results when a search does not work', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			for ( const title of [ 'Opening hours', 'Prices' ] ) {
				await requestUtils.createPage( { title, status: 'publish' } );
			}
			await openMenu( { admin, requestUtils } );
			await runAction( page, 'News', 'Add below' );
			const search = page.getByRole( 'combobox', {
				name: 'Find a page or paste a link',
			} );
			const getOption = ( name ) => page.getByRole( 'option', { name } );
			await search.fill( 'Opening' );
			await expect( getOption( 'Opening hours' ) ).toBeVisible();

			await page.context().setOffline( true );
			await search.fill( 'Prices' );
			await expect(
				page.getByText( 'The search did not work.' )
			).toBeVisible();
			await expect( page.getByRole( 'option' ) ).toHaveCount( 0 );
			// This searches again, and adds nothing.
			await search.press( 'Enter' );
			await expect( search ).toHaveValue( 'Prices' );

			await page.context().setOffline( false );
			await page.getByRole( 'button', { name: 'Try again' } ).click();
			await expect( getOption( 'Prices' ).first() ).toBeVisible();
			await search.press( 'Enter' );
			await expect( getRow( page, 'Prices' ) ).toBeVisible();
			await expect( getRow( page, 'Opening hours' ) ).toHaveCount( 0 );
		} );

		test( 'shows one panel at a time on a phone', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await page.setViewportSize( { width: 390, height: 844 } );
			await openMenu( { admin, requestUtils } );

			const isCutOff = () =>
				page.evaluate(
					() =>
						document.documentElement.scrollWidth > window.innerWidth
				);
			await expect( getItem( page, 'News' ) ).toBeInViewport();
			expect( await isCutOff() ).toBe( false );
			await getItem( page, 'News' ).click();
			const name = page.getByRole( 'textbox', { name: 'Name' } );
			await expect( name ).toBeInViewport();
			await name.fill( 'Latest' );
			await page.getByRole( 'button', { name: 'Back' } ).click();
			await expect( getItem( page, 'Latest' ) ).toBeInViewport();
			expect( await isCutOff() ).toBe( false );
		} );

		test( 'works from right to left', async ( {
			admin,
			muPlugin,
			page,
			requestUtils,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e-rtl',
				"add_filter( 'gettext_with_context', fn( $text, $source, $context ) => 'text direction' === $context ? 'rtl' : $text, 10, 3 );"
			);
			await openMenu( { admin, requestUtils } );

			const getEnd = ( name ) =>
				getRow( page, name )
					.locator( '.admin-app__menu-item-label' )
					.evaluate( ( label ) => {
						const range = document.createRange();
						range.selectNodeContents( label );
						return range.getBoundingClientRect().right;
					} );
			expect( await getEnd( 'Team' ) ).toBeLessThan(
				await getEnd( 'About' )
			);
			await getItem( page, 'Contact' ).dragTo( getItem( page, 'News' ), {
				targetPosition: { x: 60, y: 2 },
			} );
			await expectItems( page, [
				'Contact',
				'News',
				'About',
				'- Team',
				'- Jobs',
			] );
		} );

		test( 'comes back from the editor of a menu', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const { id } = await requestUtils.createNavigationMenu( {
				title: 'Main menu',
				content: MAIN_MENU,
			} );
			await admin.visitAdminPage(
				'post.php',
				`post=${ id }&action=edit`
			);

			await page
				.getByRole( 'region', { name: 'Editor top bar' } )
				.getByRole( 'link', { name: 'View Navigation Menus' } )
				.click();

			await expect( page ).toHaveURL(
				new RegExp( `page=navigation&menu=${ id }` )
			);
			await expect( getItem( page, 'News' ) ).toBeVisible();
		} );
	} );

	test.describe( 'with a classic theme', () => {
		const createMenu = async ( requestUtils, name, locations, items ) => {
			const menu = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/menus',
				data: { name, locations },
			} );
			for ( const [ index, title ] of items.entries() ) {
				await requestUtils.rest( {
					method: 'POST',
					path: '/wp/v2/menu-items',
					data: {
						title,
						url: `https://example.org/${ index }`,
						menus: menu.id,
						menu_order: index + 1,
						status: 'publish',
					},
				} );
			}
			return menu;
		};

		test( 'changes a menu, and where the theme shows it', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await createMenu(
				requestUtils,
				'Main',
				[ 'primary' ],
				[ 'News', 'About' ]
			);
			await createMenu( requestUtils, 'Other', [], [ 'Imprint' ] );
			await admin.visitAdminPage( 'themes.php', 'page=navigation' );
			await expect( page.locator( 'h1' ) ).toContainText( 'Main' );
			await runAction( page, 'About', 'Move into “News”' );
			await expect(
				getPreview( page ).locator( '.sub-menu' ).first()
			).toContainText( 'About' );
			await save( page );

			await page.locator( '.admin-app__title-menu' ).click();
			await page.getByRole( 'menuitem', { name: 'Other' } ).click();
			await expect( getItem( page, 'Imprint' ) ).toBeVisible();
			await runMenuAction( page, 'Menu settings' );
			await page.getByLabel( 'Primary menu' ).check();
			await expect(
				getPreview( page ).locator( '#masthead' )
			).toContainText( 'Imprint' );
			await save( page );

			const site = await openSite( page );
			await expect( site.locator( 'header nav' ) ).toContainText(
				'Imprint'
			);
			await expect( site.locator( 'header nav' ) ).not.toContainText(
				'News'
			);
		} );

		test( 'opens for links to the classic screen', async ( {
			admin,
			muPlugin,
			page,
			requestUtils,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e-menu-box',
				`add_action( 'admin_head-nav-menus.php', function () {
					add_meta_box( 'products', 'Products', '__return_null', 'nav-menus', 'side' );
				} );`
			);
			await createMenu( requestUtils, 'Main', [ 'primary' ], [ 'News' ] );
			const { id } = await createMenu(
				requestUtils,
				'Other',
				[],
				[ 'Imprint' ]
			);
			for ( const [ query, title ] of [
				[ '', 'Main' ],
				[ 'action=locations', 'Main' ],
				[ `action=edit&menu=${ id }`, 'Other' ],
			] ) {
				await admin.visitAdminPage( 'nav-menus.php', query );
				await expect( page.locator( 'h1' ) ).toContainText( title );
				await expect( page ).toHaveURL( /page=navigation/ );
			}

			// The box of the plugin is only there.
			await runMenuAction( page, /^Classic screen/ );
			await expect(
				page.getByRole( 'heading', { name: 'Products' } )
			).toBeVisible();
			await page
				.getByRole( 'link', { name: 'Switch to the new screen' } )
				.click();
			await expect( page ).toHaveURL( /page=navigation/ );
		} );

		test( 'saves the fields of plugins', async ( {
			admin,
			muPlugin,
			page,
			requestUtils,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'e2e-menu-fields',
				`add_action( 'wp_nav_menu_item_custom_fields', function ( $id ) {
					printf(
						'<p><label>Badge <input name="badge[%d]" value="%s"></label></p>',
						(int) $id,
						esc_attr( get_post_meta( $id, 'badge', true ) )
					);
				} );
				add_action( 'wp_update_nav_menu_item', function ( $menu, $id ) {
					update_post_meta( $id, 'badge', $_POST['badge'][ $id ] ?? '' );
				}, 10, 2 );
				add_filter( 'nav_menu_item_title', function ( $title, $item ) {
					return $title . get_post_meta( $item->ID, 'badge', true );
				}, 10, 2 );`
			);
			await createMenu(
				requestUtils,
				'Main',
				[ 'primary' ],
				[ 'News', 'About' ]
			);
			await admin.visitAdminPage( 'themes.php', 'page=navigation' );

			await getItem( page, 'News' ).click();
			await page.getByLabel( 'Badge' ).fill( ' (new)' );
			await save( page );
			// Moving an item saves it again.
			await runAction( page, 'News', 'Move down' );
			await save( page );

			const site = await openSite( page );
			await expect( site.locator( 'header nav' ) ).toContainText(
				'News (new)'
			);
		} );
	} );
} );
