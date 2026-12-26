/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import { readFile } from 'node:fs/promises';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { signIn } from '../fixtures/user';
import { markPage, waitForApp } from '../utils/admin-app';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const card = ( page, name ) =>
	getApp( page ).getByRole( 'region', { name, exact: true } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const openMenu = async ( page, name ) => {
	await card( page, name ).hover();
	await card( page, name )
		.getByRole( 'button', { name: `Options for ${ name }` } )
		.click();
};

const chooseOption = async ( page, name, option ) => {
	await openMenu( page, name );
	await page.getByRole( 'menuitem', { name: option } ).click();
};

const toggleInMenu = async ( page, name ) => {
	await page.getByRole( 'button', { name: 'Show on the dashboard' } ).click();
	await page.getByRole( 'menuitemcheckbox', { name } ).click();
	await page.keyboard.press( 'Escape' );
};

/**
 * Returns the names of the widgets in the two columns of a page that is 1280 pixels wide.
 *
 * @param {Object} page The page.
 */
const getColumns = ( page ) =>
	page.evaluate( () =>
		[
			[ 'normal', 'column3' ],
			[ 'side', 'column4' ],
		].map( ( contexts ) =>
			contexts.flatMap( ( context ) =>
				Array.from(
					document.querySelectorAll(
						`[data-context="${ context }"] > :not([hidden]) h2`
					),
					( { textContent } ) => textContent
				)
			)
		)
	);

const isAjax = ( action ) => ( response ) =>
	response.url().includes( 'admin-ajax.php' ) &&
	!! response.request().postDataBuffer()?.toString().includes( action );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Dashboard in the admin app', () => {
	let page;
	let post;
	let comments;

	test.beforeEach(
		async ( {
			loggedOutPage,
			muPlugin,
			postFactory,
			requestUtils,
			userFactory,
		} ) => {
			page = loggedOutPage;
			await page.setViewportSize( { width: 1280, height: 1400 } );
			post = await postFactory.create( {
				title: `Post ${ randomUUID() }`,
				status: 'publish',
			} );
			comments = [];
			for ( const status of [ 'approved', 'hold' ] ) {
				const text = `${ status } ${ randomUUID() }`;
				const { id } = await requestUtils.rest( {
					method: 'POST',
					path: '/wp/v2/comments',
					data: { post: post.id, status, content: text },
				} );
				comments.push( { id, text } );
			}
			const widgets = await readFile(
				'tests/e2e/assets/dashboard-widgets.php',
				'utf8'
			);
			await addPagePlugin(
				page,
				muPlugin,
				'e2e_admin_app_dashboard',
				`${ widgets.replace( '<?php', '' ) }
				// Other tests write comments at the same time.
				add_action( 'pre_get_comments', function ( $query ) {
					if ( str_ends_with( $_SERVER['SCRIPT_NAME'], '/index.php' ) ) {
						$query->query_vars['post_id'] = ${ post.id };
					}
				} );`
			);
			const { username, password } = await userFactory.create( {
				roles: [ 'administrator' ],
			} );
			await signIn( page, username, password );
			await expect( card( page, 'Acme Greeting' ) ).toBeVisible();
			// The scripts of the widgets run at the end of the page.
			await waitForApp( page );
		}
	);

	test( 'has the same tiles for someone who can not open all lists', async ( {
		postFactory,
		userFactory,
	} ) => {
		await postFactory.createPage( {
			title: `Page ${ randomUUID() }`,
			status: 'publish',
		} );
		const { username, password } = await userFactory.create( {
			roles: [ 'author' ],
		} );
		await page.context().clearCookies();
		await signIn( page, username, password );
		const glance = card( page, 'At a glance' );
		await expect( glance.getByRole( 'link', { name: /Posts?$/ } ) ).toBeVisible();
		await expect( glance.getByText( /Pages?$/ ) ).toBeVisible();
		await expect(
			glance.getByRole( 'link', { name: /Pages?$/ } )
		).toHaveCount( 0 );
		const tiles = await glance
			.locator( '.admin-app__figures > li > *' )
			.evaluateAll( ( elements ) =>
				elements.map( ( element ) => {
					const { borderTopWidth, color, padding } =
						window.getComputedStyle( element );
					const { top, height } = element.getBoundingClientRect();
					return { borderTopWidth, color, padding, top, height };
				} )
			);
		expect( tiles.length ).toBeGreaterThan( 1 );
		for ( const tile of tiles ) {
			expect( tile ).toEqual( tiles[ 0 ] );
		}
	} );

	test( 'has one line around each widget, and none in it', async () => {
		// A box directly in another one has a double line and two corners.
		const boxes = await page.evaluate( () => {
			const cards = document.querySelectorAll(
				'#dashboard-widgets .postbox'
			);
			const found = [];
			for ( const element of cards ) {
				const { left, right, bottom } = element.getBoundingClientRect();
				for ( const inner of element.querySelectorAll( '*' ) ) {
					const style = window.getComputedStyle( inner );
					const box = inner.getBoundingClientRect();
					const isNear =
						Math.min(
							box.left - left,
							right - box.right,
							Math.abs( bottom - box.bottom )
						) <= 4;
					const hasLine =
						style.borderLeftStyle !== 'none' &&
						parseFloat( style.borderLeftWidth ) > 0;
					const hasCorners =
						parseFloat( style.borderTopLeftRadius ) > 0;
					if (
						box.width > 200 &&
						isNear &&
						( hasLine || hasCorners )
					) {
						found.push( `${ element.id }: ${ inner.className }` );
					}
				}
			}
			return { cards: cards.length, found };
		} );
		expect( boxes.cards ).toBeGreaterThan( 5 );
		expect( boxes.found ).toEqual( [] );
	} );

	test( 'has the widgets in the page, and does not wait for a slow one', async () => {
		const html = await page.evaluate( async () => {
			const answer = await window.fetch( window.location.href );
			return answer.text();
		} );
		for ( const text of [
			post.title.raw,
			comments[ 0 ].text,
			'Hello, <strong>world</strong>.',
			'3 Acmes',
			'At the end of At a Glance.',
			'At the end of Activity.',
			'This widget does not work right now.',
		] ) {
			expect( html ).toContain( text );
		}
		// By now, WordPress knows that this one is slow.
		expect( html.indexOf( 'id="acme-slow"' ) ).toBeGreaterThan(
			html.indexOf( 'At the top of the second column.' )
		);
		await page.reload();
		await expect( page.locator( '#acme-slow' ) ).toBeVisible();
	} );

	test( 'keeps what is in a widget that moves', async () => {
		const widget = card( page, 'Acme Greeting' );
		await widget.getByLabel( 'Note' ).fill( 'Buy milk' );
		await widget.getByRole( 'button', { name: 'Clicked 0 times' } ).click();
		const before = await getColumns( page );
		expect( before[ 0 ] ).toContain( 'Acme Greeting' );

		const saved = page.waitForResponse( isAjax( 'meta-box-order' ) );
		await chooseOption( page, 'Acme Greeting', 'Move to the next column' );
		await expect
			.poll( async () => ( await getColumns( page ) )[ 1 ] )
			.toContain( 'Acme Greeting' );
		await expect( page.locator( '#a11y-speak-polite' ) ).toHaveText(
			/Acme Greeting is in column 2 now/
		);
		await expect( widget.getByLabel( 'Note' ) ).toHaveValue( 'Buy milk' );
		await widget.getByRole( 'button', { name: 'Clicked 1 times' } ).click();
		await expect(
			widget.getByRole( 'button', { name: 'Clicked 2 times' } )
		).toBeVisible();
		await expect
			.poll( () => page.evaluate( () => window.acmeResizes ) )
			.toBeGreaterThan( 0 );

		const after = await getColumns( page );
		await saved;
		await page.reload();
		expect( await getColumns( page ) ).toEqual( after );
	} );

	test( 'lets someone drag a widget', async () => {
		const title = card( page, 'Acme Side' ).getByRole( 'heading' );
		const target = card( page, 'At a glance' );
		const before = await getColumns( page );
		const drag = async () => {
			await title.hover();
			await page.mouse.down();
			const box = await target.boundingBox();
			await page.mouse.move( box.x + 150, box.y + 30, { steps: 8 } );
			await expect
				.poll( async () => ( await getColumns( page ) )[ 0 ] )
				.toContain( 'Acme Side' );
		};

		await title.scrollIntoViewIfNeeded();
		await drag();
		await page.keyboard.press( 'Escape' );
		await page.mouse.up();
		expect( await getColumns( page ) ).toEqual( before );

		const saved = page.waitForResponse( isAjax( 'meta-box-order' ) );
		await drag();
		await page.mouse.up();
		await saved;
		const after = await getColumns( page );
		expect( after ).not.toEqual( before );
		await page.reload();
		expect( await getColumns( page ) ).toEqual( after );
	} );

	test( 'collapses and hides widgets', async () => {
		const widget = card( page, 'Acme Side' );
		const text = widget.getByText( 'At the top of the second column.' );
		await widget.hover();
		let saved = page.waitForResponse( isAjax( 'closed-postboxes' ) );
		await widget
			.getByRole( 'button', { name: 'Collapse Acme Side' } )
			.click();
		await expect( text ).toBeHidden();
		await saved;

		saved = page.waitForResponse( isAjax( 'closed-postboxes' ) );
		await chooseOption( page, 'Quick draft', 'Hide from the dashboard' );
		await expect( card( page, 'Quick draft' ) ).toBeHidden();
		await saved;

		await page.reload();
		await expect( widget ).toBeVisible();
		await expect( text ).toBeHidden();
		await expect( card( page, 'Quick draft' ) ).toBeHidden();

		await toggleInMenu( page, 'Quick draft' );
		await expect( card( page, 'Quick draft' ) ).toBeVisible();
		// New users do not get this one.
		await toggleInMenu( page, 'Welcome' );
		await page
			.getByRole( 'button', { name: 'Dismiss the welcome panel' } )
			.click();
		await expect(
			page.getByRole( 'region', { name: 'Welcome' } )
		).toBeHidden();
	} );

	test( 'configures a widget in its card', async () => {
		const isSamePage = await markPage( page );
		const widget = card( page, 'Acme Greeting' );
		await chooseOption( page, 'Acme Greeting', 'Configure' );
		await widget.getByLabel( 'Name to greet' ).fill( 'Ada' );
		await widget.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( widget.getByText( 'Hello, Ada.' ) ).toBeVisible();
		await expect( widget.getByLabel( 'Name to greet' ) ).toBeHidden();
		await isSamePage();
	} );

	test( 'moderates comments, and takes it back', async () => {
		const activity = card( page, 'Activity' );
		const comment = ( { text } ) =>
			activity.getByRole( 'listitem' ).filter( { hasText: text } );
		const [ approved, pending ] = comments;

		// The page does not wait for the answer.
		let sendAnswer;
		const isAnswered = new Promise( ( resolve ) => {
			sendAnswer = resolve;
		} );
		await page.route( '**/admin-ajax.php', async ( route ) => {
			await isAnswered;
			await route.continue();
		} );
		await expect( comment( pending ) ).toContainText( 'Pending' );
		await comment( pending )
			.getByRole( 'button', { name: 'Approve', exact: true } )
			.click();
		await expect( comment( pending ) ).not.toContainText( 'Pending' );
		sendAnswer();
		await expect( snackbar( page, 'Comment approved.' ) ).toBeVisible();
		await page.unroute( '**/admin-ajax.php' );

		await comment( approved ).hover();
		await comment( approved )
			.getByRole( 'button', { name: 'Move to trash' } )
			.click();
		await expect( comment( approved ) ).toBeHidden();
		await snackbar( page, 'Comment moved to the Trash.' )
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect( comment( approved ) ).toBeVisible();

		await comment( approved ).hover();
		await comment( approved )
			.getByRole( 'button', { name: 'Reply' } )
			.click();
		const reply = `Reply ${ randomUUID() }`;
		await activity.getByRole( 'textbox' ).fill( reply );
		await page.keyboard.press( 'ControlOrMeta+Enter' );
		await expect( snackbar( page, 'Reply sent.' ) ).toBeVisible();
		await expect( activity.getByText( reply ) ).toBeVisible();

		await page.reload();
		await expect( comment( pending ) ).not.toContainText( 'Pending' );
		await expect( activity.getByText( approved.text ) ).toBeVisible();
		await expect( activity.getByText( reply ) ).toBeVisible();
	} );

	test( 'saves a draft with paragraphs', async ( { requestUtils } ) => {
		const widget = card( page, 'Quick draft' );
		const title = `Draft ${ randomUUID() }`;
		// Browsers refuse requests of this size when they should outlive the page.
		const long = 'Two '.repeat( 20000 ).trim();
		await widget.getByLabel( 'Title' ).fill( title );
		await widget.getByLabel( 'Content' ).fill( `One <b>\n\n${ long }` );
		await widget.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect( widget.getByLabel( 'Title' ) ).toHaveValue( '' );
		await expect( widget.getByLabel( 'Title' ) ).toBeFocused();
		await expect( snackbar( page, 'Draft saved.' ) ).toBeVisible();
		const link = widget.getByRole( 'link', { name: title } );
		const id = new URL(
			await link.getAttribute( 'href' ),
			page.url()
		).searchParams.get( 'post' );
		const { content } = await requestUtils.rest( {
			path: `/wp/v2/posts/${ id }`,
			params: { context: 'edit' },
		} );
		expect( content.raw ).toBe(
			`<!-- wp:paragraph -->\n<p>One &lt;b&gt;</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>${ long }</p>\n<!-- /wp:paragraph -->`
		);
	} );

	test( 'goes back when a change does not work', async () => {
		const before = await getColumns( page );
		const move = () =>
			chooseOption( page, 'Acme Side', 'Move to the previous column' );
		const expectBefore = async ( message ) => {
			await expect( snackbar( page, message ) ).toBeVisible();
			await expect.poll( () => getColumns( page ) ).toEqual( before );
		};

		await page.context().setOffline( true );
		await move();
		await expectBefore(
			/as it was before. The server could not be reached/
		);
		await page.context().setOffline( false );

		// An expired nonce.
		await page.route( '**/admin-ajax.php', ( route ) =>
			route.fulfill( { status: 403, body: '-1' } )
		);
		await move();
		await expectBefore( /out of date/ );
		await page.unroute( '**/admin-ajax.php' );

		// What someone wrote is not lost.
		await page.route( '**/wp/v2/posts*', ( route ) =>
			route.fulfill( {
				status: 500,
				contentType: 'application/json',
				body: '{"code":"acme","message":"Acme says no."}',
			} )
		);
		const widget = card( page, 'Quick draft' );
		await widget.getByLabel( 'Title' ).fill( 'An idea' );
		await widget.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect( snackbar( page, 'Acme says no.' ) ).toBeVisible();
		await expect( widget.getByLabel( 'Title' ) ).toHaveValue( 'An idea' );
	} );

	test( 'keeps a change when someone leaves before the answer', async () => {
		const isSamePage = await markPage( page );
		await page.route( '**/admin-ajax.php', async ( route ) => {
			await new Promise( ( resolve ) => setTimeout( resolve, 800 ) );
			await route.continue();
		} );
		await chooseOption( page, 'Quick draft', 'Hide from the dashboard' );
		const menu = page.locator( '#adminmenu' );
		await menu.getByRole( 'link', { name: 'Users', exact: true } ).click();
		await expect(
			getApp( page ).getByRole( 'heading', { level: 1, name: 'Users' } )
		).toBeVisible();
		await page.goBack();
		await expect( card( page, 'Acme Side' ) ).toBeVisible();
		await expect( card( page, 'Quick draft' ) ).toBeHidden();
		await isSamePage();
		await page.reload();
		await expect( card( page, 'Acme Side' ) ).toBeVisible();
		await expect( card( page, 'Quick draft' ) ).toBeHidden();
	} );

	test( 'shows the classic dashboard without JavaScript', async ( {
		browser,
	} ) => {
		const context = await browser.newContext( {
			javaScriptEnabled: false,
			storageState: await page.context().storageState(),
		} );
		const classic = await context.newPage();
		await classic.goto( page.url() );
		await expect(
			classic.locator( '#dashboard-widgets-wrap #acme_side .inside' )
		).toHaveText( 'At the top of the second column.' );
		await context.close();
	} );
} );
