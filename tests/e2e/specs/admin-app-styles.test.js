/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { BLOCK_THEME, useBlockTheme } from '../fixtures/block-theme';
import { addPagePlugin } from '../fixtures/page-plugin';
import { openWithoutRequests } from '../utils/admin-app';

const getFrame = ( page ) =>
	page.locator( '.admin-app__canvas > iframe' ).contentFrame();

const getSave = ( page ) =>
	page.getByRole( 'button', { name: /^Saved?$/ } );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Styles in the admin app', () => {
	test.describe( 'with a block theme', () => {
		test.beforeEach( async ( { page, muPlugin } ) => {
			await useBlockTheme( page, muPlugin );
		} );

		// The site has another theme, so only this browser gets the styles of this one.
		test.afterEach( async ( { page } ) => {
			page.on( 'dialog', ( dialog ) => dialog.accept() );
			await page.goto( '/wp-admin/themes.php?page=styles' );
			await page.waitForFunction( () => window.wpStylesControls );
			await page.evaluate( async () => {
				const { data, apiFetch } = window.wp;
				const id = await data
					.resolveSelect( 'core' )
					.__experimentalGetCurrentGlobalStylesId();
				await apiFetch( {
					path: `/wp/v2/global-styles/${ id }`,
					method: 'POST',
					data: { styles: {}, settings: {} },
				} );
			} );
		} );

		test( 'changes the site in the preview, saves, and goes back to a revision', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'users.php' );
			await page.evaluate( () => ( window.isSamePage = true ) );
			await page.locator( '#menu-appearance > a' ).hover();
			await page
				.locator( '#menu-appearance .wp-submenu' )
				.getByRole( 'link', { name: 'Styles' } )
				.click();
			await page.getByRole( 'button', { name: 'Browse styles' } ).click();
			// The keyboard goes on in the section.
			await expect(
				page.getByRole( 'button', { name: 'Back', exact: true } )
			).toBeFocused();
			expect( await page.evaluate( () => window.isSamePage ) ).toBe(
				true
			);

			const body = getFrame( page ).locator( 'body' );
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(255, 255, 255)'
			);
			await page.getByRole( 'button', { name: 'Evening' } ).first().click();
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(27, 27, 27)'
			);

			await getSave( page ).click();
			await expect( getSave( page ) ).toHaveText( 'Saved' );
			await expect( getSave( page ) ).toBeDisabled();
			// The button says it, so there is no message.
			await expect(
				page.locator( '#a11y-speak-polite' )
			).toContainText( 'Styles saved.' );
			await expect( page.locator( '.components-snackbar' ) ).toHaveCount( 0 );
			await page.reload();
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(27, 27, 27)'
			);

			// The first entry is the last one that was saved, and the last one is the theme.
			await page.goto( '/wp-admin/themes.php?page=styles' );
			await page.getByRole( 'button', { name: 'Revisions' } ).click();
			await page.getByRole( 'option' ).first().waitFor();
			// Other tests save styles too, and the list has pages.
			const pages = page.getByRole( 'combobox', { name: 'Current page' } );
			if ( await pages.count() ) {
				await pages.click();
				await page.getByRole( 'option', { name: /^\d+$/ } ).last().click();
			}
			await page
				.getByRole( 'option', { name: 'Reset the styles to the theme defaults' } )
				.click();
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(255, 255, 255)'
			);
			await expect( getSave( page ) ).toBeDisabled();
			await page.getByRole( 'button', { name: 'Reset' } ).click();
			await expect( getSave( page ) ).toBeEnabled();
		} );

		test( 'keeps what only somebody else may write', async ( {
			page,
			muPlugin,
		} ) => {
			const css = '.brand > a { color: red; }';
			const open = async () => {
				await page.goto( '/wp-admin/themes.php?page=styles' );
				await page.waitForFunction( () => window.wpStylesControls );
			};
			const callApi = ( data ) =>
				page.evaluate( async ( body ) => {
					const { data: stores, apiFetch } = window.wp;
					const id = await stores
						.resolveSelect( 'core' )
						.__experimentalGetCurrentGlobalStylesId();
					return apiFetch( {
						path: `/wp/v2/global-styles/${ id }?context=edit`,
						...( body && { method: 'POST', data: body } ),
					} );
				}, data );
			await open();
			await callApi( { styles: { css }, settings: {} } );

			// As the administrator of one site in a network.
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_one_site',
				`add_filter( 'map_meta_cap', static fn( $caps, $cap ) => in_array( $cap, array( 'unfiltered_html', 'edit_css' ), true ) ? array( 'do_not_allow' ) : $caps, 10, 2 );`
			);
			await open();
			await page.getByRole( 'radio', { name: 'Evening' } ).click();
			await getSave( page ).click();
			await expect( getSave( page ) ).toHaveText( 'Saved' );
			const { styles } = await callApi();
			expect( styles.css ).toBe( css );
			expect( styles.color ).toBeTruthy();

			// A value that WordPress refuses is not gone without a word.
			await page.evaluate( async () => {
				const { select, dispatch, resolveSelect } = window.wp.data;
				const id = await resolveSelect(
					'core'
				).__experimentalGetCurrentGlobalStylesId();
				const record = select( 'core' ).getEditedEntityRecord(
					'root',
					'globalStyles',
					id
				);
				dispatch( 'core' ).editEntityRecord( 'root', 'globalStyles', id, {
					styles: {
						...record.styles,
						typography: { fontSize: 'expression(alert(1))' },
					},
				} );
			} );
			await getSave( page ).click();
			await expect(
				page.locator( '.components-snackbar' )
			).toContainText( 'typography.fontSize' );
			expect( ( await callApi() ).styles.css ).toBe( css );
		} );

		test( 'asks before changes are lost, and undoes them', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage(
				'themes.php',
				'page=styles&section=/variations'
			);
			await page.getByRole( 'button', { name: 'Evening' } ).first().click();
			await expect( getSave( page ) ).toBeEnabled();

			const messages = [];
			page.once( 'dialog', ( dialog ) => {
				messages.push( dialog.message() );
				return dialog.dismiss();
			} );
			await page
				.locator( '#adminmenu .wp-has-current-submenu .wp-submenu' )
				.getByRole( 'link', { name: 'Templates' } )
				.click();
			await expect.poll( () => messages ).toHaveLength( 1 );
			await expect( page ).toHaveURL( /page=styles/ );

			await page.keyboard.press( 'ControlOrMeta+z' );
			await expect( getSave( page ) ).toBeDisabled();
			await expect( getFrame( page ).locator( 'body' ) ).toHaveCSS(
				'background-color',
				'rgb(255, 255, 255)'
			);
		} );

		test( 'opens the styles of a block from the Style Book', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage(
				'themes.php',
				'page=styles&section=/blocks'
			);
			// It is the preview of the sections that change many blocks.
			const styleBook = page.frameLocator(
				'iframe[name="style-book-canvas"]'
			);
			await styleBook
				.getByRole( 'button', { name: /Open Image styles/ } )
				.click();
			await expect(
				page.getByRole( 'heading', { name: 'Image', exact: true } )
			).toBeVisible();
			await expect( page ).toHaveURL(
				/section=%2Fblocks%2Fcore%252Fimage$/
			);
			await page.getByRole( 'button', { name: 'Back' } ).click();
			await page.getByRole( 'button', { name: 'Back' } ).click();
			await expect( getFrame( page ).locator( 'body' ) ).toBeVisible();

			// What someone chose stays.
			await page.getByRole( 'radio', { name: 'Style Book' } ).click();
			await expect( page ).toHaveURL( /page=styles&preview=stylebook$/ );
			await page.getByRole( 'radio', { name: 'Site' } ).click();
			await page.getByRole( 'button', { name: 'Typography' } ).click();
			await expect( getFrame( page ).locator( 'body' ) ).toBeVisible();
			await expect( page ).toHaveURL( /&preview=site$/ );
		} );

		test( 'shows a block in all of its states and styles', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage(
				'themes.php',
				'page=styles&section=/blocks/core%252Fbutton'
			);
			const getExample = ( id ) =>
				page
					.frameLocator( 'iframe[name="style-book-canvas"]' )
					.locator( `[id="example-core/button${ id }"]` );
			const getColor = ( id ) =>
				getExample( id )
					.locator( '.wp-element-button' )
					.evaluate(
						( element ) =>
							window.getComputedStyle( element ).backgroundColor
					);
			await expect( getExample( ':focus-visible' ) ).toBeVisible();
			expect( await getColor( ':focus-visible' ) ).toBe(
				await getColor( '' )
			);
			expect( await getColor( ':hover' ) ).not.toBe(
				await getColor( '' )
			);
			await expect
				.poll( () => getColor( '/outline' ) )
				.toBe( 'rgba(0, 0, 0, 0)' );

			await getExample( '/outline' ).click();
			await expect(
				page.getByRole( 'heading', { name: 'Outline', exact: true } )
			).toBeVisible();
			await expect( getExample( ':hover' ) ).toBeVisible();
			await expect( getExample( '/outline' ) ).toHaveCount( 0 );
		} );

		test( 'shows the styles on different pages of the site', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const post = await requestUtils.createPost( {
				title: 'Tide tables',
				status: 'publish',
			} );
			await admin.visitAdminPage( 'themes.php', 'page=styles' );
			const getTitle = ( name ) =>
				page.getByRole( 'button', {
					name: `Page in the preview: ${ name }`,
				} );
			await getTitle( 'Homepage' ).click();
			await page
				.getByRole( 'menuitemradio', { name: 'Tide tables' } )
				.click();
			await expect( getTitle( 'Tide tables' ) ).toBeVisible();
			await expect(
				page.getByRole( 'link', { name: 'Edit post' } )
			).toHaveAttribute( 'href', new RegExp( `post=${ post.id }&` ) );

			// A link in the page works too, and the menu can go back.
			await getFrame( page )
				.locator( '.wp-block-site-title a' )
				.first()
				.click();
			await expect( getTitle( 'Homepage' ) ).toBeVisible();
			await expect(
				page.getByRole( 'link', { name: 'Edit template' } )
			).toBeVisible();
			await getTitle( 'Homepage' ).click();
			await page
				.getByRole( 'menuitemradio', { name: 'Tide tables' } )
				.click();
			await expect( getTitle( 'Tide tables' ) ).toBeVisible();
		} );

		test( 'picks colors and fonts, and keeps the other ones', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'themes.php', 'page=styles' );
			const body = getFrame( page ).locator( 'body' );
			const getChoice = ( list, name ) =>
				page
					.getByRole( 'group', { name: new RegExp( `^${ list }` ) } )
					.getByRole( 'radio', { name, exact: true } );
			const pick = async ( list, name ) => {
				await getChoice( list, name ).click( { force: true } );
				await expect( getChoice( list, name ) ).toBeChecked();
			};
			await expect( getChoice( 'Colors', 'Default' ) ).toBeChecked();
			// The picture of the choice is what people click.
			await pick( 'Colors', 'Evening' );
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(27, 27, 27)'
			);
			await pick( 'Fonts', 'Platypi & Literata' );
			await expect( body ).toHaveCSS( 'font-family', /Literata/ );
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(27, 27, 27)'
			);
			await getSave( page ).click();
			// The button is also disabled while it saves.
			await expect( getSave( page ) ).toHaveText( 'Saved' );
			await expect( getSave( page ) ).toBeDisabled();

			// The choice is there before the scripts of the editor.
			await openWithoutRequests(
				page,
				'/wp-admin/themes.php?page=styles',
				async () => {
					await expect(
						getChoice( 'Colors', 'Evening' )
					).toBeChecked();
					await expect(
						getChoice( 'Fonts', 'Platypi & Literata' )
					).toBeChecked();
				}
			);
			await page.reload();
			await expect( getSave( page ) ).toBeVisible();
			await page.waitForFunction( () => window.wpStylesControls );

			// Another color is not one of the theme.
			await page.evaluate( async () => {
				const { data } = window.wp;
				const id = data
					.select( 'core' )
					.__experimentalGetCurrentGlobalStylesId();
				const { styles } = data
					.select( 'core' )
					.getEditedEntityRecord( 'root', 'globalStyles', id );
				data.dispatch( 'core' ).editEntityRecord(
					'root',
					'globalStyles',
					id,
					{ styles: { ...styles, color: { background: 'red' } } }
				);
			} );
			await expect( page.getByText( 'Colors Custom' ) ).toBeVisible();
			await pick( 'Colors', 'Default' );
			await expect( body ).toHaveCSS(
				'background-color',
				'rgb(255, 255, 255)'
			);
			await expect(
				getChoice( 'Fonts', 'Platypi & Literata' )
			).toBeChecked();
		} );

		test( 'has the sections and the site without a request', async ( {
			page,
		} ) => {
			await openWithoutRequests(
				page,
				'/wp-admin/themes.php?page=styles',
				async () => {
					await expect(
						page.getByRole( 'button', { name: 'Typography' } )
					).toBeVisible();
					await expect(
						getFrame( page ).locator( '.wp-site-blocks' )
					).toBeVisible();
					await expect(
						getFrame( page ).locator( '#wpadminbar' )
					).toHaveCount( 0 );
				}
			);
		} );
	} );

	test( 'shows a theme before it is active', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'themes.php', `theme=${ BLOCK_THEME }` );
		await page.getByRole( 'link', { name: 'Live Preview' } ).last().click();

		await expect( page.getByText( /^Previewing / ) ).toBeVisible();
		await expect(
			getFrame( page ).locator( '.wp-site-blocks' )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Activate', exact: true } )
		).toBeEnabled();
		await page.getByRole( 'button', { name: 'Close preview' } ).click();
		await expect( page ).toHaveURL( /\/themes\.php/ );
		await expect( page ).not.toHaveURL( /page=styles/ );
	} );

	test( 'has the Style Book for a classic theme', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'themes.php', 'page=styles' );
		await expect(
			page.getByRole( 'heading', { name: 'Style Book', level: 1 } )
		).toBeVisible();
		await expect(
			page
				.frameLocator( 'iframe[name="style-book-canvas"]' )
				.getByText( 'Typography' )
				.first()
		).toBeVisible();
	} );
} );
