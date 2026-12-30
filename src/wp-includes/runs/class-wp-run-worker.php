<?php
/**
 * Runs: WP_Run_Worker class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Works on a run for as long as this request may, and finds the next one who does.
 *
 * Who works, the best first:
 *
 * - The request of an open browser, which gets the events at the same time. So one run needs one PHP worker.
 * - A request of the site to itself, when nobody watches.
 * - WP-Cron, once a minute at most, when PHP died and nobody watches.
 * - Any other request after its answer, where requests of the site to itself do not work.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Run_Worker {

	/**
	 * How long a worker without a browser works, the best first. A host that kills PHP earlier gets the next one.
	 *
	 * @since 7.3.0
	 */
	const LIMITS = array( 240, 110, 50, 25 );

	/**
	 * How long a worker works while a browser waits for its answer. Proxies wait 60 seconds.
	 *
	 * @since 7.3.0
	 */
	const LIMIT_WITH_BROWSER = 25;

	/**
	 * Seconds after which a run lets others go first, when it can stop.
	 *
	 * @since 7.3.0
	 */
	const TURN = 10;

	/**
	 * The same for a run that has not started, while somebody waits for it in a browser. A short request is done before
	 * the long one is back, and does not have to wait for it.
	 *
	 * @since 7.3.0
	 */
	const TURN_FOR_NEW = 1;

	/**
	 * How often PHP can die at the same place.
	 *
	 * @since 7.3.0
	 */
	const MAX_DEATHS = 5;

	/**
	 * How often workers can die one after another, also when each one says something first.
	 *
	 * @since 7.3.0
	 */
	const MAX_DEATHS_IN_ROW = 20;

	/**
	 * Seconds between two slices of a run that only pauses. It waits for something elsewhere, and should not ask all the time.
	 *
	 * @since 7.3.0
	 */
	const PAUSE = 5;

	/**
	 * Code of the exception for a run that waits for another one.
	 *
	 * @since 7.3.0
	 */
	const CODE_NESTED = 1;

	/**
	 * Cron hook that looks for runs without a worker.
	 *
	 * @since 7.3.0
	 */
	const CRON_HOOK = 'wp_continue_runs';

	/**
	 * Option with what this site learned about its host.
	 *
	 * @since 7.3.0
	 */
	const HOST_OPTION = 'wp_runs_host';

	/**
	 * ID of the run.
	 *
	 * @since 7.3.0
	 */
	private string $id;

	/**
	 * Token of this worker.
	 *
	 * @since 7.3.0
	 */
	private string $token;

	/**
	 * When it has to stop.
	 *
	 * @since 7.3.0
	 */
	private float $end;

	/**
	 * When it said last that it is alive.
	 *
	 * @since 7.3.0
	 */
	private float $renewed;

	/**
	 * Gets each event.
	 *
	 * @since 7.3.0
	 * @var callable|null
	 */
	private $listener;

	/**
	 * Whether the callback has to end.
	 *
	 * @since 7.3.0
	 */
	private bool $is_done = false;

	/**
	 * Whether a browser waits to continue the work itself.
	 *
	 * @since 7.3.0
	 */
	private bool $is_wanted = false;

	/**
	 * Whether the run waits for an answer now.
	 *
	 * @since 7.3.0
	 */
	private bool $is_asking = false;

	/**
	 * Whether the callback was told to end.
	 *
	 * @since 7.3.0
	 */
	private bool $is_leaving = false;

	/**
	 * Whether this request works on a run now.
	 *
	 * @since 7.3.0
	 */
	private static bool $is_working = false;

	/**
	 * Runs that something in the current run wanted to work on, by their ID.
	 *
	 * @since 7.3.0
	 * @var array<string, bool>
	 */
	private static array $offered = array();

	/**
	 * Path of the work inside of the run that happens now.
	 *
	 * @since 7.3.0
	 */
	private string $part = '';

	/**
	 * How many workers died before this one, without a step that got a result.
	 *
	 * @since 7.3.0
	 */
	private int $deaths_in_row = 0;

	/**
	 * Whether there is something new since this worker started.
	 *
	 * @since 7.3.0
	 */
	private bool $has_progress = false;

	/**
	 * Whether the callback paused by itself, and did not only run out of time.
	 *
	 * @since 7.3.0
	 */
	private bool $has_paused = false;

	/**
	 * Whether another run gets the place.
	 *
	 * @since 7.3.0
	 */
	private bool $is_yielding = false;

	/**
	 * When this worker looked for others the last time.
	 *
	 * @since 7.3.0
	 */
	private float $looked = 0;

	/**
	 * When this worker started.
	 *
	 * @since 7.3.0
	 */
	private float $started;

	/**
	 * Whether this request looks for the next worker when it ends.
	 *
	 * @since 7.3.0
	 */
	private static bool $is_expected = false;

	/**
	 * Whether this request has looked for a run that needs a worker.
	 *
	 * @since 7.3.0
	 */
	private static bool $has_looked = false;

	/**
	 * How many seconds this request can work in any case, when it is a visit that has sent its answer. After that, it only
	 * works while the next visitor has a place. Null for all other requests.
	 *
	 * @since 7.3.0
	 */
	private static ?int $visit_time = null;

	/**
	 * The newest revision that this request made of each post.
	 *
	 * @since 7.3.0
	 * @var array<int, int>
	 */
	private array $revisions = array();

	/**
	 * The newest change of each user that is in the log, so that none is there twice.
	 *
	 * @since 7.3.0
	 * @var array<string, array<string, mixed>>
	 */
	private array $users = array();

	/**
	 * Results of steps and answers from before, by name.
	 *
	 * @since 7.3.0
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $known = array(
		'step'     => array(),
		'question' => array(),
		'answer'   => array(),
	);

	/**
	 * Number of the last answer that this worker knows.
	 *
	 * @since 7.3.0
	 */
	private int $answers_until = 0;

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param string        $id       ID of the run.
	 * @param float         $seconds  How long it can work.
	 * @param callable|null $listener Gets each event.
	 */
	private function __construct( string $id, float $seconds, ?callable $listener ) {
		$this->id       = $id;
		$this->token    = getmypid() . '-' . wp_generate_password( 20, false );
		$this->end      = microtime( true ) + $seconds;
		$this->started  = microtime( true );
		$this->renewed  = microtime( true );
		$this->listener = $listener;
	}

	/**
	 * Whether this request works on a run at the moment.
	 *
	 * @since 7.3.0
	 */
	public static function is_working(): bool {
		return self::$is_working;
	}

	/**
	 * Works on a run.
	 *
	 * @since 7.3.0
	 *
	 * @param string        $id       ID of the run.
	 * @param float         $seconds  How long it can work.
	 * @param callable|null $listener Gets each event as an array, the token of the worker at the start, and null every
	 *                                few seconds.
	 * @param string        $dead     Token of a worker whose connection broke.
	 * @return bool Whether it worked. False if somebody else does, if the run has to wait, or if there is nothing to do.
	 *
	 * @throws LogicException When a run waits for another one.
	 */
	public static function work( string $id, float $seconds, ?callable $listener = null, string $dead = '' ): bool {
		if ( self::$is_working ) {
			if ( ! isset( self::$offered[ $id ] ) ) {
				// An ability does not have to know that it is in a run. It returns this one, and the step does its work.
				self::$offered[ $id ] = true;
				return false;
			}
			// Whoever asks again waits. The other one could never start, because this one has its place.
			throw new LogicException( esc_html__( 'A run can not wait for another run. Use WP_Run::run(), or return the other run from a step.' ), self::CODE_NESTED );
		}

		$row = WP_Run_Store::get( $id );
		if ( ! $row || ! WP_Run_Owner::can_work( new WP_Run( $row ) ) ) {
			return false;
		}

		$worker = new self( $id, $seconds, $listener );
		$row    = WP_Run_Store::claim( $id, $worker->token, $dead );
		if ( ! $row ) {
			return false;
		}
		if ( '' !== $row['worker'] && $row['worker'] !== $dead ) {
			self::learn_from_death( (int) $row['worker_seen'] - (int) $row['worker_since'] );
		}

		// Before anything runs with the rights of the owner. Nothing brings it back, see wp_work_on_run().
		WP_Run_Request::forget();

		self::expect_death();
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( (int) $seconds + 5 * MINUTE_IN_SECONDS );
		}

		self::$is_working = true;
		$log_change       = array( $worker, 'log_change' );
		$note_revision    = array( $worker, 'note_revision' );
		$link_revision    = array( $worker, 'link_revision' );
		add_action( 'wp_change_noted', $log_change );
		add_action( '_wp_put_post_revision', $note_revision, 10, 2 );
		// After WordPress has made the revision, which is at 9.
		add_action( 'wp_after_insert_post', $link_revision, 20, 2 );
		$user_hooks = $worker->get_user_hooks();
		foreach ( $user_hooks as $hook => $callback ) {
			add_action( $hook, $callback, 10, 3 );
		}
		try {
			$worker->run_callback( $row );
		} finally {
			remove_action( 'wp_change_noted', $log_change );
			remove_action( '_wp_put_post_revision', $note_revision );
			remove_action( 'wp_after_insert_post', $link_revision, 20 );
			foreach ( $user_hooks as $hook => $callback ) {
				remove_action( $hook, $callback );
			}
			self::$is_working = false;
			self::$offered    = array();
			WP_Run_Store::let_go( $id );
			WP_Conversation::clean_up_after_worker( new WP_Run( $row ) );
		}

		return true;
	}

	/**
	 * Returns how many runs a site works on at the same time.
	 *
	 * Each one keeps a PHP worker busy, and WordPress can not find out how many of them a host has. Two runs stop a site
	 * that has two.
	 *
	 * @since 7.3.0
	 */
	public static function get_max_runs(): int {
		/**
		 * Filters how many runs a site works on at the same time. The others are queued.
		 *
		 * @since 7.3.0
		 *
		 * @param int $max_runs Highest number. Default 1, or the constant `WP_MAX_RUNS`.
		 */
		return max( 1, (int) apply_filters( 'wp_max_runs', defined( 'WP_MAX_RUNS' ) ? WP_MAX_RUNS : 1 ) );
	}

	/**
	 * Calls the callback and stores how it ended.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, string|null> $row The row of the run.
	 */
	private function run_callback( array $row ): void {
		$row['worker'] = $this->token;
		$row['state']  = 'running';
		$run           = new WP_Run( $row, $this );

		if ( $this->listener ) {
			( $this->listener )( array( 'worker' => $this->token ) );
		}

		$this->deaths_in_row = (int) $row['deaths_in_row'];
		if ( (int) $row['deaths'] >= self::MAX_DEATHS ) {
			/* translators: %s: Number of times. */
			$this->finish( $run, new WP_Error( 'run_dies', sprintf( __( 'PHP stopped %s times during this, so it can not go on. The error log of the server may say why.' ), number_format_i18n( $row['deaths'] ) ) ) );
			return;
		}

		try {
			foreach ( WP_Run_Store::get_events( $this->id, 0, PHP_INT_MAX, array( 'step', 'question', 'answer' ) ) as $event ) {
				$name = $event['data']['name'];
				if ( 'answer' === $event['type'] ) {
					$this->answers_until = $event['seq'];
				}
				// The first answer counts, and the newest of all others.
				if ( 'answer' !== $event['type'] || ! isset( $this->known[ $event['type'] ][ $name ] ) ) {
					$this->known[ $event['type'] ][ $name ] = $event['data'];
				}
			}

			$result = WP_Run_Owner::check( $run );
			if ( is_wp_error( $result ) && 'run_logged_out' === $result->get_error_code() ) {
				self::ask_after_logout( $run );
				return;
			}
			if ( true === $result ) {
				$type  = WP_Run_Types_Registry::get_instance()->get( $run->type );
				$depth = count( $GLOBALS['_wp_switched_stack'] ?? array() );
				try {
					// All slices are one change, so that everything that the run did can be undone together, no matter which request works.
					$work   = static fn() => WP_Change_Log::run( $run->get_change_id(), static fn() => call_user_func( $type['callback'], $run ), '', true );
					$result = WP_Run_Owner::run_as( $run, $work );
				} finally {
					// The end of a slice can come while the callback is on another site of the network.
					while ( count( $GLOBALS['_wp_switched_stack'] ?? array() ) > $depth ) {
						restore_current_blog();
					}
				}
				if ( $this->is_leaving ) {
					// The callback caught what should end it.
					throw new WP_Run_Pause();
				}
			}
		} catch ( WP_Run_Pause $pause ) {
			$this->give_back( $run );
			return;
		} catch ( Throwable $error ) {
			$result = $this->get_error( $run, $error );
		}

		$this->finish( $run, $result );
	}

	/**
	 * Makes an error for the reader from an exception.
	 *
	 * The text of an exception can have secrets, such as the address of a server. So it goes to the error log.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run    $run   The run, or the part of it.
	 * @param Throwable $error The exception.
	 */
	private function get_error( WP_Run $run, Throwable $error ): WP_Error {
		error_log( sprintf( 'The run %s of the type %s failed: %s', $run->id, $run->type, $error ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Nobody else gets to know the reason.

		return $error instanceof LogicException && self::CODE_NESTED === $error->getCode()
			? new WP_Error( 'run_nested', $error->getMessage() )
			: new WP_Error( 'run_exception', __( 'Something went wrong. The error log of the server says what.' ) );
	}

	/**
	 * Ends the callback.
	 *
	 * @since 7.3.0
	 *
	 * @return never
	 *
	 * @throws WP_Run_Pause Always.
	 */
	public function leave(): void {
		$this->is_leaving = true;
		throw new WP_Run_Pause();
	}

	/**
	 * Ends the callback, because it wants to.
	 *
	 * @since 7.3.0
	 *
	 * @return never
	 *
	 * @throws WP_Run_Pause Always.
	 */
	public function pause(): void {
		$this->has_paused = $this->has_time();
		$this->leave();
	}

	/**
	 * Gives the run back, for the next worker.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 */
	private function give_back( WP_Run $run ): void {
		if ( $this->is_done ) {
			return;
		}

		WP_Run_Store::update(
			$this->id,
			$this->token,
			array(
				'worker'       => '',
				'worker_until' => 0,
				'not_before'   => $this->has_paused && ! $this->has_progress ? (int) $this->started + self::PAUSE : 0,
			)
		);

		// The others should not wait until an agent is done after an hour.
		$run->refresh();
		if ( 'running' === $run->state && ( $this->is_yielding || $run->since <= time() - self::TURN ) && WP_Run_Store::count( 'queued' ) ) {
			WP_Run_Store::change_state( $this->id, array( 'running' ), 'queued' );
		}
	}

	/**
	 * Stores the result.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run    The run.
	 * @param mixed  $result What the callback returned.
	 */
	private function finish( WP_Run $run, $result ): void {
		if ( null !== WP_Run_Store::renew( $this->id, $this->token ) ) {
			self::end( $run, $result );
		}
	}

	/**
	 * Ends a run with a result.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run    The run.
	 * @param mixed  $result The result, or a WP_Error.
	 */
	private static function end( WP_Run $run, $result ): void {
		$json = wp_json_encode( WP_Run::encode( $result ) );
		if ( false === $json ) {
			$result = new WP_Error( 'run_result', __( 'The result can not be stored as JSON.' ) );
			$json   = (string) wp_json_encode( WP_Run::encode( $result ) );
		}

		$state = is_wp_error( $result ) ? 'failed' : 'completed';
		if ( ! WP_Run_Store::change_state( $run->id, array( 'queued', 'running', 'waiting' ), $state, $run->get_expiry(), $json ) ) {
			return;
		}

		WP_Run_Store::append( $run->id, $state, is_wp_error( $result ) ? array( 'message' => $result->get_error_message() ) : null );
		$run->refresh();
		if ( 'failed' === $state ) {
			$run->stop_elsewhere();
		}
		self::announce_end( $run );
	}

	/**
	 * Ends a request that waited for an answer for too long.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run     The run.
	 * @param string $message Optional. What the person reads. By default, that nobody answered for a month.
	 */
	public static function end_without_answer( WP_Run $run, string $message = '' ): void {
		self::end( $run, new WP_Error( 'run_not_answered', '' === $message ? __( 'Nobody answered for a month, so it ended. What was done until then stays.' ) : $message ) );
	}

	/**
	 * Ends the runs of all apps that may not work anymore.
	 *
	 * @since 7.3.0
	 */
	public static function end_runs_of_ended_apps(): void {
		// The newest are first, and those that end are not in the next page anymore.
		$offset = 0;
		do {
			$rows = WP_Run_Store::find( null, array( 'queued', 'running', 'waiting' ), 100, $offset );
			foreach ( $rows as $row ) {
				$run    = new WP_Run( $row );
				$claims = $run->get_origin()['limits']['access-token'] ?? null;
				$check  = is_array( $claims ) ? wp_run_with_access_token( $claims, '__return_true' ) : true;
				if ( is_wp_error( $check ) ) {
					self::end( $run, $check );
					$run->refresh();
				}
				if ( ! $run->is_over() ) {
					// Also when the database refused it. Otherwise, this would never end.
					++$offset;
				}
			}
		} while ( $rows );
	}

	/**
	 * Checks the runs of a user when something changed that they depend on.
	 *
	 * Each slice does this too. This is only so that the user sees it at once.
	 *
	 * @since 7.3.0
	 *
	 * @param int  $user_id         ID of the user.
	 * @param bool $only_logged_out Optional. Whether to only let those wait that the user logged out of. For another site of
	 *                              a network, whose plugins with types and limits are not here. Default false.
	 */
	public static function check_runs_of( int $user_id, bool $only_logged_out = false ): void {
		foreach ( WP_Run_Store::find( $user_id, array( 'queued', 'running', 'waiting' ), 1000 ) as $row ) {
			$run = new WP_Run( $row );
			if ( WP_Run_Owner::is_logged_out( $run ) ) {
				// One that waits already asks after its answer.
				if ( 'waiting' !== $run->state ) {
					self::ask_after_logout( $run );
				}
				continue;
			}

			// In the request of an app, the user can do less, which says nothing about a run of the browser. Its next slice checks it.
			$is_from_app = is_array( $run->get_origin()['limits']['access-token'] ?? null );
			if ( ! $is_from_app && null !== wp_get_current_access_token() ) {
				continue;
			}

			$check = $only_logged_out ? true : WP_Run_Owner::check( $run );
			// A plugin that is missing in this request can be there in the one that works.
			if ( is_wp_error( $check ) && 'run_unknown_type' !== $check->get_error_code() ) {
				self::end( $run, $check );
			}
		}
	}


	/**
	 * Lets a run wait for its owner, who logged out.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 */
	private static function ask_after_logout( WP_Run $run ): void {
		WP_Run_Store::append(
			$run->id,
			'question',
			array(
				'name'     => 'session:' . microtime( true ),
				'question' => array(
					'message' => __( 'This stopped because you logged out or changed your password. Continue?' ),
					'schema'  => array( 'type' => 'boolean' ),
				),
			)
		);
		WP_Run_Store::change_state( $run->id, array( 'queued', 'running' ), 'waiting' );
		self::expect_at_end();
	}

	/**
	 * Does a step, or returns its result from before.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Run::step()
	 *
	 * @param WP_Run   $run      The run, or the part of it that does this.
	 * @param string   $name     Path of the step.
	 * @param callable $callback What to do.
	 * @param int      $repeat   How often it can run again when PHP died in the middle.
	 * @param array<string, mixed> $args Optional. `around` and `question`, see WP_Run::step().
	 * @return mixed The result.
	 *
	 * @throws WP_Run_Pause When this request is over.
	 */
	public function step( WP_Run $run, string $name, callable $callback, int $repeat, array $args = array() ) {
		$around = $args['around'] ?? static fn( callable $work ) => $work();
		$before = $this->known['step'][ $name ] ?? array();
		if ( isset( $before['result'] ) ) {
			return WP_Run::decode( $before['result'] );
		}
		if ( isset( $before['inside'] ) ) {
			return $around( fn() => $this->run_inside( $run, $name, $before['inside'], $before['input'] ) );
		}

		// It started, and did not say that it only paused. So PHP died, and nobody knows if it happened.
		$deaths = $before['deaths'] ?? 0;
		if ( $before && empty( $before['paused'] ) ) {
			++$deaths;
			if ( $deaths > $repeat && ! $this->ask_to_repeat( $name, $deaths, $args['question'] ?? array() ) ) {
				$result = new WP_Error( 'run_step_unknown', __( 'Nobody knows if this happened, because the site stopped in the middle.' ) );
				$this->remember_step( $name, array( 'result' => WP_Run::encode( $result ) ) );
				return $result;
			}
		}

		if ( ! $this->has_time() ) {
			$this->leave();
		}

		$this->remember_step( $name, array( 'deaths' => $deaths ) );
		try {
			$result = $callback();
		} catch ( WP_Run_Pause $pause ) {
			// The next worker goes on in the middle of it.
			WP_Run_Store::append(
				$this->id,
				'step',
				array(
					'name'   => $name,
					'deaths' => $deaths,
					'paused' => true,
				),
				$this->is_asking ? null : $this->token
			);
			throw $pause;
		}
		if ( $result instanceof WP_Run ) {
			if ( $result->is_new() ) {
				return $around( fn() => $this->run_inside( $run, $name, $result->type, $result->input, $result->id ) );
			}
			// Another request works on it, or it waits for somebody. Doing the same here would do it twice.
			$result = $result->is_over() ? $result->result : $result->jsonSerialize();
		}
		$this->remember_step( $name, array( 'result' => WP_Run::encode( $result ) ) );

		return $result;
	}

	/**
	 * Does the work of another run type inside of this run, or returns its result from before.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Run::run()
	 *
	 * @param WP_Run      $run      The run, or the part of it that does this.
	 * @param string      $name     Path of the step.
	 * @param string      $type     Name of the run type.
	 * @param mixed       $input    Its input.
	 * @param string|null $replaces Optional. ID of a run that is not needed anymore, because this does its work.
	 * @return mixed The result.
	 *
	 * @throws WP_Run_Pause When this request is over.
	 */
	public function run_inside( WP_Run $run, string $name, string $type, $input, ?string $replaces = null ) {
		$before = $this->known['step'][ $name ] ?? null;
		if ( isset( $before['result'] ) ) {
			return WP_Run::decode( $before['result'] );
		}

		if ( ! isset( $before['inside'] ) ) {
			$before = array(
				'inside'   => $type,
				'input'    => $input,
				'replaces' => $replaces,
			);
			$this->remember_step( $name, $before );
		}
		if ( $before['replaces'] ) {
			$row = WP_Run_Store::get( $before['replaces'] );
			// Whoever has its ID or its key sees that it is not done. No worker takes one that waits.
			WP_Run_Store::change_state( $before['replaces'], array( 'queued' ), 'waiting' );
			if ( $row && null === $row['run_key'] ) {
				WP_Run_Store::delete( array( $before['replaces'] ) );
			}
		}

		$part       = $run->get_part( $name, $before['inside'], $before['input'] );
		$registered = WP_Run_Types_Registry::get_instance()->get( $part->type );
		if ( ! $registered ) {
			/* translators: %s: Name of a run type. */
			$result = new WP_Error( 'run_unknown_type', sprintf( __( 'There is no run type "%s".' ), $part->type ) );
		} else {
			$outer      = $this->part;
			$this->part = $name;
			try {
				$result = call_user_func( $registered['permission_callback'], $part->input );
				if ( ! $result ) {
					$result = new WP_Error( 'run_forbidden', __( 'Sorry, you are not allowed to do that.' ) );
				} elseif ( ! is_wp_error( $result ) ) {
					$result = call_user_func( $registered['callback'], $part );
				}
			} catch ( WP_Run_Pause $pause ) {
				throw $pause;
			} catch ( Throwable $error ) {
				$result = $this->get_error( $part, $error );
			} finally {
				$this->part = $outer;
			}
			if ( $this->is_leaving ) {
				throw new WP_Run_Pause();
			}
		}
		if ( $before['replaces'] ) {
			$this->end_replaced( $before['replaces'], $result );
		}
		$this->remember_step( $name, array( 'result' => WP_Run::encode( $result ) ) );

		return $result;
	}

	/**
	 * Ends a run whose work happened inside of this one.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id     ID of the run.
	 * @param mixed  $result The result.
	 */
	private function end_replaced( string $id, $result ): void {
		$row = WP_Run_Store::get( $id );
		if ( $row ) {
			// Only one with a key is still there. Whoever starts it again gets this result, and not the same work again.
			WP_Run_Store::change_state( $id, array( 'waiting' ), is_wp_error( $result ) ? 'failed' : 'completed', ( new WP_Run( $row ) )->get_expiry(), (string) wp_json_encode( WP_Run::encode( $result ) ) );
		}
	}

	/**
	 * Writes into the log that something on the site is different.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param array<string, mixed> $item The item. See the `wp_change_noted` action.
	 */
	public function log_change( array $item ): void {
		$change = array(
			'action' => $item['action'],
			'object' => array_diff_key( $item, array( 'action' => '' ) ),
		);
		try {
			$this->write( 'change', $change, $this->part );
		} catch ( WP_Run_Pause $pause ) {
			// Somebody canceled the run at this moment. It happened, so it has to be in the log, and what did it ends normally.
			WP_Run_Store::append( $this->id, 'change', $change, null, $this->part );
		}
	}

	/**
	 * Returns the hooks that say that a user is different.
	 *
	 * Users can not be taken back, so they are not in `wp_change_noted`. Who got access is what a person has to find later.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, Closure> Callbacks, by hook.
	 */
	private function get_user_hooks(): array {
		$log    = fn( $id ) => $this->log_user( 'update', get_userdata( (int) $id ) );
		$access = function ( $meta_id, $id, $key ) use ( $log ): void {
			// All roles and capabilities are in it, whoever changes them.
			if ( $GLOBALS['wpdb']->get_blog_prefix() . 'capabilities' === $key ) {
				$log( $id );
			}
		};
		return array(
			// It gets somebody the account, and stays when the password changes.
			'wp_create_application_password' => fn( $id ) => $this->log_user( 'update', get_userdata( (int) $id ), array( 'app' ) ),
			'user_register'                  => fn( $id ) => $this->log_user( 'create', get_userdata( (int) $id ) ),
			// Some plugins do the action with only the ID.
			'profile_update'                 => function ( $id, $before = null ): void {
				$user    = get_userdata( (int) $id );
				$changed = array_keys(
					array_filter(
						array(
							'email'    => $user && isset( $before->user_email ) && $user->user_email !== $before->user_email,
							'password' => $user && isset( $before->user_pass ) && $user->user_pass !== $before->user_pass,
						)
					)
				);
				$this->log_user( 'update', $user, $changed );
			},
			'wp_set_password'                => fn( $password, $id ) => $this->log_user( 'update', get_userdata( (int) $id ), array( 'password' ) ),
			'added_user_meta'                => $access,
			'updated_user_meta'              => $access,
			'granted_super_admin'            => $log,
			'revoked_super_admin'            => $log,
			'remove_user_from_blog'          => fn( $id ) => $this->log_user( 'delete', get_userdata( (int) $id ) ),
			'deleted_user'                   => fn( $id, $reassign = null, $user = null ) => $this->log_user( 'delete', $user ),
		);
	}

	/**
	 * Writes into the log that a user is different.
	 *
	 * @since 7.3.0
	 *
	 * @param string        $action  `create`, `update` or `delete`.
	 * @param WP_User|false|null $user The user.
	 * @param string[]      $changed Optional. What can get somebody else the account: `email`, `password` or `app` for an application password. Never the value.
	 */
	private function log_user( string $action, $user, array $changed = array() ): void {
		if ( ! $user ) {
			return;
		}
		$access = 'delete' === $action ? array() : array_keys( array_filter( (array) get_user_meta( $user->ID, $GLOBALS['wpdb']->get_blog_prefix() . 'capabilities', true ) ) );
		if ( 'delete' !== $action && is_multisite() && is_super_admin( $user->ID ) ) {
			$access[] = 'super_admin';
		}
		$item = array(
			'type'    => 'user',
			'id'      => $user->ID,
			'title'   => $user->user_login,
			'access'  => $access,
			'changed' => $changed,
			'action'  => $action,
		);
		// WordPress also switches to the site where it is already.
		if ( is_multisite() && ms_is_switched() && get_current_blog_id() !== (int) $GLOBALS['_wp_switched_stack'][0] ) {
			$item['site'] = get_current_blog_id();
		}
		$key = WP_Run_Record::get_key( $item );
		if ( ( $this->users[ $key ] ?? null ) !== $item ) {
			$this->users[ $key ] = $item;
			$this->log_change( $item );
		}
	}

	/**
	 * Remembers the newest revision that this work made of a post. Any other one is from a person.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param int $revision_id ID of the revision.
	 * @param int $post_id     ID of the post.
	 */
	public function note_revision( $revision_id, $post_id ): void {
		$this->revisions[ (int) $post_id ] = (int) $revision_id;
	}

	/**
	 * Lets the revision of a change lead to the request that made it.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param int     $post_id ID of the post.
	 * @param WP_Post $post    The post.
	 */
	public function link_revision( $post_id, $post ): void {
		$row = isset( $this->revisions[ (int) $post_id ] ) ? WP_Run_Store::get( $this->id ) : null;
		if ( $row ) {
			WP_Run_Record::link_revision( new WP_Run( $row ), $post, $this->revisions[ (int) $post_id ] );
		}
	}

	/**
	 * Asks whether a step runs again after PHP died in it.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $name     Name of the step.
	 * @param int                  $deaths   How often PHP died in it.
	 * @param array<string, mixed> $question Optional. A better question than the general one.
	 */
	private function ask_to_repeat( string $name, int $deaths, array $question = array() ): bool {
		return (bool) $this->ask(
			"step:$name:$deaths",
			$question + array(
				'message' => sprintf(
					/* translators: 1: Name of a step, such as "send-email". 2: Number of times. */
					_n( 'The site stopped %2$s time in the middle of "%1$s". It may have happened already. Do it again?', 'The site stopped %2$s times in the middle of "%1$s". It may have happened already. Do it again?', $deaths ),
					$name,
					number_format_i18n( $deaths )
				),
				'schema'  => array( 'type' => 'boolean' ),
			)
		);
	}

	/**
	 * Writes to the log what happened to a step.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $name Name of the step.
	 * @param array<string, mixed> $data What happened.
	 */
	private function remember_step( string $name, array $data ): void {
		$data = array( 'name' => $name ) + $data;
		$this->write( 'step', $data );
		$this->known['step'][ $name ] = $data;
		if ( $this->deaths_in_row && isset( $data['result'] ) ) {
			WP_Run_Store::update( $this->id, $this->token, array( 'deaths_in_row' => 0 ) );
			$this->deaths_in_row = 0;
		}
	}

	/**
	 * Asks a person, or returns the answer.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Run::ask()
	 *
	 * @param string               $name     Name of the question.
	 * @param array<string, mixed> $question The question.
	 * @return mixed The answer.
	 *
	 * @throws WP_Run_Pause When there is no answer yet.
	 */
	public function ask( string $name, array $question ) {
		$is_early = ! empty( $this->known['question'][ $name ]['question']['is_early'] );
		// The question can be there already, from an early one or from a worker that died. Then somebody can have answered it since this one started.
		$this->read_answers();
		if ( isset( $this->known['answer'][ $name ] ) ) {
			return $this->known['answer'][ $name ]['answer'];
		}

		if ( $is_early || ! isset( $this->known['question'][ $name ] ) ) {
			unset( $question['is_early'] );
			$this->write(
				'question',
				array(
					'name'     => $name,
					'question' => $question,
				)
			);
		}
		if ( null !== WP_Run_Store::renew( $this->id, $this->token ) ) {
			WP_Run_Store::change_state( $this->id, array( 'running' ), 'waiting' );
			// The same, right before the run waits. Nobody would wake it up.
			$this->read_answers();
			if ( isset( $this->known['answer'][ $name ] ) ) {
				WP_Run_Store::change_state( $this->id, array( 'waiting' ), 'queued' );
			}
		}
		$this->is_done   = true;
		$this->is_asking = true;

		$this->leave();
	}

	/**
	 * Waits until the person has answered one of several questions, or has said something new. Returns when they have.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Run::wait_for_any()
	 *
	 * @param array<string, array<string, mixed>> $questions The questions, by name.
	 * @param int                                 $heard     Number of the last thing that the person said.
	 *
	 * @throws WP_Run_Pause While there is nothing new.
	 */
	public function wait_for_any( array $questions, int $heard ): void {
		$has_news = function () use ( $questions, $heard ): bool {
			$this->read_answers();
			return array_intersect_key( $questions, $this->known['answer'] ?? array() ) || WP_Run_Store::get_events( $this->id, $heard, 1, array( 'said' ) );
		};
		if ( $has_news() ) {
			return;
		}
		foreach ( $questions as $name => $question ) {
			// From here on, the run really waits for it. See WP_Run_Store::wake_answered().
			if ( ! empty( $this->known['question'][ $name ]['question']['is_early'] ) ) {
				$data = array(
					'name'     => $name,
					'question' => $question,
				);
				$this->write( 'question', $data );
				$this->known['question'][ $name ] = $data;
			}
		}
		if ( null !== WP_Run_Store::renew( $this->id, $this->token ) ) {
			WP_Run_Store::change_state( $this->id, array( 'running' ), 'waiting' );
			if ( $has_news() ) {
				WP_Run_Store::change_state( $this->id, array( 'waiting' ), 'queued' );
			}
		}
		$this->is_done   = true;
		$this->is_asking = true;

		$this->leave();
	}

	/**
	 * Asks a person and goes on, or returns the answer.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Run::ask_early()
	 *
	 * @param string               $name     Name of the question.
	 * @param array<string, mixed> $question The question.
	 * @return mixed The answer, or null.
	 */
	public function ask_early( string $name, array $question ) {
		if ( ! isset( $this->known['question'][ $name ] ) ) {
			$data = array(
				'name'     => $name,
				'question' => array( 'is_early' => true ) + $question,
			);
			$this->write( 'question', $data );
			$this->known['question'][ $name ] = $data;
		} elseif ( ! isset( $this->known['answer'][ $name ] ) ) {
			$this->read_answers();
		}
		return $this->known['answer'][ $name ]['answer'] ?? null;
	}

	/**
	 * Gets the answers that arrived since this worker started.
	 *
	 * @since 7.3.0
	 */
	private function read_answers(): void {
		foreach ( WP_Run_Store::get_events( $this->id, $this->answers_until, PHP_INT_MAX, array( 'answer' ) ) as $event ) {
			$this->answers_until                               = $event['seq'];
			$this->known['answer'][ $event['data']['name'] ] ??= $event['data'];
		}
	}

	/**
	 * Whether a step has started.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Path of the step.
	 */
	public function has_step( string $name ): bool {
		return isset( $this->known['step'][ $name ] );
	}

	/**
	 * Closes the turn of a conversation, if the model knows everything that the person said.
	 *
	 * @since 7.3.0
	 *
	 * @param int $heard Number of the last thing that the model knows.
	 * @return bool Whether it is closed. False when the person has said something new.
	 */
	public function close( int $heard ): bool {
		if ( null !== WP_Run_Store::get_newest_event( $this->id, 'closed' ) ) {
			return true;
		}
		for ( $attempt = 0; $attempt < 50; $attempt++ ) {
			$last = WP_Run_Store::get_last_number( $this->id );
			if ( WP_Run_Store::get_events( $this->id, $heard, 1, array( 'said' ) ) ) {
				return false;
			}
			// Nothing may be written between the look and this.
			if ( WP_Run_Store::append( $this->id, 'closed', null, $this->token, '', $last ) ) {
				return true;
			}
			$this->renew();
		}
		$this->pause();
	}

	/**
	 * Appends an event of the callback.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Run::append()
	 *
	 * @param string $type Type of the event.
	 * @param mixed  $data Data of the event.
	 * @param string $part Path of the work inside of the run that it belongs to.
	 * @return int Number of the event.
	 */
	public function append( string $type, $data, string $part ): int {
		if ( in_array( $type, array( 'step', 'question', 'answer', 'completed', 'failed', 'canceled', 'said', 'closed' ), true ) ) {
			/* translators: %s: Type of an event. */
			_doing_it_wrong( 'WP_Run::append', sprintf( __( 'Runs use the event type "%s" themselves.' ), esc_html( $type ) ), '7.3.0' );
			return 0;
		}
		return $this->write( $type, $data, $part );
	}

	/**
	 * Writes an event.
	 *
	 * @since 7.3.0
	 *
	 * @param string $type Type of the event.
	 * @param mixed  $data Data of the event.
	 * @param string $part Optional. Path of the work inside of the run that it belongs to.
	 * @return int Number of the event.
	 *
	 * @throws WP_Run_Pause When the run belongs to somebody else by now, or was canceled.
	 */
	private function write( string $type, $data, string $part = '' ): int {
		try {
			$number = $this->is_done ? 0 : WP_Run_Store::append( $this->id, $type, $data, $this->token, $part );
		} catch ( RuntimeException $error ) {
			if ( 'progress' === $type ) {
				// The next one says how far it is. Everything else has to be in the log, or the work must not go on.
				return 0;
			}
			throw $error;
		}
		if ( ! $number ) {
			$this->is_done = true;
			$this->leave();
		}

		$this->has_progress = true;
		if ( $this->listener ) {
			( $this->listener )(
				array(
					'seq'  => $number,
					'time' => microtime( true ),
					'part' => $part,
					'type' => $type,
					'data' => $data,
				)
			);
		}
		$this->renew();

		return $number;
	}

	/**
	 * Stores where the work is.
	 *
	 * @since 7.3.0
	 *
	 * @param string $json The value.
	 *
	 * @throws WP_Run_Pause When the run belongs to somebody else by now.
	 */
	public function save( string $json ): void {
		WP_Run_Store::update( $this->id, $this->token, array( 'saved' => $json ) );
		$this->has_progress = true;
		$this->renew();
		if ( $this->is_done ) {
			$this->leave();
		}
	}

	/**
	 * Whether there is time to go on.
	 *
	 * @since 7.3.0
	 *
	 * @param float $seconds How much time is needed.
	 */
	public function has_time( float $seconds = 0 ): bool {
		$this->renew();
		return ! $this->is_done && ! $this->is_wanted && microtime( true ) + $seconds < $this->end && ! $this->is_others_turn()
			&& ! $this->is_visitors_turn();
	}

	/**
	 * Whether this is a visit, and other visitors could need its place.
	 *
	 * @since 7.3.0
	 *
	 * @param int $places How many places have to be free.
	 */
	private function is_visitors_turn( int $places = 1 ): bool {
		return null !== self::$visit_time && microtime( true ) - $this->started >= self::$visit_time && ! self::has_free_place( $places );
	}

	/**
	 * Whether PHP can answer other visitors while this request works. Without PHP-FPM, nobody knows that.
	 *
	 * @since 7.3.0
	 *
	 * @param int $places How many of them.
	 */
	private static function has_free_place( int $places = 1 ): bool {
		$status = function_exists( 'fpm_get_status' ) ? fpm_get_status() : false;
		return is_array( $status ) && ( $status['idle-processes'] ?? 0 ) >= $places;
	}

	/**
	 * Whether another run waits for this place, and this one has done something with it.
	 *
	 * @since 7.3.0
	 */
	private function is_others_turn(): bool {
		$now = microtime( true );
		if ( $this->is_yielding || ! $this->has_progress || $now - max( $this->started, $this->looked ) < self::TURN_FOR_NEW ) {
			return $this->is_yielding;
		}

		$this->looked      = $now;
		$this->is_yielding = WP_Run_Store::has_waiting( $this->id, $now - $this->started < self::TURN );
		return $this->is_yielding;
	}

	/**
	 * Whether somebody canceled the run, or has it by now.
	 *
	 * @since 7.3.0
	 */
	public function is_canceled(): bool {
		$this->renew();
		return $this->is_done;
	}

	/**
	 * Says that what comes next can not be interrupted and continued, so that a worker without a browser has to do it.
	 *
	 * A browser gets a worker for less than a minute. Without it, nothing waits for the request, and it can last for
	 * many minutes on most hosts.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Run::needs_long()
	 *
	 * @param bool $needs_long Whether it does.
	 *
	 * @throws WP_Run_Pause When another worker has to do it.
	 */
	public function needs_long( bool $needs_long ): void {
		WP_Run_Store::update( $this->id, $this->token, array( 'needs_long' => (int) $needs_long ) );
		// A visit can not stop in the middle of it when somebody needs its place, so there has to be one more.
		if ( $needs_long && ( ( $this->listener && self::has_loopback() ) || $this->is_visitors_turn( 2 ) ) ) {
			$this->leave();
		}
	}

	/**
	 * Says every few seconds that this worker is alive, and finds out if somebody canceled the run.
	 *
	 * @since 7.3.0
	 */
	private function renew(): void {
		$now = microtime( true );
		if ( ! $this->is_done && $now - $this->renewed >= 3 ) {
			$this->renewed = $now;
			if ( function_exists( 'set_time_limit' ) ) {
				// Starts to count again.
				set_time_limit( 5 * MINUTE_IN_SECONDS );
			}
			if ( $this->listener ) {
				( $this->listener )( null );
			}
			$wanted          = WP_Run_Store::renew( $this->id, $this->token );
			$this->is_done   = null === $wanted;
			$this->is_wanted = $wanted && ! $this->listener;
		}
	}

	/**
	 * Returns how long a worker without a browser can work here.
	 *
	 * @since 7.3.0
	 */
	public static function get_limit(): int {
		$host = get_option( self::HOST_OPTION, array() );
		return isset( $host['limit'], $host['limit_until'] ) && $host['limit_until'] > time() ? (int) $host['limit'] : self::LIMITS[0];
	}

	/**
	 * Learns how long PHP can work here from a worker that died.
	 *
	 * One death can be an update of the site or a full memory. Two after about the same time are a limit of the host.
	 *
	 * @since 7.3.0
	 *
	 * @param int $seconds How long the worker lived. It says this every three seconds, so it was a bit longer.
	 */
	private static function learn_from_death( int $seconds ): void {
		$host = get_option( self::HOST_OPTION, array() );

		if ( isset( $host['died_after'] ) && abs( $host['died_after'] - $seconds ) <= 5 && $seconds > 10 ) {
			$limits              = array_filter( self::LIMITS, static fn( int $limit ): bool => $limit < $seconds );
			$host['limit']       = $limits ? max( $limits ) : min( self::LIMITS );
			$host['limit_until'] = time() + 30 * DAY_IN_SECONDS;
		}
		$host['died_after'] = $seconds;

		update_option( self::HOST_OPTION, $host, false );
	}

	/**
	 * Finds the next worker when this request ends.
	 *
	 * @since 7.3.0
	 */
	public static function expect_at_end(): void {
		self::expect_death();
		if ( ! self::$is_expected ) {
			self::$is_expected = true;
			add_action( 'shutdown', array( self::class, 'expect_after_answer' ), 1000 );
		}
	}

	/**
	 * Says that this request belongs to a run, so it does not look after others as a visit does.
	 *
	 * @since 7.3.0
	 */
	public static function has_looked(): void {
		self::$has_looked = true;
	}

	/**
	 * Finds the next worker, after the answer to the browser.
	 *
	 * @since 7.3.0
	 */
	public static function expect_after_answer(): void {
		self::$is_expected = false;
		self::expect( _wp_finish_request() );
	}

	/**
	 * Lets another request of the site continue the run that needs it the most.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $can_wait Optional. Whether nobody waits for this request, so that it can stay until a run goes on
	 *                       that only paused. Default false.
	 * @param bool $is_visit Optional. Whether this is only a visit. It does nothing when somebody else has just sent such
	 *                       a request, because that one can still wait for a PHP worker. Default false.
	 */
	public static function expect( bool $can_wait = false, bool $is_visit = false ): void {
		self::has_looked();

		$id = self::has_loopback() ? WP_Run_Store::get_next() : null;
		if ( ! $id && $can_wait && self::has_loopback() ) {
			$pause = WP_Run_Store::get_pause();
			if ( null !== $pause && $pause <= self::PAUSE ) {
				sleep( $pause );
				$id = WP_Run_Store::get_next();
			}
		}
		$ticket = $id ? WP_Run_Store::create_ticket( $id, $is_visit ? 10 : 0 ) : '';
		if ( '' === $ticket ) {
			return;
		}

		// The answer comes before the work. When all PHP workers are busy, the request waits in their queue.
		$response = wp_remote_post(
			admin_url( 'admin-ajax.php' ),
			array(
				'timeout'   => 1,
				'cookies'   => array(),
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'body'      => array(
					'action' => 'continue_run',
					'run'    => $id,
					'ticket' => $ticket,
				),
			)
		);

		// With 409, it arrived, but another request was faster.
		$is_refused = is_wp_error( $response )
			? ! str_contains( $response->get_error_message(), 'timed out' )
			: ! in_array( wp_remote_retrieve_response_code( $response ), array( 202, 409 ), true );
		if ( $is_refused ) {
			self::set_loopback_error( is_wp_error( $response ) ? $response->get_error_message() : (string) wp_remote_retrieve_response_code( $response ) );
		}
	}

	/**
	 * Remembers whether the site can send requests to itself. When it can not, it does not try for an hour.
	 *
	 * @since 7.3.0
	 *
	 * @param string|null $error What went wrong. Null when it works.
	 */
	public static function set_loopback_error( ?string $error ): void {
		$host = get_option( self::HOST_OPTION, array() );
		unset( $host['no_loopback_until'], $host['loopback_error'] );
		if ( null !== $error ) {
			$host['no_loopback_until'] = time() + HOUR_IN_SECONDS;
			$host['loopback_error']    = $error;
		}
		update_option( self::HOST_OPTION, $host, false );

		if ( null !== $error && wp_next_scheduled( self::CRON_HOOK ) > time() + MINUTE_IN_SECONDS ) {
			// Now a visit has to do the work, and that is due sooner.
			wp_clear_scheduled_hook( self::CRON_HOOK );
			self::expect_death();
		}
	}

	/**
	 * Whether requests of the site to itself work, as far as it knows.
	 *
	 * @since 7.3.0
	 */
	public static function has_loopback(): bool {
		$host = get_option( self::HOST_OPTION, array() );
		return ! isset( $host['no_loopback_until'] ) || $host['no_loopback_until'] <= time();
	}

	/**
	 * Schedules somebody who looks after the run when PHP dies.
	 *
	 * @since 7.3.0
	 */
	public static function expect_death(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			// Where a visit can do it after its answer, this is only for sites without visits. On a small host, the visit that
			// starts WP-Cron has to wait for a second, because the run has the other place.
			$can_visit = function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' );
			// Without loopback, it only says when a visit has to help again.
			wp_schedule_single_event( time() + ( $can_visit && self::has_loopback() ? 5 : 1 ) * MINUTE_IN_SECONDS, self::CRON_HOOK );
		}
	}

	/**
	 * Looks after runs that nobody works on, in a request that has sent its answer already.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $is_due Whether nobody has worked for a while.
	 */
	public static function continue_after_visit( bool $is_due ): void {
		if ( self::$has_looked ) {
			// This request belongs to a run, and has found the next worker already.
			return;
		}
		if ( self::has_loopback() ) {
			if ( $is_due ) {
				WP_Run_Store::wake_answered();
			}
			self::expect( false, true );
			return;
		}
		if ( WP_Run_Request::has_body() ) {
			// The next visit does it, see WP_Run_Request.
			return;
		}
		// Nobody waits for it, so it can take as long as any other worker without a browser. But a small host has only a few
		// places, and visitors need them. So only what is due takes one in any case. See has_time().
		if ( $is_due ) {
			self::$visit_time = self::LIMIT_WITH_BROWSER;
			self::continue_runs( self::get_limit() );
		} elseif ( self::has_free_place() ) {
			// This does not change when the next one is due. Otherwise, many visits that can do nothing would move it on and on.
			self::$visit_time = 0;
			$id               = WP_Run_Store::get_next();
			if ( $id && ( ! WP_Run_Store::get( $id )['needs_long'] || self::has_free_place( 2 ) ) ) {
				self::work( $id, self::get_limit() );
				self::expect_at_end();
			}
		}
		self::$visit_time = null;
	}

	/**
	 * Continues runs that nobody works on. Runs with WP-Cron, or after the answer of another request.
	 *
	 * @since 7.3.0
	 *
	 * @param int|null $seconds Optional. How long it can work. By default, it takes less time than others, because other
	 *                          events of WP-Cron wait for it.
	 */
	public static function continue_runs( $seconds = null ): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );

		if ( WP_Run_Request::has_body() ) {
			// Anybody can open wp-cron.php, and it only refuses a body that PHP has read as a form.
			wp_schedule_single_event( time(), self::CRON_HOOK );
			self::expect( false, true );
			return;
		}

		WP_Run_Store::wake_answered();
		$id = WP_Run_Store::get_next();
		if ( $id ) {
			self::work( $id, is_int( $seconds ) ? $seconds : min( self::LIMIT_WITH_BROWSER, self::get_limit() ) );
			self::expect_at_end();
		}

		if ( WP_Run_Store::is_installed() && WP_Run_Store::count( 'running' ) + WP_Run_Store::count( 'queued' ) ) {
			self::expect_death();
		}
	}

	/**
	 * Tells others that a run is over.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 */
	public static function announce_end( WP_Run $run ): void {
		self::expect_at_end();

		/**
		 * Fires when a run is completed, failed or was canceled.
		 *
		 * @since 7.3.0
		 *
		 * @param WP_Run $run The run.
		 */
		do_action( 'wp_run_ended', $run );

		if ( null !== $run->conversation ) {
			WP_Conversation::tidy( $run );
		}
	}
}
