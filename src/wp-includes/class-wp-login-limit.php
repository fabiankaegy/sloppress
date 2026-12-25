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
	 * Emails with a code for each user and hour, and for each of their addresses on the internet.
	 */
	const EMAILS             = 20;
	const EMAILS_PER_ADDRESS = 5;

	/**
	 * Takes one email with a code.
	 *
	 * Someone else who knows the password can use up the emails of their own address, but not at once those of the user.
	 *
	 * @param WP_User $user The user.
	 * @return bool Whether it can be sent.
	 */
	public static function take_email( WP_User $user ): bool {
		$key   = 'login_emails_' . md5( $user->ID . '|' . ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$count = (int) get_site_transient( $key ) + 1;
		if ( $count > self::EMAILS_PER_ADDRESS ) {
			return false;
		}

		$hour  = intdiv( time(), HOUR_IN_SECONDS );
		$state = self::change(
			"_login_emails_$user->ID",
			static function ( array $state ) use ( $hour ) {
				$count = $state['from'] === $hour ? $state['count'] + 1 : 1;
				return $count > self::EMAILS ? null : array(
					'from'  => $hour,
					'count' => $count,
					'last'  => 0,
				);
			}
		);
		if ( ! $state ) {
			return false;
		}

		set_site_transient( $key, $count, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Takes one try. Call clear() when the answer is right, or give_back() when it was no answer.
	 *
	 * @param WP_User $user The user.
	 * @return true|WP_Error An error when the user has to wait. The answer must not be checked then.
	 */
	public static function take( WP_User $user ): true|WP_Error {
		$state = self::change(
			self::get_name( $user->ID ),
			static function ( array $state ) {
				$now = time();
				if ( $state['from'] > $now ) {
					return null;
				}
				$count = $state['last'] > $now - DAY_IN_SECONDS ? $state['count'] + 1 : 1;
				$wait  = 0 === $count % self::TRIES
					? min( self::LONGEST_WAIT, self::FIRST_WAIT * 2 ** min( 20, $count / self::TRIES - 1 ) )
					: 0;
				return array(
					'from'  => $wait ? $now + $wait : 0,
					'count' => $count,
					'last'  => $now,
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

		if ( self::TRIES_BEFORE_EMAIL === $state['count'] ) {
			self::warn( $user );
		}

		return true;
	}

	/**
	 * Gives a try back, because it was no answer, such as asking for a new code.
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
				'last'  => $state['last'],
			)
		);
	}

	/**
	 * Forgets the wrong answers, after a right one.
	 *
	 * @param WP_User $user The user.
	 */
	public static function clear( WP_User $user ): void {
		self::change(
			self::get_name( $user->ID ),
			static fn() => array(
				'from'  => 0,
				'count' => 0,
				'last'  => 0,
			)
		);
	}

	/**
	 * Changes the row, unless another request has done it in the meantime. Then it tries again with the new values.
	 *
	 * @param string   $name   The name of the row.
	 * @param callable $change Gets the state and returns the new one, or null to leave it.
	 * @return array|null The new state, or null when nothing was changed.
	 */
	private static function change( string $name, callable $change ): ?array {
		global $wpdb;

		$table = self::get_table();
		for ( $i = 0; $i < 50; $i++ ) {
			$old = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $table, $name ) );
			$new = $change( self::parse( $old ) );
			if ( ! $new ) {
				return null;
			}

			$value = "{$new['from']}:{$new['count']}:{$new['last']}";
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
	 * @return array{from: int, count: int, last: int} From when on they can answer, how many wrong answers there were,
	 *                                                  and the time of the last one.
	 */
	public static function read( int $user_id ): array {
		global $wpdb;

		return self::parse( $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', self::get_table(), self::get_name( $user_id ) ) ) );
	}

	private static function parse( ?string $value ): array {
		$parts = array_map( 'intval', explode( ':', (string) $value ) ) + array( 0, 0, 0 );
		return array(
			'from'  => $parts[0],
			'count' => $parts[1] ?? 0,
			'last'  => $parts[2] ?? 0,
		);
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
				__( "Someone has entered the right password for the account %1\$s on %2\$s, and then many wrong answers to the question after it. They did not get in.\n\nIf it was not you, please change your password now." ),
				$user->user_login,
				home_url()
			)
		);
	}
}
