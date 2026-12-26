/**
 * External dependencies
 */
import { chromium, firefox, webkit } from '@playwright/test';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const PHONE = { width: 390, height: 844 };
const DESKTOP = { width: 1280, height: 800 };

const THEME = `<?php
add_filter( 'wp_theme_json_data_theme', static fn( $data ) => $data->update_with( array(
	'version'  => 3,
	'settings' => array( 'viewport' => array(
		'mobile' => '600px',
		'tablet' => '782px',
		'narrow' => array( 'label' => 'Narrow space', 'max' => '400px', 'container' => true ),
	) ),
) ) );`;

const LABELS = [ 'Description', 'Shipping', 'Care' ];
const PANELS = [
	'<!-- wp:paragraph --><p>A linen bag. <a href="#top">More</a></p><!-- /wp:paragraph -->',
	'<!-- wp:html --><input aria-label="Zip code"><iframe title="Map" srcdoc="Map"></iframe><!-- /wp:html -->',
	'<!-- wp:paragraph --><p>Wash it like a giraffe</p><!-- /wp:paragraph -->',
];
const getTabs = ( size ) => {
	const attributes = size ? JSON.stringify( { style: { [ size ]: { displayAs: 'accordion' } } } ) : '{}';
	const buttons = LABELS.map( ( label ) => `<button type="button" role="tab">${ label }</button>` ).join( '' );
	const panels = LABELS.map(
		( label, index ) =>
			`<!-- wp:tab-panel {"label":"${ label }"} --><section class="wp-block-tab-panel" role="tabpanel" tabindex="0">${ PANELS[ index ] }</section><!-- /wp:tab-panel -->`
	).join( '' );
	return `<!-- wp:tabs ${ attributes } --><div class="wp-block-tabs"><!-- wp:tab-list --><div class="wp-block-tab-list" role="tablist">${ buttons }</div><!-- /wp:tab-list --><!-- wp:tab-panels --><div class="wp-block-tab-panels">${ panels }</div><!-- /wp:tab-panels --></div><!-- /wp:tabs -->`;
};
const HEADINGS = [ 'Install', 'Send a request', 'Go live' ];
const GUIDE =
	'<!-- wp:table-of-contents {"ariaLabel":"On this page","style":{"@mobile":{"displayAs":"dropdown"}}} /-->' +
	HEADINGS.map( ( title, index ) => {
		const text = '<!-- wp:paragraph --><p>Text of a guide.</p><!-- /wp:paragraph -->'.repeat( 12 );
		return `<!-- wp:heading {"anchor":"part-${ index }"} --><h2 class="wp-block-heading" id="part-${ index }">${ title }</h2><!-- /wp:heading -->${ text }`;
	} ).join( '' );

const publish = async ( requestUtils, content ) => {
	const { id } = await requestUtils.createPost( { title: 'Linen bag', status: 'publish', content } );
	return { id, link: `/?p=${ id }` };
};
const getFocused = ( page ) => page.evaluate( () => document.activeElement.getAttribute( 'aria-label' ) || document.activeElement.textContent.replace( '+', '' ) );
const getOpen = ( page ) => page.locator( '.wp-block-tab-panel:not([hidden])' ).evaluateAll( ( panels ) => panels.map( ( { id } ) => Number( id.slice( -1 ) ) - 1 ) );

/**
 * What someone does with the tabs of a shop, on a desktop and on a phone.
 */
async function useTabs( page, url ) {
	await page.setViewportSize( DESKTOP );
	await page.goto( url );
	const tabs = page.getByRole( 'tablist' ).getByRole( 'tab' );
	await expect( tabs ).toHaveText( LABELS.map( ( label ) => new RegExp( label ) ) );
	await expect( page.getByRole( 'heading', { name: 'Description' } ) ).toHaveCount( 0 );
	await expect( page.getByRole( 'tabpanel', { name: 'Description' } ) ).toBeVisible();

	// The keys of tabs.
	await tabs.first().focus();
	await page.keyboard.press( 'ArrowRight' );
	expect( await getFocused( page ) ).toBe( 'Shipping' );
	await page.keyboard.press( 'Enter' );
	await expect( tabs.nth( 1 ) ).toHaveAttribute( 'aria-selected', 'true' );
	expect( await getOpen( page ) ).toEqual( [ 1 ] );
	await page.getByLabel( 'Zip code' ).fill( '10115' );
	await page.frameLocator( 'iframe[title="Map"]' ).locator( 'body' ).evaluate( ( element ) => element.append( ' of Berlin' ) );
	await tabs.nth( 1 ).focus();

	// The same block is an accordion now, and the focus and what is open stay.
	await page.setViewportSize( PHONE );
	const buttons = page.locator( '.wp-block-tabs' ).getByRole( 'heading', { level: 3 } ).getByRole( 'button' );
	await expect( buttons ).toHaveCount( 3 );
	await expect( page.getByRole( 'tab' ) ).toHaveCount( 0 );
	await expect( page.getByRole( 'tablist' ) ).toHaveCount( 0 );
	await expect( buttons.nth( 1 ) ).toHaveAttribute( 'aria-expanded', 'true' );
	await expect( buttons.nth( 1 ) ).not.toHaveAttribute( 'aria-selected' );
	await expect( page.getByRole( 'region', { name: 'Shipping' } ) ).toBeVisible();
	expect( await getFocused( page ) ).toBe( 'Shipping' );
	expect( await getOpen( page ) ).toEqual( [ 1 ] );

	// The keys of an accordion: each button is a stop, and the arrow keys do nothing.
	await page.keyboard.press( 'ArrowRight' );
	expect( await getFocused( page ) ).toBe( 'Shipping' );
	await page.keyboard.press( 'Tab' );
	expect( await getFocused( page ) ).toBe( 'Zip code' );
	await buttons.nth( 2 ).focus();
	await page.keyboard.press( 'Enter' );
	expect( await getOpen( page ) ).toEqual( [ 1, 2 ] );

	// Only one can be open in tabs: the one that someone is in.
	await page.getByLabel( 'Zip code' ).focus();
	await page.setViewportSize( DESKTOP );
	await expect( tabs ).toHaveCount( 3 );
	expect( await getFocused( page ) ).toBe( 'Zip code' );
	expect( await getOpen( page ) ).toEqual( [ 1 ] );
	await expect( page.getByLabel( 'Zip code' ) ).toHaveValue( '10115' );
	await expect( page.frameLocator( 'iframe[title="Map"]' ).locator( 'body' ) ).toHaveText( 'Map of Berlin' );
}

/**
 * What someone does with a table of contents and with filters, on a phone.
 */
async function openAndClose( page, url ) {
	await page.setViewportSize( PHONE );
	await page.goto( url );
	const contents = page.getByRole( 'navigation', { name: 'On this page' } );
	const button = contents.getByRole( 'button' );
	await button.click();
	await page.keyboard.press( 'Escape' );
	await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
	await expect( button ).toBeFocused();
	await button.click();
	await contents.getByRole( 'link', { name: 'Send a request' } ).click();
	await expect( button ).toHaveText( 'Send a request' );
	await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
	await expect( page.getByRole( 'heading', { name: 'Send a request' } ) ).toBeInViewport();

	const filters = page.getByRole( 'button', { name: 'Filters' } );
	await filters.focus();
	await page.keyboard.press( 'Enter' );
	await page.getByLabel( 'Zip code' ).fill( '10115' );
	await page.setViewportSize( DESKTOP );
	await expect( filters ).toHaveCount( 0 );
	await expect( page.getByLabel( 'Zip code' ) ).toBeFocused();
	await expect( page.getByLabel( 'Zip code' ) ).toHaveValue( '10115' );
}

test.describe( 'Blocks in another form', () => {
	test.beforeEach( async ( { muPlugin, page } ) => {
		await addPagePlugin( page, muPlugin, 'display-as', THEME, { isForRequests: true } );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	for ( const [ name, type ] of Object.entries( { chromium, firefox, webkit } ) ) {
		test( `tabs, contents and groups have another form on a phone in ${ name }`, async ( { requestUtils, page, baseURL } ) => {
			const { link } = await publish( requestUtils, getTabs( '@mobile' ) );
			const { link: guide } = await publish(
				requestUtils,
				`<!-- wp:group {"style":{"@mobile":{"displayAs":"button"}}} --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Filters</h2><!-- /wp:heading -->${ PANELS[ 1 ] }</div><!-- /wp:group -->${ GUIDE }`
			);
			const cookies = await page.context().cookies();
			const browser = await type.launch();
			const context = await browser.newContext( { baseURL } );
			await context.addCookies( cookies );
			const visitor = await context.newPage();
			await useTabs( visitor, link );
			await openAndClose( visitor, guide );
			await browser.close();
		} );
	}

	test( 'nothing moves while the page loads', async ( { requestUtils, page } ) => {
		const { link } = await publish( requestUtils, getTabs( '@mobile' ) + '<!-- wp:paragraph --><p>After</p><!-- /wp:paragraph -->' );
		await page.addInitScript( () => {
			window.forms = new Set();
			const look = () => {
				const block = document.querySelector( '.wp-block-tabs' );
				// What the browser is going to paint.
				if ( block && block.offsetHeight ) {
					window.forms.add( `${ block.dataset.displayAs } ${ block.querySelectorAll( '.wp-block-tab-panel:not([hidden])' ).length }` );
				}
				window.requestAnimationFrame( look );
			};
			look();
		} );
		for ( const [ size, form ] of [ [ DESKTOP, 'tabs' ], [ PHONE, 'accordion' ] ] ) {
			await page.setViewportSize( size );
			await page.goto( link );
			await expect( page.locator( '.wp-block-tabs' ) ).toHaveAttribute( 'data-display-as-ready' );
			expect( await page.evaluate( () => [ ...window.forms ] ) ).toEqual( [ `${ form } 1` ] );
		}
	} );

	test( 'reads right without JavaScript, or when the script of the block is missing', async ( { requestUtils, page, browser } ) => {
		const { link } = await publish( requestUtils, getTabs( '@mobile' ) + GUIDE );
		const context = await browser.newContext( { javaScriptEnabled: false, viewport: PHONE } );
		await context.addCookies( await page.context().cookies() );
		const plain = await context.newPage();
		await plain.goto( link );
		for ( const label of LABELS ) {
			await expect( plain.getByRole( 'region', { name: label } ) ).toBeVisible();
			await expect( plain.getByRole( 'heading', { name: label } ) ).toBeVisible();
		}
		await expect( plain.getByRole( 'tab' ) ).toHaveCount( 0 );
		await expect( plain.getByRole( 'link', { name: 'Go live' } ) ).toBeVisible();
		await expect( plain.getByRole( 'button', { name: 'On this page' } ) ).toHaveCount( 0 );
		await context.close();

		// HTML that does not end takes over what comes after it.
		const { link: broken } = await publish( requestUtils, getTabs( '@mobile' ).replace( 'A linen bag.', 'A linen bag.<div><span>' ) );
		await page.goto( broken );
		await expect( page.getByText( 'A linen bag.' ) ).toBeVisible();

		await page.route( /tabs\/view/, ( route ) => route.abort() );
		await page.setViewportSize( PHONE );
		await page.goto( link );
		await expect( page.getByText( 'giraffe' ) ).toBeVisible();
	} );

	test( 'finds text in a closed panel, and follows a link to it', async ( { requestUtils, page } ) => {
		await page.goto( ( await publish( requestUtils, getTabs( '@mobile' ) ) ).link );
		// Without a redirect, which would lose the text.
		const link = page.url();
		for ( const size of [ DESKTOP, PHONE ] ) {
			await page.setViewportSize( size );
			// The browser does the same for this as for its search.
			await page.goto( 'about:blank' );
			await page.goto( `${ link }#:~:text=Wash%20it%20like%20a%20giraffe` );
			await expect( page.getByText( 'giraffe' ) ).toBeVisible();

			const id = await page.locator( '.wp-block-tab-panel' ).nth( 1 ).getAttribute( 'id' );
			await page.goto( 'about:blank' );
			await page.goto( `${ link }#${ id }` );
			await expect( page.getByLabel( 'Zip code' ) ).toBeVisible();
		}
	} );

	test( 'the same tabs have another form next to each other, in a query for the container', async ( { requestUtils, page } ) => {
		const column = ( width, html ) =>
			`<!-- wp:column {"width":"${ width }"} --><div class="wp-block-column" style="flex-basis:${ width }">${ html }</div><!-- /wp:column -->`;
		const { link } = await publish(
			requestUtils,
			`<!-- wp:columns {"align":"wide","isStackedOnMobile":false} --><div class="wp-block-columns alignwide is-not-stacked-on-mobile">${ column( '70%', getTabs( '@narrow' ) ) }${ column( '30%', getTabs( '@narrow' ) ) }</div><!-- /wp:columns -->`
		);
		await page.setViewportSize( DESKTOP );
		await page.goto( link );
		const blocks = page.locator( '.wp-block-tabs' );
		await expect( blocks.first().getByRole( 'tab' ) ).toHaveCount( 3 );
		await expect( blocks.last().getByRole( 'heading' ).getByRole( 'button' ) ).toHaveCount( 3 );

		// At exactly the width of the query, also when it is not a round number.
		const parent = blocks.first().locator( '..' );
		const setWidth = ( width ) => parent.evaluate( ( element, value ) => element.style.setProperty( 'flex', `0 0 ${ value }` ), width );
		await setWidth( '400.4px' );
		await expect( blocks.first() ).toHaveAttribute( 'data-display-as', 'tabs' );
		await setWidth( '400px' );
		await expect( blocks.first() ).toHaveAttribute( 'data-display-as', 'accordion' );
	} );

	test( 'does not take turns when the form changes the width', async ( { requestUtils, page } ) => {
		const { link } = await publish( requestUtils, getTabs( '@narrow' ) );
		await page.setViewportSize( DESKTOP );
		await page.goto( link );
		const block = page.locator( '.wp-block-tabs' );
		await expect( block ).toHaveAttribute( 'data-display-as-ready' );
		// Like a scroll bar: the tabs make the space narrow, and the accordion makes it wide.
		const changes = await block.evaluate( async ( element ) => {
			let count = 0;
			const set = () => ( element.parentElement.style.maxWidth = element.dataset.displayAs === 'tabs' ? '390px' : '410px' );
			new window.MutationObserver( () => {
				count++;
				set();
			} ).observe( element, { attributeFilter: [ 'data-display-as' ] } );
			set();
			await new Promise( ( resolve ) => setTimeout( resolve, 1000 ) );
			return count;
		} );
		expect( changes ).toBeLessThan( 3 );
	} );

	test( 'a table of contents is a list, and a dropdown on a phone', async ( { requestUtils, page } ) => {
		const { link } = await publish( requestUtils, GUIDE );
		await page.setViewportSize( DESKTOP );
		await page.goto( link );
		const nav = page.getByRole( 'navigation', { name: 'On this page' } );
		await expect( nav ).toHaveCount( 1 );
		await expect( nav.getByRole( 'link' ) ).toHaveCount( 3 );
		await expect( nav.getByRole( 'button' ) ).toHaveCount( 0 );

		// Whoever is in the list stays there.
		await nav.getByRole( 'link', { name: 'Go live' } ).focus();
		await page.setViewportSize( PHONE );
		const button = nav.getByRole( 'button', { name: 'On this page' } );
		await expect( button ).toHaveAttribute( 'aria-expanded', 'true' );
		expect( await getFocused( page ) ).toBe( 'Go live' );
		await page.keyboard.press( 'Escape' );
		await expect( button ).toBeFocused();
		await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( nav.getByText( 'Go live' ) ).toBeHidden();

		// The button names the section that someone reads.
		await page.goto( link );
		await button.click();
		await nav.getByRole( 'link', { name: 'Go live' } ).click();
		await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( button ).toHaveText( 'Go live' );
		await expect( button ).toHaveAccessibleName( 'On this page: Go live' );
		await expect( nav.locator( '[aria-current]' ) ).toHaveText( 'Go live' );
		await expect( page.getByRole( 'heading', { name: 'Go live' } ) ).toBeInViewport();
		await expect.poll( () => page.getByRole( 'heading', { name: 'Go live' } ).evaluate( ( element ) => Math.abs( element.getBoundingClientRect().top ) ) ).toBeLessThan( 200 );
	} );

	test( 'a group is open, and behind a button on a phone', async ( { requestUtils, page, browser } ) => {
		const attributes = ( layout ) => JSON.stringify( { style: { '@mobile': { displayAs: 'button' } }, layout } );
		const heading = ( text ) => `<!-- wp:heading --><h2 class="wp-block-heading">${ text }</h2><!-- /wp:heading -->`;
		const group = ( layout, html ) => `<!-- wp:group ${ attributes( layout ) } --><div class="wp-block-group">${ html }</div><!-- /wp:group -->`;
		const field = ( label, isChecked ) => `<!-- wp:html --><label><input type="checkbox"${ isChecked ? ' checked' : '' }> ${ label }</label><!-- /wp:html -->`;
		const { link } = await publish(
			requestUtils,
			group( { type: 'default' }, heading( 'Filters' ) + field( 'On sale' ) + field( 'New' ) ) +
				group( { type: 'flex' }, heading( 'Colors' ) + field( 'Green', true ) + field( 'Blue' ) ) +
				group( { type: 'default' }, heading( '<a href="#shop">Shop</a>' ) + field( 'Bags' ) )
		);

		// Open because of the size: nothing in it is hidden for a screen reader, and no button does nothing.
		await page.setViewportSize( DESKTOP );
		await page.goto( link );
		const groups = page.locator( '.wp-block-group[data-display-as]' );
		await expect( groups ).toHaveCount( 3 );
		const checkOpen = async () => {
			for ( const label of [ 'On sale', 'New', 'Green', 'Blue', 'Bags' ] ) {
				await expect( page.getByRole( 'checkbox', { name: label } ) ).toBeVisible();
			}
			await expect( groups.getByRole( 'button' ) ).toHaveCount( 0 );
			await expect( groups.locator( '[aria-hidden], [aria-expanded]:not([hidden]), .wp-block-group__content[hidden]' ) ).toHaveCount( 0 );
			await expect( page.getByRole( 'heading', { name: 'Filters' } ) ).toHaveText( 'Filters' );
		};
		await checkOpen();
		// The blocks of a row stay next to the heading.
		const getTop = ( locator ) => locator.evaluate( ( element ) => Math.round( element.getBoundingClientRect().bottom / 20 ) );
		expect( Math.abs( ( await getTop( page.getByRole( 'heading', { name: 'Colors' } ) ) ) - ( await getTop( page.getByRole( 'checkbox', { name: 'Blue' } ) ) ) ) ).toBeLessThan( 3 );

		await page.getByRole( 'checkbox', { name: 'New' } ).check();
		await page.setViewportSize( PHONE );
		const button = page.getByRole( 'heading', { name: 'Filters' } ).getByRole( 'button' );
		// Someone is in it.
		await expect( button ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( page.getByRole( 'checkbox', { name: 'New' } ) ).toBeFocused();
		await expect( page.getByRole( 'checkbox', { name: 'New' } ) ).toBeChecked();

		const context = await browser.newContext( { hasTouch: true, isMobile: true, viewport: PHONE } );
		await context.addCookies( await page.context().cookies() );
		const phone = await context.newPage();
		await phone.goto( link );
		const onPhone = phone.getByRole( 'button', { name: 'Filters' } );
		await expect( onPhone ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( phone.getByRole( 'checkbox', { name: 'On sale' } ) ).toBeHidden();
		// A filter in it is active, so it starts open.
		await expect( phone.getByRole( 'button', { name: 'Colors' } ) ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( phone.getByRole( 'checkbox', { name: 'Green' } ) ).toBeVisible();
		// A link cannot be in a button, so the button is after it.
		await expect( phone.getByRole( 'link', { name: 'Shop' } ) ).toBeVisible();
		await expect( phone.getByRole( 'button', { name: 'Show more' } ) ).toHaveAttribute( 'aria-expanded', 'false' );
		expect( ( await onPhone.boundingBox() ).height ).toBeGreaterThanOrEqual( 44 );
		await onPhone.tap();
		await expect( phone.getByRole( 'checkbox', { name: 'On sale' } ) ).toBeVisible();
		await onPhone.press( 'Enter' );
		await expect( phone.getByRole( 'checkbox', { name: 'On sale' } ) ).toBeHidden();
		await context.close();

		await button.click();
		await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
		await page.setViewportSize( DESKTOP );
		await checkOpen();
	} );

	test( 'a word that is longer than the screen breaks in the button', async ( { requestUtils, page, admin, editor } ) => {
		const WORD = 'Rechtsschutzversicherungsgesellschaften';
		const content = `<!-- wp:table-of-contents {"style":{"@mobile":{"displayAs":"dropdown"}}} /--><!-- wp:group {"style":{"@mobile":{"displayAs":"button"}}} --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">${ WORD }</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Bags</p><!-- /wp:paragraph --></div><!-- /wp:group -->`;
		const { link, id } = await publish( requestUtils, content );
		// The word is inside of the page, and so is the arrow after it.
		const isInside = ( element ) => {
			const { clientWidth, scrollWidth } = element.ownerDocument.documentElement;
			const { left, right } = element.getBoundingClientRect();
			return scrollWidth <= clientWidth && left >= 0 && right <= clientWidth && element.scrollWidth <= element.clientWidth;
		};

		await page.setViewportSize( { width: 320, height: 700 } );
		await page.goto( link );
		const buttons = page.locator( '.wp-display-as-toggle:visible' );
		await expect( buttons ).toHaveCount( 2 );
		expect( await buttons.evaluateAll( ( elements, source ) => elements.map( new Function( `return ${ source }` )() ), isInside.toString() ) ).toEqual( [ true, true ] );

		await admin.editPost( id );
		const heading = editor.canvas.locator( '[data-type="core/heading"]' );
		// This theme has no layout, so there is another element around the blocks of the group.
		await expect( editor.canvas.locator( '.wp-block-group__inner-container' ) ).toHaveCount( 1 );
		await expect( heading ).toBeVisible();
		await expect( heading ).toHaveCSS( 'display', 'flex' );
		expect( await heading.evaluate( isInside ) ).toBe( true );
		await expect( editor.canvas.getByText( 'Bags' ) ).toBeHidden();
		await editor.selectBlocks( heading );
		await expect( editor.canvas.getByText( 'Bags' ) ).toBeVisible();
	} );

	test( 'filters and footer columns work with the keyboard, also from right to left', async ( { requestUtils, page } ) => {
		const group = ( title, html ) =>
			`<!-- wp:group {"style":{"@mobile":{"displayAs":"button"}}} --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">${ title }</h2><!-- /wp:heading -->${ html }</div><!-- /wp:group -->`;
		const links = ( ...names ) => `<!-- wp:html --><ul>${ names.map( ( name ) => `<li><a href="#">${ name }</a></li>` ).join( '' ) }</ul><!-- /wp:html -->`;
		const { link } = await publish(
			requestUtils,
			group( 'Filters', '<!-- wp:html --><label><input type="checkbox"> New</label><!-- /wp:html -->' ) + group( 'Shop', links( 'Bags', 'Garden' ) ) + group( 'Help', links( 'Returns' ) )
		);
		await page.route( /[?&]p=|linen-bag/, async ( route ) => {
			const response = await route.fetch();
			await route.fulfill( { response, body: ( await response.text() ).replace( '<html ', '<html dir="rtl" ' ) } );
		} );
		await page.setViewportSize( PHONE );
		await page.goto( link );
		await expect( page.locator( 'html' ) ).toHaveCSS( 'direction', 'rtl' );

		// Each button is a stop, and what is closed is not.
		const press = async ( ...keys ) => {
			for ( const key of keys ) {
				await page.keyboard.press( key );
			}
			return getFocused( page );
		};
		await page.getByRole( 'button', { name: 'Filters' } ).focus();
		expect( await press( 'Tab' ) ).toBe( 'Shop' );
		expect( await press( 'Tab' ) ).toBe( 'Help' );
		expect( await press( 'Shift+Tab', 'Space', 'Tab' ) ).toBe( 'Bags' );
		expect( await press( 'Tab', 'Tab' ) ).toBe( 'Help' );
		expect( await press( 'Shift+Tab', 'Shift+Tab', 'Shift+Tab', 'Shift+Tab', 'Enter', 'Tab' ) ).toBe( '' );
		await press( 'Space' );
		await expect( page.getByRole( 'checkbox', { name: 'New' } ) ).toBeChecked();

		// The text starts on the right and the arrow is on the left, inside of the window.
		const places = await page.getByRole( 'button', { name: /Filters|Shop|Help/ } ).evaluateAll( ( buttons ) =>
			buttons.map( ( button ) => {
				const text = button.firstElementChild.getBoundingClientRect();
				const { left, right } = button.getBoundingClientRect();
				return right - text.right < 1 && text.left - left > 100 && left >= 0;
			} )
		);
		expect( places ).toEqual( [ true, true, true ] );
		expect( await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ) ).toBe( true );
	} );

	test( 'people choose the form for a screen size, and edit in it', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Linen bag' } );
		await editor.setContent( getTabs() );
		await editor.openDocumentSettingsSidebar();
		const block = editor.canvas.locator( '[data-type="core/tabs"]' );
		await editor.selectBlocks( block );
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );

		const pickSize = async ( name ) => {
			await page.getByRole( 'button', { name: 'View', exact: true } ).click();
			await page.getByRole( 'menuitemradio', { name } ).click();
			await page.keyboard.press( 'Escape' );
		};
		await settings.getByRole( 'combobox', { name: 'Accordion at' } ).click();
		await page.getByRole( 'option', { name: 'Tablet (up to 782 px)' } ).click();
		await expect( block ).toHaveAttribute( 'data-display-as', 'tabs' );
		await pickSize( /^Mobile/ );
		await expect( block ).toHaveAttribute( 'data-display-as', 'accordion' );
		const [ { attributes } ] = await editor.getBlocks();
		// Only the size that someone picked. The phone is smaller, so it is the same there.
		expect( attributes.style ).toEqual( { '@tablet': { displayAs: 'accordion' } } );

		// The text of a button and what is in the panel.
		const heading = block.getByRole( 'textbox', { name: /Accordion title|Shipping/ } ).filter( { hasText: 'Shipping' } );
		await heading.click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' costs' );
		await editor.canvas.getByRole( 'heading', { name: 'Care' } ).click();
		await expect( editor.canvas.getByText( 'giraffe' ) ).toBeVisible();

		await pickSize( /^Desktop/ );
		await expect( block.getByRole( 'tab', { name: 'Shipping costs' } ) ).toBeVisible();

		const id = await editor.publishPost();
		await page.setViewportSize( PHONE );
		await page.goto( `/?p=${ id }` );
		await expect( page.getByRole( 'heading', { name: 'Shipping costs' } ).getByRole( 'button' ) ).toBeVisible();
	} );
} );
