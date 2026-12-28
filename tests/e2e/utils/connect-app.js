/**
 * A plugin for `addPagePlugin()`: any screen with `?e2e-connect` connects an app with the account of the user, as after a
 * login. With `?e2e-connect=write`, the app can also change content.
 */
export const CONNECT = `add_action( 'admin_init', function () {
	if ( ! isset( $_GET['e2e-connect'] ) ) {
		return;
	}
	$app  = array( 'id' => 'https://app.example/client.json', 'name' => 'Example', 'host' => 'app.example' );
	$back = 'https://app.example/callback';
	$url  = rest_url( 'wp/v2/mcp' );
	$code = WP_Connected_Apps::create_code( get_current_user_id(), array( 'client' => $app, 'redirect_uri' => $back, 'challenge' => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', 'resource' => $url, 'scopes' => array_filter( array( 'read', $_GET['e2e-connect'] ) ) ) );
	WP_Connected_Apps::exchange_code( $code, $app['id'], $back, 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk', $url );
	die( 'Connected.' );
} );`;
