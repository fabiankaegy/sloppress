/**
 * External dependencies
 */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin, deletePosts } from '../fixtures/page-plugin';

const RED = 'rgb(120, 0, 0)';
const HOUR = 60 * 60 * 1000;
const inHours = ( hours ) => new Date( Date.now() + hours * HOUR ).toISOString().slice( 0, 19 ) + 'Z';
const background = { color: { background: RED } };

/** Says in which states a block shows. */
const shows = ( states ) => ( { metadata: { blockVisibility: { states: { post: states } } } } );
const text = ( content, attributes ) => ( { name: 'core/paragraph', attributes: { content, ...attributes } } );

const list = ( postType, attributes, innerBlocks = [] ) => ( {
	name: 'core/query',
	attributes: { query: { inherit: false, postType, perPage: 6, order: 'asc', orderBy: 'title' } },
	innerBlocks: [
		{
			name: 'core/post-template',
			innerBlocks: [
				{ name: 'core/group', attributes, innerBlocks: [ { name: 'core/post-title', attributes: { level: 3 } }, ...innerBlocks ] },
			],
		},
	],
} );

test.describe( 'States of posts', () => {
	test.beforeEach( async ( { muPlugin, page, requestUtils } ) => {
		const code = await readFile( join( __dirname, '../assets/content-states-events.php' ), 'utf8' );
		await addPagePlugin(
			page,
			muPlugin,
			'content-states-events',
			// The files of the tests before stay, and requests would have all of them.
			code.replace( '<?php', "<?php if ( defined( 'E2E_EVENTS' ) ) { return; } define( 'E2E_EVENTS', true );" ),
			{ isForRequests: true }
		);
		await requestUtils.deleteAllPosts();
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, 'event' );
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllPages();
	} );

	const createEvent = ( requestUtils, title, starts, ends, ticketsLeft = 5 ) =>
		requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/event',
			data: {
				title,
				status: 'publish',
				meta: { starts: inHours( starts ), ends: inHours( ends ), tickets_left: ticketsLeft },
			},
		} );

	const getSettings = ( page ) => page.getByRole( 'region', { name: 'Editor settings' } );

	/** Picks a state in the settings of the selected block. */
	const pickState = async ( page, name ) => {
		await getSettings( page ).getByRole( 'button', { name: /^State:/ } ).click();
		await page.getByRole( 'menuitemradio', { name, exact: true } ).click();
	};

	/** The card that people edit, and not the previews of the others. */
	const getCard = ( editor ) => editor.canvas.locator( '[data-type="core/post-template"] li:not([role="button"]) [data-type="core/group"]' );

	test( 'designs an event that is over, only with the keyboard', async ( { admin, editor, page, requestUtils } ) => {
		await createEvent( requestUtils, 'Autumn walk', 48, 50 );
		await createEvent( requestUtils, 'Birds at sunrise', -50, -48 );
		await admin.createNewPost( { postType: 'page', title: 'What is on' } );
		await editor.insertBlock( list( 'event', {}, [ text( 'Get tickets' ) ] ) );
		await editor.openDocumentSettingsSidebar();
		const card = getCard( editor );
		await expect( card ).toContainText( 'Autumn walk' );
		await editor.selectBlocks( card );

		const settings = getSettings( page );
		await settings.getByRole( 'button', { name: /^State:/ } ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( page.getByRole( 'menuitemradio', { name: 'Sold out' } ) ).toBeVisible();
		await page.keyboard.type( 'Over' );
		await page.keyboard.press( 'Enter' );

		// An event that is over takes the place of the other one.
		await expect( card ).toContainText( 'Birds at sunrise' );
		await expect( page.getByRole( 'toolbar', { name: 'Block tools' } ).getByRole( 'button', { name: 'State: Over' } ) ).toBeVisible();

		await page.evaluate( ( style ) => {
			const { getSelectedBlockClientId } = window.wp.data.select( 'core/block-editor' );
			window.wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( getSelectedBlockClientId(), { style: { '-events-over': style } } );
		}, background );
		await expect( card ).toHaveCSS( 'background-color', RED );
		await expect( card ).toHaveAttribute( 'data-wp-state', /events-over/ );
		const other = editor.canvas.locator( '.wp-block-post' ).filter( { hasText: 'Autumn walk', visible: true } ).locator( '.wp-block-group' );
		await expect( other ).not.toHaveCSS( 'background-color', RED );

		// A color is not enough.
		await expect( settings.getByText( 'Only the look says “Over”.' ) ).toBeVisible();
		await settings.getByRole( 'button', { name: 'Add text' } ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( card.getByText( 'Over', { exact: true } ) ).toBeVisible();
		await expect( settings.getByText( 'Only the look says “Over”.' ) ).toBeHidden();
		await expect( other.getByText( 'Over', { exact: true } ) ).toBeHidden();

		// The state goes on with the next block of the card.
		await editor.selectBlocks( card.getByText( 'Get tickets' ) );
		await expect( settings.getByRole( 'heading', { name: 'Editing “Over”' } ) ).toBeVisible();
		await settings.getByRole( 'switch', { name: 'Show this block' } ).focus();
		await page.keyboard.press( 'Space' );
		await expect( settings.getByRole( 'listitem' ).filter( { hasText: 'Hidden' } ) ).toHaveCount( 1 );
		await settings.getByRole( 'button', { name: 'Done' } ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( card ).toContainText( 'Autumn walk' );
		await expect( card.getByText( 'Get tickets' ) ).toBeVisible();

		const id = await editor.publishPost();
		await page.goto( `/?page_id=${ id }` );
		const onSite = ( title ) => page.locator( '.wp-block-post' ).filter( { hasText: title } );
		await expect( onSite( 'Birds' ).locator( '.wp-block-group' ) ).toHaveCSS( 'background-color', RED );
		await expect( onSite( 'Birds' ) ).toContainText( 'Over' );
		await expect( onSite( 'Birds' ) ).not.toContainText( 'Get tickets' );
		await expect( onSite( 'Autumn' ).locator( '.wp-block-group' ) ).not.toHaveCSS( 'background-color', RED );
		await expect( onSite( 'Autumn' ).getByText( 'Over', { exact: true } ) ).toBeHidden();
		await expect( onSite( 'Autumn' ).getByText( 'Get tickets' ) ).toBeVisible();
	} );

	test( 'designs a card without an image, and one for phones', async ( { admin, editor, page, requestUtils, browser } ) => {
		await requestUtils.createPost( { title: 'New paths', status: 'publish' } );
		await admin.createNewPost( { postType: 'page', title: 'News' } );
		await editor.insertBlock( list( 'post', {
			style: { '-no-image': background, '@mobile': { '-no-image': { color: { background: 'rgb(0, 0, 120)' } } } },
		} ) );
		await editor.openDocumentSettingsSidebar();
		await expect( getCard( editor ) ).toHaveCSS( 'background-color', RED );
		await editor.selectBlocks( getCard( editor ) );
		await pickState( page, 'No image' );
		await expect( getSettings( page ).getByRole( 'heading', { name: 'Editing “No image”' } ) ).toBeVisible();
		// Everyone can see that there is no image, so it needs no text.
		await expect( getSettings( page ).getByText( 'Only the look says' ) ).toBeHidden();

		// Nobody has a sticky post here, so this one shows how it would look.
		await pickState( page, 'Sticky' );
		await expect( getSettings( page ).getByText( 'No post is in this state' ) ).toBeVisible();

		const id = await editor.publishPost();
		await page.goto( `/?page_id=${ id }` );
		await expect( page.locator( '[data-wp-state="no-image"]' ) ).toHaveCSS( 'background-color', RED );
		const phone = await browser.newPage( { hasTouch: true, viewport: { width: 390, height: 844 } } );
		await phone.goto( page.url() );
		await expect( phone.locator( '[data-wp-state="no-image"]' ) ).toHaveCSS( 'background-color', 'rgb(0, 0, 120)' );
		await phone.close();
	} );

	test( 'has no states for the text of a page', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { postType: 'page', title: 'About' } );
		await editor.insertBlock( text( 'Hello' ) );
		await editor.openDocumentSettingsSidebar();
		await expect( getSettings( page ).getByText( 'Paragraph', { exact: true } ).first() ).toBeVisible();
		await expect( getSettings( page ).getByRole( 'button', { name: /^State:/ } ) ).toBeHidden();
	} );

	const inMeta = ( key ) => ( { bindings: { content: { source: 'core/post-meta', args: { key } } } } );

	test( 'a header changes its layout when one or both of its fields are empty', async ( { admin, editor, page, requestUtils } ) => {
		const row = {
			metadata: { name: 'Page header' },
			style: {
				'-empty-place': { layout: { orientation: 'vertical' } },
				'-empty-intro': { layout: { verticalAlignment: 'bottom' } },
				'-empty': { ...background, layout: { orientation: 'horizontal', justifyContent: 'center' } },
			},
			layout: { type: 'flex', flexWrap: 'nowrap', justifyContent: 'left', verticalAlignment: 'top' },
		};
		const place = { metadata: { ...inMeta( 'place' ), ...shows( { '-empty-place': false } ).metadata }, style: { layout: { selfStretch: 'fixed', flexSize: '300px' } } };
		await requestUtils.activateTheme( 'twentytwentyfive' );
		const template = await requestUtils.createTemplate( 'wp_template', {
			slug: 'single-event',
			title: 'Event',
			content: `<!-- wp:group ${ JSON.stringify( row ) } --><div class="wp-block-group"><!-- wp:post-title /-->
<!-- wp:paragraph ${ JSON.stringify( place ) } --><p></p><!-- /wp:paragraph -->
<!-- wp:paragraph ${ JSON.stringify( { metadata: inMeta( 'intro' ) } ) } --><p></p><!-- /wp:paragraph --></div><!-- /wp:group -->`,
		} );

		try {
			const header = page.locator( '.wp-block-group' ).filter( { has: page.locator( '.wp-block-post-title' ) } );
			for ( const [ meta, states, css ] of [
				[ { place: 'Orchard', intro: 'Bring gloves.' }, null, { 'flex-direction': 'row', 'align-items': /^fl(ex|ow)-start$/ } ],
				[ { intro: 'Bring gloves.' }, 'empty-place', { 'flex-direction': 'column' } ],
				[ { place: 'Orchard' }, 'empty-intro', { 'flex-direction': 'row', 'align-items': /^fl(ex|ow)-end$/ } ],
				[ {}, 'empty empty-intro empty-place', { 'flex-direction': 'row', 'justify-content': 'center', 'background-color': RED } ],
			] ) {
				const { id } = await requestUtils.rest( { method: 'POST', path: '/wp/v2/event', data: { title: 'Pruning', status: 'publish', meta } } );
				await page.goto( `/?post_type=event&p=${ id }` );
				expect( ( await header.getAttribute( 'data-wp-state' ) )?.split( ' ' ).sort().join( ' ' ) ?? null ).toBe( states );
				for ( const [ property, value ] of Object.entries( css ) ) {
					await expect( header ).toHaveCSS( property, value );
				}
				await expect( header.locator( 'p', { hasText: 'Orchard' } ) ).toHaveCount( meta.place ? 1 : 0 );
				if ( states === 'empty-place' ) {
					// The width of a block in a row does not become its height.
					expect( ( await header.boundingBox() ).height ).toBeLessThan( 300 );
				}
			}

			// The same in the template, where nobody has registered these states.
			await admin.visitAdminPage( 'post.php', `post_type=wp_template&template=${ encodeURIComponent( template.id ) }&action=edit` );
			await editor.setPreferences( 'core', { editingMode: 'design' } );
			await editor.setPreferences( 'core/edit-post', { welcomeGuide: false, welcomeGuideTemplate: false } );
			await editor.openDocumentSettingsSidebar();
			const inEditor = editor.canvas.locator( '[data-type="core/group"]' );
			await editor.selectBlocks( inEditor );
			await pickState( page, 'Place is empty' );
			await expect( inEditor ).toHaveCSS( 'flex-direction', 'column' );
			await expect( getSettings( page ).getByRole( 'listitem' ).filter( { hasText: 'Hidden' } ) ).toHaveCount( 1 );
			await pickState( page, 'All fields are empty' );
			await expect( inEditor ).toHaveCSS( 'justify-content', 'center' );
			await expect( inEditor ).toHaveCSS( 'background-color', RED );
			await expect( inEditor.locator( '.is-hidden-in-state' ) ).toBeHidden();
		} finally {
			await requestUtils.deleteAllTemplates( 'wp_template' );
			await requestUtils.activateTheme( 'twentytwentyone' );
		}
	} );

	test( 'the first post of a list is larger, but not the one on the next page', async ( { page, requestUtils, browser } ) => {
		for ( const title of [ 'A', 'B', 'C', 'D' ] ) {
			await requestUtils.createPost( { title, status: 'publish' } );
		}
		const card = { style: { '-first': { layout: { columnSpan: 2 } } } };
		const { link } = await requestUtils.createPage( {
			title: 'News',
			status: 'publish',
			content: `<!-- wp:query {"queryId":7,"query":{"inherit":false,"postType":"post","perPage":3,"order":"asc","orderBy":"title"}} --><div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} -->
<!-- wp:group ${ JSON.stringify( card ) } --><div class="wp-block-group"><!-- wp:post-title /--><!-- wp:paragraph ${ JSON.stringify( shows( { '-first': true } ) ) } --><p>Newest</p><!-- /wp:paragraph --></div><!-- /wp:group -->
<!-- /wp:post-template --></div><!-- /wp:query -->`,
		} );
		const getWidths = ( target ) => target.locator( '.wp-block-post' ).evaluateAll( ( items ) => items.map( ( item ) => Math.round( item.getBoundingClientRect().width ) ) );

		await page.goto( link );
		const [ first, second ] = await getWidths( page );
		expect( first ).toBeGreaterThan( second * 1.9 );
		await expect( page.getByText( 'Newest' ) ).toHaveCount( 1 );
		await expect( page.locator( '.wp-block-post' ).first() ).toContainText( 'Newest' );

		await page.goto( `${ link }${ link.includes( '?' ) ? '&' : '?' }query-7-page=2` );
		await expect( page.locator( '.wp-block-post' ) ).toHaveCount( 1 );
		await expect( page.getByText( 'Newest' ) ).toHaveCount( 0 );

		// Without the room for it, all are the same, and nothing is wider than the phone.
		const phone = await browser.newPage( { hasTouch: true, viewport: { width: 390, height: 844 } } );
		await phone.goto( link );
		expect( new Set( await getWidths( phone ) ).size ).toBe( 1 );
		expect( await phone.evaluate( () => document.documentElement.scrollWidth ) ).toBeLessThanOrEqual( 390 );
		// The second column is the left one.
		await phone.setViewportSize( { width: 1200, height: 800 } );
		await phone.evaluate( () => {
			document.documentElement.dir = 'rtl';
		} );
		const items = phone.locator( '.wp-block-post' );
		expect( ( await items.nth( 0 ).boundingBox() ).x ).toBeGreaterThan( ( await items.nth( 1 ).boundingBox() ).x );
		await phone.close();
	} );

	test( 'designs a category, and a picture for posts without one, only with the keyboard', async ( { admin, editor, page, requestUtils } ) => {
		const { id: category } = await requestUtils.rest( { method: 'POST', path: '/wp/v2/categories', data: { name: 'Building works' } } );
		try {
			await requestUtils.createPost( { title: 'A quiet week', status: 'publish' } );
			await requestUtils.createPost( { title: 'The bridge', status: 'publish', categories: [ category ] } );
			await admin.createNewPost( { postType: 'page', title: 'News' } );
			await editor.insertBlock( list( 'post', {}, [ { name: 'core/post-featured-image', attributes: { aspectRatio: '3/2' } } ] ) );
			await editor.openDocumentSettingsSidebar();
			const card = getCard( editor );
			await expect( card ).toContainText( 'A quiet week' );
			await editor.selectBlocks( card );

			const settings = getSettings( page );
			await settings.getByRole( 'button', { name: /^State:/ } ).focus();
			await page.keyboard.press( 'Enter' );
			await page.getByRole( 'menuitem', { name: 'Category or tag…' } ).focus();
			await page.keyboard.press( 'Enter' );
			const dialog = page.getByRole( 'dialog', { name: 'Category or tag' } );
			await dialog.getByRole( 'combobox', { name: 'Terms' } ).focus();
			await page.keyboard.type( 'Building' );
			await expect( page.getByRole( 'option' ) ).toHaveCount( 1 );
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'Enter' );
			await dialog.getByRole( 'button', { name: 'Design this state' } ).focus();
			await page.keyboard.press( 'Enter' );

			await expect( settings.getByRole( 'heading', { name: /Building works/ } ) ).toBeVisible();
			await expect( card ).toContainText( 'The bridge' );
			await page.evaluate( ( style ) => {
				const { getSelectedBlockClientId } = window.wp.data.select( 'core/block-editor' );
				window.wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( getSelectedBlockClientId(), { style: { '-category-building-works': style } } );
			}, background );
			await expect( card ).toHaveCSS( 'background-color', RED );

			await editor.selectBlocks( card.locator( '[data-type="core/post-featured-image"]' ) );
			await pickState( page, 'No image' );
			await settings.getByRole( 'button', { name: 'Show another picture instead' } ).focus();
			await page.keyboard.press( 'Enter' );
			const image = card.locator( '[data-type="core/image"]' );
			await expect( image ).toBeVisible();
			await expect( card.locator( '[data-type="core/post-featured-image"]' ) ).toBeHidden();

			const id = await editor.publishPost();
			await page.goto( `/?page_id=${ id }` );
			const onSite = ( title ) => page.locator( '.wp-block-post' ).filter( { hasText: title } ).locator( '.wp-block-group' );
			await expect( onSite( 'The bridge' ) ).toHaveCSS( 'background-color', RED );
			await expect( onSite( 'A quiet week' ) ).not.toHaveCSS( 'background-color', RED );
		} finally {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/categories/${ category }`, params: { force: true } } );
		}
	} );

	for ( const name of [ 'chromium', 'firefox', 'webkit' ] ) {
		test( `A page from a cache changes when an event is over in ${ name }`, async ( { page, playwright, requestUtils } ) => {
			await createEvent( requestUtils, 'Open greenhouse', -1, 1 );
			const { link } = await requestUtils.createPage( {
				title: 'What is on',
				status: 'publish',
				content: `<!-- wp:query {"query":{"inherit":false,"postType":"event","perPage":3}} --><div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:paragraph ${ JSON.stringify( shows( { '-events-over': true } ) ) } --><p>This event is over</p><!-- /wp:paragraph -->
<!-- wp:paragraph ${ JSON.stringify( { style: { '-events-over': background }, ...shows( { '-events-today': true } ) } ) } --><p>Today</p><!-- /wp:paragraph -->
<!-- wp:paragraph ${ JSON.stringify( shows( { '-events-over': false } ) ) } --><p>Get tickets</p><!-- /wp:paragraph -->
<!-- /wp:post-template --></div><!-- /wp:query -->`,
			} );
			const html = await ( await page.request.get( link ) ).text();

			const browser = await playwright[ name ].launch();
			try {
				const visitor = await browser.newPage();
				// As from a cache: always the same HTML.
				await visitor.route( link, ( route ) => route.fulfill( { body: html, contentType: 'text/html' } ) );
				await visitor.clock.install( { time: new Date() } );
				await visitor.goto( link );
				await expect( visitor.getByText( 'Get tickets' ) ).toBeVisible();
				await expect( visitor.getByText( 'This event is over' ) ).toBeHidden();

				// While the page is open.
				await visitor.clock.fastForward( 2 * HOUR );
				await expect( visitor.getByText( 'This event is over' ) ).toBeVisible();
				await expect( visitor.getByText( 'Get tickets' ) ).toBeHidden();
				await expect( visitor.getByText( 'Today', { exact: true } ) ).toBeHidden();

				// Someone who comes later.
				await visitor.reload();
				await expect( visitor.getByText( 'This event is over' ) ).toBeVisible();
				await expect( visitor.getByText( 'Get tickets' ) ).toBeHidden();
			} finally {
				await browser.close();
			}
		} );
	}
} );
