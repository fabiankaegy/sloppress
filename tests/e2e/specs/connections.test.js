/**
 * Settings → Connections: the list of apps, the panel and the page for one of them, and what people see who can not manage
 * the site.
 */

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { CONNECT } from '../utils/connect-app';

const SCREEN = '/wp-admin/options-connectors.php';

/** The app of `CONNECT` adds drafts, like with an ability. An editor does the same with `?e2e-user`. */
const PLUGIN = `
	add_filter( 'pre_option_connected_apps_enabled', fn() => 1 );
	add_action( 'plugins_loaded', function () {
		if ( isset( $_COOKIE['e2e-editor'] ) ) {
			add_filter( 'user_has_cap', fn( $all ) => array_diff_key( $all, array( 'manage_options' => 1 ) ) );
		}
	} );
	add_action( 'admin_init', function () {
		if ( isset( $_GET['e2e-reset'] ) ) {
			foreach ( WP_Connected_Apps::get_connections( array( 'number' => 1000 ) ) as $connection ) {
				WP_Connected_Apps::end( $connection['id'] );
			}
			update_option( 'ability_access', array() );
			die( 'Done.' );
		}
		if ( isset( $_GET['e2e-draft'] ) ) {
			$app    = WP_Connected_Apps::get_connections()[0];
			$caller = array( 'type' => 'app', 'id' => $app['client'], 'name' => $app['name'] );
			wp_run_as_change( wp_generate_uuid4(), fn() => wp_run_as_ability_caller( $caller, fn() => wp_insert_post( array( 'post_title' => $_GET['e2e-draft'], 'post_status' => 'draft' ) ) ) );
			die( 'Done.' );
		}
	}, 1 );`;

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Settings → Connections', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		await addPagePlugin( page, muPlugin, 'e2e-connections', PLUGIN );
		await addPagePlugin( page, muPlugin, 'e2e-connection', CONNECT );
		await page.goto( `${ SCREEN }?e2e-reset` );
		await page.goto( `${ SCREEN }?e2e-connect=write` );
		for ( const title of [ 'One', 'Two', 'Three', 'Harbour' ] ) {
			await page.goto( `${ SCREEN }?e2e-draft=${ title }` );
		}
	} );

	test( 'says what an app did last, and takes it back', async ( {
		page,
	} ) => {
		await page.goto( SCREEN );
		const row = page.getByRole( 'button', { name: /^Example/ } );
		await expect( row ).toContainText( 'app.example' );
		await expect( row ).toContainText(
			'Edits drafts, told to ask before visitors see a change'
		);
		await expect( row ).toContainText( 'Added “Harbour”' );
		await expect( row ).toContainText( 'admin' );

		await row.click();
		const panel = page.locator( '.admin-app__panel.can-close' );
		await expect( panel ).toBeFocused();
		await expect(
			panel.getByRole( 'link', { name: 'Two' } )
		).toBeVisible();
		await expect( panel.getByRole( 'link', { name: 'One' } ) ).toHaveCount(
			0
		);

		// The page has all of them, and the way back.
		await panel.getByRole( 'link', { name: 'See all changes' } ).click();
		await expect( page ).toHaveURL( /\?app=\d+$/ );
		await expect(
			page.getByRole( 'heading', { name: 'Example', level: 1 } )
		).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'One' } ) ).toBeVisible();
		// People came for the changes, so these are first.
		await expect( page.getByRole( 'heading', { level: 3 } ) ).toHaveText( [
			'What it did',
			'What it may do',
		] );

		await page
			.getByRole( 'button', { name: /^Undo the change of “Harbour”/ } )
			.click();
		await expect(
			page.getByRole( 'button', {
				name: /^Undo the change of “Harbour”/,
			} )
		).toHaveCount( 0 );
		await expect( page.getByText( /· Undone$/ ) ).toBeVisible();

		await page.getByRole( 'link', { name: 'Connections' } ).last().click();
		await expect( row ).toBeVisible();
	} );

	test( 'changes what an app may do, and asks before it allows everything', async ( {
		page,
	} ) => {
		await page.goto( SCREEN );
		const row = page.getByRole( 'button', { name: /^Example/ } );
		await row.click();
		const content = page.getByRole( 'button', { name: /^Content: / } );
		const choose = async ( name ) => {
			await content.click();
			await page.getByRole( 'menuitemradio', { name } ).click();
		};
		await choose( 'Only read' );
		await expect( content ).toHaveText( 'Only read' );
		await expect( row ).toContainText( 'Only reads' );

		await choose( /^Everything without asking/ );
		const question = page.getByRole( 'dialog', {
			name: 'Allow this without asking? (Content)',
		} );
		await question.getByRole( 'button', { name: 'Cancel' } ).click();
		await expect( content ).toHaveText( 'Only read' );

		// The role still counts. So the app does not do more than everyone may.
		await choose( /^Everything without asking/ );
		await question.getByRole( 'button', { name: 'Allow' } ).click();
		await expect( content ).toContainText( 'Make changes, ask before' );
		await expect( content ).toContainText(
			'The role of the person has this limit'
		);
	} );

	test( 'goes back when the server does not save a limit', async ( {
		page,
	} ) => {
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: /^Example/ } ).click();
		const content = page.getByRole( 'button', { name: /^Content: / } );
		const before = ( await content.textContent() ) ?? '';
		await page.route( '**/*', ( route ) =>
			route.request().method() === 'POST'
				? route.fulfill( { status: 500, body: '' } )
				: route.continue()
		);
		await content.click();
		await page.getByRole( 'menuitemradio', { name: 'Only read' } ).click();
		await expect(
			page.getByText( 'The limits could not be saved.' ).first()
		).toBeVisible();
		await expect( content ).toHaveText( before );
	} );

	test( 'has only the own apps for people who can not manage the site', async ( {
		page,
		context,
		baseURL,
	} ) => {
		await context.addCookies( [
			{ name: 'e2e-editor', value: '1', url: baseURL },
		] );
		// The address from before leads here.
		await page.goto( '/wp-admin/users.php?page=connected-apps' );
		await expect( page ).toHaveURL( /profile\.php\?page=connections$/ );
		await expect(
			page.getByRole( 'heading', { name: 'Connected apps', level: 1 } )
		).toBeVisible();
		await expect(
			page.getByRole( 'heading', { name: 'Services this site uses' } )
		).toHaveCount( 0 );
		await expect(
			page.getByRole( 'button', { name: 'Turn off connected apps' } )
		).toHaveCount( 0 );

		await page.getByRole( 'button', { name: /^Example/ } ).click();
		await expect( page.getByText( 'On its own' ) ).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: /^Content: / } )
		).toHaveCount( 0 );
		await page.getByRole( 'button', { name: 'End connection' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'End connection' } )
			.click();
		await expect(
			page.getByRole( 'button', { name: /^Example/ } )
		).toHaveCount( 0 );
	} );
} );
