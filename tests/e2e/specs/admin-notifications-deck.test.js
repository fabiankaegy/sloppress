/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

test.use( { extraHTTPHeaders: {} } );

/** A kind that only this test has, so what other tests leave behind does not count. */
const PLUGIN = `
add_action( 'wp_loaded', static function () {
	foreach ( array_keys( wp_get_notification_kinds() ) as $name ) {
		if ( ! in_array( $name, array( 'core/comment', 'core/mention' ), true ) ) {
			wp_register_notification_kind( $name, array( 'label' => $name ) );
		}
	}
	wp_register_notification_kind( 'test/key', array( 'label' => 'Key', 'plural' => 'Keys', 'isBroken' => true, 'capability' => 'manage_options', 'count_callback' => static fn( $exclude ) => $exclude ? 0 : (int) get_option( 'e2e_deck_broken' ), 'items_callback' => static fn( $args ) => get_option( 'e2e_deck_broken' ) ? array( 'one' => array(
		'title' => 'The key has expired',
		'line'  => 'Since today',
		'date'  => time() - 60,
		'actions' => array( array( 'label' => 'Renew all keys', 'short' => 'Renew', 'question' => 'Renew it for €10?', 'done' => 'Renewed', 'requests' => array( array( 'path' => '/e2e/v1/key', 'data' => array() ) ) ) ),
	) ) : array() ) );
}, 20 );
add_action( 'rest_api_init', static fn() => register_rest_route( 'e2e/v1', '/key', array(
	'methods' => 'POST',
	'permission_callback' => static fn() => current_user_can( 'manage_options' ),
	'callback' => static function ( $request ) {
		update_option( 'e2e_deck_broken', (int) $request['isBroken'], false );
		return true;
	},
) ) );
`;

const getButton = ( page ) => page.locator( '#wp-admin-notifications-button' );
const getBox = ( page ) =>
	page.getByRole( 'dialog', { name: 'Notifications' } );
const getTitle = ( page ) =>
	getBox( page ).getByRole( 'heading', { level: 3 } );
const getAction = ( page, name ) =>
	getBox( page ).getByRole( 'button', { name, exact: true } );

// Clicks right after one do nothing, so that nobody finishes one that they have not seen.
// eslint-disable-next-line playwright/no-wait-for-timeout -- Nothing on the page says when that is over.
const waitForClicks = ( page ) => page.waitForTimeout( 500 );

test.describe( 'Notifications, one at a time', () => {
	let comments;

	test.beforeEach( async ( { page, muPlugin, requestUtils } ) => {
		await addPagePlugin( page, muPlugin, 'e2e-deck', PLUGIN, {
			isForRequests: true,
		} );
		await requestUtils.deleteAllComments();
		const post = await requestUtils.createPost( {
			title: 'Opening hours',
			status: 'publish',
		} );
		comments = [];
		for ( const [ index, name ] of [ 'Ana', 'Ben', 'Cleo' ].entries() ) {
			comments.push(
				await requestUtils.rest( {
					method: 'POST',
					path: '/wp/v2/comments',
					data: {
						post: post.id,
						author_name: name,
						author_email: `${ name.toLowerCase() }@example.org`,
						content: `A question from ${ name }`,
						status: 'hold',
						date_gmt: `2026-01-0${ index + 1 }T10:00:00`,
					},
				} )
			);
		}
		await requestUtils.rest( {
			method: 'POST',
			path: '/e2e/v1/key',
			data: { isBroken: 1 },
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/notifications/later',
			data: { isLater: false },
		} );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllComments();
		await requestUtils.deleteAllPosts();
	} );

	const getStatus = async ( requestUtils, index ) =>
		(
			await requestUtils.rest( {
				path: `/wp/v2/comments/${ comments[ index ].id }`,
				params: { context: 'edit' },
			} )
		).status;

	test( 'finishes one after another, and takes the last one back', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto( '/wp-admin/tools.php' );
		await expect( getButton( page ) ).toHaveAccessibleName(
			'Notifications, 4 wait for you'
		);
		await getButton( page ).click();
		// What is broken, and then the newest.
		await expect( getTitle( page ) ).toHaveText( 'The key has expired' );
		await expect( getBox( page ) ).toBeFocused();
		await expect(
			getBox( page ).getByRole( 'button', { name: '1 of 4' } )
		).toBeVisible();
		await page.keyboard.press( 'ArrowDown' );
		await expect( getTitle( page ) ).toHaveText( 'Cleo on “Opening hours”' );
		await expect( getBox( page ) ).toContainText( 'A question from Cleo' );

		const place = await getAction( page, 'Approve' ).boundingBox();
		await getAction( page, 'Approve' ).click();
		await expect( getTitle( page ) ).toHaveText( 'Ben on “Opening hours”' );
		// The next one has its button at the same place.
		await expect
			.poll( () => getAction( page, 'Approve' ).boundingBox() )
			.toEqual( place );
		await expect( getButton( page ) ).toHaveAccessibleName(
			'Notifications, 3 wait for you'
		);
		await expect
			.poll( () => getStatus( requestUtils, 2 ) )
			.toBe( 'approved' );

		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( getTitle( page ) ).toHaveText( 'Cleo on “Opening hours”' );
		await expect.poll( () => getStatus( requestUtils, 2 ) ).toBe( 'hold' );
		await expect( getButton( page ) ).toHaveAccessibleName(
			'Notifications, 4 wait for you'
		);
	} );

	test( 'asks before what nobody can undo, and answers a comment', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto( '/wp-admin/tools.php' );
		await getButton( page ).click();
		await getAction( page, 'Renew all keys' ).click();
		await expect(
			getBox( page ).getByText( 'Renew it for €10?' )
		).toBeVisible();
		await expect( getAction( page, 'Cancel' ) ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( getAction( page, 'Renew all keys' ) ).toBeFocused();
		await page.keyboard.press( 'Enter' );
		await getAction( page, 'Renew' ).click();
		await expect( getTitle( page ) ).toHaveText( 'Cleo on “Opening hours”' );

		await getAction( page, 'Reply' ).click();
		await page.keyboard.type( 'We open at ten.' );
		await page.keyboard.press( 'ControlOrMeta+Enter' );
		await expect( getTitle( page ) ).toHaveText( 'Ben on “Opening hours”' );
		await expect
			.poll( () => getStatus( requestUtils, 2 ) )
			.toBe( 'approved' );
		const [ answer ] = await requestUtils.rest( {
			path: '/wp/v2/comments',
			params: { parent: comments[ 2 ].id },
		} );
		expect( answer.content.rendered ).toContain( 'We open at ten.' );
	} );

	test( 'keeps one that did not work, with the reason', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto( '/wp-admin/tools.php' );
		await getButton( page ).click();
		await expect( getTitle( page ) ).toHaveText( 'The key has expired' );
		await page.keyboard.press( 'ArrowDown' );
		await page.route( /comments/, ( route ) =>
			route.request().method() === 'GET'
				? route.continue()
				: route.fulfill( {
						status: 500,
						json: { code: 'e2e', message: 'The database is full.' },
				  } )
		);
		await getAction( page, 'Approve' ).click();
		await expect(
			getBox( page ).getByText( 'The database is full.' ).first()
		).toBeVisible();
		await expect( getTitle( page ) ).toHaveText( 'Cleo on “Opening hours”' );
		await expect( getButton( page ) ).toHaveAccessibleName(
			'Notifications, 4 wait for you'
		);

		await page.unrouteAll();
		await waitForClicks( page );
		await getAction( page, 'Try again' ).click();
		await expect( getTitle( page ) ).toHaveText( 'Ben on “Opening hours”' );
		await expect
			.poll( () => getStatus( requestUtils, 2 ) )
			.toBe( 'approved' );
	} );

	test( 'goes on when someone else was faster', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto( '/wp-admin/tools.php' );
		await getButton( page ).click();
		await expect( getTitle( page ) ).toHaveText( 'The key has expired' );
		await page.keyboard.press( 'ArrowDown' );
		await expect( getTitle( page ) ).toHaveText( 'Cleo on “Opening hours”' );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/comments/${ comments[ 2 ].id }`,
			params: { force: true },
		} );
		await getAction( page, 'Approve' ).click();
		await expect( getTitle( page ) ).toHaveText( 'Ben on “Opening hours”' );
		await expect( getButton( page ) ).toHaveAccessibleName(
			'Notifications, 3 wait for you'
		);
	} );

	test( 'comes back tomorrow, or now', async ( { page } ) => {
		await page.goto( '/wp-admin/tools.php' );
		await getButton( page ).click();
		for ( const number of [ 3, 2, 1 ] ) {
			await getAction( page, 'Tomorrow' ).click();
			await expect( getButton( page ) ).toHaveAccessibleName(
				new RegExp( `, ${ number } waits? for you` )
			);
			await waitForClicks( page );
		}
		const saved = page.waitForResponse( /notifications.*later/ );
		await getAction( page, 'Tomorrow' ).click();
		await expect(
			getBox( page ).getByText( 'Nothing waits for you' ).first()
		).toBeVisible();
		await expect( getButton( page ) ).toHaveAccessibleName(
			'Notifications'
		);

		await expect( getBox( page ) ).toContainText( '4 come back tomorrow' );

		await saved;
		await page.reload();
		await getButton( page ).click();
		await expect( getBox( page ) ).toContainText( '4 come back tomorrow' );
		await getAction( page, 'Show now' ).click();
		await expect( getTitle( page ) ).toHaveText( 'The key has expired' );
		// The button is gone, and the keys still work.
		await expect( getBox( page ) ).toBeFocused();
		await page.keyboard.press( 'j' );
		await expect( getTitle( page ) ).toHaveText( 'Cleo on “Opening hours”' );
		await expect( getButton( page ) ).toHaveAccessibleName(
			'Notifications, 4 wait for you'
		);
	} );

	test( 'has the first one before someone opens it, and otherwise its shape', async ( {
		page,
	} ) => {
		const loaded = page.waitForResponse( /wp\/v2\/notifications\?/ );
		await page.goto( '/wp-admin/tools.php' );
		await loaded;
		await expect( getBox( page ).locator( 'h3' ) ).toHaveCount( 0 );
		await expect(
			page.locator( '#wp-admin-notifications h3' )
		).toHaveText( 'The key has expired' );

		let answer;
		const wait = new Promise( ( resolve ) => ( answer = resolve ) );
		await page.route( /wp\/v2\/notifications\?/, async ( route ) => {
			await wait;
			await route.continue();
		} );
		await page.reload();
		await getButton( page ).click();
		const shape = page.locator( '.wp-admin-notifications__wait' );
		await expect( shape ).toBeVisible();
		const place = await shape.locator( 'i' ).boundingBox();
		answer();
		await expect( getTitle( page ) ).toHaveText( 'The key has expired' );
		// Nothing moves when the card replaces it.
		expect(
			await getBox( page )
				.locator( '.wp-admin-notifications__mark' )
				.boundingBox()
		).toEqual( place );
		await expect( shape ).toHaveCount( 0 );
	} );

	test( 'shows the right numbers after a quick "Undo"', async ( { page } ) => {
		await page.goto( '/wp-admin/edit.php' );
		const getNumbers = () =>
			page.evaluate( () =>
				[
					'.wp-admin-notifications__count',
					'#menu-comments .pending-count',
					'#wp-admin-bar-comments .pending-count',
				]
					.map(
						( selector ) =>
							document.querySelector( selector ).textContent
					)
					.join( ' ' )
			);
		await getButton( page ).click();
		await expect( getTitle( page ) ).toHaveText( 'The key has expired' );
		await page.keyboard.press( 'ArrowDown' );
		await getAction( page, 'Approve' ).click();
		await expect.poll( getNumbers ).toBe( '3 2 2' );
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		const seen = new Set();
		for ( let i = 0; i < 30; i++ ) {
			seen.add( await getNumbers() );
			// eslint-disable-next-line playwright/no-wait-for-timeout -- An old answer could still come.
			await page.waitForTimeout( 100 );
		}
		seen.delete( '3 2 2' );
		expect( [ ...seen ] ).toEqual( [ '4 3 3' ] );
		expect( await getNumbers() ).toBe( '4 3 3' );
	} );

	test( 'has a note that mentions someone until they answer it', async ( {
		page,
		requestUtils,
	} ) => {
		const { id: me } = await requestUtils.rest( {
			path: '/wp/v2/users/me',
		} );
		const mara = await requestUtils.createUser( {
			username: 'mara',
			email: 'mara@example.org',
			firstName: 'Mara',
			password: 'password',
			roles: [ 'editor' ],
		} );
		const { post } = comments[ 0 ];
		const { id: note } = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/comments',
			data: {
				post,
				author: mara.id,
				author_name: 'Mara',
				type: 'note',
				status: 'hold',
				content: `<span class="wp-note-mention user-${ me }">@admin</span> 14 or 16?`,
			},
		} );

		await page.goto( '/wp-admin/tools.php' );
		await expect( getButton( page ) ).toHaveAccessibleName(
			'Notifications, 5 wait for you'
		);
		await getButton( page ).click();
		await page.keyboard.press( 'j' );
		await expect( getTitle( page ) ).toHaveText(
			'Mara mentioned you on “Opening hours”'
		);
		await waitForClicks( page );
		await getAction( page, 'Done' ).click();
		await expect( getTitle( page ) ).toHaveText( 'Cleo on “Opening hours”' );
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( getTitle( page ) ).toHaveText(
			'Mara mentioned you on “Opening hours”'
		);

		await waitForClicks( page );
		await getAction( page, 'Reply' ).click();
		await page.getByLabel( 'Your answer' ).fill( '14, please' );
		await getAction( page, 'Reply' ).click();
		await expect( getTitle( page ) ).toHaveText( 'Cleo on “Opening hours”' );
		const [ answer ] = await requestUtils.rest( {
			path: '/wp/v2/comments',
			params: { type: 'note', status: 'all', parent: note },
		} );
		expect( answer.content.rendered ).toContain( '14, please' );
		await page.reload();
		await expect( getButton( page ) ).toHaveAccessibleName(
			'Notifications, 4 wait for you'
		);
		await requestUtils.deleteAllUsers();
	} );

	test( 'opens in the post editor', async ( { page } ) => {
		await page.goto( '/wp-admin/post-new.php' );
		await page.evaluate( () => {
			const { dispatch } = window.wp.data;
			dispatch( 'core/preferences' ).set(
				'core/edit-post',
				'welcomeGuide',
				false
			);
			dispatch( 'core/preferences' ).set(
				'core/edit-post',
				'fullscreenMode',
				false
			);
		} );
		await getButton( page ).click();
		await expect( getTitle( page ) ).toBeVisible();
		await expect( getTitle( page ) ).toHaveText( 'The key has expired' );
		await expect( getBox( page ) ).toBeFocused();
		await page.keyboard.press( 'j' );
		await expect( getTitle( page ) ).toHaveText( 'Cleo on “Opening hours”' );
		await page.keyboard.press( 'Escape' );
		await expect( getBox( page ) ).toBeHidden();
	} );

	test( 'has a list of all titles, and works without the app', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/tools.php?admin_app=off' );
		await getButton( page ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( getTitle( page ) ).toHaveText( 'The key has expired' );
		await page.keyboard.press( 'l' );
		await expect(
			getBox( page ).getByRole( 'listitem' ).filter( { visible: true } )
		).toHaveCount( 4 );
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'Enter' );
		await expect( getTitle( page ) ).toHaveText( 'Ben on “Opening hours”' );

		await getAction( page, 'Spam' ).click();
		await expect( getTitle( page ) ).toHaveText( 'Ana on “Opening hours”' );
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( getTitle( page ) ).toHaveText( 'Ben on “Opening hours”' );
	} );
} );
