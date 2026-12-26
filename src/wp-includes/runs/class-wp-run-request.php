<?php
/**
 * Runs: WP_Run_Request class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Keeps what somebody sent away from the work that goes on in their request.
 *
 * A run goes on in the request of a visitor, of WP-Cron, or of another tab, with the rights of its owner. Many plugins
 * read `$_POST` on hooks such as `save_post`, and would store what a stranger has sent.
 *
 * PHP itself still has the address, the cookies and the headers, for `filter_input()`, `getenv()` and `getallheaders()`. And
 * a plugin can have copied something before the work starts.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Run_Request {

	/**
	 * Entries of `$_SERVER` that a client decides. All others belong to the server, such as its settings.
	 *
	 * @since 7.3.0
	 */
	const FROM_CLIENT = '/^(REDIRECT_)*(HTTP_|PHP_AUTH_|AUTH_|LOGON_USER$|REMOTE_|CONTENT_|CERT_|SSL_CLIENT_|SSL_TLS_SNI$|QUERY_STRING$|REQUEST_URI$|DOCUMENT_URI$|SCRIPT_UR[LI]$|UNENCODED_URL$|URL$|PATH_INFO$|ORIG_PATH_INFO$|PATH_TRANSLATED$)/';

	/**
	 * Globals that WordPress makes from the request, next to one for each query variable.
	 *
	 * @since 7.3.0
	 */
	const GLOBALS = array( 'wp', 'wp_query', 'wp_the_query', 'post', 'posts', 'query_string', 'request', 'HTTP_RAW_POST_DATA' );

	/**
	 * Whether the code that called this needs the request again.
	 *
	 * @since 7.3.0
	 */
	private static bool $is_kept = false;

	/**
	 * Whether somebody sent a body with this request. PHP can not forget it: `php://input` and `filter_input()` still
	 * have it, whatever is in `$_POST`. The method says nothing: WordPress opens WP-Cron with an empty POST.
	 *
	 * @since 7.3.0
	 */
	public static function has_body(): bool {
		return (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 0
			|| $_POST
			|| $_FILES
			|| '' !== (string) file_get_contents( 'php://input', false, null, 0, 1 );
	}

	/**
	 * Makes this request look like an empty one that the site sends to itself.
	 *
	 * @since 7.3.0
	 */
	public static function forget(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		$_COOKIE  = array();
		$_FILES   = array();
		if ( ! self::$is_kept && PHP_SESSION_ACTIVE === session_status() ) {
			session_write_close();
		}
		// PHP would store the empty one when it ends during the work.
		if ( isset( $_SESSION ) && PHP_SESSION_ACTIVE !== session_status() ) {
			$_SESSION = array();
		}

		foreach ( array_keys( $_SERVER ) as $name ) {
			if ( preg_match( self::FROM_CLIENT, $name ) ) {
				unset( $_SERVER[ $name ] );
			}
		}
		if ( 'cli' !== PHP_SAPI ) {
			// Some servers make these from the address.
			unset( $_SERVER['argv'], $_SERVER['argc'], $GLOBALS['argv'], $GLOBALS['argc'] );
		}
		$url  = wp_parse_url( admin_url( 'admin-ajax.php' ) );
		$host = $url['host'] ?? 'localhost';
		// Much code reads these without a check.
		$_SERVER['HTTP_HOST']       = $host . ( isset( $url['port'] ) ? ':' . $url['port'] : '' );
		$_SERVER['SERVER_NAME']     = $host;
		$_SERVER['HTTP_USER_AGENT'] = 'WordPress/' . wp_get_wp_version();
		$_SERVER['REMOTE_ADDR']     = $_SERVER['SERVER_ADDR'] ?? '127.0.0.1';
		$_SERVER['REQUEST_METHOD']  = 'GET';
		$_SERVER['REQUEST_URI']     = $url['path'] ?? '/';
		$_SERVER['PHP_SELF']        = $_SERVER['REQUEST_URI'];
		$_SERVER['QUERY_STRING']    = '';

		foreach ( self::get_globals() as $name ) {
			// WP::register_globals() makes no objects of what somebody sent. Those with the same name are from plugins.
			if ( ! is_object( $GLOBALS[ $name ] ?? null ) ) {
				unset( $GLOBALS[ $name ] );
			}
		}
		// Copies, because who called this can have the others.
		$GLOBALS['wp_the_query'] = new WP_Query();
		$GLOBALS['wp_query']     = $GLOBALS['wp_the_query']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- It is from the request.
		$GLOBALS['post']         = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The same.
		if ( isset( $GLOBALS['wp'] ) ) {
			$wp                = clone $GLOBALS['wp'];
			$wp->query_vars    = array();
			$wp->query_string  = '';
			$wp->request       = '';
			$wp->matched_rule  = '';
			$wp->matched_query = '';
			$GLOBALS['wp']     = $wp; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The same.
		}
		// What WP_REST_Server::get_raw_data() returns.
		$GLOBALS['HTTP_RAW_POST_DATA'] = '';
	}

	/**
	 * Returns the names of the globals that WordPress makes from the request.
	 *
	 * @since 7.3.0
	 *
	 * @return string[]
	 */
	private static function get_globals(): array {
		$wp = $GLOBALS['wp'] ?? null;
		return array_merge( self::GLOBALS, $wp instanceof WP ? array_merge( $wp->public_query_vars, $wp->private_query_vars ) : array() );
	}

	/**
	 * Calls a function that can forget the request, and brings it back for the code that called this.
	 *
	 * Only for code that works on a run in the middle of its own request, and goes on after that.
	 *
	 * @since 7.3.0
	 *
	 * @param callable $callback The function.
	 */
	public static function keep( callable $callback ): void {
		$request = array( $_GET, $_POST, $_REQUEST, $_COOKIE, $_FILES, $_SERVER, $_SESSION ?? null );
		$names   = self::get_globals();
		$globals = array_intersect_key( $GLOBALS, array_flip( $names ) );
		$is_kept = self::$is_kept;

		self::$is_kept = true;
		try {
			$callback();
		} finally {
			self::$is_kept = $is_kept;
			list( $_GET, $_POST, $_REQUEST, $_COOKIE, $_FILES, $_SERVER ) = $request;
			if ( null !== $request[6] ) {
				$_SESSION = $request[6];
			}
			foreach ( $names as $name ) {
				if ( array_key_exists( $name, $globals ) ) {
					$GLOBALS[ $name ] = $globals[ $name ];
				} else {
					unset( $GLOBALS[ $name ] );
				}
			}
		}
	}
}
