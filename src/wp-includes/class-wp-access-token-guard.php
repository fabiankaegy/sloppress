<?php
/**
 * WP_Access_Token_Guard class
 *
 * @package WordPress
 * @subpackage OAuth
 * @since 7.3.0
 */

/**
 * Limits a request with an access token to what the token is for.
 *
 * It exists only for such a request, so others have none of its hooks. It checks three things:
 *
 * - **The resource,** on the route that WordPress dispatches, and never on the address of the request. A
 *   request can name one route in its path and another one in its query, and a request for one route can
 *   contain others, in a batch or as embedded items.
 * - **The scopes,** on the method of the request, on abilities that change something, and on capabilities. The
 *   last one covers everything that asks what the user can do, also in plugins.
 * - **The own account:** no token can change it, or create an application password. So nobody can take over the login of
 *   the user with it. With the scope to manage, an app can still create another administrator, and the user reads that
 *   it can take over the site.
 *
 * WordPress filters the HTML of someone without the capability `unfiltered_html`. For a token, that would remove parts of
 * a post without a word, such as a video that an administrator has added. So a save that would remove something is
 * refused, and a field that does not change stays as it is.
 *
 * What the code of the resource itself does with rest_do_request() is not limited to the resource, because
 * the app does not choose that. The scopes still count there, also those that the other resource asks for.
 *
 * Not covered: a route that changes something with GET and only asks for a capability to edit, because reading drafts
 * needs the same ones, and code that asks for `is_super_admin()`.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Access_Token_Guard {

	/**
	 * Capabilities that are never about content, also when a post type uses one of them.
	 */
	const MANAGE_CAPABILITIES = array(
		'activate_plugins',
		'create_sites',
		'create_users',
		'delete_plugins',
		'delete_sites',
		'delete_themes',
		'delete_users',
		'do_not_allow',
		'edit_dashboard',
		'edit_files',
		'edit_plugins',
		'edit_themes',
		'edit_users',
		'export',
		'import',
		'install_languages',
		'install_plugins',
		'install_themes',
		'list_users',
		'promote_users',
		'remove_users',
		'resume_plugins',
		'resume_themes',
		'setup_network',
		'switch_themes',
		'unfiltered_html',
		'unfiltered_upload',
		'update_core',
		'update_plugins',
		'update_themes',
		'upgrade_network',
		'upload_plugins',
		'upload_themes',
		'view_site_health_checks',
	);

	/**
	 * The guard of the current request.
	 *
	 * @var WP_Access_Token_Guard|null
	 */
	private static $current = null;

	/**
	 * What the authorization server says about the token.
	 *
	 * @var array
	 */
	private $claims;

	/**
	 * The resource that the token is for.
	 *
	 * @var array
	 */
	private $resource;

	/**
	 * The requests whose handlers are running, from the outside to the inside.
	 *
	 * @var WP_REST_Request[]
	 */
	private $requests = array();

	/**
	 * Whether this is for work that goes on after the request of the app, see wp_run_with_access_token().
	 *
	 * @var bool
	 */
	private $is_later = false;

	/**
	 * The scope that would have allowed what was refused.
	 *
	 * @var string|null
	 */
	private $missing_scope = null;

	/**
	 * The capabilities that are about content, as keys.
	 *
	 * @var array<string, true>|null
	 */
	private $content_capabilities = null;

	/**
	 * How many post types and taxonomies there were when the list was made.
	 *
	 * @var int
	 */
	private $content_types = 0;

	/**
	 * Constructor.
	 *
	 * @param array $claims   What the authorization server says about the token.
	 * @param array $resource The resource that the token is for.
	 */
	private function __construct( $claims, $resource ) {
		$this->claims   = $claims;
		$this->resource = $resource;
	}

	/**
	 * Returns the guard of the current request.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Access_Token_Guard|null The guard, or null when the request has no access token.
	 */
	public static function get_current() {
		return self::$current;
	}

	/**
	 * Logs in the user of the token in the headers of a request.
	 *
	 * @since 7.3.0
	 *
	 * @param array $headers The headers of the request, from WP_REST_Server::get_headers().
	 * @return true|WP_Error|null True for a valid token, an error for one that is not, and null when there is no
	 *                            token, or nothing on this site knows it.
	 */
	public static function authenticate( $headers ) {
		$header = $headers['AUTHORIZATION'] ?? '';
		if ( ! is_string( $header ) || ! preg_match( '#^Bearer +([a-z0-9._~+/-]+=*) *$#iD', $header, $matches ) ) {
			return null;
		}

		/**
		 * Filters what is known about an access token.
		 *
		 * This is all that connects the resources of a site with an authorization server. Someone who
		 * uses another server than the one of WordPress checks its tokens here: the signature or the answer of
		 * the server, and that the token has not expired. WordPress then checks that the token is for the
		 * resource, that the resource accepts tokens of this issuer, and that the user can use this site.
		 *
		 * Return the value as it is for a token of someone else, and never log the token.
		 *
		 * @since 7.3.0
		 *
		 * @param array|WP_Error|null $claims {
		 *     Null when nothing has recognized the token, or an error when it is not valid.
		 *
		 *     @type string          $issuer      The issuer identifier of the server that created the token.
		 *     @type int             $user_id     The ID of the user on this site.
		 *     @type string|string[] $resource    The address of the resource that the token is for (`aud`).
		 *     @type string[]        $scopes      What the token allows: 'read', 'write' and 'manage'.
		 *     @type string          $client_name Optional. The name of the app.
		 *     @type string          $client      Optional. An ID of the app.
		 *     @type int|string      $connection  Optional. An ID of the connection. Work that goes on after the
		 *                                        request needs it, see {@see 'wp_verify_access_token_connection'}.
		 * }
		 * @param string $token The access token.
		 */
		$claims = apply_filters( 'wp_verify_access_token', null, $matches[1] );
		if ( null === $claims ) {
			return null;
		}

		$claims   = self::prepare_claims( $claims );
		$resource = $claims ? self::get_valid_resource( $claims ) : null;

		// Someone who is logged in already must not take the place of the user of the token. It also matters for a valid
		// token: WordPress decides which HTML to filter when the user changes, and the same user is no change.
		wp_set_current_user( 0 );
		if ( ! $resource ) {
			return self::get_invalid_token_error();
		}

		// First the guard, and then the user, because hooks of this ask what the user can do.
		self::$current = new self( $claims, $resource );
		self::$current->add_hooks();
		wp_set_current_user( $claims['user_id'] );
		return true;
	}

	/**
	 * Ends the limits of the current request.
	 *
	 * @since 7.3.0
	 */
	public static function reset() {
		if ( self::$current ) {
			self::$current->remove_hooks();
			self::$current = null;
		}
	}

	/**
	 * Calls a function with the limits of a token, and then goes back to those of before.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $claims   What was known about the token. Anything but valid claims is refused.
	 * @param callable $callback The function.
	 * @return mixed What it returned, or an error when the token does not count anymore. Then it did not run.
	 */
	public static function run( $claims, $callback ) {
		$now      = self::get_claims_now( $claims );
		$resource = $now ? self::get_valid_resource( $now ) : null;
		if ( ! $resource ) {
			return new WP_Error( 'access_token_ended', __( 'The app is not connected with this account anymore.' ), array( 'status' => 401 ) );
		}
		$guard           = new self( $now, $resource );
		$guard->is_later = true;

		$user_id = get_current_user_id();
		$before  = self::$current;
		try {
			self::change_to( $guard, $now['user_id'] );
			return call_user_func( $callback );
		} finally {
			self::change_to( $before, $user_id );
		}
	}

	/**
	 * Replaces the current guard and the current user.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Access_Token_Guard|null $guard   The new guard.
	 * @param int                        $user_id The ID of the new user.
	 */
	private static function change_to( $guard, $user_id ) {
		self::reset();
		self::$current = $guard;
		if ( $guard ) {
			$guard->add_hooks();
		}
		// WordPress only decides again which HTML to filter when the user changes.
		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );
	}

	/**
	 * Asks the authorization server what a connection may do now.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $claims What it said when the work started.
	 * @return array|null The claims, never with more scopes than at the start. Null when the connection has ended, or
	 *                    nothing knows it.
	 */
	private static function get_claims_now( $claims ) {
		if ( ! is_array( $claims ) || empty( $claims['connection'] ) || ! is_array( $claims['scopes'] ?? null ) ) {
			return null;
		}

		/**
		 * Filters what a connection may do now, for work that an app has started and that goes on without its token.
		 *
		 * Whoever answers {@see 'wp_verify_access_token'} answers here too, with the same claims as they are now.
		 * Without an answer, the work ends.
		 *
		 * @since 7.3.0
		 *
		 * @param array|WP_Error|null $now    Null when nothing has recognized the connection, an error when it has ended,
		 *                                    or the claims.
		 * @param array               $claims The claims from when the work started.
		 */
		$now    = self::prepare_claims( apply_filters( 'wp_verify_access_token_connection', null, $claims ) );
		$claims = self::prepare_claims( $claims );
		if ( ! $now || ! $claims ) {
			return null;
		}
		foreach ( array( 'issuer', 'user_id', 'resource', 'connection' ) as $name ) {
			if ( ! isset( $claims[ $name ], $now[ $name ] ) || $claims[ $name ] !== $now[ $name ] ) {
				return null;
			}
		}
		$now['scopes'] = array_values( array_intersect( $claims['scopes'], $now['scopes'] ) );
		return $now;
	}

	/**
	 * Removes the hooks.
	 *
	 * @since 7.3.0
	 */
	private function remove_hooks() {
		remove_filter( 'rest_pre_dispatch', array( $this, 'check_request' ), PHP_INT_MIN );
		remove_filter( 'rest_pre_dispatch', array( $this, 'check_request' ), PHP_INT_MAX );
		remove_filter( 'rest_request_before_callbacks', array( $this, 'enter_route' ), PHP_INT_MAX );
		remove_filter( 'rest_request_after_callbacks', array( $this, 'leave_route' ), PHP_INT_MIN );
		remove_filter( 'wp_ability_permission_result', array( $this, 'check_ability' ), PHP_INT_MAX );
		remove_filter( 'map_meta_cap', array( $this, 'check_capability' ), PHP_INT_MAX );
		remove_filter( 'wp_insert_post_empty_content', array( $this, 'check_html' ), PHP_INT_MAX );
		remove_filter( 'pre_untrash_post', array( $this, 'check_untrash' ), PHP_INT_MAX );
		remove_filter( 'wp_insert_post_data', array( $this, 'keep_unchanged_html' ), PHP_INT_MIN );
		remove_filter( 'wp_insert_attachment_data', array( $this, 'keep_unchanged_html' ), PHP_INT_MIN );
		remove_filter( 'wp_navigation_should_create_fallback', array( $this, 'allows_writing' ), PHP_INT_MAX );
		remove_action( 'set_current_user', array( $this, 'limit_user' ), PHP_INT_MIN );
		remove_action( 'switch_blog', array( $this, 'limit_user' ), PHP_INT_MAX );
	}

	/**
	 * Adds the hooks.
	 *
	 * @since 7.3.0
	 */
	private function add_hooks() {
		// First, so that nothing answers for another resource, and last, so that nothing overrides it.
		add_filter( 'rest_pre_dispatch', array( $this, 'check_request' ), PHP_INT_MIN, 3 );
		add_filter( 'rest_pre_dispatch', array( $this, 'check_request' ), PHP_INT_MAX, 3 );
		// The route can still have changed. This is right before the permission check of the handler.
		add_filter( 'rest_request_before_callbacks', array( $this, 'enter_route' ), PHP_INT_MAX, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'leave_route' ), PHP_INT_MIN, 3 );
		add_filter( 'wp_ability_permission_result', array( $this, 'check_ability' ), PHP_INT_MAX, 4 );
		add_filter( 'map_meta_cap', array( $this, 'check_capability' ), PHP_INT_MAX, 4 );
		add_filter( 'wp_insert_post_empty_content', array( $this, 'check_html' ), PHP_INT_MAX, 3 );
		// WordPress creates a menu when something reads it and there is none.
		add_filter( 'wp_navigation_should_create_fallback', array( $this, 'allows_writing' ), PHP_INT_MAX );
		// Each time that WordPress reads the roles of the current user again.
		add_action( 'set_current_user', array( $this, 'limit_user' ), PHP_INT_MIN );
		add_action( 'switch_blog', array( $this, 'limit_user' ), PHP_INT_MAX );
		add_filter( 'pre_untrash_post', array( $this, 'check_untrash' ), PHP_INT_MAX, 2 );
		// First, so that the filters of plugins still get the last word.
		add_filter( 'wp_insert_post_data', array( $this, 'keep_unchanged_html' ), PHP_INT_MIN, 3 );
		add_filter( 'wp_insert_attachment_data', array( $this, 'keep_unchanged_html' ), PHP_INT_MIN, 3 );
	}

	/**
	 * Checks the types in claims, which can come from a plugin.
	 *
	 * PHP turns nearly everything into the number 1, which is often the ID of an administrator.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $claims What the authorization server says about a token.
	 * @return array|null The claims, with the ID of the user as a number, or null when something is wrong.
	 */
	private static function prepare_claims( $claims ) {
		if ( ! is_array( $claims ) || ! is_array( $claims['scopes'] ?? null ) ) {
			return null;
		}
		$user_id = $claims['user_id'] ?? null;
		if ( ! is_int( $user_id ) && ! ( is_string( $user_id ) && preg_match( '/^[1-9][0-9]*$/D', $user_id ) ) ) {
			return null;
		}
		$claims['user_id'] = (int) $user_id;
		return $claims['user_id'] > 0 ? $claims : null;
	}

	/**
	 * Returns the resource that a token is for, when the token is valid on this site.
	 *
	 * @since 7.3.0
	 *
	 * @param array $claims What the authorization server says about the token.
	 * @return array|null The resource, or null when the token does not count.
	 */
	private static function get_valid_resource( $claims ) {
		$resource = null;
		foreach ( (array) ( $claims['resource'] ?? array() ) as $url ) {
			$resource = wp_get_protected_resource_for_url( $url );
			if ( $resource ) {
				break;
			}
		}
		if ( ! $resource || ! in_array( $claims['issuer'] ?? null, wp_get_protected_resource_authorization_servers( $resource ), true ) ) {
			return null;
		}

		$user = get_userdata( $claims['user_id'] );
		return $user && _wp_can_use_access_tokens( $user ) ? $resource : null;
	}

	/**
	 * Returns the error for a token that does not count here.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Error The error. It does not say why, because the reason only helps an attacker.
	 */
	private static function get_invalid_token_error() {
		return new WP_Error( 'invalid_token', __( 'The access token is not valid for this resource.' ), array( 'status' => 401 ) );
	}

	/**
	 * Returns what the authorization server says about the token.
	 *
	 * @since 7.3.0
	 *
	 * @return array The claims.
	 */
	public function get_claims() {
		return $this->claims;
	}

	/**
	 * Returns the scope that would have allowed what was refused.
	 *
	 * @since 7.3.0
	 *
	 * @return string|null The scope, or null when no scope would have helped.
	 */
	public function get_missing_scope() {
		return $this->missing_scope;
	}

	/**
	 * Checks if the token has a scope.
	 *
	 * @since 7.3.0
	 *
	 * @param string $scope The scope.
	 * @return bool Whether the token has it.
	 */
	public function allows( $scope ) {
		return in_array( $scope, $this->claims['scopes'], true );
	}

	/**
	 * Refuses a request before anything answers it.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed           $response The answer of something else, or null.
	 * @param WP_REST_Server  $server   The server.
	 * @param WP_REST_Request $request  The request that is dispatched.
	 * @return mixed The same value, or a response with an error.
	 */
	public function check_request( $response, $server, $request ) {
		$error = $this->get_error( $request );
		return $error ? rest_convert_error_to_response( $error ) : $response;
	}

	/**
	 * Refuses a request when its handler is known, and remembers that this handler runs now.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed           $response The response, or an error.
	 * @param array           $handler  The handler.
	 * @param WP_REST_Request $request  The request.
	 * @return mixed The same value, or an error. Then neither the permission check nor the handler run.
	 */
	public function enter_route( $response, $handler, $request ) {
		// What was refused before this has nothing to do with the request.
		$this->missing_scope = null;
		$error               = $this->get_error( $request );
		$this->requests[]    = $request;
		return $error ?? $response;
	}

	/**
	 * Notices that a handler is done.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed           $response The response.
	 * @param array           $handler  The handler.
	 * @param WP_REST_Request $request  The request.
	 * @return mixed The same value.
	 */
	public function leave_route( $response, $handler, $request ) {
		// Also without the requests inside of it that ended with an exception, because nothing says that they are done.
		$position = array_search( $request, $this->requests, true );
		if ( false !== $position ) {
			$this->requests = array_slice( $this->requests, 0, $position );
		}
		if ( is_wp_error( $response ) && 'insufficient_scope' === $response->get_error_code() ) {
			// The endpoints for posts give every error of a save the status 400.
			$response->add_data( array( 'status' => 403 ) );
			$this->missing_scope = $response->get_error_data()['scope'] ?? $this->missing_scope;
		}
		return $response;
	}

	/**
	 * Returns why the token does not allow a request.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_Error|null The error, or null when the token allows the request.
	 */
	private function get_error( $request ) {
		// The app chooses the requests in a batch, so it does not count as the code of a resource.
		$is_internal = $this->is_later;
		foreach ( $this->requests as $outer ) {
			$is_internal = $is_internal || ! preg_match( '#^/batch/v1$#i', $outer->get_route() );
		}
		$scope = in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ? 'read' : 'write';

		$resource = wp_get_protected_resource_for_route( $request->get_route() );
		if ( ! $is_internal && ( ! $resource || $resource['route'] !== $this->resource['route'] ) ) {
			return self::get_invalid_token_error();
		}
		if ( $resource && $resource['scope_callback'] ) {
			$scope = call_user_func( $resource['scope_callback'], $request );
		}
		return $this->allows( $scope ) ? null : $this->refuse( $scope );
	}

	/**
	 * Remembers which scope is missing, and returns the error for it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $scope The scope.
	 * @return WP_Error The error.
	 */
	private function refuse( $scope ) {
		$this->missing_scope = $scope;
		return new WP_Error( 'insufficient_scope', __( 'The app is not allowed to do this. The user can allow it when they connect the app again.' ), array( 'status' => 403 ) );
	}

	/**
	 * Refuses an ability that changes something when the token can only read.
	 *
	 * @since 7.3.0
	 *
	 * @param bool|WP_Error $permission   Whether the user can use the ability.
	 * @param string        $ability_name The name of the ability.
	 * @param mixed         $input        The input.
	 * @param WP_Ability    $ability      The ability.
	 * @return bool|WP_Error The same value, or an error.
	 */
	public function check_ability( $permission, $ability_name, $input, $ability ) {
		$annotations = (array) $ability->get_meta_item( 'annotations', array() );
		$scope       = true === ( $annotations['readonly'] ?? null ) ? 'read' : 'write';
		if ( true !== $permission || $this->allows( $scope ) ) {
			return $permission;
		}
		return $this->refuse( $scope );
	}

	/**
	 * Checks if WordPress may create something on its own while it answers a request.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $should_write Whether it should.
	 * @return bool Whether it should, and the token has the scope to write.
	 */
	public function allows_writing( $should_write ) {
		return $should_write && $this->allows( 'write' );
	}

	/**
	 * Takes the roles and capabilities out of the object of the current user that the token does not allow.
	 *
	 * It is for code that asks for a role, such as `administrator`, or reads the list of capabilities, in place of
	 * current_user_can(). It only changes this object: what is stored about the user, and what get_userdata() returns,
	 * stays the same.
	 *
	 * So code that changes the roles of the current user in a request with a token has to do it with get_userdata().
	 * With the object from wp_get_current_user(), `set_role()` adds the new role and keeps the old one, and
	 * `remove_role()` does nothing, because both first look at the roles in the object.
	 *
	 * @since 7.3.0
	 *
	 * @global WP_User $current_user The current user.
	 */
	public function limit_user() {
		global $current_user;

		if ( ! $current_user instanceof WP_User || $current_user->ID !== $this->claims['user_id'] || $this->allows( 'manage' ) ) {
			return;
		}
		$current_user->roles   = array();
		$current_user->allcaps = $this->filter_capabilities( $current_user->allcaps );
	}

	/**
	 * Returns the capabilities that somebody has through an app with some scopes. It is only to say that to people.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, bool> $caps   The capabilities of the user.
	 * @param string[]            $scopes The scopes.
	 * @return array<string, bool> What is left.
	 */
	public static function get_capabilities_with_scopes( $caps, $scopes ) {
		$guard = new self( array( 'scopes' => $scopes ), array() );
		return $guard->allows( 'manage' ) ? $caps : $guard->filter_capabilities( $caps );
	}

	/**
	 * Takes the capabilities away that a token without the scope 'manage' does not allow.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, bool> $caps The capabilities of the user.
	 * @return array<string, bool> What is left.
	 */
	private function filter_capabilities( $caps ) {
		return array_filter(
			array_intersect_key( $caps, $this->get_content_capabilities() ),
			fn( $cap ) => $this->allows( 'write' ) || ! self::is_writing_capability( $cap ),
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Checks if a capability is only for changing something. Reading a draft needs the ones to edit.
	 *
	 * @since 7.3.0
	 *
	 * @param string $cap The primitive capability.
	 * @return bool Whether it is.
	 */
	private static function is_writing_capability( $cap ) {
		return 'upload_files' === $cap || str_starts_with( $cap, 'delete_' ) || str_starts_with( $cap, 'publish_' );
	}

	/**
	 * Takes away the capabilities that are not in a scope of the token.
	 *
	 * Without the scope 'manage', only capabilities that are known to be about content count. So one that a
	 * plugin has for its settings is not in there, without a list of plugins.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $caps    The primitive capabilities that are needed.
	 * @param string   $cap     The capability that something asked for.
	 * @param int      $user_id The ID of the user.
	 * @param array    $args    What it is about, such as the ID of a post.
	 * @return string[] The capabilities, with one that nobody has when the token does not allow it.
	 */
	public function check_capability( $caps, $cap, $user_id, $args ) {
		if ( (int) $user_id !== $this->claims['user_id'] || in_array( 'do_not_allow', $caps, true ) ) {
			return $caps;
		}

		// With another password, email address or application password, someone could log in after the token has ended.
		$is_account = in_array( $cap, array( 'edit_user', 'delete_user', 'remove_user', 'promote_user' ), true );
		// WordPress always passes an ID. PHP would turn the object of a user into the number 1.
		$is_own_account = $is_account && isset( $args[0] ) && ( ! is_numeric( $args[0] ) || (int) $args[0] === $this->claims['user_id'] );
		if ( $is_own_account || str_contains( $cap, '_app_password' ) || 'manage_connected_apps' === $cap ) {
			$caps[] = 'do_not_allow';
			return $caps;
		}

		if ( $this->allows( 'manage' ) ) {
			return $caps;
		}

		if ( $is_account || array_diff( $caps, array_keys( $this->get_content_capabilities() ) ) ) {
			$scope = 'manage';
		} elseif ( ! $this->allows( 'write' ) && array_filter( $caps, array( __CLASS__, 'is_writing_capability' ) ) ) {
			$scope = 'write';
		} else {
			return $caps;
		}

		// Not the current user, whose object has fewer capabilities now.
		$user = get_userdata( $user_id );
		if ( $user && ( ! array_diff( $caps, array_keys( array_filter( $user->allcaps ) ) ) || ( is_multisite() && is_super_admin( $user_id ) ) ) ) {
			$this->missing_scope = $scope;
		}
		$caps[] = 'do_not_allow';
		return $caps;
	}

	/**
	 * Refuses to save a post when WordPress would remove some of its HTML.
	 *
	 * @since 7.3.0
	 *
	 * @param bool|WP_Error $is_empty Whether the post is empty.
	 * @param array         $postarr  The filtered data. Not used, because plugins filter it too.
	 * @param array         $original The slashed data from before the filters.
	 * @return bool|WP_Error The same value, or an error.
	 */
	public function check_html( $is_empty, $postarr, $original ) {
		if ( is_wp_error( $is_empty ) || ! $this->is_html_filtered_because_of_scope() ) {
			return $is_empty;
		}

		$stored  = null;
		$is_kept = false;
		$names   = array();
		foreach ( $this->get_filtered_fields( $original ) as $field => $values ) {
			$removed = WP_Removed_Html::find( $values['before'], $values['after'] );
			if ( array() === $removed ) {
				continue;
			}
			$stored = $stored ?? $this->get_stored_fields( $original );
			if ( isset( $stored[ $field ] ) && $stored[ $field ] === $values['before'] ) {
				$is_kept = true;
				continue;
			}
			$names = array_merge( $names, $removed ?? array( __( 'markup that WordPress can not compare' ) ) );
		}
		if ( ! $names && $is_kept && self::is_more_visible( $stored, $original ) ) {
			$this->missing_scope = 'manage';
			return new WP_Error(
				'insufficient_scope',
				sprintf(
					/* translators: %s: The address where someone can edit the post. */
					__( 'Nothing was saved, because the post has HTML that the app is not allowed to show to more people. The user can check and publish it here: %s' ),
					get_edit_post_link( (int) $original['ID'], 'raw' )
				),
				array(
					'status' => 403,
					'scope'  => 'manage',
				)
			);
		}
		if ( ! $names ) {
			return $is_empty;
		}

		$this->missing_scope = 'manage';
		return new WP_Error(
			'insufficient_scope',
			sprintf(
				/* translators: %s: A list of HTML, such as "<iframe>, onclick (<button>)". */
				__( 'Nothing was saved, because the app is not allowed to save this HTML, and it would be lost: %s. The user can allow it with “Manage the site” when they connect the app again.' ),
				implode( ', ', array_slice( array_unique( $names ), 0, 5 ) )
			),
			array(
				'status' => 403,
				'scope'  => 'manage',
			)
		);
	}

	/**
	 * Checks if a save shows a post to more people.
	 *
	 * An administrator can have put a post with bad HTML into the trash or into a draft on purpose.
	 *
	 * @since 7.3.0
	 *
	 * @param array $stored   The fields in the database.
	 * @param array $original The slashed data from before the filters.
	 * @return bool Whether it does.
	 */
	private static function is_more_visible( $stored, $original ) {
		if ( empty( $original['ID'] ) ) {
			// A new revision. Only people who can edit the post see it.
			return false;
		}
		$old = $stored['post_status'];
		// As WordPress is going to save it.
		$new = sanitize_key( $original['post_status'] ?? 'draft' );
		if ( $old !== $new && ( 'future' === $new || is_post_status_viewable( $new )
			|| ( in_array( $old, array( 'private', 'trash' ), true ) && ! in_array( $new, array( 'private', 'trash' ), true ) ) )
		) {
			return true;
		}
		// Another date, which can be an earlier one.
		if ( 'future' === $old && 'future' === $new
			&& ( ( $original['post_date'] ?? '' ) !== $stored['post_date'] || ( $original['post_date_gmt'] ?? '' ) !== $stored['post_date_gmt'] )
		) {
			return true;
		}
		// A file is as visible as the post that it belongs to.
		if ( 'inherit' === $old && 'revision' !== $stored['post_type'] && (int) ( $original['post_parent'] ?? 0 ) !== (int) $stored['post_parent'] ) {
			return true;
		}
		return '' !== $stored['post_password'] && wp_unslash( (string) ( $original['post_password'] ?? '' ) ) !== $stored['post_password'];
	}

	/**
	 * Leaves a post in the trash when check_html() is going to refuse the save.
	 *
	 * WordPress deletes the status from before the trash first, so it would be lost although the post stays there.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post|false|null $check Null to go on.
	 * @param WP_Post            $post  The post.
	 * @return WP_Post|false|null The same value, or false.
	 */
	public function check_untrash( $check, $post ) {
		if ( null !== $check || ! $this->is_html_filtered_because_of_scope() ) {
			return $check;
		}
		foreach ( $this->get_filtered_fields( wp_slash( $post->to_array() ) ) as $values ) {
			if ( array() !== WP_Removed_Html::find( $values['before'], $values['after'] ) ) {
				$this->missing_scope = 'manage';
				return false;
			}
		}
		return $check;
	}

	/**
	 * Puts back what is stored already into a field that does not change.
	 *
	 * Otherwise a new title would remove HTML from the content, because WordPress filters all fields again. It is only for
	 * the fields of this one save, compared with the database, and for the same post. A new revision can keep what its own
	 * post has at this moment. A new post and a copy have nothing that is stored.
	 *
	 * @since 7.3.0
	 *
	 * @param array $data     The slashed data that WordPress is going to save.
	 * @param array $postarr  The filtered data.
	 * @param array $original The slashed data from before the filters.
	 * @return array The data.
	 */
	public function keep_unchanged_html( $data, $postarr, $original ) {
		if ( ! $this->is_html_filtered_because_of_scope() ) {
			return $data;
		}
		$stored = null;
		foreach ( $this->get_filtered_fields( $original ) as $field => $values ) {
			$stored = $stored ?? $this->get_stored_fields( $original );
			if ( isset( $stored[ $field ] ) && $stored[ $field ] === $values['before'] ) {
				$data[ $field ] = wp_slash( $stored[ $field ] );
			}
		}
		return $data;
	}

	/**
	 * Checks if WordPress filters HTML only because the token does not have the scope for it.
	 *
	 * An author and an administrator of a site in a network can never save all HTML. No scope would help them.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether the user could save it without the token.
	 */
	private function is_html_filtered_because_of_scope() {
		if ( get_current_user_id() !== $this->claims['user_id'] || $this->allows( 'manage' ) || false === has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
			return false;
		}
		// All other rules count, such as those of a plugin that lets nobody save all HTML.
		remove_filter( 'map_meta_cap', array( $this, 'check_capability' ), PHP_INT_MAX );
		try {
			return user_can( $this->claims['user_id'], 'unfiltered_html' );
		} finally {
			add_filter( 'map_meta_cap', array( $this, 'check_capability' ), PHP_INT_MAX, 4 );
		}
	}

	/**
	 * Returns the fields of a post that the filter for HTML changes.
	 *
	 * It runs the same filters as kses_init_filters(), and not those of plugins.
	 *
	 * @since 7.3.0
	 *
	 * @param array $original The slashed data from before the filters.
	 * @return array[] The text `before` and `after`, without slashes, keyed by the field.
	 */
	private function get_filtered_fields( $original ) {
		$fields = array();
		foreach ( array( 'post_title', 'post_excerpt', 'post_content', 'post_content_filtered' ) as $field ) {
			$before = isset( $original[ $field ] ) && is_scalar( $original[ $field ] ) ? wp_unslash( (string) $original[ $field ] ) : '';
			if ( '' === $before ) {
				continue;
			}
			if ( 'post_title' === $field ) {
				$after = wp_kses( $before, 'title_save_pre' );
			} else {
				$after = 'post_excerpt' === $field ? $before : wp_unslash( wp_filter_global_styles_post( wp_slash( $before ) ) );
				$after = wp_kses( $after, 'post' );
			}
			if ( $after !== $before ) {
				$fields[ $field ] = array(
					'before' => $before,
					'after'  => $after,
				);
			}
		}
		return $fields;
	}

	/**
	 * Reads the fields of the post that is saved, from the database and not from the object cache.
	 *
	 * For a new revision, these are the fields of its post. A revision that exists only has its own.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array $original The slashed data from before the filters.
	 * @return string[] The fields. Empty for a new post, and when the type of the post changes.
	 */
	private function get_stored_fields( $original ) {
		global $wpdb;

		$type = $original['post_type'] ?? 'post';
		$id   = (int) ( $original['ID'] ?? 0 );
		if ( ! $id && 'revision' === $type ) {
			$id   = (int) ( $original['post_parent'] ?? 0 );
			$type = null;
		}
		if ( ! $id ) {
			return array();
		}
		$stored = $wpdb->get_row(
			$wpdb->prepare( "SELECT post_type, post_status, post_password, post_parent, post_date, post_date_gmt, post_title, post_excerpt, post_content, post_content_filtered FROM $wpdb->posts WHERE ID = %d", $id ),
			ARRAY_A
		);
		// A revision has no revisions of its own.
		$is_same = $stored && ( null === $type ? 'revision' !== $stored['post_type'] : $type === $stored['post_type'] );
		if ( 'revision' === $type && (int) ( $original['post_parent'] ?? 0 ) !== (int) ( $stored['post_parent'] ?? 0 ) ) {
			// It would be in the history of another post.
			return array();
		}
		return $is_same ? $stored : array();
	}

	/**
	 * Returns the capabilities that are about content: posts of all types, their terms, media, comments and
	 * the design.
	 *
	 * @since 7.3.0
	 *
	 * @global WP_Post_Type[] $wp_post_types List of post types.
	 * @global WP_Taxonomy[]  $wp_taxonomies List of taxonomies.
	 *
	 * @return array<string, true> The capabilities, as keys.
	 */
	private function get_content_capabilities() {
		global $wp_post_types, $wp_taxonomies;

		$content_types = count( (array) $wp_post_types ) + count( (array) $wp_taxonomies );
		if ( null !== $this->content_capabilities && $content_types === $this->content_types ) {
			return $this->content_capabilities;
		}
		$this->content_types = $content_types;

		$caps = array();
		foreach ( array_merge( (array) $wp_post_types, (array) $wp_taxonomies ) as $type ) {
			$caps = array_merge( $caps, array_values( (array) $type->cap ) );
		}
		/*
		 * Some post types belong to a settings screen, and use its capability, or the name of a role. Only the names
		 * that taxonomies have for their terms can start with `manage_`.
		 */
		$caps = preg_grep( '/manage_(?!([a-z0-9_-]+_)?(categories|tags|terms)$)|_options/i', $caps, PREG_GREP_INVERT );
		$caps = array_diff( $caps, self::MANAGE_CAPABILITIES, array_keys( wp_roles()->roles ) );
		$caps = array_merge( $caps, array( 'exist', 'read', 'upload_files', 'moderate_comments', 'edit_theme_options' ) );

		$this->content_capabilities = array_fill_keys( $caps, true );
		return $this->content_capabilities;
	}
}
