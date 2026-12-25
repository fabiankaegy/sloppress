/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { signIn } from '../fixtures/user';

/** Without the editor that this one replaces. */
const EDITOR =
	'.admin-app-editor.is-open:not([inert]) .admin-app-editor__frame';

/** The post as the server shows it, before the editor is there. */
const CANVAS = '.admin-app-editor.is-canvas .admin-app-editor__canvas';

const getEditor = ( page ) => page.frameLocator( EDITOR );

const getTitle = ( page ) =>
	getEditor( page )
		.frameLocator( 'iframe[name="editor-canvas"]' )
		.getByRole( 'textbox', { name: 'Add title' } );

const getRow = ( page, name ) =>
	page.locator( '#wp-admin-app' ).getByRole( 'link', { name, exact: true } );

const getHeading = ( page ) =>
	page
		.locator( '#wp-admin-app' )
		.getByRole( 'heading', { level: 1, name: 'Posts', exact: true } );

/** @param {Object} page The page. A page load would remove what this sets. */
const markDocument = ( page ) =>
	page.evaluate( () => ( window.isSameDocument = true ) );

const isSameDocument = ( page ) =>
	page.evaluate( () => window.isSameDocument === true );

test.use( {
	extraHTTPHeaders: {},
	contextOptions: { reducedMotion: 'no-preference', strictSelectors: true },
	viewport: { width: 1280, height: 900 },
} );

test.describe( 'The editor in the admin app', () => {
	let post;

	test.beforeEach( async ( { admin, page, requestUtils } ) => {
		post = await requestUtils.createPost( {
			title: `River ${ Date.now() }`,
			content:
				'<!-- wp:paragraph --><p>It bends twice.</p><!-- /wp:paragraph -->',
			status: 'publish',
		} );
		// The welcome guide would be over the editor.
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users/me',
			data: {
				meta: {
					persisted_preferences: {
						'core/edit-post': { welcomeGuide: false },
						_modified: new Date().toISOString(),
					},
				},
			},
		} );
		await admin.visitAdminPage( 'edit.php', 's=River' );
		await markDocument( page );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'opens over the list, and goes back to the same row', async ( {
		page,
	} ) => {
		const row = getRow( page, post.title.raw );
		const listUrl = page.url();
		const listTitle = await page.title();
		await row.click();

		await expect( getTitle( page ) ).toHaveText( post.title.raw );
		await expect( page ).toHaveURL(
			new RegExp( `/post\\.php\\?post=${ post.id }&action=edit$` )
		);
		await expect( page ).toHaveTitle( /^Edit Post/ );
		await expect( page.locator( EDITOR ) ).toHaveAttribute(
			'title',
			/^Edit Post/
		);
		await expect( page.locator( EDITOR ) ).toBeFocused();
		await expect( page.locator( '#wpwrap' ) ).toHaveJSProperty(
			'inert',
			true
		);

		await page.goBack();
		await expect( getHeading( page ) ).toBeVisible();
		await expect( page.locator( '.admin-app-editor' ) ).toHaveCount( 0 );
		await expect( row ).toBeFocused();
		await expect( page ).toHaveTitle( listTitle );
		await expect( page ).toHaveURL( listUrl );

		await page.goForward();
		await expect( getTitle( page ) ).toHaveText( post.title.raw );

		// The link has no filters, but the list still has them.
		await getEditor( page )
			.getByRole( 'link', { name: 'View Posts' } )
			.click();
		await expect( page.locator( '.admin-app-editor' ) ).toHaveCount( 0 );
		await expect( page ).toHaveURL( listUrl );
		expect( await isSameDocument( page ) ).toBe( true );
	} );

	test( 'shows what was saved in the list', async ( { page } ) => {
		await getRow( page, post.title.raw ).click();
		await getTitle( page ).fill( `${ post.title.raw } saved` );
		await getEditor( page )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			getEditor( page ).getByTestId( 'snackbar' )
		).toBeVisible();
		await page.goBack();

		const row = getRow( page, `${ post.title.raw } saved` );
		await expect( row ).toBeVisible();
		// The list is locked while it loads that, and then the row has the focus again.
		await expect( row ).toBeFocused();
		expect( await isSameDocument( page ) ).toBe( true );
	} );

	test( 'asks once before changes are lost', async ( { page } ) => {
		const dialogs = [];
		page.on( 'dialog', ( dialog ) => {
			dialogs.push( dialog.message() );
			return dialogs.length === 1 ? dialog.dismiss() : dialog.accept();
		} );
		await getRow( page, post.title.raw ).click();
		await getTitle( page ).fill( 'River lost' );

		await page.goBack();
		await expect.poll( () => dialogs.length ).toBe( 1 );
		await expect( page ).toHaveURL( /post\.php/ );
		await expect( getTitle( page ) ).toHaveText( 'River lost' );

		await getEditor( page )
			.getByRole( 'link', { name: 'View Posts' } )
			.click();
		await expect( page.locator( '.admin-app-editor' ) ).toHaveCount( 0 );
		await expect( getRow( page, post.title.raw ) ).toBeVisible();
		expect( dialogs ).toHaveLength( 2 );
		expect( await isSameDocument( page ) ).toBe( true );
	} );

	test( 'locks the post when it opens, and not before', async ( {
		browser,
		page,
		userFactory,
	} ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		const context = await browser.newContext( { storageState: undefined } );
		const other = await context.newPage();
		await signIn( other, username, password );
		await expect( other ).toHaveURL( /wp-admin/ );

		const dialog = ( root ) =>
			root.getByRole( 'dialog', {
				name: 'This post is already being edited',
			} );
		const editorUrl = `/wp-admin/post.php?post=${ post.id }&action=edit`;
		const isLocked = async () => {
			const response = await context.request.get( editorUrl );
			return /"postLock":\{"isLocked":true/.test( await response.text() );
		};

		await getRow( page, post.title.raw ).hover();
		await expect( page.locator( '.admin-app-editor' ) ).toHaveCount( 1 );
		await expect(
			page
				.frameLocator( '.admin-app-editor iframe' )
				.locator( 'iframe[name="editor-canvas"]' )
		).toHaveCount( 1 );
		// This locks it for the other user.
		expect( await isLocked() ).toBe( false );

		await getRow( page, post.title.raw ).click();
		await expect( dialog( getEditor( page ) ) ).toBeVisible();
		await dialog( getEditor( page ) )
			.getByRole( 'link', { name: 'Take over' } )
			.click();
		await expect( getTitle( page ) ).toHaveText( post.title.raw );
		await expect( dialog( getEditor( page ) ) ).toHaveCount( 0 );
		await expect.poll( isLocked ).toBe( true );
		expect( await isSameDocument( page ) ).toBe( true );
		await context.close();
	} );

	test( 'adds a post', async ( { page } ) => {
		await page
			.locator( '#wp-admin-app' )
			.getByRole( 'link', { name: 'Add Post' } )
			.click();
		await getTitle( page ).fill( 'River new' );
		await expect( page ).toHaveURL( /post-new\.php/ );
		await getEditor( page )
			.getByRole( 'button', { name: 'Save draft' } )
			.click();
		await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit$/ );
		await getEditor( page )
			.getByRole( 'link', { name: 'View Posts' } )
			.click();
		await expect( getRow( page, 'River new' ) ).toBeVisible();
		expect( await isSameDocument( page ) ).toBe( true );
	} );

	test( 'opens other screens from the editor', async ( { page } ) => {
		await getRow( page, post.title.raw ).click();
		await expect( getTitle( page ) ).toBeVisible();
		// What a command or a plugin does.
		await page
			.frames()
			.find( ( frame ) => frame.parentFrame() === page.mainFrame() )
			.evaluate( () => {
				window.location.href = 'users.php';
			} );

		await expect( page.locator( '.admin-app-editor' ) ).toHaveCount( 0 );
		await expect(
			page
				.locator( '#wp-admin-app' )
				.getByRole( 'heading', { level: 1, name: 'Users' } )
		).toBeVisible();
		await expect( page ).toHaveURL( /users\.php$/ );

		await page.goBack();
		await expect( getTitle( page ) ).toHaveText( post.title.raw );
		await page.goBack();
		await expect( getHeading( page ) ).toBeVisible();
		expect( await isSameDocument( page ) ).toBe( true );
	} );

	test( 'turns around while it opens', async ( { page } ) => {
		const listUrl = page.url();
		const row = getRow( page, post.title.raw );
		for ( const delay of [ 0, 50, 150, 250 ] ) {
			await row.click();
			await expect( page.locator( EDITOR ) ).toHaveCount( 1 );
			await page.waitForTimeout( delay );
			await page.goBack();
			await expect( page.locator( EDITOR ) ).toHaveCount( 0 );
			// The editor also writes its address, a moment after it has loaded.
			await page.waitForTimeout( 400 );
			await expect( page ).toHaveURL( listUrl );
		}
		await expect( row ).toBeFocused();
		expect( await isSameDocument( page ) ).toBe( true );
	} );

	test( 'keeps what someone writes right after the click', async ( {
		page,
	} ) => {
		// The first editor in a browser. Nobody knows yet where its canvas is.
		const add = page
			.locator( '#wp-admin-app' )
			.getByRole( 'link', { name: 'Add Post' } );
		for ( const title of [ 'River one', 'River two' ] ) {
			await add.click();
			await page.keyboard.type( title );
			await expect( getTitle( page ) ).toHaveText( title );
			page.once( 'dialog', ( dialog ) => dialog.accept() );
			await page.goBack();
			await expect( page.locator( '.admin-app-editor' ) ).toHaveCount(
				0
			);
		}
	} );

	test( 'opens from a command', async ( { page, pageUtils } ) => {
		// The palette can be ready before the app, and then loads the page of the editor.
		await page.waitForFunction( () =>
			Object.keys(
				document.querySelector( '#wp-admin-app a[href]' )
			).some( ( key ) => key.startsWith( '__react' ) )
		);
		await pageUtils.pressKeys( 'primary+k' );
		await page.getByRole( 'combobox' ).fill( 'Add Post' );
		await page.getByRole( 'option', { name: 'Add Post' } ).click();
		// Nothing of the editor is loaded yet, which takes long on a slow computer.
		await expect( getTitle( page ) ).toBeVisible( { timeout: 20_000 } );
		expect( await isSameDocument( page ) ).toBe( true );
	} );

	test( 'has a page of its own', async ( { page } ) => {
		await getRow( page, post.title.raw ).click();
		await expect( getTitle( page ) ).toBeVisible();
		await page.reload();
		await expect(
			page
				.frameLocator( 'iframe[name="editor-canvas"]' )
				.getByRole( 'textbox', { name: 'Add title' } )
		).toHaveText( post.title.raw );
		await page.goBack();
		await expect( getHeading( page ) ).toBeVisible();
	} );

	test( 'loads the page when the frame has no editor', async ( { page } ) => {
		await page.route( /wp_admin_app_editor/, ( route ) =>
			route.fulfill( { status: 500, body: '' } )
		);
		await getRow( page, post.title.raw ).click();
		await expect(
			page
				.frameLocator( 'iframe[name="editor-canvas"]' )
				.getByRole( 'textbox', { name: 'Add title' } )
		).toHaveText( post.title.raw );
		expect( await isSameDocument( page ) ).toBe( false );
	} );

	test.describe( 'before it has loaded', () => {
		/**
		 * Opens the post, while its editor waits.
		 *
		 * @param {Object} page   The page.
		 * @param {Object} answer What the server sends for the editor.
		 * @return {Promise<Function>} Lets the editor load.
		 */
		const openWithoutEditor = async ( page, answer ) => {
			let load;
			const wait = new Promise( ( resolve ) => ( load = resolve ) );
			await page.route( /wp_admin_app_editor/, async ( route ) => {
				await wait;
				await ( answer ? route.fulfill( answer ) : route.continue() );
			} );
			await getRow( page, post.title.raw ).click();
			return load;
		};

		test.beforeEach( async ( { page } ) => {
			// The app learns from an editor where the canvas is.
			await getRow( page, post.title.raw ).click();
			await expect( getTitle( page ) ).toBeVisible();
			await page.goBack();
			await expect( page.locator( '.admin-app-editor' ) ).toHaveCount(
				0
			);
		} );

		test( 'shows the post, and goes on with what the user did', async ( {
			page,
		} ) => {
			const load = await openWithoutEditor( page );
			const canvas = page.frameLocator( CANVAS );
			await expect
				.poll( () =>
					page.evaluate( () => document.activeElement.title )
				)
				.toBe( 'The editor is loading' );
			const text = canvas.getByText( 'It bends twice.' );
			await expect( text ).toBeVisible();
			await expect( page ).toHaveURL( /action=edit$/ );
			const { x, y, height } = await text.boundingBox();
			await page.mouse.click( x + 1, y + height / 2 );
			await page.keyboard.type( 'Look: ' );
			load();

			await expect( page.locator( CANVAS ) ).toHaveCount( 0 );
			const paragraph = getEditor( page )
				.frameLocator( 'iframe[name="editor-canvas"]' )
				.getByRole( 'document', { name: 'Block: Paragraph' } );
			await expect( paragraph ).toHaveText( 'Look: It bends twice.' );
			await page.keyboard.type( 'here, ' );
			await expect( paragraph ).toHaveText(
				'Look: here, It bends twice.'
			);
			const place = await paragraph.boundingBox();
			expect( Math.abs( place.x - x ) ).toBeLessThan( 1 );
			expect( Math.abs( place.y - y ) ).toBeLessThan( 1 );
			expect( await isSameDocument( page ) ).toBe( true );
		} );

		test( 'keeps what the user writes in a new post', async ( {
			page,
		} ) => {
			let load;
			const wait = new Promise( ( resolve ) => ( load = resolve ) );
			await page.route( /wp_admin_app_editor/, async ( route ) => {
				await wait;
				await route.continue();
			} );
			await page
				.locator( '#wp-admin-app' )
				.getByRole( 'link', { name: 'Add Post' } )
				.click();
			const title = page
				.frameLocator( CANVAS )
				.getByRole( 'textbox', { name: 'Add title' } );
			await expect( title ).toBeFocused();
			await page.keyboard.type( 'Bridgex' );
			await page.keyboard.press( 'Backspace' );
			await expect( title ).toHaveText( 'Bridge' );

			// It asks before that is lost.
			const dialog = page.waitForEvent( 'dialog' );
			const back = page.goBack().catch( () => {} );
			await ( await dialog ).dismiss();
			await back;
			await expect( title ).toBeFocused();

			await page.keyboard.press( 'Enter' );
			await page.keyboard.type( 'Built in <1901>.' );
			await page.keyboard.press( 'Enter' );
			await page.keyboard.type( 'Closed' );
			load();

			await expect( page.locator( CANVAS ) ).toHaveCount( 0 );
			await expect( getTitle( page ) ).toHaveText( 'Bridge' );
			const paragraphs = getEditor( page )
				.frameLocator( 'iframe[name="editor-canvas"]' )
				.getByRole( 'document', { name: 'Block: Paragraph' } );
			await expect( paragraphs ).toHaveText( [
				'Built in <1901>.',
				'Closed',
			] );
			await page.keyboard.type( ' since' );
			await expect( paragraphs.last() ).toHaveText( 'Closed since' );
			await expect( page ).toHaveURL( /post-new\.php/ );
			expect( await isSameDocument( page ) ).toBe( true );
		} );

		test( 'waits for the end of a character that takes several keys', async ( {
			context,
			page,
		} ) => {
			let load;
			const wait = new Promise( ( resolve ) => ( load = resolve ) );
			await page.route( /wp_admin_app_editor/, async ( route ) => {
				await wait;
				await route.continue();
			} );
			await page
				.locator( '#wp-admin-app' )
				.getByRole( 'link', { name: 'Add Post' } )
				.click();
			const title = page
				.frameLocator( CANVAS )
				.getByRole( 'textbox', { name: 'Add title' } );
			await expect( title ).toBeFocused();
			const input = await context.newCDPSession( page );
			await input.send( 'Input.imeSetComposition', {
				text: 'にほん',
				selectionStart: 3,
				selectionEnd: 3,
			} );
			const isReady = page.evaluate(
				() =>
					new Promise( ( resolve ) =>
						window.addEventListener( 'message', ( { data } ) => {
							if ( data?.wpAdminAppEditor === 'ready' ) {
								setTimeout( resolve, 300 );
							}
						} )
					)
			);
			load();
			await isReady;
			await expect( title ).toHaveText( 'にほん' );
			await input.send( 'Input.insertText', { text: '日本' } );

			await expect( page.locator( CANVAS ) ).toHaveCount( 0 );
			await page.keyboard.type( ' 1901' );
			await expect( getTitle( page ) ).toHaveText( '日本 1901' );
		} );

		test( 'keeps a new post when the editor does not load', async ( {
			page,
		} ) => {
			let isBroken = true;
			await page.route( /wp_admin_app_editor/, ( route ) =>
				isBroken
					? route.fulfill( { status: 500, body: '' } )
					: route.continue()
			);
			await page
				.locator( '#wp-admin-app' )
				.getByRole( 'link', { name: 'Add Post' } )
				.click();
			await expect(
				page
					.frameLocator( CANVAS )
					.getByRole( 'textbox', { name: 'Add title' } )
			).toBeFocused();
			await page.keyboard.type( 'Bridge' );
			await expect( page.getByRole( 'status' ) ).toContainText(
				'Your text is still here.'
			);
			isBroken = false;
			await page.getByRole( 'button', { name: 'Try again' } ).click();
			await page.keyboard.type( ' two' );

			await expect( page.locator( CANVAS ) ).toHaveCount( 0 );
			await expect( getTitle( page ) ).toHaveText( 'Bridge two' );
			expect( await isSameDocument( page ) ).toBe( true );
		} );

		test( 'only offers patterns to someone who has not started yet', async ( {
			admin,
			muPlugin,
			page,
		} ) => {
			await addPagePlugin(
				page,
				muPlugin,
				'app_editor_patterns',
				`add_action( 'init', function () {
					register_block_pattern( 'test/about', array( 'title' => 'About us', 'blockTypes' => array( 'core/post-content' ), 'postTypes' => array( 'page' ), 'content' => '<!-- wp:paragraph --><p>About us</p><!-- /wp:paragraph -->' ) );
				} );`
			);
			await admin.visitAdminPage( 'edit.php', 'post_type=page' );
			const addPage = page
				.locator( '#wp-admin-app' )
				.getByRole( 'link', { name: 'Add Page' } );
			const dialog = getEditor( page ).getByRole( 'dialog', {
				name: 'Choose a pattern',
			} );

			await addPage.click();
			await expect( page.locator( CANVAS ) ).toHaveCount( 1 );
			await expect( dialog ).toBeVisible();
			await expect( dialog ).toBeFocused();
			await page.goBack();
			await expect( page.locator( '.admin-app-editor' ) ).toHaveCount(
				0
			);

			await addPage.click();
			await expect( page.locator( CANVAS ) ).toHaveCount( 1 );
			await page.keyboard.type( 'About the river and the town', {
				delay: 50,
			} );
			await expect( page.locator( CANVAS ) ).toHaveCount( 0 );
			await expect( getTitle( page ) ).toHaveText(
				'About the river and the town'
			);
			await expect( dialog ).toBeHidden();
		} );

		test( 'starts a new post in the title', async ( { page } ) => {
			await page
				.locator( '#wp-admin-app' )
				.getByRole( 'link', { name: 'Add Post' } )
				.click();
			await expect( page.locator( CANVAS ) ).toHaveCount( 1 );
			// Some of it in the picture, and some in the editor.
			await page.keyboard.type( 'A very long title for a bridge', {
				delay: 80,
			} );
			await expect( page.locator( CANVAS ) ).toHaveCount( 0 );
			await expect( getTitle( page ) ).toHaveText(
				'A very long title for a bridge'
			);
		} );

		test( 'goes back', async ( { page } ) => {
			const load = await openWithoutEditor( page );
			await expect( page.locator( CANVAS ) ).toHaveCount( 1 );
			await page.goBack();
			await expect( page.locator( '.admin-app-editor' ) ).toHaveCount(
				0
			);
			await expect( getRow( page, post.title.raw ) ).toBeFocused();
			load();
			expect( await isSameDocument( page ) ).toBe( true );
		} );

		test( 'shows another post between the toolbars of the editor', async ( {
			page,
			requestUtils,
		} ) => {
			const other = await requestUtils.createPost( {
				title: 'Lake',
				content:
					'<!-- wp:paragraph --><p>It is still.</p><!-- /wp:paragraph -->',
				status: 'publish',
			} );
			await getRow( page, post.title.raw ).click();
			await expect( getTitle( page ) ).toBeVisible();
			const first = page.frameLocator(
				'.admin-app-editor[inert] .admin-app-editor__frame'
			);

			let load;
			const wait = new Promise( ( resolve ) => ( load = resolve ) );
			await page.route( /wp_admin_app_editor/, async ( route ) => {
				await wait;
				await route.continue();
			} );
			await getEditor( page )
				.getByRole( 'button', { name: post.title.raw } )
				.click();
			await getEditor( page ).getByRole( 'combobox' ).fill( 'Lake' );
			await getEditor( page )
				.getByRole( 'option', { name: 'Lake' } )
				.click();

			await expect(
				page.frameLocator( CANVAS ).getByText( 'It is still.' )
			).toBeVisible();
			await expect( page ).toHaveURL(
				new RegExp( `post=${ other.id }&action=edit$` )
			);
			// Only what belongs to every post is left of the one before.
			await expect(
				first.getByRole( 'button', {
					name: 'Undo',
					includeHidden: true,
				} )
			).toBeVisible();
			await expect(
				first.locator( '.editor-document-bar' )
			).toBeHidden();
			load();

			await expect( getTitle( page ) ).toHaveText( 'Lake' );
			await expect( page.locator( '.admin-app-editor' ) ).toHaveCount(
				1
			);
			expect( await isSameDocument( page ) ).toBe( true );
			await page.goBack();
			await expect( getTitle( page ) ).toHaveText( post.title.raw );
			await page.goBack();
			await expect( getRow( page, post.title.raw ) ).toBeFocused();
			expect( await isSameDocument( page ) ).toBe( true );
		} );

		test( 'loads the page when the frame has no editor', async ( {
			page,
		} ) => {
			const load = await openWithoutEditor( page, {
				status: 500,
				body: '',
			} );
			await expect( page.locator( CANVAS ) ).toHaveCount( 1 );
			load();
			await expect(
				page
					.frameLocator( 'iframe[name="editor-canvas"]' )
					.getByRole( 'textbox', { name: 'Add title' } )
			).toHaveText( post.title.raw );
			expect( await isSameDocument( page ) ).toBe( false );
		} );

		test( 'shows the post in the size of the desktop after a preview for phones', async ( {
			page,
		} ) => {
			const getWidth = async () =>
				( await page.locator( CANVAS ).boundingBox() ).width;
			await getRow( page, post.title.raw ).click();
			await expect( getTitle( page ) ).toBeVisible();
			const { width } = await getEditor( page )
				.locator( 'iframe[name="editor-canvas"]' )
				.boundingBox();
			await getEditor( page )
				.getByRole( 'button', { name: 'View', exact: true } )
				.click();
			await getEditor( page )
				.getByRole( 'menuitemradio', { name: 'Mobile' } )
				.click();
			await page.goBack();
			await expect( page.locator( '.admin-app-editor' ) ).toHaveCount(
				0
			);

			const load = await openWithoutEditor( page );
			await expect( page.locator( CANVAS ) ).toHaveCount( 1 );
			expect( await getWidth() ).toBe( width );
			load();
		} );

		test( 'loads the page when a script of the editor is broken', async ( {
			page,
		} ) => {
			await page.route( /dist\/edit-post\S*\.js/, ( route ) =>
				route.abort()
			);
			await getRow( page, post.title.raw ).click();
			await expect
				.poll( () => isSameDocument( page ).catch( () => true ) )
				.toBe( false );
			await expect( page ).toHaveURL( /action=edit$/ );
		} );

		test( 'waits for the editor when the server cannot show the post', async ( {
			page,
		} ) => {
			// What the server sends then.
			await page.route( /action=canvas/, ( route ) =>
				route.fulfill( {
					contentType: 'text/html',
					body: '<!DOCTYPE html><title></title>',
				} )
			);
			const load = await openWithoutEditor( page );
			await expect(
				page.locator( '.admin-app__progress' )
			).toBeVisible();
			await expect(
				page.locator( '.admin-app-editor.is-open' )
			).toHaveCount( 0 );
			load();
			await expect( getTitle( page ) ).toHaveText( post.title.raw );
		} );
	} );
} );
