<?php
/**
 * A login with open steps.
 *
 * @package WordPress
 */

/**
 * The login of someone who gave the right password, or came from another way to log in, and still has to do
 * something, such as entering a code.
 *
 * WP_Session_Tokens::create() starts it. The session has `pending` then, so it is no session for anything in
 * WordPress. The browser gets a cookie of its own for it, and none of the cookies of a login. After the last step,
 * this session is deleted, and a new one starts.
 *
 * Plugins do not need this class, see wp_register_login_step().
 *
 * @access private
 */
final class WP_Pending_Login {
	/**
	 * The time for all steps, in seconds.
	 */
	const LIFETIME = 10 * MINUTE_IN_SECONDS;

	/**
	 * How many wrong answers end the login.
	 *
	 * The limit for guessing is WP_Login_Limit, which counts over all logins of a user.
	 */
	const MAX_FAILURES = 10;

	/**
	 * How often someone can come back from another way to log in without having seen the step.
	 */
	const MAX_UNSEEN = 3;

	/**
	 * What belongs to a single session, and not to the login.
	 */
	const SESSION_KEYS = array( 'pending', 'login_steps', 'login_method', 'expiration', 'ip', 'ua', 'login' );

	/**
	 * The login that this request has started.
	 */
	private static ?WP_Pending_Login $held = null;

	/**
	 * The way to log in that wp_finish_login() uses for a user.
	 *
	 * @var array{user_id: int, method: string, second_factor: bool}|null
	 */
	private static ?array $method = null;

	/**
	 * The steps that are done, while a login finishes. Null at any other time.
	 *
	 * @var array{user_id: int, steps: array<string, int>, method: array}|null
	 */
	private static ?array $finishing = null;

	/**
	 * Whether `wp_login` runs for a login whose steps are done.
	 *
	 * Many plugins have a step of their own there: they end the session, print a page and exit. Later, they log the
	 * person in again. So the browser keeps the cookie of the finished login until then, or the steps of WordPress
	 * and those of the plugin would follow each other forever.
	 */
	private static bool $keeps_receipt = false;

	/**
	 * Whether the login has ended since this request has started.
	 */
	private bool $has_ended = false;

	private function __construct(
		public readonly WP_User $user,
		private string $token,
		private array $data
	) {}

	/**
	 * Returns what a new session needs: the steps that are done, and `pending` when others are open.
	 *
	 * @param int $user_id The user.
	 * @return array Values for the session.
	 */
	public static function get_session_values( int $user_id ): array {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return array();
		}

		if ( null !== self::$finishing && self::$finishing['user_id'] === $user_id ) {
			$done   = self::$finishing['steps'];
			$method = self::$finishing['method'];
		} else {
			$method = array(
				'method'        => '',
				'second_factor' => false,
			);
			if ( null !== self::$method && self::$method['user_id'] === $user_id ) {
				$method = array_intersect_key( self::$method, $method );
			}

			$done = self::get_steps_of_current_session( $user_id );
			if ( ! $done ) {
				$done = self::get_steps_of_pending_login( $user_id );
			}
		}

		$values = $done ? array( 'login_steps' => $done ) : array();
		if ( '' !== $method['method'] ) {
			$values['login_method'] = $method;
		}
		$open = array_unique( array_merge( array_keys( wp_get_open_login_steps( $user, array_keys( $done ), $method ) ), array_diff( _wp_get_missing_login_steps(), array_keys( $done ) ) ) );
		if ( $open ) {
			$values['pending'] = array(
				'steps'    => $done,
				'open'     => array_values( $open ),
				'method'   => $method,
				'password' => self::hash_password( $user ),
				'failures' => 0,
				'shown'    => false,
			);
		}

		return $values;
	}

	/**
	 * Says how a user logs in, for the session that comes next.
	 *
	 * @param int    $user_id       The user.
	 * @param string $method        The name of the way to log in.
	 * @param bool   $second_factor Whether it has checked a second factor.
	 */
	public static function set_method( int $user_id, string $method, bool $second_factor ): void {
		self::$method = compact( 'user_id', 'method', 'second_factor' );
	}

	/**
	 * Returns the steps of the session that this browser has already.
	 *
	 * Someone who is logged in can log in once more, for example in a shop, and is not asked again.
	 */
	private static function get_steps_of_current_session( int $user_id ): array {
		if ( empty( $_COOKIE[ LOGGED_IN_COOKIE ] ) || wp_validate_auth_cookie( '', 'logged_in' ) !== $user_id ) {
			return array();
		}

		$session = WP_Session_Tokens::get_instance( $user_id )->get( wp_get_session_token() );
		return is_array( $session['login_steps'] ?? null ) ? $session['login_steps'] : array();
	}

	/**
	 * Returns the steps that this person has done in this browser, in a login that is not finished.
	 *
	 * They count when the person logs in again: after a plugin has stopped the login at its end, see $keeps_receipt,
	 * or has led away from it, see _wp_show_login_step_early().
	 */
	private static function get_steps_of_pending_login( int $user_id ): array {
		$login = self::get_from_cookie();
		if ( ! $login || $login->user->ID !== $user_id ) {
			return array();
		}

		// Another login must not make them last longer.
		return array_filter( $login->data['steps'], static fn( $time ) => is_int( $time ) && $time > time() - self::LIFETIME );
	}

	/**
	 * Holds a login in place of sending its cookies, when it has open steps.
	 *
	 * @param int    $user_id    The user.
	 * @param string $token      The token of the session.
	 * @param bool   $remember   Whether to remember the user.
	 * @param bool   $secure     Whether the cookies are only for HTTPS.
	 * @param int    $expiration When the login ends, as a timestamp.
	 * @return bool Whether the login has open steps.
	 */
	public static function hold( int $user_id, string $token, bool $remember, bool $secure, int $expiration ): bool {
		$login = self::get( $user_id, $token );
		if ( ! $login ) {
			// A second login in this request can have no open steps.
			self::$held = null;
			return false;
		}

		$previous = self::get_from_cookie();
		$unseen   = 0;
		if ( $previous && $previous->token !== $token ) {
			$previous->destroy();
			if ( ! $previous->was_shown() && $previous->user->ID === $user_id ) {
				$unseen = (int) ( $previous->data['unseen'] ?? 0 ) + 1;
			}
		}

		$login->save(
			array(
				'remember' => $remember,
				'secure'   => $secure,
				'length'   => $expiration - time(),
				'unseen'   => $unseen,
			)
		);

		// Another person can be logged in here. A login always replaces the one before it.
		if ( ! empty( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
			wp_clear_auth_cookie();
		}

		self::send_cookie( $user_id . '|' . $token, $secure );
		self::$held = $login;

		// Many plugins do this before they set the cookie.
		if ( get_current_user_id() === $user_id ) {
			wp_set_current_user( 0 );
		}

		if ( $unseen >= self::MAX_UNSEEN ) {
			$login->cancel();
			wp_die(
				__( 'You could not be logged in, because something on this site leads away from the next step of the login. This is often a plugin that sends everybody from the login to another website. Please tell the administrator of this site.' ),
				__( 'Log In' ),
				403
			);
		}

		return true;
	}

	/**
	 * Whether this request has started a login that has open steps.
	 *
	 * @param int|null $user_id Optional. Only for this user.
	 */
	public static function is_held( ?int $user_id = null ): bool {
		return null !== self::$held && ( null === $user_id || self::$held->user->ID === $user_id );
	}

	/**
	 * Returns the pending login of this browser.
	 */
	public static function get_current(): ?self {
		$login = self::get_from_cookie();
		return $login && ! $login->is_finished() ? $login : null;
	}

	private static function get_from_cookie(): ?self {
		$cookie = $_COOKIE[ PENDING_LOGIN_COOKIE ] ?? '';
		if ( ! is_string( $cookie ) || ! preg_match( '/^([1-9][0-9]*)\|([a-zA-Z0-9]{43})$/D', $cookie, $matches ) ) {
			return null;
		}

		return self::get( (int) $matches[1], $matches[2] );
	}

	/**
	 * Returns a pending login, or null when anything about it is not as expected.
	 */
	private static function get( int $user_id, string $token ): ?self {
		$user = get_userdata( $user_id );
		$data = $user ? WP_Session_Tokens::get_instance( $user_id )->get_pending( $token ) : null;

		if (
			! $data ||
			! is_array( $data['steps'] ?? null ) ||
			! is_array( $data['open'] ?? null ) ||
			! is_array( $data['method'] ?? null ) ||
			! is_int( $data['failures'] ?? null ) ||
			! is_string( $data['password'] ?? null ) ||
			// Someone has changed the password since.
			! hash_equals( $data['password'], self::hash_password( $user ) )
		) {
			return null;
		}

		return new self( $user, $token, $data );
	}

	/**
	 * Returns the step that is next, with its `name`, or null when all are done.
	 */
	public function get_step(): ?array {
		$steps = wp_get_open_login_steps( $this->user, array_keys( $this->data['steps'] ), $this->data['method'] );
		$name  = array_key_first( $steps );
		return null === $name ? null : array( 'name' => $name ) + $steps[ $name ];
	}

	/**
	 * Returns the ways to do a step.
	 *
	 * @param array $step The step.
	 * @return array[] The ways by name. Empty when it has only one.
	 */
	public function get_ways( array $step ): array {
		return $step['ways'] ? (array) call_user_func( $step['ways'], $this->user ) : array();
	}

	/**
	 * Returns the name of the way that this request is about, or an empty string when the step has only one.
	 *
	 * @param array $step The step.
	 */
	public function get_way( array $step ): string {
		$ways = $this->get_ways( $step );
		$way  = $_REQUEST['way'] ?? '';
		return is_string( $way ) && isset( $ways[ $way ] ) ? $way : (string) array_key_first( $ways );
	}

	/**
	 * Returns the names of steps that were open when the login has started, and that nothing registers in this request.
	 *
	 * Nobody knows if they are done, so the login can not finish.
	 *
	 * @return string[]
	 */
	public function get_missing_steps(): array {
		return array_diff( $this->data['open'], array_keys( $this->data['steps'] ), _wp_get_login_step_names() );
	}

	/**
	 * Reads the login again, because it can have ended while this request was busy: with a new password, with "Log out
	 * everywhere", or in another tab.
	 *
	 * @return bool Whether it is still there.
	 */
	private function refresh(): bool {
		clean_user_cache( $this->user->ID );
		wp_cache_delete( $this->user->ID, 'user_meta' );
		$login = self::get( $this->user->ID, $this->token );
		if ( $login ) {
			$this->data = $login->data;
		} else {
			$this->has_ended = true;
		}
		return null !== $login;
	}

	/**
	 * Gives the login a new token, and the browser a new cookie.
	 *
	 * Someone with the password could have put the cookie of their own login into this browser. What the person does
	 * here must not count for them.
	 */
	private function replace_token(): void {
		$token = WP_Session_Tokens::get_instance( $this->user->ID )->replace_pending( $this->token );
		if ( null === $token ) {
			$this->has_ended = true;
			return;
		}
		$this->token = $token;
		self::send_cookie( $this->user->ID . '|' . $token, ! empty( $this->data['secure'] ) );

		// A plugin can log the person in once more in this request.
		$_COOKIE[ PENDING_LOGIN_COOKIE ] = $this->user->ID . '|' . $token;
	}

	/**
	 * Returns the value that the form of a step sends. Another site and an old tab do not have it.
	 *
	 * @param string $step The name of the step.
	 */
	public function get_key( string $step ): string {
		return wp_hash( 'login_step|' . $step . '|' . $this->token, 'nonce' );
	}

	/**
	 * Checks an answer.
	 *
	 * @param array $step The step, from get_step().
	 * @return true|WP_Error True when the step is done. After an error, the login can be over, see is_over() and
	 *                       has_ended().
	 */
	public function submit( array $step ): true|WP_Error {
		$limit = WP_Login_Limit::take( $this->user );
		if ( is_wp_error( $limit ) ) {
			return $this->fail( $limit );
		}

		$result = call_user_func( $step['submit'], $this->user, $this->get_way( $step ) );

		if ( ! $this->refresh() ) {
			return new WP_Error( 'login_step_expired', __( 'Your login took too long. Please log in again.' ) );
		}

		if ( true === $result ) {
			WP_Login_Limit::give_back( $this->user );
			$this->save( array( 'steps' => array( $step['name'] => time() ) + $this->data['steps'] ) );
			$this->replace_token();
			return true;
		}

		if ( ! is_wp_error( $result ) ) {
			$result = new WP_Error( 'login_step_failed', __( 'That did not work. Please try again.' ) );
		}

		// Such as "A new code is on its way".
		if ( 'message' === $result->get_error_data() ) {
			WP_Login_Limit::give_back( $this->user );
			return $result;
		}

		return $this->fail( $result );
	}

	/**
	 * Counts a wrong answer, and ends the login after too many.
	 */
	private function fail( WP_Error $error ): WP_Error {
		$this->save( array( 'failures' => $this->data['failures'] + 1 ) );
		if ( $this->is_over() ) {
			$this->cancel();
		}

		return $error;
	}

	/**
	 * Whether all steps are done, and only a plugin has to finish. See $keeps_receipt.
	 */
	private function is_finished(): bool {
		return ! empty( $this->data['finished'] );
	}

	/**
	 * Whether there were too many wrong answers.
	 */
	public function is_over(): bool {
		return $this->data['failures'] >= self::MAX_FAILURES;
	}

	/**
	 * Whether the login has ended while this request was busy with it.
	 */
	public function has_ended(): bool {
		return $this->has_ended;
	}

	/**
	 * Whether this person has seen a step already.
	 */
	public function was_shown(): bool {
		return ! empty( $this->data['shown'] );
	}

	/**
	 * Whether this person has logged in before without seeing the step, because something led away from it.
	 */
	public function was_led_away(): bool {
		return ! empty( $this->data['unseen'] );
	}

	/**
	 * Remembers that this person has seen a step.
	 */
	public function mark_as_shown(): void {
		if ( ! $this->was_shown() ) {
			$this->save( array( 'shown' => true ) );
		}
	}

	/**
	 * Logs the person in, when no step is open.
	 *
	 * @return bool Whether they are logged in.
	 */
	public function finish(): bool {
		if ( ! $this->refresh() || $this->get_step() || $this->get_missing_steps() ) {
			return false;
		}

		// What a plugin has stored in the session so far, such as a token of its provider.
		$session = WP_Session_Tokens::get_instance( $this->user->ID )->get_pending_session( $this->token );
		$stored  = array_diff_key( (array) $session, array_flip( self::SESSION_KEYS ) );
		$attach  = static fn( $values ) => $stored + (array) $values;
		$length  = (int) ( $this->data['length'] ?? 0 );
		$expire  = static fn( $seconds ) => $length > 0 ? $length : $seconds;

		$this->save( array( 'finished' => true ) );
		$this->replace_token();
		self::$keeps_receipt = true;

		self::$held      = null;
		self::$finishing = array(
			'user_id' => $this->user->ID,
			'steps'   => $this->data['steps'],
			'method'  => $this->data['method'],
		);
		add_filter( 'attach_session_information', $attach );
		add_filter( 'auth_cookie_expiration', $expire, PHP_INT_MAX );
		try {
			wp_set_auth_cookie( $this->user->ID, ! empty( $this->data['remember'] ), $this->data['secure'] ?? '' );
			self::$finishing = null;
			remove_filter( 'attach_session_information', $attach );
			remove_filter( 'auth_cookie_expiration', $expire, PHP_INT_MAX );

			// A step can have opened in the meantime.
			if ( self::is_held() ) {
				return false;
			}

			WP_Login_Limit::clear( $this->user );
			_wp_after_login( $this->user );
		} finally {
			remove_filter( 'attach_session_information', $attach );
			remove_filter( 'auth_cookie_expiration', $expire, PHP_INT_MAX );
			self::$finishing     = null;
			self::$keeps_receipt = false;
		}

		$this->cancel();

		return true;
	}

	/**
	 * Ends the login.
	 */
	public function cancel(): void {
		$this->destroy();
		self::send_cookie( '', is_ssl() );
	}

	/**
	 * Ends the pending login of this browser, if there is one, because someone is logged in or has logged out.
	 */
	public static function forget(): void {
		if ( ! self::$keeps_receipt && isset( $_COOKIE[ PENDING_LOGIN_COOKIE ] ) ) {
			self::get_from_cookie()?->destroy();
			self::send_cookie( '', is_ssl() );
		}
	}

	private function destroy(): void {
		WP_Session_Tokens::get_instance( $this->user->ID )->destroy( $this->token );
	}

	/**
	 * Returns what a step has stored for this login, or null.
	 *
	 * @param string $name The name of the value.
	 */
	public function get_value( string $name ): mixed {
		return $this->data['values'][ $name ] ?? null;
	}

	/**
	 * Stores something for this login. It is gone after it.
	 *
	 * @param string $name  The name of the value.
	 * @param mixed  $value The value.
	 */
	public function set_value( string $name, mixed $value ): void {
		$this->save( array( 'values' => array( $name => $value ) + ( $this->data['values'] ?? array() ) ) );
	}

	/**
	 * Logs the person out everywhere else, and ends their other logins.
	 */
	public function destroy_other_sessions(): void {
		WP_Session_Tokens::get_instance( $this->user->ID )->destroy_others_than_pending( $this->token );
	}

	private function save( array $changes ): void {
		// A step can have stored something since.
		$manager    = WP_Session_Tokens::get_instance( $this->user->ID );
		$this->data = array_merge( $this->data, (array) $manager->get_pending( $this->token ), $changes );
		$manager->update_pending( $this->token, $this->data );
	}

	private static function send_cookie( string $value, bool $secure ): void {
		foreach ( array_unique( array( COOKIEPATH, SITECOOKIEPATH ) ) as $path ) {
			$options = array(
				'expires'  => 0,
				'path'     => $path,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => $secure,
				'httponly' => true,
			);
			if ( '' === $value ) {
				wp_remove_cookie( PENDING_LOGIN_COOKIE, $options );
			} else {
				wp_set_cookie( PENDING_LOGIN_COOKIE, $value, $options );
			}
		}
	}

	/**
	 * The stored password is a hash already. This only avoids a second copy of it in the database.
	 */
	private static function hash_password( WP_User $user ): string {
		return hash( 'sha256', $user->user_pass );
	}
}
