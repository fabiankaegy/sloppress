# Adding a way to log in

People can log in to WordPress with an account that they have already, such as the one of their company. The plugin says where to go, and who came back. WordPress does the rest: the button, a second step if the person has one, the cookies, and the page that they wanted to see.

## A complete plugin

This is for every provider with OpenID Connect. Register your site there, with `https://example.com/wp-login.php?action=acme` as the address to go back to. Put the ID and the secret that you get into `wp-config.php`, as `ACME_ID` and `ACME_SECRET`. Then change the name and the address of the provider. Its documentation has the three paths.

```php
<?php
/**
 * Plugin Name: Log in with Acme
 */
const ACME = 'https://login.acme.example';

add_action( 'login_methods_init', function () {
	wp_register_login_method( 'my-plugin/acme', array(
		'label' => 'Acme',
		'url'   => fn( $state ) => ACME . '/authorize?' . http_build_query( array(
			'response_type' => 'code',
			'scope'         => 'openid email',
			'client_id'     => ACME_ID,
			'redirect_uri'  => site_url( 'wp-login.php?action=acme' ),
			'state'         => $state,
		) ),
	) );
} );

add_action( 'login_form_acme', function () {
	$token  = json_decode( wp_remote_retrieve_body( wp_remote_post( ACME . '/token', array( 'body' => array(
		'grant_type'    => 'authorization_code',
		'code'          => wp_unslash( $_GET['code'] ?? '' ),
		'redirect_uri'  => site_url( 'wp-login.php?action=acme' ),
		'client_id'     => ACME_ID,
		'client_secret' => ACME_SECRET,
	) ) ) ), true );
	$bearer = array( 'Authorization' => 'Bearer ' . ( $token['access_token'] ?? '' ) );
	$person = json_decode( wp_remote_retrieve_body( wp_remote_get( ACME . '/userinfo', array( 'headers' => $bearer ) ) ), true );

	$user     = get_user_by( 'email', $person['email'] ?? '' );
	$is_right = $user && true === ( $person['email_verified'] ?? false ) && 0 === strcasecmp( $user->user_email, $person['email'] );
	wp_finish_login( $is_right ? $user : new WP_Error( 'acme', 'Acme does not know an account for you here.' ), array(
		'method' => 'my-plugin/acme',
		'state'  => wp_unslash( $_GET['state'] ?? '' ),
	) );
} );
```

The login has the button "Continue with Acme" now. To allow only that, choose it in **Settings → General → Ways to log in**. Passwords do not work then, and administrators still have a way in when the provider fails.

## What you have to decide

-   **Who the person is.** The example goes by the email address. That is right for the provider of a company, where nobody else can get an address of the company. It compares the address twice, because a database can take `jörg@` for `jorg@`.
-   **An address that nobody has checked.** Some providers do not send `email_verified`. Do not take that check out: with some of them, everybody can enter any address, and gets into the account of somebody else. Ask the provider whether it checks addresses, or connect the accounts by `sub`.
-   **Connecting accounts by `sub`.** With a provider for everybody, let people connect their account in their profile first, and store the `sub`. An email address can belong to someone else one day, and `sub` never does. When they come back from the provider, check that the same user in the same browser has started this, with a nonce of WordPress in `state`. Otherwise somebody can connect their own account with the profile of another person. Compare the stored `sub` with `===`, because capitals matter.
-   **New people.** The example only lets people in who have an account. To create one, call `wp_insert_user()` before `wp_finish_login()`, with a role that can do little.
-   **The second step.** Someone with two-factor authentication in WordPress also has to do that, unless you add `'second_factor' => true`. Only do so when the provider says that it has asked for a second step in this login, such as with `amr` in the ID token. That the company requires one is not enough.
-   **Start at the provider.** Some companies have a page with all of their apps. WordPress refuses such a login, because it was not started here. `'is_unasked' => true` allows it, but then another website can log somebody in to an account that is not theirs.

## When the provider asks for PKCE

Then nobody can use a code that they have stolen, also not with the secret. Add this to the address:

```php
			'code_challenge_method' => 'S256',
			'code_challenge'        => rtrim( strtr( base64_encode( hash( 'sha256', wp_hash( $state, 'auth', 'sha256' ), true ) ), '+/', '-_' ), '=' ),
```

And this to the request for the token:

```php
		'code_verifier' => wp_hash( wp_unslash( $_GET['state'] ?? '' ), 'auth', 'sha256' ),
```

## What WordPress checks

-   **`state`** belongs to this browser and this login. Always send it to the provider, and give back what you get. SAML calls it `RelayState`.
-   **The provider's answer** is yours to check, on the server. The example asks the provider itself, over HTTPS, so it does not have to check a signature. An ID token or a SAML answer that comes through the browser needs that check. Use a library for it.
-   **A person who is blocked** by a plugin or marked as spam does not get in this way either.

## More options

-   `icon` is the address of a square image for the button.
-   `wp_get_login_method_url( 'my-plugin/acme' )` is the address for a button in another place.
-   When the provider can not be reached, return a `WP_Error` from `url`. The login shows its text.
