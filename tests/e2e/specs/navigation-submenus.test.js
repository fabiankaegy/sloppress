/**
 * Submenus of the Navigation block that do not fit into the window.
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const link = ( label ) =>
	`<!-- wp:navigation-link {"label":"${ label }","url":"#"} /-->`;
const submenu = ( label, ...items ) =>
	`<!-- wp:navigation-submenu {"label":"${ label }","url":"#"} -->${ items.join(
		''
	) }<!-- /wp:navigation-submenu -->`;

/**
 * A menu at one side of the window, with three levels.
 *
 * @param {string} side       `left` or `right`.
 * @param {string} visibility How the submenus open: `hover` or `click`.
 * @return {string} The markup.
 */
const menu = ( side, visibility = 'hover' ) =>
	`<!-- wp:group {"align":"full","layout":{"type":"flex","justifyContent":"${ side }"}} -->
	<div class="wp-block-group alignfull"><!-- wp:navigation {"overlayMenu":"never","submenuVisibility":"${ visibility }"} -->${ submenu(
		'Company',
		link( 'About us' ),
		submenu( 'Offices', link( 'Zurich' ), link( 'Our office in Berlin' ) )
	) }<!-- /wp:navigation --></div>
	<!-- /wp:group -->`;

test.describe( 'Submenus stay in the window', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.activateTheme( 'twentytwentyone' );
	} );

	/**
	 * Opens a post with the menu, and returns its parts.
	 *
	 * @param {Object} fixtures              The fixtures of the test.
	 * @param {Object} fixtures.page         The page.
	 * @param {Object} fixtures.requestUtils The requests.
	 * @param {string} content               The markup.
	 * @param {string} css                   CSS of a theme.
	 * @return {Object} The parts.
	 */
	async function open( { page, requestUtils }, content, css = '' ) {
		const post = await requestUtils.createPost( {
			title: 'Submenus',
			status: 'publish',
			content,
		} );
		if ( css ) {
			await page.route( post.link, async ( route ) => {
				const response = await route.fetch();
				const html = await response.text();
				await route.fulfill( {
					response,
					body: html.replace(
						'</head>',
						`<style>${ css }</style></head>`
					),
				} );
			} );
		}
		await page.goto( post.link, { waitUntil: 'load' } );
		const nav = page.locator( '.wp-block-post-content nav' );
		const lists = nav.locator( '.wp-block-navigation__submenu-container' );
		return {
			company: nav.getByRole( 'link', { name: 'Company' } ),
			offices: nav.getByRole( 'link', { name: 'Offices' } ),
			nav,
			first: lists.nth( 0 ),
			second: lists.nth( 1 ),
		};
	}

	async function expectInWindow( page, locator ) {
		await expect( locator ).toBeVisible();
		const box = await locator.boundingBox();
		const width = await page.evaluate(
			() => document.documentElement.clientWidth
		);
		expect( box.x ).toBeGreaterThan( -5 );
		expect( box.x + box.width ).toBeLessThan( width + 5 );
		expect( box.width ).toBeGreaterThan( 100 );
	}

	const noPlace = /^(?!.*(left|right)).*$/;

	test( 'opens to the other side with the pointer', async ( {
		page,
		requestUtils,
	} ) => {
		const parts = await open( { page, requestUtils }, menu( 'right' ) );
		// What the browser paints first is at the right place already.
		await parts.first.evaluate( ( list ) => {
			window.places = [];
			const item = list.parentElement;
			item.addEventListener( 'pointerenter', () => {
				const note = () => {
					window.places.push( list.getBoundingClientRect().right );
					if ( window.places.length < 10 ) {
						window.requestAnimationFrame( note );
					}
				};
				window.requestAnimationFrame( note );
			} );
		} );
		await parts.company.hover();
		await expectInWindow( page, parts.first );
		await page.waitForFunction( () => window.places.length === 10 );
		expect(
			await page.evaluate( () => new Set( window.places ).size )
		).toBe( 1 );

		await parts.offices.hover();
		await expectInWindow( page, parts.second );
		const [ outer, inner ] = [
			await parts.first.boundingBox(),
			await parts.second.boundingBox(),
		];
		expect( inner.x + inner.width ).toBeLessThanOrEqual( outer.x + 2 );
	} );

	test( 'opens to the other side with the keyboard', async ( {
		page,
		requestUtils,
	} ) => {
		const parts = await open( { page, requestUtils }, menu( 'right' ) );
		await parts.company.focus();
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Enter' );
		await expectInWindow( page, parts.first );
		await parts.offices.focus();
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Enter' );
		await expectInWindow( page, parts.second );
	} );

	test( 'opens to the other side with a click', async ( {
		page,
		requestUtils,
	} ) => {
		const parts = await open(
			{ page, requestUtils },
			menu( 'right', 'click' )
		);
		const company = parts.nav.getByRole( 'button', { name: 'Company' } );
		await company.click();
		await expect( company ).toHaveAttribute( 'aria-expanded', 'true' );
		await expectInWindow( page, parts.first );
		await parts.nav.getByRole( 'button', { name: 'Offices' } ).click();
		await expectInWindow( page, parts.second );
		await page.keyboard.press( 'Escape' );
		await page.keyboard.press( 'Escape' );
		await expect( company ).toHaveAttribute( 'aria-expanded', 'false' );
	} );

	test( 'works from right to left', async ( { page, requestUtils } ) => {
		const parts = await open( { page, requestUtils }, menu( 'left' ) );
		// The stylesheets for this direction, as PHP prints them.
		await page.evaluate( async () => {
			document.documentElement.dir = 'rtl';
			const nav = document.querySelector( '.wp-block-post-content nav' );
			nav.parentElement.style.justifyContent = 'flex-end';
			const response = await fetch(
				'/wp-includes/blocks/navigation/style-rtl.css'
			);
			for ( const old of document.querySelectorAll(
				'#wp-block-navigation-css, #wp-block-navigation-inline-css'
			) ) {
				old.remove();
			}
			const style = document.createElement( 'style' );
			style.textContent = await response.text();
			document.head.prepend( style );
		} );
		await parts.company.hover();
		await expectInWindow( page, parts.first );
		await expect( parts.first ).toHaveAttribute( 'style', /left/ );
		await parts.offices.hover();
		await expectInWindow( page, parts.second );
	} );

	test( 'works with a zoom of 200 %', async ( { page, requestUtils } ) => {
		await page.setViewportSize( { width: 640, height: 450 } );
		const parts = await open( { page, requestUtils }, menu( 'right' ) );
		await parts.company.hover();
		await expectInWindow( page, parts.first );
		await parts.offices.hover();
		await expectInWindow( page, parts.second );
	} );

	/**
	 * CSS of a theme for the place of all submenus.
	 *
	 * @param {string} css The declaration.
	 * @return {string} The rule.
	 */
	const place = ( css ) =>
		`.wp-block-navigation .has-child .wp-block-navigation__submenu-container.wp-block-navigation__submenu-container { ${ css }; }`;

	for ( const [ name, css ] of [
		[ 'with the top of the block', '' ],
		[ 'with the top of a theme', place( 'top: 14px' ) ],
	] ) {
		test( `leaves a submenu alone that fits, ${ name }`, async ( {
			page,
			requestUtils,
		} ) => {
			const parts = await open(
				{ page, requestUtils },
				menu( 'left' ),
				css
			);
			await parts.company.hover();
			await expectInWindow( page, parts.first );
			await parts.offices.hover();
			await expectInWindow( page, parts.second );
			for ( const list of [ parts.first, parts.second ] ) {
				expect( ( await list.getAttribute( 'style' ) ) ?? '' ).toMatch(
					noPlace
				);
			}
		} );
	}

	test( 'keeps the top of a theme', async ( { page, requestUtils } ) => {
		const parts = await open(
			{ page, requestUtils },
			menu( 'right' ),
			place( 'top: 14px' )
		);
		await parts.company.hover();
		await expectInWindow( page, parts.first );
		await parts.offices.hover();
		await expectInWindow( page, parts.second );
		for ( const list of [ parts.first, parts.second ] ) {
			await expect( list ).toHaveCSS( 'top', '14px' );
		}
	} );

	for ( const [ css, left ] of [
		[ 'left: 24px', '24px' ],
		[ 'left: 0 !important; white-space: nowrap', '0px' ],
	] ) {
		test( `leaves a theme alone with ${ css }`, async ( {
			page,
			requestUtils,
		} ) => {
			const parts = await open(
				{ page, requestUtils },
				menu( 'right' ).replace(
					'About us',
					'About us and everybody who works here'
				),
				place( css )
			);
			await parts.company.hover();
			await expect( parts.first ).toBeVisible();
			await expect( parts.first ).toHaveCSS( 'left', left );
			expect(
				( await parts.first.getAttribute( 'style' ) ) ?? ''
			).toMatch( noPlace );
		} );
	}
} );
