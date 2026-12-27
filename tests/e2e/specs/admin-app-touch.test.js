/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';
import { useBlockTheme } from '../fixtures/block-theme';

// The other tests are for the classic screens.
test.use( {
	extraHTTPHeaders: {},
	hasTouch: true,
	isMobile: true,
	viewport: { width: 360, height: 800 },
} );

const TITLE = 'What the harbour looks like at six in the morning, in winter';

const getHeights = ( locator ) =>
	locator.evaluateAll( ( elements ) =>
		elements.map( ( element ) => element.getBoundingClientRect().height )
	);

test.describe( 'The admin app on a phone', () => {
	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllMenus();
	} );

	test( 'has rows that a finger can hit, in menus and in the command palette', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		await postFactory.create( { title: TITLE, status: 'publish' } );
		await admin.visitAdminPage( 'edit.php' );
		await page
			.getByRole( 'row' )
			.filter( { hasText: TITLE } )
			.getByRole( 'button', { name: 'Actions' } )
			.tap();
		const items = page.getByRole( 'menu' ).last().getByRole( 'menuitem' );
		await expect( items.first() ).toBeVisible();
		expect( Math.min( ...( await getHeights( items ) ) ) ).toBeGreaterThan(
			39
		);
		await page.keyboard.press( 'Escape' );

		await page.locator( '#wp-admin-bar-command-palette > *' ).first().tap();
		const commands = page.locator( '.commands-command-menu__item' );
		await expect( commands.first() ).toBeVisible();
		expect(
			Math.min( ...( await getHeights( commands ) ) )
		).toBeGreaterThan( 40 );
	} );

	test( 'keeps a title away from its menu when it has another direction than the page', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		await postFactory.create( { title: TITLE, status: 'publish' } );
		await admin.visitAdminPage( 'edit.php' );
		const row = page.getByRole( 'row' ).filter( { hasText: TITLE } );
		await expect( row ).toBeVisible();
		await page.evaluate( () => {
			document.documentElement.dir = 'rtl';
			document.body.style.direction = 'rtl';
		} );
		const menu = await row
			.getByRole( 'button', { name: 'Actions' } )
			.boundingBox();
		const title = await row
			.locator( '.admin-app__phone-title' )
			.boundingBox();
		expect( menu.x ).toBeLessThan( 100 );
		expect( title.x ).toBeGreaterThanOrEqual( menu.x + menu.width );
	} );

	test( 'has one line for what is selected', async ( {
		admin,
		page,
		postFactory,
	} ) => {
		await postFactory.create( { title: TITLE, status: 'publish' } );
		await admin.visitAdminPage( 'edit.php' );
		await page
			.getByRole( 'row' )
			.filter( { hasText: TITLE } )
			.getByRole( 'checkbox' )
			.tap();
		// The fonts of Linux are much wider than those of a phone. This one, or its copy there, has the
		// same widths on every computer.
		await page.addStyleTag( {
			content:
				'button { font-family: Arial, "Liberation Sans" !important; }',
		} );
		const count = page.getByRole( 'button', { name: '1 item selected' } );
		await expect( count ).toBeVisible();
		expect( ( await count.boundingBox() ).height ).toBeLessThan( 36 );
	} );

	test( 'shows the name of a menu in one line, with its arrow', async ( {
		admin,
		page,
		muPlugin,
		requestUtils,
	} ) => {
		await useBlockTheme( page, muPlugin );
		await requestUtils.deleteAllMenus();
		// With only one menu, the title is no button.
		for ( const title of [ TITLE, `${ TITLE }, again` ] ) {
			await requestUtils.createNavigationMenu( { title, content: '' } );
		}
		await admin.visitAdminPage( 'themes.php', 'page=navigation' );
		const button = page.locator( '.admin-app__title-menu' ).first();
		await expect( button ).toBeVisible();
		const { textHeight, isArrowInside } = await button.evaluate(
			( element ) => {
				const range = document.createRange();
				range.selectNodeContents( element );
				const title = element.closest( 'h1, h2' );
				return {
					textHeight: range.getBoundingClientRect().height,
					isArrowInside:
						element.querySelector( 'svg' ).getBoundingClientRect()
							.right <=
						title.getBoundingClientRect().right + 1,
				};
			}
		);
		// Two lines would have more than 50 pixels.
		expect( textHeight ).toBeLessThan( 45 );
		expect( isArrowInside ).toBe( true );
	} );
} );
