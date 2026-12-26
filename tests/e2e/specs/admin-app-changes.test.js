/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { markPage, waitForApp } from '../utils/admin-app';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const row = ( page, text ) =>
	getApp( page ).getByRole( 'row' ).filter( { hasText: text } );

const tab = ( page, name ) =>
	getApp( page )
		.getByRole( 'navigation' )
		.getByRole( 'link', { name, exact: true } );

/** The button that has the focus after a change, so that people who use the keyboard can go on. */
const actionsButton = ( page, text ) =>
	row( page, text ).getByRole( 'button', { name: 'Actions', exact: true } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const runAction = async ( page, text, name ) => {
	await row( page, text ).hover();
	await actionsButton( page, text ).click();
	await page
		.getByRole( 'menuitem', { name: new RegExp( `^${ name }…?$` ) } )
		.click();
};

/** Uses the dialog that shows when nobody is logged in anymore. */
const logInAgain = async ( page, { username, password } ) => {
	const login = page.frameLocator( '#wp-auth-check-frame' );
	await login.getByLabel( 'Username or Email Address' ).fill( username );
	await login.getByLabel( 'Password', { exact: true } ).fill( password );
	await login.getByRole( 'button', { name: 'Log In' } ).click();
	await expect( page.locator( '#wp-auth-check-frame' ) ).toHaveCount( 0 );
};

/** Moves a post to the Trash. There is no question, because "Undo" takes it back. */
const trashPost = ( page, title ) => runAction( page, title, 'Move to trash' );

const isFunction = ( request ) =>
	'x-wp-admin-app-function' in request.headers();

const isCommentAction = ( request ) =>
	/\/comment\.php\?|doaction=undo/.test( request.url() );

const isPostUndo = ( request ) => /action=untrash/.test( request.url() );

/**
 * Lets some requests wait, to see what the screen shows until the answer is there.
 *
 * @param {Object}   page    The page.
 * @param {Function} isMatch Whether a request has to wait.
 * @return {Promise<Function>} Sends them.
 */
async function holdRequests( page, isMatch ) {
	let release;
	const released = new Promise( ( resolve ) => ( release = resolve ) );
	await page.route( '**/wp-admin/**', async ( route ) => {
		if ( isMatch( route.request() ) ) {
			await released;
		}
		await route.continue();
	} );
	return release;
}

/**
 * Remembers what React drew. An element has new props when its component renders again.
 *
 * @param {Object} page The page.
 * @return {Promise<Function>} Returns the text of the rows that it drew again since then.
 */
async function watchRows( page ) {
	const getProps = ( isFirst ) => {
		const key = ( element ) =>
			Object.keys( element ).find( ( name ) =>
				name.startsWith( '__reactProps$' )
			);
		const rows = Array.from(
			document.querySelectorAll( '#wp-admin-app tbody tr' )
		);
		if ( isFirst ) {
			window.e2eProps = new Map(
				rows.map( ( element ) => [
					element,
					element[ key( element ) ],
				] )
			);
			return rows.length;
		}
		return rows
			.filter(
				( element ) =>
					window.e2eProps.get( element ) !== element[ key( element ) ]
			)
			.map( ( { textContent } ) => textContent );
	};
	expect( await page.evaluate( getProps, true ) ).toBeGreaterThan( 1 );
	return () => page.evaluate( getProps, false );
}

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Changes in the lists of the admin app', () => {
	/**
	 * Creates posts, and opens the list with only these.
	 *
	 * @param {Object}   fixtures The fixtures.
	 * @param {string[]} statuses The status of each post.
	 * @return {Promise<Object[]>} The posts, with their `title`.
	 */
	const openPosts = async ( { admin, postFactory }, statuses ) => {
		const name = `Change ${ randomUUID() }`;
		const posts = [];
		for ( const status of statuses ) {
			const title = `${ name } ${ posts.length }`;
			posts.push( {
				...( await postFactory.create( { title, status } ) ),
				title,
			} );
		}
		await admin.visitAdminPage(
			'edit.php',
			new URLSearchParams( { posts_list: 'app', s: name } ).toString()
		);
		return posts;
	};

	const getPost = ( requestUtils, { id } ) =>
		requestUtils.rest( {
			path: `/wp/v2/posts/${ id }`,
			params: { context: 'edit' },
		} );

	/** Creates a post with a comment that waits for approval, and opens its comments. */
	const openComment = async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'With a comment' ),
			status: 'publish',
		} );
		const text = `Comment ${ randomUUID() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/comments',
			data: {
				post: post.id,
				content: text,
				status: 'hold',
				author_name: 'Reader',
				author_email: 'reader@example.org',
			},
		} );
		await admin.visitAdminPage( 'edit-comments.php', `p=${ post.id }` );
		await expect( row( page, text ) ).toContainText( 'Pending' );
		return text;
	};

	test( 'moves posts to the Trash at once, and takes it back', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const [ first, second, third ] = await openPosts(
			{ admin, postFactory },
			[ 'publish', 'draft', 'draft' ]
		);
		const getTrash = async () =>
			Number(
				await getApp( page )
					.getByRole( 'link', { name: /^Trash \d+$/ } )
					.textContent()
					.then( ( text ) => text.replace( /\D/g, '' ) )
					.catch( () => 0 )
			);

		// The first one makes sure that there is a tab for the Trash.
		await trashPost( page, second.title );
		await expect( snackbar( page, 'moved to the trash' ) ).toBeVisible();
		const trashed = await getTrash();

		const release = await holdRequests( page, isFunction );
		await trashPost( page, first.title );
		await expect( row( page, first.title ) ).toHaveCount( 0 );
		await expect( tab( page, `Trash ${ trashed + 1 }` ) ).toBeVisible();
		await expect( actionsButton( page, third.title ) ).toBeFocused();
		release();

		const message = snackbar( page, first.title );
		const undoButton = message.getByRole( 'button', { name: 'Undo' } );
		await expect( undoButton ).toBeVisible();
		const releaseUndo = await holdRequests( page, isPostUndo );
		await undoButton.click();
		await expect( row( page, first.title ) ).toBeVisible();
		await expect( actionsButton( page, first.title ) ).toBeFocused();
		releaseUndo();
		await expect(
			snackbar( page, '1 post restored from the Trash.' )
		).toBeVisible();
		await expect( tab( page, `Trash ${ trashed }` ) ).toBeVisible();
		// With the status that it had.
		expect( ( await getPost( requestUtils, first ) ).status ).toBe(
			'publish'
		);
	} );

	test( 'shows the same message when the editor moves a post to the trash', async ( {
		admin,
		editor,
		page,
		postFactory,
	} ) => {
		const [ post ] = await openPosts( { admin, postFactory }, [ 'draft' ] );
		await admin.visitAdminPage(
			'post.php',
			`post=${ post.id }&action=edit`
		);
		await editor.setPreferences( 'core/edit-post', {
			welcomeGuide: false,
		} );
		await editor.openDocumentSettingsSidebar();
		await page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'button', { name: 'Actions' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Trash' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Trash' } )
			.click();
		await page.waitForURL( /edit\.php/ );
		const message = snackbar( page, '1 post moved to the Trash.' );
		await expect( message ).toBeVisible();
		await expect( getApp( page ).locator( '#message' ) ).toHaveCount( 0 );
		await message.getByRole( 'button', { name: 'Undo' } ).click();
		await expect(
			snackbar( page, '1 post restored from the Trash.' )
		).toBeVisible();
	} );

	test( 'draws only the row that changes', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const [ first, second ] = await openPosts( { admin, postFactory }, [
			'draft',
			'draft',
			'draft',
		] );
		await expect( row( page, first.title ) ).toBeVisible();
		let getRows = await watchRows( page );
		await row( page, first.title ).getByRole( 'checkbox' ).click();
		await expect(
			row( page, first.title ).getByRole( 'checkbox' )
		).toBeChecked();
		expect( await getRows() ).toEqual( [
			expect.stringContaining( first.title ),
		] );

		await row( page, first.title ).getByRole( 'checkbox' ).click();
		const release = await holdRequests( page, isFunction );
		getRows = await watchRows( page );
		await runAction( page, second.title, 'Rename' );
		await page
			.getByRole( 'dialog' )
			.getByRole( 'textbox' )
			.fill( `${ second.title } new` );
		await page.keyboard.press( 'Enter' );
		await expect( row( page, `${ second.title } new` ) ).toBeVisible();
		expect( await getRows() ).toEqual( [
			expect.stringContaining( `${ second.title } new` ),
		] );
		release();

		// A list that is made from the classic table.
		const fixtures = { admin, page, postFactory, requestUtils };
		await openComment( fixtures );
		const text = await openComment( fixtures );
		await admin.visitAdminPage( 'edit-comments.php' );
		await expect( row( page, text ) ).toBeVisible();
		getRows = await watchRows( page );
		await row( page, text ).getByRole( 'checkbox' ).click();
		await expect( row( page, text ).getByRole( 'checkbox' ) ).toBeChecked();
		expect( await getRows() ).toEqual( [
			expect.stringContaining( text ),
		] );
		await row( page, text ).getByRole( 'checkbox' ).click();
		const releaseComment = await holdRequests( page, isCommentAction );
		getRows = await watchRows( page );
		await runAction( page, text, 'Approve' );
		await expect( row( page, text ) ).toContainText( 'Approved' );
		expect( await getRows() ).toEqual( [
			expect.stringContaining( text ),
		] );
		releaseComment();
		await expect( snackbar( page, 'comment approved' ) ).toBeVisible();
	} );

	test( 'takes a change back when it does not work', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const [ post, gone ] = await openPosts( { admin, postFactory }, [
			'publish',
			'publish',
		] );

		await page.context().setOffline( true );
		await trashPost( page, post.title );
		await expect(
			snackbar( page, 'The server could not be reached.' )
		).toBeVisible();
		await expect( row( page, post.title ) ).toBeVisible();
		await page.context().setOffline( false );

		// Someone deleted it in another tab.
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/posts/${ gone.id }`,
			params: { force: true },
		} );
		await trashPost( page, gone.title );
		await expect(
			snackbar( page, 'you are not allowed to do that' )
		).toBeVisible();
		await expect( row( page, gone.title ) ).toHaveCount( 0 );
		await expect( row( page, post.title ) ).toBeVisible();
	} );

	test( 'works again after the page was out of date', async ( {
		admin,
		page,
		postFactory,
		muPlugin,
		requestUtils,
	} ) => {
		const [ post ] = await openPosts( { admin, postFactory }, [
			'publish',
		] );
		// Another length of the periods makes all nonces from before invalid.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_nonces',
			`add_filter( 'nonce_life', fn() => 5 * DAY_IN_SECONDS );`
		);
		await trashPost( page, post.title );
		await expect( snackbar( page, 'moved to the trash' ) ).toBeVisible();
		await expect( row( page, post.title ) ).toHaveCount( 0 );
	} );

	test( 'stay when there is no connection to open another screen', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-general.php' );
		await waitForApp( page );
		const field = page.getByRole( 'textbox', { name: 'Tagline' } );
		await field.fill( 'Not saved yet' );
		const link = page.locator( '#adminmenu a[href="options-media.php"]' );
		await page.context().setOffline( true );
		await link.click();
		await expect(
			snackbar( page, 'The server could not be reached.' )
		).toBeVisible();
		await expect( field ).toHaveValue( 'Not saved yet' );
		await expect(
			page.locator( '#adminmenu a[aria-current="page"]' )
		).toHaveText( 'General' );
		await page.context().setOffline( false );

		page.on( 'dialog', ( dialog ) => dialog.accept() );
		await link.click();
		await expect(
			getApp( page ).getByRole( 'heading', { level: 1 } )
		).toHaveText( 'Media' );
	} );

	test( 'keeps a quick edit when nobody is logged in anymore', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const [ post ] = await openPosts( { admin, postFactory }, [ 'draft' ] );
		await row( page, post.title ).hover();
		await row( page, post.title )
			.getByRole( 'button', { name: 'Quick edit' } )
			.click();
		const dialog = page
			.getByRole( 'dialog' )
			.filter( { has: page.getByRole( 'textbox', { name: 'Title' } ) } );
		const title = `${ post.title } renamed`;
		await dialog.getByRole( 'textbox', { name: 'Title' } ).fill( title );

		await page.context().clearCookies();
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toContainText( 'You are logged out.' );
		await logInAgain( page, requestUtils.user );

		await expect(
			dialog.getByRole( 'textbox', { name: 'Title' } )
		).toHaveValue( title );
		// The nonce of the page is from the session before.
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( snackbar( page, '1 item updated.' ) ).toBeVisible();
		expect( ( await getPost( requestUtils, post ) ).title.raw ).toBe(
			title
		);
	} );

	test( 'keeps a form when nobody is logged in anymore', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage( 'options-general.php' );
		await waitForApp( page );
		const tagline = page.getByRole( 'textbox', { name: 'Tagline' } );
		const before = await tagline.inputValue();
		const text = `Tagline ${ randomUUID() }`;
		await tagline.fill( text );
		const save = getApp( page ).getByRole( 'button', { name: 'Save' } );
		await page.context().clearCookies();
		await save.click();
		await expect( snackbar( page, 'You are logged out.' ) ).toBeVisible();
		await logInAgain( page, requestUtils.user );
		await expect( tagline ).toHaveValue( text );
		await expect( save ).toBeFocused();

		await save.click();
		// The button says it, so there is no message.
		await expect( page.locator( '#a11y-speak-polite' ) ).toContainText( 'Settings saved.' );
		await page.reload();
		await expect( tagline ).toHaveValue( text );
		await tagline.fill( before );
		await save.click();
		await expect( page.locator( '#a11y-speak-polite' ) ).toContainText( 'Settings saved.' );
	} );

	test( 'keeps a form that needs a page load when nobody is logged in anymore', async ( {
		admin,
		page,
		requestUtils,
		muPlugin,
	} ) => {
		// The app can not run a file with a timer again.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_form_with_page_load',
			`
			add_action( 'init', function () {
				if ( isset( $_GET['e2e-timer'] ) ) {
					header( 'Content-Type: text/javascript' );
					exit( 'setInterval( () => {}, 1000 ); jQuery( document ).on( "submit", "form", () => { sessionStorage.submits = 1 + Number( sessionStorage.submits || 0 ); } );' );
				}
			} );
			add_action( 'admin_enqueue_scripts', function ( $file ) {
				if ( 'options-general.php' === $file ) {
					wp_enqueue_script( 'e2e-timer', home_url( '/?e2e-timer=1' ), array( 'jquery' ), '1', true );
				}
			} );`
		);
		await admin.visitAdminPage( 'options-general.php' );
		await waitForApp( page );
		const tagline = page.getByRole( 'textbox', { name: 'Tagline' } );
		const before = await tagline.inputValue();
		const text = `Tagline ${ randomUUID() }`;
		await tagline.fill( text );
		const save = getApp( page ).getByRole( 'button', { name: 'Save' } );
		// The plugin of this test has a cookie too.
		await page.context().clearCookies( { name: /^wordpress_/ } );
		await save.click();
		await expect( snackbar( page, 'You are logged out.' ) ).toBeVisible();
		await logInAgain( page, requestUtils.user );
		await expect( tagline ).toHaveValue( text );

		const saveWithPageLoad = async () => {
			const load = page.waitForEvent( 'load' );
			await save.click();
			await load;
			await waitForApp( page );
		};
		await saveWithPageLoad();
		await expect( tagline ).toHaveValue( text );
		await page.reload();
		await waitForApp( page );
		await expect( tagline ).toHaveValue( text );

		// Without a new login, the scripts see the form once.
		const getSubmits = () =>
			page.evaluate( () => Number( window.sessionStorage.submits ) );
		const submits = await getSubmits();
		await tagline.fill( before );
		await saveWithPageLoad();
		expect( await getSubmits() ).toBe( submits + 1 );
		await expect( tagline ).toHaveValue( before );
	} );

	test( 'shows a quick edit at once, and keeps it when it does not work', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const [ post ] = await openPosts( { admin, postFactory }, [ 'draft' ] );
		await row( page, post.title ).hover();
		await row( page, post.title )
			.getByRole( 'button', { name: 'Quick edit' } )
			.click();
		const dialog = page.getByRole( 'dialog' );
		const title = `${ post.title } renamed`;
		await dialog.getByRole( 'textbox', { name: 'Title' } ).fill( title );

		await page.context().setOffline( true );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toContainText(
			'The server could not be reached.'
		);
		await expect(
			dialog.getByRole( 'textbox', { name: 'Title' } )
		).toHaveValue( title );
		await page.context().setOffline( false );

		const release = await holdRequests( page, isFunction );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toBeHidden();
		await expect(
			getApp( page ).getByRole( 'link', { name: title } )
		).toBeVisible();
		await expect( actionsButton( page, title ) ).toBeFocused();
		release();
		await expect( snackbar( page, '1 item updated.' ) ).toBeVisible();
		expect( ( await getPost( requestUtils, post ) ).title.raw ).toBe(
			title
		);
	} );

	test( 'saves the other fields of a quick edit', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const [ post ] = await openPosts( { admin, postFactory }, [ 'draft' ] );
		const category = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/categories',
			data: { name: `Drinks ${ randomUUID() }` },
		} );
		await page.reload();
		await row( page, post.title ).hover();
		await row( page, post.title )
			.getByRole( 'button', { name: 'Quick edit' } )
			.click();
		const dialog = page.getByRole( 'dialog', { name: 'Quick edit' } );
		const slug = `drinks-${ randomUUID() }`;
		await dialog.getByRole( 'textbox', { name: 'Slug' } ).fill( slug );
		await dialog
			.getByRole( 'combobox', { name: 'Status' } )
			.selectOption( 'publish' );
		await dialog
			.getByRole( 'combobox', { name: 'Comments' } )
			.selectOption( 'closed' );
		const categories = dialog.getByRole( 'combobox', {
			name: 'Categories',
		} );
		await categories.fill( category.name );
		await dialog.getByRole( 'option', { name: category.name } ).click();
		// It only closes the suggestions.
		await categories.press( 'Escape' );
		await expect(
			dialog.getByRole( 'option', { name: category.name } )
		).toHaveCount( 0 );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( dialog ).toBeHidden();
		await expect( snackbar( page, '1 item updated.' ) ).toBeVisible();
		await expect( row( page, post.title ) ).toContainText( 'Published' );
		await expect( row( page, post.title ) ).toContainText( category.name );

		const saved = await getPost( requestUtils, post );
		expect( saved ).toMatchObject( {
			slug,
			status: 'publish',
			comment_status: 'closed',
		} );
		expect( saved.categories ).toContain( category.id );

		// Screen readers can also use the fields of a second dialog.
		await row( page, post.title ).hover();
		await row( page, post.title )
			.getByRole( 'button', { name: 'Quick edit' } )
			.click();
		const status = dialog.getByRole( 'combobox', { name: 'Status' } );
		await expect( status ).toHaveValue( 'publish' );
		// Its action keeps the status for the way back.
		await expect( status ).not.toContainText( 'Trash' );
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/categories/${ category.id }`,
			params: { force: true },
		} );
	} );

	test( 'changes the categories and tags of several posts', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
		muPlugin,
	} ) => {
		// With only a few terms in each answer, as on a site with thousands of them, the others need a search.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_many_terms',
			`foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
				add_filter( "rest_{$taxonomy}_query", fn( $args ) => array( 'number' => 1 ) + $args );
			}`
		);
		const [ food, sweets, drinks ] = await Promise.all(
			[ 'Food', 'Sweets', 'Drinks' ].map( ( name ) =>
				requestUtils.rest( {
					method: 'POST',
					path: '/wp/v2/categories',
					data: { name: `${ name } ${ randomUUID() }` },
				} )
			)
		);
		const posts = await openPosts( { admin, postFactory }, [
			'draft',
			'draft',
		] );
		const categories = [ [ food.id, sweets.id ], [ food.id ] ];
		for ( const [ index, { id } ] of posts.entries() ) {
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/posts/${ id }`,
				data: { categories: categories[ index ] },
			} );
		}
		await page.reload();
		await getApp( page )
			.getByRole( 'checkbox', { name: 'Select all' } )
			.first()
			.click();
		await getApp( page )
			.getByRole( 'button', { name: 'Bulk edit' } )
			.click();
		const dialog = page.getByRole( 'dialog', { name: 'Edit 2 items' } );
		const terms = ( name ) =>
			dialog.getByRole( 'combobox', { name, exact: true } );
		await expect( dialog ).toContainText( food.name );
		await expect(
			dialog.getByText( `On some of the items: ${ sweets.name }.` )
		).toBeVisible();
		await dialog.getByRole( 'button', { name: 'Remove item' } ).click();
		await terms( 'Categories' ).fill( drinks.name.slice( 0, -4 ) );
		await dialog.getByRole( 'option', { name: drinks.name } ).click();

		const tag = `Tea ${ randomUUID() }`;
		await expect(
			dialog.getByText( 'The items keep the ones that they have.' )
		).toBeVisible();
		await terms( 'Tags to add' ).fill( tag );
		await page.keyboard.press( 'Enter' );
		await expect( dialog ).toContainText( tag );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( snackbar( page, '2 items updated.' ) ).toBeVisible();

		for ( const { title } of posts ) {
			await expect( row( page, title ) ).toContainText( drinks.name );
			await expect( row( page, title ) ).toContainText( tag );
			await expect( row( page, title ) ).not.toContainText( food.name );
		}
		await expect( row( page, posts[ 0 ].title ) ).toContainText(
			sweets.name
		);

		// The form for one post has all of its terms. Single posts have no actions while several are selected.
		await page.keyboard.press( 'Escape' );
		await row( page, posts[ 0 ].title ).hover();
		await row( page, posts[ 0 ].title )
			.getByRole( 'button', { name: 'Quick edit' } )
			.click();
		const quickEdit = page.getByRole( 'dialog', { name: 'Quick edit' } );
		await expect( quickEdit ).toContainText( sweets.name );
		await quickEdit
			.locator( '.components-form-token-field' )
			.filter( { hasText: tag } )
			.getByRole( 'button', { name: 'Remove item' } )
			.click();
		await quickEdit
			.getByRole( 'combobox', { name: 'Tags', exact: true } )
			.fill( 'Milk' );
		await page.keyboard.press( 'Enter' );
		await quickEdit.getByRole( 'button', { name: 'Save' } ).click();
		await expect( row( page, posts[ 0 ].title ) ).toContainText( 'Milk' );
		await expect( row( page, posts[ 0 ].title ) ).not.toContainText( tag );
		await expect( row( page, posts[ 1 ].title ) ).toContainText( tag );

		for ( const { id } of [ food, sweets, drinks ] ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/categories/${ id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'restores posts from the Trash, and deletes them', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const posts = await openPosts( { admin, postFactory }, [
			'draft',
			'draft',
			'draft',
		] );
		await getApp( page )
			.getByRole( 'checkbox', { name: 'Select all' } )
			.first()
			.click();
		await getApp( page )
			.getByRole( 'button', { name: 'Move to trash', exact: true } )
			.click();
		await expect(
			snackbar( page, '3 items moved to the trash.' )
		).toBeVisible();
		await expect( row( page, posts[ 0 ].title ) ).toHaveCount( 0 );

		await getApp( page )
			.getByRole( 'link', { name: /^Trash \d+$/ } )
			.click();
		const [ restored, deleted, other ] = posts;
		await runAction( page, restored.title, 'Restore' );
		await expect( row( page, restored.title ) ).toHaveCount( 0 );
		await expect( snackbar( page, 'has been restored' ) ).toBeVisible();
		expect( ( await getPost( requestUtils, restored ) ).status ).toBe(
			'draft'
		);

		await runAction( page, deleted.title, 'Delete permanently' );
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Delete permanently' } )
			.click();
		await expect( row( page, deleted.title ) ).toHaveCount( 0 );
		await expect( snackbar( page, 'permanently deleted' ) ).toBeVisible();
		await expect( getPost( requestUtils, deleted ) ).rejects.toMatchObject(
			{
				code: 'rest_post_invalid_id',
			}
		);
		await expect( row( page, other.title ) ).toBeVisible();
	} );

	test( 'changes the name, the order and the use of a page', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const title = `Page ${ randomUUID() }`;
		const { id } = await postFactory.createPage( {
			title,
			status: 'publish',
		} );
		await admin.visitAdminPage(
			'edit.php',
			new URLSearchParams( {
				post_type: 'page',
				posts_list: 'app',
				s: title,
			} ).toString()
		);
		const dialog = page.getByRole( 'dialog' );

		await runAction( page, title, 'Rename' );
		await dialog
			.getByRole( 'textbox', { name: 'Name' } )
			.fill( `${ title } new` );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( row( page, `${ title } new` ) ).toBeVisible();
		await expect( snackbar( page, 'Name updated' ) ).toBeVisible();

		await runAction( page, title, 'Order' );
		await dialog.getByRole( 'spinbutton', { name: 'Order' } ).fill( '7' );
		await dialog.getByRole( 'button', { name: 'Save' } ).click();
		await expect( snackbar( page, 'Order updated.' ) ).toBeVisible();

		await runAction( page, title, 'Set as homepage' );
		await dialog.getByRole( 'button', { name: 'Set homepage' } ).click();
		await expect( snackbar( page, 'Homepage updated.' ) ).toBeVisible();

		const settings = await requestUtils.rest( { path: '/wp/v2/settings' } );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/settings',
			data: { show_on_front: 'posts', page_on_front: 0 },
		} );
		expect( settings ).toMatchObject( {
			show_on_front: 'page',
			page_on_front: id,
		} );
		const saved = await requestUtils.rest( {
			path: `/wp/v2/pages/${ id }`,
			params: { context: 'edit' },
		} );
		expect( saved.title.raw ).toBe( `${ title } new` );
		expect( saved.menu_order ).toBe( 7 );
	} );

	test( 'keeps a change when someone leaves before the answer', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const [ post, other ] = await openPosts( { admin, postFactory }, [
			'publish',
			'publish',
		] );
		await markPage( page );
		const release = await holdRequests( page, isFunction );
		await trashPost( page, post.title );
		await expect( row( page, post.title ) ).toHaveCount( 0 );
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Users', exact: true } )
			.click();
		release();
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Users', level: 1 } )
		).toBeVisible();
		const message = snackbar( page, post.title );
		await expect( message ).toBeVisible();

		await page.goBack();
		await expect( row( page, other.title ) ).toBeVisible();
		await expect( row( page, post.title ) ).toHaveCount( 0 );
		await page.goForward();

		// The way back works from another screen, too, and stays there.
		await message.getByRole( 'button', { name: 'Undo' } ).click();
		await expect(
			snackbar( page, '1 post restored from the Trash.' )
		).toBeVisible();
		await expect(
			getApp( page ).getByRole( 'heading', { name: 'Users', level: 1 } )
		).toBeVisible();
		expect( ( await getPost( requestUtils, post ) ).status ).toBe(
			'publish'
		);
		await page.goBack();
		await expect( row( page, post.title ) ).toBeVisible();
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
	} );

	for ( const [ reason, breakRequests, repairRequests ] of [
		[
			'nobody is logged in anymore',
			( page ) => page.context().clearCookies( { name: /^wordpress_/ } ),
			async ( page, user ) => {
				await logInAgain( page, user );
				// The row that had the focus is gone.
				await expect( page.locator( '#wpbody-content' ) ).toBeFocused();
			},
		],
		[
			'the server can not be reached',
			( page ) => page.context().setOffline( true ),
			( page ) => page.context().setOffline( false ),
		],
	] ) {
		test( `still offers to undo when ${ reason }`, async ( {
			admin,
			page,
			postFactory,
			requestUtils,
		} ) => {
			const [ post ] = await openPosts( { admin, postFactory }, [
				'publish',
				'draft',
			] );
			await trashPost( page, post.title );
			const message = snackbar( page, post.title );
			const undoButton = message.getByRole( 'button', { name: 'Undo' } );
			await expect( undoButton ).toBeVisible();

			await breakRequests( page );
			await undoButton.click();
			const error = snackbar( page, 'try again.' );
			await expect( error ).toBeVisible();
			await expect( row( page, post.title ) ).toHaveCount( 0 );

			await repairRequests( page, requestUtils.user );
			await undoButton.click();
			await expect(
				snackbar( page, '1 post restored from the Trash.' )
			).toBeVisible();
			// It would be wrong next to that.
			await expect( error ).toHaveCount( 0 );
			await expect( message ).toHaveCount( 0 );
			await expect( row( page, post.title ) ).toBeVisible();
			expect( ( await getPost( requestUtils, post ) ).status ).toBe(
				'publish'
			);
		} );
	}

	test( 'moderates comments at once, and takes it back', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const text = await openComment( {
			admin,
			page,
			postFactory,
			requestUtils,
		} );
		const release = await holdRequests( page, isCommentAction );
		await runAction( page, text, 'Approve' );
		await expect( row( page, text ) ).toContainText( 'Approved' );
		// The server gets this one after the first.
		await runAction( page, text, 'Move to trash' );
		await expect( row( page, text ) ).toHaveCount( 0 );
		release();

		const undoButton = snackbar(
			page,
			'1 comment moved to the Trash.'
		).getByRole( 'button', { name: 'Undo' } );
		await expect( undoButton ).toBeVisible();
		const releaseUndo = await holdRequests( page, isCommentAction );
		await undoButton.click();
		await expect( row( page, text ) ).toContainText( 'Approved' );
		releaseUndo();
		await expect(
			snackbar( page, '1 comment restored from the Trash.' )
		).toBeVisible();

		// The nonce in the link is not valid any more.
		await page.route( '**/comment.php?**', ( route ) =>
			route.continue( {
				url: route
					.request()
					.url()
					.replace( /_wpnonce=\w+/, '_wpnonce=no' ),
			} )
		);
		await runAction( page, text, 'Unapprove' );
		await expect(
			snackbar( page, 'The link you followed has expired.' )
		).toBeVisible();
		await expect( row( page, text ) ).toContainText( 'Approved' );
	} );

	test( 'opens what someone clicks while several changes wait', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const comment = { admin, page, postFactory, requestUtils };
		let text = await openComment( comment );
		const checkPage = await markPage( page );
		let release = await holdRequests( page, isCommentAction );
		await runAction( page, text, 'Approve' );
		await runAction( page, text, 'Move to trash' );
		await getApp( page )
			.getByRole( 'link', { name: /^Trash/ } )
			.click();
		release();
		await expect( page ).toHaveURL( /comment_status=trash/ );
		await expect( row( page, text ) ).toBeVisible();
		await checkPage();

		// A page of the site, which is another document. The server gets both changes before that.
		text = await openComment( comment );
		await waitForApp( page );
		release = await holdRequests( page, isCommentAction );
		await runAction( page, text, 'Approve' );
		await runAction( page, text, 'Move to trash' );
		await page.evaluate( () => {
			const link = document.createElement( 'a' );
			link.href = '/';
			link.textContent = 'To the site';
			link.style = 'position: fixed; bottom: 0; right: 0';
			document.body.append( link );
		} );
		await page.getByRole( 'link', { name: 'To the site' } ).click();
		release();
		await expect( page.locator( 'body.home' ) ).toBeVisible();
		await admin.visitAdminPage(
			'edit-comments.php',
			`comment_status=trash&s=${ encodeURIComponent( text ) }`
		);
		await expect( row( page, text ) ).toBeVisible();
	} );
} );
