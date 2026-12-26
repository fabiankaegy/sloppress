/**
 * External dependencies
 */
import { createHash, randomBytes } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import path from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

// The screens are screens of the admin app.
test.use( { extraHTTPHeaders: {} } );

const A = '/wp-json/oauth-test/v1/a';
const B = '/wp-json/oauth-test/v1/b';

test.describe( 'Connected apps', () => {
	let baseURL;
	let app;
	let callback;

	// The app on this computer. It gets another port each time, and registers without one.
	test.beforeAll( async () => {
		app = createServer( ( request, response ) =>
			response.end( 'The app has the answer.' )
		);
		await new Promise( ( resolve ) =>
			app.listen( 0, '127.0.0.1', resolve )
		);
		callback = `http://127.0.0.1:${ app.address().port }/callback`;
	} );

	test.afterAll( () => app.close() );

	test.beforeEach( async ( { muPlugin, baseURL: url } ) => {
		baseURL = url.replace( /\/$/, '' );
		await muPlugin.write(
			'oauth-resource.php',
			readFileSync(
				path.join( __dirname, '../assets/oauth-resource.php' ),
				'utf8'
			)
		);
		await muPlugin.write(
			'oauth-on.php',
			"<?php add_filter( 'pre_option_connected_apps_enabled', fn() => 1 );"
		);
	} );

	const post = async ( url, body, headers = {} ) => {
		const response = await fetch( url, { method: 'POST', body, headers } );
		return { status: response.status, data: await response.json() };
	};

	/**
	 * Starts a connection, as an app does. It finds all addresses from the one of the resource.
	 */
	const start = async ( params = {}, metadata = {} ) => {
		const challenge = ( await fetch( baseURL + A ) ).headers.get(
			'www-authenticate'
		);
		const resource = await (
			await fetch( challenge.match( /resource_metadata="([^"]+)"/ )[ 1 ] )
		).json();
		const server = await (
			await fetch(
				`${ resource.authorization_servers[ 0 ] }/.well-known/openid-configuration`
			)
		).json();
		const client = (
			await post(
				server.registration_endpoint,
				JSON.stringify( {
					client_name: 'Test app',
					redirect_uris: [ 'http://127.0.0.1/callback' ],
					...metadata,
				} ),
				{ 'Content-Type': 'application/json' }
			)
		).data;

		const verifier = randomBytes( 32 ).toString( 'base64url' );
		const url = new URL( server.authorization_endpoint );
		const all = {
			response_type: 'code',
			client_id: client.client_id,
			redirect_uri: callback,
			code_challenge: createHash( 'sha256' )
				.update( verifier )
				.digest( 'base64url' ),
			code_challenge_method: 'S256',
			scope: 'read write manage',
			state: 'some & state',
			resource: resource.resource,
			...params,
		};
		Object.entries( all ).forEach( ( [ name, value ] ) =>
			url.searchParams.set( name, value )
		);
		return { url: url.href, server, client, verifier, params: all };
	};

	/**
	 * Clicks a button of the question, and returns what the app gets.
	 */
	const answer = async ( page, button ) => {
		await page.getByRole( 'button', { name: button } ).click();
		await page.waitForURL( `${ callback }**` );
		return Object.fromEntries( new URL( page.url() ).searchParams );
	};

	const exchange = ( { server, client, verifier, params }, code ) =>
		post(
			server.token_endpoint,
			new URLSearchParams( {
				grant_type: 'authorization_code',
				client_id: client.client_id,
				code,
				redirect_uri: params.redirect_uri,
				code_verifier: verifier,
				resource: params.resource,
			} )
		);

	const connect = async ( page, params ) => {
		const flow = await start( params );
		await page.goto( flow.url );
		const { code } = await answer( page, 'Connect' );
		return { ...( await exchange( flow, code ) ).data, app: flow };
	};

	const get = ( address, token, options = {} ) =>
		fetch( baseURL + address, {
			redirect: 'manual',
			...options,
			headers: {
				Authorization: `Bearer ${ token }`,
				...options.headers,
			},
		} );

	test( 'someone logs in, sees what the app wants, and connects it', async ( {
		loggedOutPage: page,
	} ) => {
		const flow = await start();
		await page.goto( flow.url );
		await page.getByLabel( 'Username or Email Address' ).fill( 'admin' );
		await page.getByLabel( 'Password', { exact: true } ).fill( 'password' );
		await page.getByRole( 'button', { name: 'Log In' } ).click();

		await expect(
			page.getByRole( 'heading', { name: /^Connect Test app with/ } )
		).toBeVisible();
		await expect(
			page.getByText( "WordPress can't check it" )
		).toBeVisible();
		await expect(
			page.getByText( 'Did you start this yourself?' )
		).toBeVisible();
		// There are two resources, so it says which one.
		await expect( page.locator( 'dl' ) ).toContainText( 'Assistant tools' );
		await expect(
			page.getByRole( 'checkbox', { name: 'See your content' } )
		).toBeDisabled();
		await expect(
			page.getByRole( 'checkbox', { name: 'Change your content' } )
		).toBeChecked();
		await expect(
			page.getByRole( 'checkbox', { name: 'Manage the site' } )
		).not.toBeChecked();

		const result = await answer( page, 'Connect' );
		expect( result.state ).toBe( 'some & state' );
		expect( result.iss ).toBe( flow.server.issuer );

		const tokens = ( await exchange( flow, result.code ) ).data;
		expect( tokens.scope ).toBe( 'read write' );
		expect( await ( await get( A, tokens.access_token ) ).json() ).toEqual(
			{ route: 'a', user: 'admin' }
		);
	} );

	test( 'someone allows less than the app wants', async ( { page } ) => {
		const flow = await start();
		await page.goto( flow.url );
		await page
			.getByRole( 'checkbox', { name: 'Change your content' } )
			.uncheck();
		const { code } = await answer( page, 'Connect' );
		const tokens = ( await exchange( flow, code ) ).data;
		expect( tokens.scope ).toBe( 'read' );

		const response = await get( A, tokens.access_token, {
			method: 'POST',
			body: JSON.stringify( {
				id: 1,
				method: 'tools/call',
				params: { name: 'change' },
			} ),
			headers: { 'Content-Type': 'application/json' },
		} );
		expect( response.status ).toBe( 403 );
		expect( response.headers.get( 'www-authenticate' ) ).toContain(
			'scope="write"'
		);
	} );

	test( 'someone says no', async ( { page } ) => {
		const flow = await start();
		await page.goto( flow.url );
		expect( await answer( page, 'Cancel' ) ).toEqual( {
			error: 'access_denied',
			state: 'some & state',
			iss: flow.server.issuer,
		} );
	} );

	test( 'the question can not be hidden in another page or answered by it', async ( {
		page,
	} ) => {
		const flow = await start();
		const response = await page.goto( flow.url );
		const headers = response.headers();
		expect( headers[ 'x-frame-options' ] ).toBe( 'DENY' );
		expect( headers[ 'content-security-policy' ] ).toBe(
			"frame-ancestors 'none'"
		);
		expect( headers[ 'referrer-policy' ] ).toBe( 'no-referrer' );

		// Also not in a page of this site.
		await page.goto( `${ baseURL }/` );
		await page.evaluate( ( src ) => {
			const frame = document.createElement( 'iframe' );
			frame.src = src;
			frame.name = 'question';
			document.body.append( frame );
			return new Promise( ( resolve ) => ( frame.onload = resolve ) );
		}, flow.url );
		await expect(
			page.frame( 'question' ).getByRole( 'button', { name: 'Connect' } )
		).toHaveCount( 0 );

		// A form of another page has no nonce for this. It shows the question, and does not answer it.
		await page.goto( `${ baseURL }/` );
		await page.evaluate(
			( [ action, fields ] ) => {
				const form = document.createElement( 'form' );
				form.method = 'post';
				form.action = action;
				Object.entries( { ...fields, allow: '1' } ).forEach(
					( [ name, value ] ) => {
						const input = document.createElement( 'input' );
						input.name = name;
						input.value = value;
						form.append( input );
					}
				);
				document.body.append( form );
				form.submit();
			},
			[ flow.server.authorization_endpoint, flow.params ]
		);
		await expect(
			page.getByRole( 'button', { name: 'Connect' } )
		).toBeVisible();
		await expect( page.getByText( 'open for too long' ) ).toBeVisible();
	} );

	test( 'the answer goes to the address on the page, also when the app leaves it out', async ( {
		page,
		muPlugin,
	} ) => {
		await muPlugin.write(
			'before-question.php',
			`<?php add_action( 'wp_before_oauth_consent', function ( $user, $url ) {
				if ( isset( $_COOKIE['test_step'] ) ) {
					wp_safe_redirect( admin_url( 'profile.php' ) );
					exit;
				}
			}, 10, 2 );`
		);
		const flow = await start(
			{ redirect_uri: '' },
			{ redirect_uris: [ callback ] }
		);
		await page.goto( flow.url );
		await expect(
			page.locator( 'input[name="redirect_uri"]' )
		).toHaveValue( callback );

		// A plugin can send people somewhere else first, also when the page is open already.
		await page
			.context()
			.addCookies( [ { name: 'test_step', value: '1', url: baseURL } ] );
		await page.getByRole( 'button', { name: 'Connect' } ).click();
		await expect( page ).toHaveURL( /profile\.php/ );

		await page.context().clearCookies( { name: 'test_step' } );
		await page.goto( flow.url );
		const { code } = await answer( page, 'Connect' );
		const tokens = await exchange( flow, code );
		expect( tokens.status ).toBe( 200 );
	} );

	test( 'an error stays on the site, with a link when the app is known', async ( {
		page,
	} ) => {
		const wrongAddress = await start( {
			redirect_uri: 'https://evil.example.com/',
		} );
		expect( ( await page.goto( wrongAddress.url ) ).status() ).toBe( 400 );
		await expect(
			page.getByText( 'does not belong to the app' )
		).toBeVisible();
		await expect( page.locator( 'a[href*="evil"]' ) ).toHaveCount( 0 );

		const noChallenge = await start( { code_challenge: 'x' } );
		expect( ( await page.goto( noChallenge.url ) ).status() ).toBe( 400 );
		await expect(
			page.getByRole( 'link', { name: 'Go back to the app' } )
		).toHaveAttribute( 'href', /^http:\/\/127.*error=invalid_request/ );
	} );

	test( 'a token only works for the route that WordPress runs', async ( {
		page,
	} ) => {
		const token = ( await connect( page ) ).access_token;
		const form = ( body ) => ( {
			method: 'POST',
			body: new URLSearchParams( body ),
		} );
		const a = '/oauth-test/v1/a';
		const b = '/oauth-test/v1/b';

		const allowed = [
			[ A ],
			[ `/?rest_route=${ a }` ],
			[ `/index.php?rest_route=${ a }` ],
			[ `/index.php${ A }` ],
			[ '/wp-json/OAuth-test/V1/A' ],
			// The query wins over the path, so this is a request for A.
			[ `${ B }?rest_route=${ a }` ],
		];
		for ( const [ address, options ] of allowed ) {
			const response = await get( address, token, options );
			expect( await response.json(), address ).toEqual( {
				route: 'a',
				user: 'admin',
			} );
		}

		const refused = [
			[ B ],
			[ `/?rest_route=${ b }` ],
			[ `/index.php${ B }` ],
			[ `${ A }?rest_route=${ b }` ],
			[ `${ A }?rest_route=${ encodeURIComponent( b ) }` ],
			[ `/wp-json${ A }?rest_route=${ b }` ],
			[ `/?rest_route=${ a }&rest_route=${ b }` ],
			[ `/?rest_route=${ b }%0A` ],
			[ '/wp-json/oauth-test/v1/%62' ],
			[ '/wp-json/OAUTH-TEST/v1/B' ],
			[ A, form( { rest_route: b } ) ],
			[ '/', form( { rest_route: b } ) ],
			[ '/wp-json/wp/v2/users/me' ],
			[ `/wp-json/wp/v2/users/me?x=${ A }` ],
			[ '/wp-json/' ],
			[
				'/wp-json/batch/v1',
				{
					method: 'POST',
					body: JSON.stringify( { requests: [ { path: b } ] } ),
					headers: { 'Content-Type': 'application/json' },
				},
			],
		];
		for ( const [ address, options ] of refused ) {
			const response = await get( address, token, options );
			expect( response.status, address ).toBe( 401 );
			expect( await response.text(), address ).not.toContain( 'admin' );
		}

		// WordPress refuses these on its own, before it knows a route.
		const mismatch = await get(
			`/?rest_route=${ a }`,
			token,
			form( { rest_route: b } )
		);
		expect( mismatch.status ).toBe( 400 );
	} );

	test( 'a token does nothing outside of the REST API', async ( {
		page,
	} ) => {
		const token = (
			await connect( page, { resource: `${ baseURL }/wp-json/` } )
		).access_token;
		expect(
			( await ( await get( '/wp-json/wp/v2/users/me', token ) ).json() )
				.slug
		).toBe( 'admin' );

		for ( const query of [ '', `&rest_route=/wp/v2/users/me` ] ) {
			const ajax = await get(
				`/wp-admin/admin-ajax.php?action=oauth_test${ query }`,
				token
			);
			expect( await ajax.json() ).toEqual( { user: '' } );
		}
		for ( const address of [
			'/',
			'/page/wp-json/wp/v2/users/me',
			'/?x=/wp-json/',
		] ) {
			const response = await get( address, token );
			expect( response.headers.get( 'x-test-user' ), address ).toBe( '' );
		}
		expect( ( await get( '/wp-admin/', token ) ).status ).toBe( 302 );
		// And the token for the REST API is none for the resources in it.
		expect( ( await get( A, token ) ).status ).toBe( 401 );
	} );

	test( 'works on a site that is closed for visitors', async ( {
		page,
		muPlugin,
	} ) => {
		await muPlugin.write(
			'closed.php',
			`<?php add_filter( 'rest_authentication_errors', fn( $result ) => $result ?? ( is_user_logged_in() ? null : new WP_Error( 'closed', 'Closed', array( 'status' => 401 ) ) ) );`
		);
		const { access_token: token } = await connect( page );
		expect( ( await get( A, token ) ).status ).toBe( 200 );
		expect(
			(
				await (
					await fetch( `${ baseURL }/wp-json/wp/v2/types` )
				).json()
			).code
		).toBe( 'closed' );
	} );

	test( 'someone ends a connection, from the profile', async ( { page } ) => {
		const { access_token: token } = await connect( page );
		await page.goto( `${ baseURL }/wp-admin/profile.php` );
		await expect( page.locator( '#connected-apps' ) ).toContainText(
			'Test app'
		);
		await page
			.getByRole( 'link', { name: 'Manage connected apps' } )
			.click();

		const row = page.getByRole( 'row' ).filter( { hasText: 'Test app' } );
		await expect( row.first() ).toContainText( 'name not checked' );
		const count = await row.count();
		await row.first().getByRole( 'button', { name: 'Actions' } ).click();
		await page.getByRole( 'menuitem', { name: 'End connection' } ).click();
		await page
			.getByRole( 'dialog', {
				name: 'End the connection with “Test app”?',
			} )
			.getByRole( 'button', { name: 'End connection' } )
			.click();
		await expect( row ).toHaveCount( count - 1 );
		await expect
			.poll( async () => ( await get( A, token ) ).status )
			.toBe( 401 );
	} );

	test( 'an administrator stops all apps, and turns them on again', async ( {
		page,
		muPlugin,
	} ) => {
		const { access_token: token } = await connect( page );
		// Other tests need the option as it is. So only requests with this cookie read and write another one.
		await muPlugin.write(
			'oauth-switch.php',
			`<?php if ( isset( $_COOKIE['test_apps'] ) ) {
				add_filter( 'pre_option_connected_apps_enabled', fn() => (int) get_option( 'test_apps', 1 ), 30 );
				add_filter( 'pre_update_option_connected_apps_enabled', function ( $value, $old ) {
					update_option( 'test_apps', $value );
					return $old;
				}, 10, 2 );
			}`
		);
		await page
			.context()
			.addCookies( [ { name: 'test_apps', value: '1', url: baseURL } ] );
		const getStatus = async () =>
			(
				await fetch( baseURL + A, {
					headers: {
						Authorization: `Bearer ${ token }`,
						Cookie: 'test_apps=1',
					},
				} )
			).status;
		expect( await getStatus() ).toBe( 200 );

		await page.goto(
			`${ baseURL }/wp-admin/users.php?page=connected-apps&view=everyone`
		);
		await page
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Stop all apps' } ).click();
		const stop = page.getByRole( 'dialog', { name: 'Stop all apps?' } );
		await expect(
			stop.getByRole( 'link', {
				name: 'Remove the password in the profile',
			} )
		).toHaveAttribute(
			'href',
			/profile\.php#application-passwords-section$/
		);
		await stop.getByRole( 'button', { name: 'Stop all apps' } ).click();

		// What works again later is still there.
		const stopped = page.getByText(
			'Apps are stopped. These connections work again'
		);
		await expect( stopped ).toBeVisible();
		await expect(
			page.getByRole( 'row' ).filter( { hasText: 'Test app' } ).first()
		).toBeVisible();
		expect( await getStatus() ).toBe( 401 );

		await page.getByRole( 'link', { name: 'Turn on or off' } ).click();
		await page
			.getByRole( 'button', { name: 'Turn on connected apps' } )
			.click();
		const turnOn = page.getByRole( 'dialog', {
			name: 'Turn on connected apps?',
		} );
		await expect( turnOn ).toContainText( /\d+ connections? from before/ );
		await turnOn.getByRole( 'button', { name: 'Turn on' } ).click();
		await expect( turnOn ).toBeHidden();
		await expect.poll( getStatus ).toBe( 200 );
	} );

	test( 'nothing is there while it is off', async ( { page, muPlugin } ) => {
		const { access_token: token, app: flow } = await connect( page );
		await muPlugin.write(
			'oauth-off.php',
			"<?php add_filter( 'pre_option_connected_apps_enabled', fn() => 0, 20 );"
		);

		const response = await get( A, token );
		expect( response.status ).toBe( 401 );
		expect( response.headers.get( 'www-authenticate' ) ).toBeNull();
		expect(
			( await fetch( flow.server.registration_endpoint ) ).status
		).toBe( 404 );

		// The same page for everyone, with nothing from the address.
		const consent = await page.goto( flow.url );
		expect( consent.status() ).toBe( 403 );
		expect( consent.headers()[ 'x-frame-options' ] ).toBe( 'DENY' );
		await expect(
			page.getByText( 'This site does not allow apps at the moment.' )
		).toBeVisible();
		expect( await page.content() ).not.toContain( callback );
		await expect(
			page.getByRole( 'button', { name: 'Connect' } )
		).toHaveCount( 0 );
		const anonymous = await fetch( flow.url, { redirect: 'manual' } );
		expect( anonymous.status ).toBe( 403 );
		expect( anonymous.headers.get( 'location' ) ).toBeNull();
	} );
} );
