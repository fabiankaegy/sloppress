<?php
/**
 * Runs: WP_Run_Store class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Reads and writes the tables of runs. Only this class knows them.
 *
 * Two things hold for each write of a worker:
 *
 * - It is one statement, so that a crash can not leave half of it.
 * - It has the token of the worker as its condition. A worker that was slow, and whose run somebody else
 *   has by now, can not write anymore, and finds out that way.
 *
 * All times of the lease come from the clock of the database, because a site can have several web servers.
 *
 * @since 7.3.0
 * @access private
 *
 * @phpstan-type Run_Row array{
 *     id: string, type: string, state: string, user_id: string, conversation: string|null, turn: string|null, input: string|null, context: string|null,
 *     saved: string|null, result: string|null, worker: string, worker_since: string, worker_seen: string,
 *     worker_until: string, wanted_until: string, needs_long: string, not_before: string, deaths: string, died_after: string, deaths_in_row: string, ticket: string, state_since: string, worked: string, created_gmt: string,
 *     ended_gmt: string|null, expires: string
 * }
 * @phpstan-type Run_Event array{ seq: int, time: float, part: string, type: string, data: mixed }
 */
final class WP_Run_Store {

	/**
	 * Seconds after which a worker that says nothing counts as dead.
	 *
	 * @since 7.3.0
	 */
	const LEASE = 15;

	/**
	 * Version of the tables. They have their own, so that the version of the database stays the one of WordPress.
	 *
	 * @since 7.3.0
	 */
	const DB_VERSION = 4;

	/**
	 * Option with the version of the tables that this site has.
	 *
	 * @since 7.3.0
	 */
	const DB_VERSION_OPTION = 'wp_runs_db_version';

	/**
	 * Whether this site has the tables. Without them, it never had a run.
	 *
	 * @since 7.3.0
	 */
	public static function is_installed(): bool {
		$version = (int) get_option( self::DB_VERSION_OPTION );
		if ( $version && $version < self::DB_VERSION ) {
			// The tables are from before an update. The runs in them wait for an answer, or for a worker.
			return self::install();
		}
		return $version >= self::DB_VERSION;
	}

	/**
	 * Creates the tables, if this site does not have them yet.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return bool Whether the site has them now.
	 */
	public static function install(): bool {
		global $wpdb;

		if ( (int) get_option( self::DB_VERSION_OPTION ) >= self::DB_VERSION ) {
			return true;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Two requests can do this at the same moment. The second one then finds the tables.
		$suppress = $wpdb->suppress_errors();
		dbDelta( wp_get_runs_schema() );
		$exists = false !== $wpdb->query( $wpdb->prepare( 'SELECT 1 FROM %i r LEFT JOIN %i e ON e.run_id = r.id LIMIT 1', $wpdb->runs, $wpdb->run_events ) );
		$wpdb->suppress_errors( $suppress );

		if ( $exists && ! update_option( self::DB_VERSION_OPTION, self::DB_VERSION ) ) {
			// Another request was faster. This one still remembers that there was no such option.
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}

		return $exists;
	}

	/**
	 * Inserts a run.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array<string, mixed> $row Column values.
	 * @return bool Whether it was inserted. False also when a run with the same key exists.
	 */
	public static function insert( array $row ): bool {
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		$inserted = $wpdb->insert( $wpdb->runs, $row );
		$wpdb->suppress_errors( $suppress );

		return (bool) $inserted;
	}

	/**
	 * Returns the row of a run.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id ID of the run.
	 * @return array<string, string|null>|null The row.
	 * @phpstan-return Run_Row|null
	 */
	public static function get( string $id ): ?array {
		global $wpdb;

		if ( ! self::is_installed() ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %s', $wpdb->runs, $id ), ARRAY_A );
	}

	/**
	 * Finds the run with a key.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $key The hash of the key.
	 * @return array<string, string|null>|null The row.
	 * @phpstan-return Run_Row|null
	 */
	public static function get_by_key( string $key ): ?array {
		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE run_key = %s', $wpdb->runs, $key ), ARRAY_A );
	}

	/**
	 * Gives a key free again.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $key The hash of the key.
	 */
	public static function release_key( string $key ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET run_key = NULL WHERE run_key = %s', $wpdb->runs, $key ) );
	}

	/**
	 * Appends an event to the log of a run.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string      $id     ID of the run.
	 * @param string      $type   Type of the event.
	 * @param mixed       $data   Data of the event.
	 * @param string|null $worker Token of the worker. Null for an event that is not from a worker.
	 * @param string      $part   Optional. Path of the work inside of the run that it belongs to.
	 * @param int|null    $after  Optional. Only when this is still the number of the last event, so that nothing can have
	 *                            happened that the one who writes does not know.
	 * @return int Number of the event. 0 if the worker does not have the run anymore, or if there is a newer event.
	 *
	 * @throws RuntimeException If the event can not be stored.
	 */
	public static function append( string $id, string $type, $data, ?string $worker = null, string $part = '', ?int $after = null ): int {
		global $wpdb;

		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
		if ( false === $json ) {
			throw new RuntimeException( esc_html__( 'The data of a run must be possible to store as JSON.' ) );
		}

		$guard = null === $worker ? '' : $wpdb->prepare( " AND r.worker = %s AND r.state = 'running'", $worker );

		if ( null !== $after ) {
			$guard .= $wpdb->prepare( ' AND %d = COALESCE( ( SELECT MAX( l.seq ) FROM %i l WHERE l.run_id = r.id ), 0 )', $after, $wpdb->run_events );
		}

		// Two writers can take the same number, such as a worker and somebody who answers. The key refuses the second one, or
		// the database ends one of them, because each waits for the other. With another wait for each, they do not meet again.
		$suppress = $wpdb->suppress_errors();
		$written  = false;
		for ( $attempt = 0; $attempt < 20 && false === $written; $attempt++ ) {
			if ( $attempt ) {
				usleep( random_int( 1000, 10000 * min( $attempt, 8 ) ) );
			}
			$written = $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (run_id, seq, time, part, type, data)
					SELECT r.id, 1 + COALESCE( ( SELECT MAX( e.seq ) FROM %i e WHERE e.run_id = r.id ), 0 ), %s, %s, %s, %s
					FROM %i r WHERE r.id = %s',
					$wpdb->run_events,
					$wpdb->run_events,
					sprintf( '%.3F', microtime( true ) ),
					$part,
					$type,
					$json,
					$wpdb->runs,
					$id
				) . $guard // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			);
		}
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );

		if ( false === $written ) {
			throw new RuntimeException( esc_html( $error ) );
		}

		return $written ? self::get_last_number( $id ) : 0;
	}

	/**
	 * Returns the number of the last event.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id ID of the run.
	 */
	public static function get_last_number( string $id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( seq ) FROM %i WHERE run_id = %s', $wpdb->run_events, $id ) );
	}

	/**
	 * Returns events after a number.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string   $id    ID of the run.
	 * @param int      $after Number of the last known event.
	 * @param int      $limit Highest number of events.
	 * @param string[] $types Only these types. Empty for all.
	 * @return array<int, array<string, mixed>> The events.
	 * @phpstan-return list<Run_Event>
	 */
	public static function get_events( string $id, int $after, int $limit, array $types = array() ): array {
		global $wpdb;

		if ( ! self::is_installed() ) {
			return array();
		}

		$where = $types ? $wpdb->prepare( ' AND type IN (' . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ')', $types ) : ''; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only placeholders.
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT seq, time, part, type, data FROM %i WHERE run_id = %s AND seq > %d', $wpdb->run_events, $id, $after )
			. $where // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			. $wpdb->prepare( ' ORDER BY seq LIMIT %d', $limit ),
			ARRAY_A
		);

		return array_map(
			static fn( array $row ): array => array(
				'seq'  => (int) $row['seq'],
				'time' => (float) $row['time'],
				'part' => $row['part'],
				'type' => $row['type'],
				'data' => json_decode( $row['data'], true ),
			),
			$rows
		);
	}

	/**
	 * Returns the newest event of a type.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string      $id   ID of the run.
	 * @param string      $type Type of the event.
	 * @param string|null $part Optional. Path of the work inside of the run. Null for all of it.
	 * @return array<string, mixed>|null The event.
	 * @phpstan-return Run_Event|null
	 */
	public static function get_newest_event( string $id, string $type, ?string $part = null ): ?array {
		global $wpdb;

		$where  = null === $part ? '' : $wpdb->prepare( ' AND part = %s', $part );
		$number = $wpdb->get_var( $wpdb->prepare( 'SELECT seq FROM %i WHERE run_id = %s AND type = %s', $wpdb->run_events, $id, $type ) . $where . ' ORDER BY seq DESC LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.

		return $number ? self::get_events( $id, $number - 1, 1 )[0] : null;
	}

	/**
	 * Takes a run to work on it. Only one worker gets it.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id     ID of the run.
	 * @param string $worker Token of the new worker.
	 * @param string $dead   Token of a worker whose connection broke, from the one who had the connection. Takes the
	 *                       run from it without a wait. If it is alive after all, it can not write anymore.
	 * @return array<string, string|null>|null The row from before, or null if somebody else works on it.
	 * @phpstan-return Run_Row|null
	 */
	public static function claim( string $id, string $worker, string $dead = '' ): ?array {
		global $wpdb;

		$row = self::get( $id );
		if ( $row && 'queued' === $row['state'] && self::admit( $id ) ) {
			$row['state'] = 'running';
		}
		if ( ! $row || 'running' !== $row['state'] ) {
			return null;
		}

		$is_dead = '' !== $dead && hash_equals( $row['worker'], $dead );
		if ( '' !== $row['worker'] && ! $is_dead && self::is_alive( $id ) ) {
			return null;
		}

		// A worker that did not give the run back died. Without anything new since the last time, it always dies at the same place.
		// When only the connection of the browser broke, PHP can be fine. That counts for the deaths in a row, which also has
		// those that say something first each time.
		$deaths     = 0;
		$died_after = 0;
		$in_row     = 0;
		if ( '' !== $row['worker'] ) {
			$in_row     = $row['deaths_in_row'] + 1;
			$deaths     = (int) $row['deaths'];
			$died_after = (int) $row['died_after'];
			if ( ! $is_dead ) {
				$last       = self::get_last_number( $id );
				$deaths     = $last === $died_after ? $deaths + 1 : 1;
				$died_after = $last;
			}
		}

		$claimed = $wpdb->query(
			$wpdb->prepare(
				// While nobody worked, no time of the run went by.
				"UPDATE %i SET worked = worked - GREATEST( 0, CAST( UNIX_TIMESTAMP() AS SIGNED ) - CAST( GREATEST( worker_seen, state_since ) AS SIGNED ) - 60 ), worker = %s, worker_since = UNIX_TIMESTAMP(), worker_seen = UNIX_TIMESTAMP(), worker_until = UNIX_TIMESTAMP() + %d, wanted_until = 0, deaths = %d, died_after = %d, deaths_in_row = %d
				WHERE id = %s AND state = 'running' AND worker = %s AND not_before <= UNIX_TIMESTAMP() AND ( worker = '' OR worker_until <= UNIX_TIMESTAMP() OR 1 = %d )",
				$wpdb->runs,
				$worker,
				self::LEASE,
				$deaths,
				$died_after,
				$in_row,
				$id,
				$row['worker'],
				(int) $is_dead
			)
		);
		if ( ! $claimed ) {
			return null;
		}

		self::hold( $id );
		$row['deaths']        = (string) ( $in_row >= WP_Run_Worker::MAX_DEATHS_IN_ROW ? $in_row : $deaths );
		$row['deaths_in_row'] = (string) $in_row;
		return $row;
	}

	/**
	 * Whether it is the turn of a queued run. A browser that asks all the time does not come before the others.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id ID of the run.
	 */
	private static function has_turn( string $id ): bool {
		global $wpdb;

		// When two came in the same second, the one that asks is first.
		$next = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT r.id, r.wanted_until > UNIX_TIMESTAMP() AS is_wanted, r.user_id = ( SELECT m.user_id FROM %i m WHERE m.id = %s ) AS is_mine FROM %i r
				WHERE r.state = 'queued' AND r.not_before <= UNIX_TIMESTAMP()
				ORDER BY ( SELECT MAX( o.worker_since ) FROM %i o WHERE o.user_id = r.user_id ), r.state_since, r.id = %s DESC LIMIT 1",
				$wpdb->runs,
				$id,
				$wpdb->runs,
				$wpdb->runs,
				$id
			)
		);

		// Without a browser or a request of the site to itself, nobody would start the other one soon.
		return ! $next || $next->id === $id || ( ! $next->is_wanted && ( $next->is_mine || ! WP_Run_Worker::has_loopback() ) );
	}

	/**
	 * Gives a queued run its turn, if the site has room for it.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id ID of the run.
	 * @return bool Whether it has its turn.
	 */
	private static function admit( string $id ): bool {
		global $wpdb;

		if ( ! self::has_turn( $id ) ) {
			return false;
		}

		// One statement, because two requests can ask at the same moment. When they block each other, one gets an error and waits.
		$suppress = $wpdb->suppress_errors();
		$admitted = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET state = 'running', state_since = UNIX_TIMESTAMP()
				WHERE id = %s AND state = 'queued' AND ( SELECT COUNT(*) FROM ( SELECT id FROM %i WHERE state = 'running' ) AS others ) < %d",
				$wpdb->runs,
				$id,
				$wpdb->runs,
				WP_Run_Worker::get_max_runs()
			)
		);
		$wpdb->suppress_errors( $suppress );

		return (bool) $admitted;
	}

	/**
	 * Says that the worker is still there.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id      ID of the run.
	 * @param string $worker  Token of the worker.
	 * @param int    $seconds For how long.
	 * @return bool|null Whether a browser waits to continue the work itself. Null if the worker does not have the run anymore.
	 */
	public static function renew( string $id, string $worker, int $seconds = self::LEASE ): ?bool {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET worker_seen = UNIX_TIMESTAMP(), worker_until = UNIX_TIMESTAMP() + %d WHERE id = %s AND worker = %s AND state = 'running'",
				$wpdb->runs,
				$seconds,
				$id,
				$worker
			)
		);

		// The number of changed rows is also 0 when this happened a moment ago.
		$wanted = $wpdb->get_var( $wpdb->prepare( "SELECT wanted_until > UNIX_TIMESTAMP() FROM %i WHERE id = %s AND worker = %s AND state = 'running'", $wpdb->runs, $id, $worker ) );

		return null === $wanted ? null : (bool) $wanted;
	}

	/**
	 * Says that a browser wants to continue the work itself, to get it live. The worker stops when it can.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id      ID of the run.
	 * @param int    $seconds For how long. The browser asks again.
	 */
	public static function want( string $id, int $seconds = 5 ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET wanted_until = UNIX_TIMESTAMP() + %d WHERE id = %s', $wpdb->runs, $seconds, $id ) );
	}

	/**
	 * Creates a ticket with which somebody can continue a run once.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id  ID of the run.
	 * @param int    $age Optional. Only when the last ticket is used, or older than this number of seconds. A new one
	 *                    replaces it, and who has it could not work anymore. Default 0, which always creates one.
	 * @return string The ticket, or nothing. The database only has its time and its hash.
	 */
	public static function create_ticket( string $id, int $age = 0 ): string {
		global $wpdb;

		$ticket = time() . '-' . wp_generate_password( 40, false );
		$stored = self::hash_ticket( $id, $ticket );
		// One statement, because many visits can come at the same moment.
		$is_new = $age
			? $wpdb->query( $wpdb->prepare( "UPDATE %i SET ticket = %s WHERE id = %s AND ( ticket = '' OR ticket < %s )", $wpdb->runs, $stored, $id, (string) ( time() - $age ) ) )
			: $wpdb->update( $wpdb->runs, array( 'ticket' => $stored ), array( 'id' => $id ) );

		return $is_new ? $ticket : '';
	}

	/**
	 * Returns what the database has of a ticket.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id     ID of the run.
	 * @param string $ticket The ticket.
	 */
	private static function hash_ticket( string $id, string $ticket ): string {
		return (int) $ticket . '-' . wp_hash( $id . '|' . $ticket, 'nonce' );
	}

	/**
	 * Takes a ticket. It is only good once, for this run, and for ten minutes.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id     ID of the run.
	 * @param string $ticket The ticket.
	 * @return bool Whether it was good.
	 */
	public static function use_ticket( string $id, string $ticket ): bool {
		global $wpdb;

		if ( ! self::is_installed() || (int) $ticket < time() - 10 * MINUTE_IN_SECONDS ) {
			return false;
		}

		return (bool) $wpdb->update(
			$wpdb->runs,
			array( 'ticket' => '' ),
			array(
				'id'     => $id,
				'ticket' => self::hash_ticket( $id, $ticket ),
			)
		);
	}

	/**
	 * Changes a run, only for the worker that has it.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string               $id     ID of the run.
	 * @param string               $worker Token of the worker.
	 * @param array<string, mixed> $values New values.
	 */
	public static function update( string $id, string $worker, array $values ): void {
		global $wpdb;

		$wpdb->update(
			$wpdb->runs,
			$values,
			array(
				'id'     => $id,
				'worker' => $worker,
				'state'  => 'running',
			)
		);
	}

	/**
	 * Changes the state of a run, if it has the expected one. A worker that has the run loses it.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string      $id      ID of the run.
	 * @param string[]    $from    The expected states.
	 * @param string      $to      The new state.
	 * @param int         $expires Optional. When the run can be deleted. 0 leaves it as it is.
	 * @param string|null $result  Optional. JSON of the result. Null leaves it as it is.
	 * @return bool Whether it changed.
	 */
	public static function change_state( string $id, array $from, string $to, int $expires = 0, ?string $result = null ): bool {
		global $wpdb;

		// The first one reads the state from before.
		$values = $wpdb->prepare( "worked = worked + CASE state WHEN 'running' THEN CAST( UNIX_TIMESTAMP() AS SIGNED ) - CAST( state_since AS SIGNED ) ELSE 0 END, state = %s, state_since = UNIX_TIMESTAMP(), worker = '', worker_until = 0", $to );
		if ( $expires ) {
			$values .= $wpdb->prepare( ', ended_gmt = %s, expires = %d', gmdate( 'Y-m-d H:i:s' ), $expires );
		}
		if ( null !== $result ) {
			$values .= $wpdb->prepare( ', result = %s', $result );
		}

		return (bool) $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET ', $wpdb->runs ) . $values // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			. $wpdb->prepare( ' WHERE id = %s AND state IN (' . implode( ', ', array_fill( 0, count( $from ), '%s' ) ) . ')', array_merge( array( $id ), $from ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only placeholders.
		);
	}

	/**
	 * Returns how long a run has worked, in seconds. The time in the queue and the time that it waited for a person do not count.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id ID of the run.
	 */
	public static function get_worked( string $id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT worked + CASE state WHEN 'running' THEN CAST( UNIX_TIMESTAMP() AS SIGNED ) - CAST( state_since AS SIGNED ) ELSE 0 END FROM %i WHERE id = %s", $wpdb->runs, $id ) );
	}

	/**
	 * Finds the run that needs a worker the most: one that lost it, or else a queued one.
	 *
	 * The queue goes from person to person. The one whose runs did not have a turn for the longest time is next, so that
	 * nobody can keep the others waiting with many runs.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return string|null Its ID. Null if there is none, or no room for a queued one.
	 */
	public static function get_next(): ?string {
		global $wpdb;

		if ( ! self::is_installed() ) {
			return null;
		}

		// One that is wanted gets its worker from a browser.
		$run = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT r.id, r.state FROM %i r
				WHERE ( r.wanted_until <= UNIX_TIMESTAMP() OR r.needs_long = 1 ) AND r.not_before <= UNIX_TIMESTAMP() AND ( r.state = 'queued' OR ( r.state = 'running' AND r.worker_until <= UNIX_TIMESTAMP() ) )
				ORDER BY CASE r.state WHEN 'running' THEN 0 ELSE 1 END, ( SELECT MAX( o.worker_since ) FROM %i o WHERE o.user_id = r.user_id ), r.state_since LIMIT 1",
				$wpdb->runs,
				$wpdb->runs
			)
		);

		return $run && ( 'running' === $run->state || self::count( 'running' ) < WP_Run_Worker::get_max_runs() ) ? $run->id : null;
	}

	/**
	 * Wakes up runs that wait although somebody has answered.
	 *
	 * An answer and the state after it are two writes. When PHP dies between them, nobody can answer again, because the
	 * question is not open anymore, and nobody else would wake the run up.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return bool Whether there was one.
	 */
	public static function wake_answered(): bool {
		global $wpdb;

		if ( ! self::is_installed() ) {
			return false;
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				// The newest answer first: many others can have an old one.
				"SELECT r.id FROM %i r WHERE r.state = 'waiting' AND EXISTS ( SELECT 1 FROM %i e WHERE e.run_id = r.id AND e.type = 'answer' )
				ORDER BY ( SELECT MAX( e.time ) FROM %i e WHERE e.run_id = r.id AND e.type = 'answer' ) DESC LIMIT 100",
				$wpdb->runs,
				$wpdb->run_events,
				$wpdb->run_events
			)
		);

		$is_any = false;
		foreach ( $ids as $id ) {
			$row = self::get( $id );
			// Most of them have an old answer, and wait for the next one. A run does not wait for an early question. With
			// several questions, one answer is enough, when the work has not used it yet.
			if ( $row && (
				! array_filter( ( new WP_Run( $row ) )->get_questions(), static fn( array $question ): bool => empty( $question['is_early'] ) )
				|| self::has_unused_answer( $id )
			) ) {
				$is_any = self::change_state( $id, array( 'waiting' ), 'queued' ) || $is_any;
			}
		}
		return $is_any;
	}

	/**
	 * Whether there is an answer to one of several questions that the work has not used.
	 *
	 * Only for questions with `is_delivered`: for these, the log says when their answer was used.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id ID of the run.
	 */
	private static function has_unused_answer( string $id ): bool {
		$open     = array();
		$answered = array();
		foreach ( self::get_events( $id, 0, PHP_INT_MAX, array( 'question', 'answer', 'delivered' ) ) as $event ) {
			if ( 'question' === $event['type'] && ! empty( $event['data']['question']['is_delivered'] ) ) {
				$open[ $event['data']['name'] ] = true;
			} elseif ( 'answer' === $event['type'] ) {
				$answered[ $event['data']['name'] ] = true;
			} elseif ( 'delivered' === $event['type'] ) {
				unset( $open[ $event['part'] ], $answered[ $event['part'] ] );
			}
		}
		return array() !== array_intersect_key( $open, $answered );
	}

	/**
	 * Returns how many seconds it takes until a run that has to wait a moment can go on.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return int|null The seconds. Null if there is none.
	 */
	public static function get_pause(): ?int {
		global $wpdb;

		if ( ! self::is_installed() ) {
			return null;
		}

		$pause = $wpdb->get_var( $wpdb->prepare( "SELECT MIN( not_before ) - UNIX_TIMESTAMP() FROM %i WHERE state = 'running' AND worker = '' AND not_before > UNIX_TIMESTAMP()", $wpdb->runs ) );
		return null === $pause ? null : (int) $pause;
	}

	/**
	 * Whether another run waits for the place of this one.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id     ID of the run that works.
	 * @param bool   $is_new Whether only those count that have not started, and that somebody watches in a browser.
	 */
	public static function has_waiting( string $id, bool $is_new ): bool {
		global $wpdb;

		$waits = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM %i WHERE state = 'queued' AND id <> %s AND not_before <= UNIX_TIMESTAMP() AND ( ( wanted_until > UNIX_TIMESTAMP() AND worker_since = 0 ) OR 0 = %d ) LIMIT 1",
				$wpdb->runs,
				$id,
				(int) $is_new
			)
		);
		return $waits && self::count( 'running' ) >= WP_Run_Worker::get_max_runs();
	}

	/**
	 * Counts the runs of a user that are not over.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $user_id ID of the user.
	 */
	public static function count_open_of( int $user_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE user_id = %d AND state IN ( 'queued', 'running', 'waiting' )", $wpdb->runs, $user_id ) );
	}

	/**
	 * Counts the runs with a state.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $state  The state.
	 * @param int    $before Optional. Only those that have it since before this time. Default 0, for all.
	 */
	public static function count( string $state, int $before = 0 ): int {
		global $wpdb;

		$where = $before ? $wpdb->prepare( ' AND state_since < %d', $before ) : '';

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE state = %s', $wpdb->runs, $state ) . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
	}

	/**
	 * Returns runs of a user, the newest first.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int|null $user_id ID of the user. Null for all users.
	 * @param string[] $states  Optional. Only those with one of these states.
	 * @param int      $limit   Optional. Highest number. Default 100.
	 * @param int      $offset  Optional. How many to leave out. Default 0.
	 * @return array<int, array<string, string|null>> The rows.
	 * @phpstan-return list<Run_Row>
	 */
	public static function find( ?int $user_id, array $states = array(), int $limit = 100, int $offset = 0 ): array {
		global $wpdb;

		if ( ! self::is_installed() ) {
			return array();
		}

		$where = null === $user_id ? '1 = 1' : $wpdb->prepare( 'user_id = %d', $user_id );
		if ( $states ) {
			$where .= $wpdb->prepare( ' AND state IN (' . implode( ', ', array_fill( 0, count( $states ), '%s' ) ) . ')', $states ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only placeholders.
		}

		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE ', $wpdb->runs ) . $where // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			. $wpdb->prepare( ' ORDER BY created_gmt DESC, id LIMIT %d OFFSET %d', $limit, $offset ),
			ARRAY_A
		);
	}

	/**
	 * Stores the context of a run again.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id   ID of the run.
	 * @param string $json The context.
	 */
	public static function set_context( string $id, string $json ): void {
		global $wpdb;

		$wpdb->update( $wpdb->runs, array( 'context' => $json ), array( 'id' => $id ) );
	}

	/**
	 * Leaves only a short record of a run that is over.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string                    $id     ID of the run.
	 * @param array<string, mixed>|null $record What stays, or null when it is there already.
	 */
	public static function shorten( string $id, ?array $record ): void {
		global $wpdb;

		// The record comes first. When PHP dies after it, the next time deletes the rest.
		if ( null !== $record ) {
			self::append( $id, WP_Run_Record::EVENT, $record );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE run_id = %s AND type <> %s', $wpdb->run_events, $id, WP_Run_Record::EVENT ) );
		$row   = self::get( $id );
		$error = $row ? WP_Run::decode( $row['result'] ?? '[]' ) : null;
		// An error has no content, and says how it ended. What a model has written is in its data.
		$result = is_wp_error( $error ) ? (string) wp_json_encode( WP_Run::encode( new WP_Error( $error->get_error_code(), $error->get_error_message() ) ) ) : '';
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET input = NULL, saved = NULL, result = NULLIF( %s, '' ), run_key = NULL, expires = 0 WHERE id = %s", $wpdb->runs, $result, $id ) );
	}

	/**
	 * Returns requests of a user, the newest first.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int      $user_id ID of the user.
	 * @param string   $state   Optional. Only those with this state, or `asking` for all that have a question for the person.
	 * @param string   $search  Optional. Only those with this text in what somebody asked for.
	 * @param int      $limit   Optional. Highest number. Default 100.
	 * @return WP_Run[] The runs.
	 */
	public static function find_requests( int $user_id, string $state = '', string $search = '', int $limit = 100 ): array {
		global $wpdb;

		if ( ! self::is_installed() ) {
			return array();
		}
		$where = $wpdb->prepare( 'user_id = %d AND context LIKE %s', $user_id, '%"is_request":true%' );
		if ( 'asking' === $state ) {
			// Those that go on meanwhile, too. This runs on each page of the admin, so it is one query.
			$where .= $wpdb->prepare(
				" AND ( state = 'waiting' OR ( state IN ( 'queued', 'running' ) AND EXISTS ( SELECT 1 FROM %i e WHERE e.run_id = %i.id AND e.type = 'question' AND e.data LIKE %s ) ) )",
				$wpdb->run_events,
				$wpdb->runs,
				'%"is_early":true%'
			);
		} elseif ( '' !== $state ) {
			$where .= $wpdb->prepare( ' AND state = %s', $state );
		}
		if ( '' !== $search ) {
			// As it is in JSON.
			$where .= $wpdb->prepare( ' AND context LIKE %s', '%' . $wpdb->esc_like( substr( (string) wp_json_encode( $search ), 1, -1 ) ) . '%' );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ', $wpdb->runs ) . $where . $wpdb->prepare( ' ORDER BY created_gmt DESC, id LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		$runs = array_map( static fn( array $row ): WP_Run => new WP_Run( $row ), $rows );

		return array_values( array_filter( $runs, static fn( WP_Run $run ): bool => WP_Run_Owner::can_read( $run ) && ( 'asking' !== $state || 'waiting' === $run->state || $run->get_questions() ) && ( '' === $search || false !== mb_stripos( $run->title, $search ) ) ) );
	}

	/**
	 * Returns the turns of a conversation, the oldest first.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string   $id      ID of the conversation.
	 * @param int      $user_id ID of its owner.
	 * @param int|null $before  Only those before this number.
	 * @param int      $limit   Highest number of turns, the newest ones.
	 * @return array<int, array<string, string|null>> The rows.
	 * @phpstan-return list<Run_Row>
	 */
	public static function get_turns( string $id, int $user_id, ?int $before, int $limit ): array {
		global $wpdb;

		if ( ! self::is_installed() ) {
			return array();
		}
		return array_reverse(
			$wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i WHERE conversation = %s AND user_id = %d AND turn < %d ORDER BY turn DESC LIMIT %d', $wpdb->runs, $id, $user_id, $before ?? 4294967295, $limit ),
				ARRAY_A
			)
		);
	}

	/**
	 * Returns the newest turn of each conversation of a user, with what a list shows, in one query.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $user_id ID of the user.
	 * @param int $limit   Highest number.
	 * @param int $offset  How many to leave out.
	 * @return array<int, array<string, string|null>> The rows, with the title in `first_context`, the
	 *                                                last words of the person in `last_context`, the newest `progress` of
	 *                                                one that works, and `asks` for one with a question that does not wait.
	 */
	public static function find_conversations( int $user_id, int $limit, int $offset ): array {
		global $wpdb;

		if ( ! self::is_installed() ) {
			return array();
		}
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.id, r.conversation, r.state, r.state_since, r.context AS last_context, f.context AS first_context,
				CASE WHEN r.state IN ( 'queued', 'running' ) THEN ( SELECT p.data FROM %i p WHERE p.run_id = r.id AND p.type = 'progress' ORDER BY p.seq DESC LIMIT 1 ) END AS progress,
				CASE WHEN r.state IN ( 'queued', 'running' ) AND ( SELECT COUNT(*) FROM %i q WHERE q.run_id = r.id AND q.type = 'question' ) > ( SELECT COUNT(*) FROM %i a WHERE a.run_id = r.id AND a.type = 'answer' ) THEN 1 ELSE 0 END AS asks
				FROM %i r JOIN %i f ON f.id = r.conversation
				WHERE r.user_id = %d AND r.conversation IS NOT NULL AND NOT EXISTS ( SELECT 1 FROM %i n WHERE n.conversation = r.conversation AND n.turn > r.turn )
				ORDER BY r.state_since DESC, r.id LIMIT %d OFFSET %d",
				$wpdb->run_events,
				$wpdb->run_events,
				$wpdb->run_events,
				$wpdb->runs,
				$wpdb->runs,
				$user_id,
				$wpdb->runs,
				$limit,
				$offset
			),
			ARRAY_A
		);
	}

	/**
	 * Counts the conversations of a user, for somebody who may not read them.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $user_id ID of the user.
	 * @return array{ count: int, first: string, last: string } The number, and when the first and the last turn began, in GMT.
	 */
	public static function count_conversations( int $user_id ): array {
		global $wpdb;

		$row = self::is_installed()
			? $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT( DISTINCT conversation ) AS number, MIN( created_gmt ) AS first, MAX( created_gmt ) AS last FROM %i WHERE user_id = %d AND conversation IS NOT NULL', $wpdb->runs, $user_id ), ARRAY_A )
			: null;
		return array(
			'count' => (int) ( $row['number'] ?? 0 ),
			'first' => (string) ( $row['first'] ?? '' ),
			'last'  => (string) ( $row['last'] ?? '' ),
		);
	}

	/**
	 * Returns the runs that belong to one change, such as those that an ability has started in another run.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int    $user_id ID of the user.
	 * @param string $change  ID of the change. See WP_Run::get_change_id().
	 * @return array<int, array<string, string|null>> The rows.
	 * @phpstan-return list<Run_Row>
	 */
	public static function find_of_change( int $user_id, string $change ): array {
		global $wpdb;

		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND conversation IS NULL AND context LIKE %s', $wpdb->runs, $user_id, '%"change":' . $wpdb->esc_like( (string) wp_json_encode( $change ) ) . '%' ), ARRAY_A );
	}

	/**
	 * Replaces the data of an event of a run that is over.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id   ID of the run.
	 * @param int    $seq  Number of the event.
	 * @param mixed  $data The data.
	 */
	public static function set_event_data( string $id, int $seq, $data ): void {
		global $wpdb;

		$wpdb->update(
			$wpdb->run_events,
			array( 'data' => wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION ) ),
			array(
				'run_id' => $id,
				'seq'    => $seq,
			)
		);
	}

	/**
	 * Deletes some events of a run that is over.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id      ID of the run.
	 * @param int[]  $numbers Numbers of the events.
	 */
	public static function delete_events( string $id, array $numbers ): void {
		global $wpdb;

		foreach ( array_chunk( array_map( 'intval', $numbers ), 500 ) as $chunk ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE run_id = %s', $wpdb->run_events, $id ) . ' AND seq IN (' . implode( ',', $chunk ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only integers.
		}
	}

	/**
	 * Keeps a run that is over until somebody deletes it.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $id ID of the run.
	 */
	public static function keep( string $id ): void {
		global $wpdb;

		// The text of an answer is in the log. A type can return all of the answer, with the thoughts of the model.
		$row    = self::get( $id );
		$result = $row && is_wp_error( WP_Run::decode( $row['result'] ?? '[]' ) ) ? $row['result'] : '';
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET saved = NULL, result = NULLIF( %s, '' ), expires = 0 WHERE id = %s", $wpdb->runs, $result, $id ) );
	}

	/**
	 * Deletes runs with their events.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string[] $ids IDs of the runs.
	 * @return bool Whether all of them are gone.
	 */
	public static function delete( array $ids ): bool {
		global $wpdb;

		$is_gone = true;
		foreach ( $ids as $id ) {
			// The events first: without the run, nobody would find them anymore.
			$is_gone = false !== $wpdb->delete( $wpdb->run_events, array( 'run_id' => $id ) )
				&& false !== $wpdb->delete( $wpdb->runs, array( 'id' => $id ) )
				&& $is_gone;
		}
		return $is_gone;
	}

	/**
	 * Lets the connection to the database show that this worker lives.
	 *
	 * The database gives such a lock free when PHP dies, but not while PHP waits for something that takes longer
	 * than the lease. It only protects a worker. Where it does not work, only the lease counts.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id ID of the run.
	 */
	private static function hold( string $id ): void {
		self::query_lock( 'GET_LOCK( %s, 0 )', $id );
	}

	/**
	 * Gives the run back.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id ID of the run.
	 */
	public static function let_go( string $id ): void {
		self::query_lock( 'RELEASE_LOCK( %s )', $id );
	}

	/**
	 * Checks if the connection of a worker is still open.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id ID of the run.
	 */
	private static function is_alive( string $id ): bool {
		return '0' === self::query_lock( 'IS_FREE_LOCK( %s )', $id );
	}

	/**
	 * Calls a function of the database for locks.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $call The call, with a placeholder for the name.
	 * @param string $id   ID of the run.
	 * @return string|null The result. Null where it does not work.
	 */
	private static function query_lock( string $call, string $id ): ?string {
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		// The name is for the whole database server.
		$result = $wpdb->get_var( $wpdb->prepare( "SELECT $call", 'wp_run_' . md5( DB_NAME . $wpdb->prefix . $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The calls are only from this class, with their placeholder.
		$wpdb->suppress_errors( $suppress );

		return $result;
	}
}
