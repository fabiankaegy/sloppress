/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const RED = 'rgb(120, 0, 0)';
const background = { color: { background: RED } };

const question = ( title, isOpen, style ) => ( {
	name: 'core/accordion-item',
	attributes: { openByDefault: isOpen, style },
	innerBlocks: [
		{ name: 'core/accordion-heading', attributes: { title } },
		{
			name: 'core/accordion-panel',
			innerBlocks: [ { name: 'core/paragraph', attributes: { content: `About ${ title }` } } ],
		},
	],
} );

test.describe( 'States of blocks', () => {
	test.beforeEach( async ( { muPlugin, page } ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'block-with-states',
			await readFile( join( __dirname, '../assets/block-with-states.php' ), 'utf8' )
		);
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllPages();
	} );

	/**
	 * Picks a state in the settings of the selected block.
	 */
	const pickState = async ( page, name ) => {
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'button', { name: /^State:/ } ).click();
		await page.getByRole( 'menuitemradio', { name } ).click();
		return settings;
	};

	test( 'designs an open item', async ( { admin, editor, page, browser } ) => {
		await admin.createNewPost( { title: 'Questions' } );
		await editor.insertBlock( {
			name: 'core/accordion',
			innerBlocks: [ question( 'Price' ), question( 'Delivery' ) ],
		} );
		await editor.openDocumentSettingsSidebar();
		const item = editor.canvas.locator( '[data-type="core/accordion-item"]' ).first();
		await editor.selectBlocks( item );

		const settings = await pickState( page, 'Open' );
		await expect( settings.getByRole( 'heading', { name: 'Editing “Open”' } ) ).toBeVisible();
		await expect( page.getByRole( 'toolbar', { name: 'Block tools' } ).getByRole( 'button', { name: 'State: Open' } ) ).toBeVisible();

		const panel = settings.locator( '.components-tools-panel' ).filter( { has: page.getByRole( 'heading', { name: 'Background' } ) } );
		await panel.getByRole( 'button', { name: 'Background options' } ).click();
		await page.getByRole( 'menuitemcheckbox', { name: 'Color, show' } ).click();
		await page.keyboard.press( 'Escape' );
		await panel.getByRole( 'button', { name: 'Color', exact: true } ).click();
		await page.getByRole( 'option', { name: 'Blue', exact: true } ).click();
		await page.keyboard.press( 'Escape' );
		const [ { innerBlocks } ] = await editor.getBlocks();
		expect( innerBlocks[ 0 ].attributes ).toMatchObject( {
			style: { '-open': { color: { background: 'var:preset|color|blue' } } },
		} );
		expect( innerBlocks[ 0 ].attributes.backgroundColor ).toBeUndefined();

		const getColor = ( locator ) => locator.evaluate( ( element ) => getComputedStyle( element ).backgroundColor );
		const designed = await getColor( item );
		expect( designed ).not.toBe( 'rgba(0, 0, 0, 0)' );
		await settings.getByRole( 'button', { name: 'Done' } ).click();
		// The editor opens an item that is selected, so it is closed after that.
		await editor.selectBlocks( editor.canvas.locator( '[data-type="core/accordion-item"]' ).last() );
		await expect.poll( () => getColor( item ) ).toBe( 'rgba(0, 0, 0, 0)' );

		// On the site, with the keyboard and on a touch screen.
		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		const onSite = page.locator( '.wp-block-accordion-item' );
		await page.getByRole( 'button', { name: 'Price' } ).focus();
		await page.keyboard.press( 'Enter' );
		await expect.poll( () => getColor( onSite.first() ) ).toBe( designed );
		expect( await getColor( onSite.last() ) ).toBe( 'rgba(0, 0, 0, 0)' );
		await page.keyboard.press( 'Enter' );
		await expect.poll( () => getColor( onSite.first() ) ).toBe( 'rgba(0, 0, 0, 0)' );

		const phone = await browser.newPage( { hasTouch: true, viewport: { width: 390, height: 844 }, baseURL: page.url() } );
		await phone.goto( page.url() );
		await phone.getByRole( 'button', { name: 'Price' } ).tap();
		await expect.poll( () => getColor( phone.locator( '.wp-block-accordion-item' ).first() ) ).toBe( designed );
		await phone.close();
	} );

	test( 'styles the current tab', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Tabs' } );
		await editor.insertBlock( { name: 'core/tabs' } );
		await page.evaluate( ( style ) => {
			const { getClientIdsWithDescendants, getBlockName } = window.wp.data.select( 'core/block-editor' );
			const list = getClientIdsWithDescendants().find( ( id ) => getBlockName( id ) === 'core/tab-list' );
			window.wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( list, { style: { '-current': style } } );
		}, background );
		const inEditor = editor.canvas.locator( '.wp-block-tab-list [aria-selected="true"]' );
		await expect( inEditor.first() ).toHaveCSS( 'background-color', RED );

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		const tabs = page.getByRole( 'tab' );
		await expect( tabs.first() ).toHaveCSS( 'background-color', RED );
		await tabs.first().focus();
		await page.keyboard.press( 'ArrowRight' );
		await page.keyboard.press( 'Enter' );
		await expect( tabs.nth( 1 ) ).toHaveCSS( 'background-color', RED );
		await expect( tabs.first() ).not.toHaveCSS( 'background-color', RED );
	} );

	test( 'styles the current link of a block that a plugin registers in PHP', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Topics' } );
		await editor.insertBlock( { name: 'example/topics', attributes: { style: { '-current': background } } } );
		await editor.openDocumentSettingsSidebar();
		await expect( editor.canvas.getByRole( 'link', { name: 'Plants' } ) ).toHaveCSS( 'background-color', RED );
		const settings = await pickState( page, 'Current topic' );
		await expect( settings.getByText( 'Different here' ) ).toBeVisible();

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		await expect( page.getByRole( 'link', { name: 'Plants' } ) ).toHaveCSS( 'background-color', RED );
		await expect( page.getByRole( 'link', { name: 'Tools' } ) ).not.toHaveCSS( 'background-color', RED );
		await page.goto( `/?p=${ id }&topic=Tools` );
		await expect( page.getByRole( 'link', { name: 'Tools' } ) ).toHaveCSS( 'background-color', RED );
	} );

	test( 'hides a block when a query has no results', async ( { admin, editor, page, requestUtils } ) => {
		const search = `states${ Date.now() }`;
		await admin.createNewPost( { title: 'News' } );
		await editor.insertBlock( {
			name: 'core/query',
			attributes: { query: { inherit: false, postType: 'page', perPage: 5, search } },
			innerBlocks: [
				{ name: 'core/paragraph', attributes: { content: 'Pick an article' } },
				{ name: 'core/post-template', innerBlocks: [ { name: 'core/post-title' } ] },
				{
					name: 'core/query-no-results',
					innerBlocks: [ { name: 'core/paragraph', attributes: { content: 'Nothing here' } } ],
				},
			],
		} );
		await editor.openDocumentSettingsSidebar();
		await editor.selectBlocks( editor.canvas.locator( '[data-type="core/query"]' ) );
		await pickState( page, 'No results' );

		// The state goes on while people select what is in the block.
		const hint = editor.canvas.getByText( 'Pick an article' );
		await editor.selectBlocks( hint );
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		await settings.getByRole( 'switch', { name: 'Show this block' } ).click();
		await editor.selectBlocks( editor.canvas.getByText( 'Nothing here' ) );
		await expect( hint ).toBeHidden();
		await settings.getByRole( 'button', { name: 'Done' } ).click();

		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		await expect( page.getByText( 'Nothing here' ) ).toBeVisible();
		await expect( page.getByText( 'Pick an article' ) ).toBeHidden();

		await requestUtils.createPage( { title: `${ search } news`, status: 'publish' } );
		await page.goto( `/?p=${ id }` );
		await expect( page.getByText( 'Pick an article' ) ).toBeVisible();
	} );

	test( 'shows other content in the states of a form', async ( { admin, browser, editor, muPlugin, page } ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'form-with-states',
			await readFile( join( __dirname, '../assets/form-with-states.php' ), 'utf8' )
		);
		await admin.createNewPost( { title: 'Contact' } );
		await editor.insertBlock( {
			name: 'example/form',
			innerBlocks: [
				{ name: 'core/paragraph', attributes: { content: 'Write to us' } },
				{ name: 'core/group', innerBlocks: [ { name: 'core/heading', attributes: { content: 'Thank you' } } ] },
				{ name: 'core/group', innerBlocks: [ { name: 'core/paragraph', attributes: { content: 'Check the address' } } ] },
			],
		} );
		await editor.openDocumentSettingsSidebar();
		const form = editor.canvas.locator( '[data-type="example/form"]' );
		const groups = form.locator( '[data-type="core/group"]' );
		const settings = page.getByRole( 'region', { name: 'Editor settings' } );
		for ( const [ index, state ] of [ 'Success', 'Error' ].entries() ) {
			await editor.selectBlocks( form );
			await pickState( page, state );
			await editor.selectBlocks( groups.nth( index ) );
			await settings.getByRole( 'switch', { name: 'Only in this state' } ).click();
			await settings.getByRole( 'button', { name: 'Done' } ).click();
		}
		await editor.selectBlocks( editor.canvas.getByText( 'Write to us' ) );
		await expect( groups.nth( 0 ) ).toBeHidden();
		await expect( groups.nth( 1 ) ).toBeHidden();

		// Selecting something in a message shows its state.
		const { innerBlocks } = ( await editor.getBlocks( { full: true } ) )[ 0 ];
		for ( const [ shown, hidden, state ] of [ [ 2, 0, 'Error' ], [ 1, 1, 'Success' ] ] ) {
			await page.evaluate(
				( clientId ) => window.wp.data.dispatch( 'core/block-editor' ).selectBlock( clientId ),
				innerBlocks[ shown ].innerBlocks[ 0 ].clientId
			);
			await expect( settings.getByRole( 'heading', { name: `Editing “${ state }”` } ) ).toBeVisible();
			await expect( groups.nth( shown - 1 ) ).toBeVisible();
			await expect( groups.nth( hidden ) ).toBeHidden();
		}

		// The site: a message that appears is read out, and the first problem gets the focus.
		const id = await editor.publishPost();
		await page.goto( `/?p=${ id }` );
		const thanks = page.locator( 'form' ).getByRole( 'heading', { name: 'Thank you' } );
		const problem = page.locator( 'form' ).getByText( 'Check the address' );
		const email = page.getByRole( 'textbox', { name: 'Email' } );
		await expect( page.getByText( 'Write to us' ) ).toBeVisible();
		await expect( thanks ).toBeHidden();
		await expect( problem ).toBeHidden();
		await email.fill( 'no' );
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Enter' );
		await expect( problem ).toBeVisible();
		await expect( email ).toBeFocused();
		await expect( email ).toHaveValue( 'no' );
		await expect( email ).toHaveAccessibleDescription( /Check the address/ );
		await expect( page.locator( '#a11y-speak-assertive' ) ).toHaveText( /^Check the address/ );
		await email.fill( 'a@example.com' );
		await page.keyboard.press( 'Enter' );
		await expect( thanks ).toBeVisible();
		await expect( problem ).toBeHidden();
		await expect( page.locator( '#a11y-speak-polite' ) ).toHaveText( /^Thank you/ );

		// Without JavaScript, the next page has the state.
		const context = await browser.newContext( { javaScriptEnabled: false, baseURL: page.url() } );
		await context.addCookies( await page.context().cookies() );
		const plain = await context.newPage();
		await plain.goto( page.url() );
		for ( const [ address, shown, hidden ] of [
			[ 'no', 'Check the address', 'Thank you' ],
			[ 'a@example.com', 'Thank you', 'Check the address' ],
		] ) {
			await plain.getByRole( 'textbox', { name: 'Email' } ).fill( address );
			await plain.getByRole( 'button', { name: 'Send' } ).click();
			await expect( plain.getByText( shown ) ).toBeVisible();
			await expect( plain.getByText( hidden ) ).toBeHidden();
			// What someone typed stays, so that they can correct it.
			await expect( plain.getByRole( 'textbox', { name: 'Email' } ) ).toHaveValue( address === 'no' ? 'no' : '' );
		}
		await context.close();
	} );
} );
