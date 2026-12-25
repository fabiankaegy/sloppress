<?php
/**
 * The limit for wrong answers in the steps of a login.
 *
 * @package WordPress
 */

/**
 * Counts the wrong answers of each user, and makes them wait longer after every five.
 *
 * It counts over all logins and all sites of a network. Only someone who knows the password gets to a step, so nobody
 * else can make a user wait. After ten wrong answers, the user gets an email, because then someone else may know it.
 *
 * A new password ends the wait, once a day, because someone who had the old one could make the user wait again and again.
 *
 * An answer counts before the check, and in one change of the database, so answers at the same moment do not get more
 * tries. There is one row for each user who has ever given a wrong answer.
 *
 * @access private
 */
final class WP_Login_Limit {
	/**
	 * After how many wrong answers someone has to wait.
	 */
	const TRIES = 5;

	/**
	 * The first wait, in seconds. Each one after it is twice as long.
	 */
	const FIRST_WAIT = MINUTE_IN_SECONDS;

	const LONGEST_WAIT = HOUR_IN_SECONDS;

	/**
	 * After how many wrong answers the user gets an email.
	 */
	const TRIES_BEFORE_EMAIL = 10;

	/**
	 * Takes one try. Call give_back() when the answer is right or when it was none, and clear() when the user is in.
	 *
	 * @param WP_User $user The user.
	 * @return true|WP_Error An error when the user has to wait. The answer must not be checked then.
	 */
	public static function take( WP_User $user ): true|WP_Error {
		$is_warning = false;
		$state      = self::change(
			self::get_name( $user->ID ),
			static function ( array $state ) use ( &$is_warning ) {
				$now = time();
				if ( $state['from'] > $now ) {
					return null;
				}
				$count = $state['last'] > $now - DAY_IN_SECONDS ? $state['count'] + 1 : 1;
				$wait  = 0 === $count % self::TRIES
					? min( self::LONGEST_WAIT, self::FIRST_WAIT * 2 ** min( 20, $count / self::TRIES - 1 ) )
					: 0;

				$is_warning = $count >= self::TRIES_BEFORE_EMAIL && $state['warned'] <= $now - DAY_IN_SECONDS;
				return array(
					'from'   => $wait ? $now + $wait : 0,
					'count'  => $count,
					'last'   => $now,
					'warned' => $is_warning ? $now : $state['warned'],
				);
			}
		);

		if ( ! $state ) {
			$from = self::read( $user->ID )['from'];
			return new WP_Error(
				'login_step_wait',
				sprintf(
					/* translators: %s: A time, such as "4 minutes". */
					__( '<strong>Error:</strong> There were too many wrong answers. Please try again in %s.' ),
					human_time_diff( time(), max( $from, time() + 1 ) )
				)
			);
		}

		if ( $is_warning ) {
			self::warn( $user );
		}

		return true;
	}

	/**
	 * Gives a try back, because the answer was right, or because it was none, such as asking for a new code.
	 *
	 * @param WP_User $user The user.
	 */
	public static function give_back( WP_User $user ): void {
		self::change(
			self::get_name( $user->ID ),
			static fn( array $state ) => array(
				// The wait came with this try.
				'from'  => $state['count'] > 0 && 0 === $state['count'] % self::TRIES ? 0 : $state['from'],
				'count' => max( 0, $state['count'] - 1 ),
			)
		);
	}

	/**
	 * Forgets the wrong answers, when the user is in.
	 *
	 * Not after each step: someone could answer an easy one to get new tries for the code after it.
	 *
	 * @param WP_User $user The user.
	 */
	public static function clear( WP_User $user ): void {
		self::change(
			self::get_name( $user->ID ),
			static fn() => array(
				'from'   => 0,
				'count'  => 0,
				'last'   => 0,
				'warned' => 0,
			)
		);
	}

	/**
	 * Ends the wait after a new password, once a day.
	 *
	 * The wrong answers still count, so whoever can read the emails of the user gets five more tries, and not more.
	 *
	 * @param WP_User $user The user.
	 */
	public static function end_wait( WP_User $user ): void {
		self::change(
			self::get_name( $user->ID ),
			static fn( array $state ) => $state['from'] <= time() || $state['ended'] > time() - DAY_IN_SECONDS ? null : array(
				'from'  => 0,
				'ended' => time(),
			)
		);
	}

	/**
	 * Changes the row, unless another request has done it in the meantime. Then it tries again with the new values.
	 *
	 * @param string   $name   The name of the row.
	 * @param callable $change Gets the state and returns what is different, or null to leave it.
	 * @return array|null The new state, or null when nothing was changed.
	 */
	private static function change( string $name, callable $change ): ?array {
		global $wpdb;

		$table = self::get_table();
		for ( $i = 0; $i < 50; $i++ ) {
			$old   = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $table, $name ) );
			$state = self::parse( $old );
			$new   = $change( $state );
			if ( ! $new ) {
				return null;
			}

			$new   = array_merge( $state, $new );
			$value = implode( ':', $new );
			if ( $value === $old ) {
				return $new;
			}
			$changed = null === $old
				? $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $table, $name, $value ) )
				: $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s', $table, $value, $name, $old ) );
			if ( 1 === $changed ) {
				return $new;
			}
			usleep( random_int( 1000, 10000 ) );
		}

		return null;
	}

	/**
	 * Returns the state of a user.
	 *
	 * @param int $user_id The user.
	 * @return array{from: int, count: int, last: int, warned: int, ended: int} From when on they can answer, how many
	 *                                             wrong answers there were, and the times of the last one, of the email
	 *                                             about them, and of the last new password that has ended a wait.
	 */
	public static function read( int $user_id ): array {
		global $wpdb;

		return self::parse( $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', self::get_table(), self::get_name( $user_id ) ) ) );
	}

	private static function parse( ?string $value ): array {
		$names = array( 'from', 'count', 'last', 'warned', 'ended' );
		$parts = array_map( 'intval', explode( ':', (string) $value ) );

		return array_combine( $names, array_slice( array_pad( $parts, count( $names ), 0 ), 0, count( $names ) ) );
	}

	private static function get_name( int $user_id ): string {
		return '_login_limit_' . $user_id;
	}

	/**
	 * Returns the options of the main site, because a user is the same person on all sites.
	 */
	private static function get_table(): string {
		global $wpdb;

		return is_multisite() ? $wpdb->get_blog_prefix( get_main_site_id() ) . 'options' : $wpdb->options;
	}

	private static function warn( WP_User $user ): void {
		$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		wp_mail(
			$user->user_email,
			/* translators: %s: Name of the site. */
			sprintf( __( '[%s] Someone may know your password' ), $site ),
			sprintf(
				/* translators: 1: Username, 2: URL of the site. */
				__( "Someone has entered the right password for the account %1\$s on %2\$s, and then many wrong answers to the question after it. They did not get in.\n\nIf it was not you, please change your password now. If you have to wait because of the wrong answers, a new password ends that too." ),
				$user->user_login,
				home_url()
			)
		);
	}
}
