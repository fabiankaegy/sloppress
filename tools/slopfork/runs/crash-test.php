<?php
/**
 * Tests runs with several PHP processes that share one database, and that die in the middle.
 *
 * PHPUnit has one connection and one transaction for each test, so it can not see locks, or what another process sees.
 * Here, each worker and each person is a process with its own connection, and everything is committed.
 *
 *     php tools/slopfork/runs/crash-test.php
 *
 * It writes to the site of wp-config.php, so only use it with a site for tests. It needs MySQL or MariaDB, takes about five
 * minutes, and ends with 1 when a scenario failed. These variables of the environment change it:
 *
 *     CRASH_TEST_ONLY=5,13    Only these scenarios.
 *     CRASH_TEST_WRITERS=3    How many processes write in scenario 11. 6 by default.
 *     CRASH_TEST_PAUSE=5000   How long each of them waits between two writes, in microseconds.
 */

const CRASH_TEST_TYPE = 'crash/test';

$is_child = 'child' === ( $argv[1] ?? '' );

$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/';
define( 'DISABLE_WP_CRON', true );
$root = getenv( 'CRASH_TEST_ROOT' ) ? getenv( 'CRASH_TEST_ROOT' ) : dirname( __DIR__, 3 );
require $root . '/src/wp-load.php';

error_reporting( E_ALL );
ini_set( 'display_errors', 'stderr' );

// The site would let other workers do it, which do not know this type.
add_filter( 'pre_http_request', static fn() => new WP_Error( 'blocked', 'timed out' ) );
wp_set_current_user( 1 );

/** Writes a line that all processes see, in one step. */
function note( string $line ): void {
	file_put_contents( getenv( 'CRASH_TEST_LOG' ), $line . "\n", FILE_APPEND | LOCK_EX );
}

const QUESTION = array(
	'message'       => 'More time?',
	'schema'        => array( 'type' => 'boolean' ),
	'is_for_person' => true,
);

wp_register_run_type(
	CRASH_TEST_TYPE,
	array(
		'permission_callback' => '__return_true',
		'callback'            => static function ( WP_Run $run ) {
			$input = $run->input;
			$pid   = getmypid();
			switch ( $input['do'] ) {
				case 'hold':
					note( "start $run->id $pid" );
					$until = microtime( true ) + $input['ms'] / 1000;
					while ( microtime( true ) < $until ) {
						usleep( 20000 );
					}
					note( "end $run->id $pid" );
					return 'done';
				case 'steps':
					for ( $i = 1; $i <= 10; $i++ ) {
						$run->step(
							"s$i",
							static function () use ( $run, $i ) {
								note( "do $run->id s$i" );
								usleep( wp_rand( 2000, 25000 ) );
								return $i;
							},
							array( 'repeat' => 50 )
						);
					}
					return 'done';
				case 'pay':
					$run->step(
						'pay',
						static function () use ( $run ) {
							note( "paid $run->id" );
							usleep( 1500000 );
							return true;
						}
					);
					return 'done';
				case 'question':
					$run->ask_early( 'time-1', QUESTION );
					usleep( wp_rand( 0, 4000 ) );
					return $run->ask( 'time-1', QUESTION ) ? 'yes' : 'no';
			}
		},
	)
);

wp_register_run_type(
	CRASH_TEST_TYPE . '-talk',
	array(
		'permission_callback' => '__return_true',
		'is_conversation'     => true,
		// Hears everything as the agent does, without a model.
		'callback'            => static function ( WP_Run $run ) {
			$heard = 0;
			$words = array( $run->input['said'] );
			do {
				usleep( wp_rand( 0, 3000 ) );
				foreach ( WP_Run_Store::get_events( $run->id, $heard, PHP_INT_MAX, array( 'said' ) ) as $event ) {
					$heard   = $event['seq'];
					$words[] = $event['data']['said'];
				}
			} while ( ! $run->close( $heard ) );
			foreach ( $words as $word ) {
				note( "heard $run->conversation $word" );
			}
			return 'done';
		},
	)
);

wp_register_run_type(
	CRASH_TEST_TYPE . '-patience',
	array(
		'permission_callback' => '__return_true',
		'is_conversation'     => true,
		// Waits for an answer and for words at the same time, as the agent does.
		'callback'            => static function ( WP_Run $run ) {
			do {
				$answer = $run->ask_early( 'time-1', QUESTION );
				$heard  = WP_Run_Store::get_newest_event( $run->id, 'said' )['seq'] ?? 0;
				usleep( wp_rand( 0, 2000 ) );
				if ( null === $answer || ! $heard ) {
					$run->wait_for_any( null === $answer ? array( 'time-1' => QUESTION ) : array(), $heard );
				}
			} while ( null === $answer || ! $heard );
			return $run->close( $heard ) ? 'done' : 'more';
		},
	)
);

function lines( string $start ): array {
	return array_values( array_filter( file( getenv( 'CRASH_TEST_LOG' ), FILE_IGNORE_NEW_LINES ), static fn( $line ) => str_starts_with( $line, $start ) ) );
}

function row( string $id ): array {
	return (array) WP_Run_Store::get( $id );
}

function answers( string $id ): array {
	return array_column( WP_Run_Store::get_events( $id, 0, PHP_INT_MAX, array( 'answer' ) ), 'data' );
}

function wait_until( float $at ): void {
	while ( microtime( true ) < $at ) {
		usleep( 200 );
	}
}

/** As a person in a browser. */
function log_in(): void {
	$token                       = WP_Session_Tokens::get_instance( 1 )->create( time() + HOUR_IN_SECONDS );
	$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( 1, time() + HOUR_IN_SECONDS, 'logged_in', $token );
}

if ( $is_child ) {
	$args = json_decode( $argv[2], true );
	$out  = array();
	if ( ! empty( $args['die_before'] ) || ! empty( $args['pause_before'] ) ) {
		add_filter(
			'query',
			static function ( $query ) use ( $args ) {
				if ( ! str_contains( $query, "state = 'waiting'" ) || ! str_starts_with( ltrim( $query ), 'UPDATE' ) ) {
					return $query;
				}
				if ( ! empty( $args['die_before'] ) ) {
					posix_kill( getmypid(), 9 );
				}
				usleep( 1000 * $args['pause_before'] );
				return $query;
			}
		);
	}
	if ( ! empty( $args['die_after'] ) ) {
		// Dies when this write is done, before anything else reaches the database.
		$is_near = false;
		add_filter(
			'query',
			static function ( $query ) use ( $args, &$is_near ) {
				if ( $is_near ) {
					posix_kill( getmypid(), 9 );
				}
				$is_near = str_contains( $query, $args['die_after'] ) && preg_match( '/^\s*(UPDATE|INSERT)/', $query );
				return $query;
			}
		);
	}
	switch ( $args['role'] ) {
		case 'work':
			wait_until( $args['at'] ?? 0 );
			$out = array( 'worked' => WP_Run_Worker::work( $args['id'], $args['seconds'] ?? 30 ) );
			break;
		case 'say':
			// Both tabs have the same session.
			$_COOKIE[ LOGGED_IN_COOKIE ] = $args['cookie'];
			wait_until( $args['at'] );
			for ( $i = 0; $i < $args['count']; $i++ ) {
				$said = wp_say_in_conversation(
					$args['name'] . $i,
					array(
						'conversation' => $args['id'],
						'key'          => $args['name'] . $i,
					)
				);
				note( is_wp_error( $said ) ? "refused {$args['id']} " . $said->get_error_code() : ( $said['is_new'] ? 'new ' : 'added ' ) . $args['id'] );
				usleep( wp_rand( 0, 8000 ) );
			}
			break;
		case 'many-waits':
			for ( $n = 0; $n < $args['count']; $n++ ) {
				// A run takes the cookies of its request away.
				$_COOKIE[ LOGGED_IN_COOKIE ] = $args['cookie'];
				$run                         = wp_say_in_conversation( 'start', array( 'type' => CRASH_TEST_TYPE . '-patience' ) )['run'];
				note( "patience $run->id" );
				$end = microtime( true ) + 4;
				while ( ! $run->is_over() && microtime( true ) < $end ) {
					WP_Run_Worker::work( $run->id, 30 );
					$run->refresh();
				}
				note( "ended $run->id $run->state" );
				$run->is_over() || $run->end_by_cancel();
			}
			break;
		case 'many-words':
			$_COOKIE[ LOGGED_IN_COOKIE ] = $args['cookie'];
			$end                         = microtime( true ) + $args['seconds'];
			for ( $seen = 0; $seen < $args['count'] && microtime( true ) < $end; ) {
				$id = substr( lines( 'patience ' )[ $seen ] ?? '', 9 );
				if ( '' === $id ) {
					usleep( 300 );
					continue;
				}
				++$seen;
				$steps = array(
					static fn() => wp_say_in_conversation( 'word', array( 'conversation' => $id ) ),
					static function () use ( $id ) {
						for ( $i = 0; $i < 2000 && ! wp_get_run( $id )->get_questions(); $i++ ) {
							usleep( 200 );
						}
						return wp_get_run( $id )->answer( 'time-1', true );
					},
				);
				foreach ( $seen % 2 ? $steps : array_reverse( $steps ) as $step ) {
					usleep( wp_rand( 0, 6000 ) );
					$result = $step();
					is_wp_error( $result ) && note( "problem $id " . $result->get_error_code() );
				}
			}
			break;
		case 'talk':
			wait_until( $args['at'] );
			$end = microtime( true ) + $args['seconds'];
			while ( microtime( true ) < $end ) {
				foreach ( WP_Run_Store::find( 1, array( 'queued', 'running' ) ) as $row ) {
					WP_Run_Worker::work( $row['id'], 30 );
				}
				usleep( 1000 );
			}
			break;
		case 'cron':
			WP_Run_Worker::continue_runs();
			break;
		case 'answer':
			log_in();
			wait_until( $args['at'] ?? 0 );
			$run = wp_get_run( $args['id'] );
			// The question can come a moment later.
			for ( $i = 0; $i < 400 && ! $run->get_questions(); $i++ ) {
				usleep( 2000 );
				$run->refresh();
			}
			usleep( $args['wait'] ?? 0 );
			$answer = $run->answer( 'time-1', $args['answer'] );
			$out    = array( 'answer' => is_wp_error( $answer ) ? $answer->get_error_code() : $answer );
			break;
		case 'ticket':
			wait_until( $args['at'] );
			$out = array( 'ticket' => WP_Run_Store::create_ticket( $args['id'], 10 ) );
			break;
		case 'use':
			wait_until( $args['at'] );
			$out = array( 'used' => WP_Run_Store::use_ticket( $args['id'], $args['ticket'] ) );
			break;
		case 'append':
			wait_until( $args['at'] );
			for ( $i = 0; $i < $args['count']; $i++ ) {
				try {
					usleep( $args['pause'] ? random_int( 0, 2 * $args['pause'] ) : 0 );
					// One of ten is something that must not get lost.
					$type = 0 === $i % 10 ? array( 'said', 'answer', 'change' )[ $i / 10 % 3 ] : 'progress';
					WP_Run_Store::append( $args['id'], $type, array( 'n' => $args['name'] . $i ) );
				} catch ( Throwable $error ) {
					$out['errors'][] = "$type: " . $error->getMessage();
				}
			}
			break;
		case 'undoable':
			// An assistant changes many posts, while others do the same.
			wait_until( $args['at'] );
			foreach ( $args['posts'] as $post_id ) {
				try {
					wp_run_as_change( $args['name'], static fn() => wp_update_post( array( 'ID' => $post_id, 'post_title' => 'New' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line.
				} catch ( Throwable $error ) {
					$out['errors'][] = $error->getMessage();
				}
			}
			break;
		case 'cancel':
			wait_until( $args['at'] );
			$out = array( 'canceled' => ! is_wp_error( wp_get_run( $args['id'] )->cancel() ) );
			break;
		case 'many-questions':
			// One worker for many runs, each with a person who answers at a random moment. No death, only the race.
			for ( $n = 0; $n < $args['count']; $n++ ) {
				$run = wp_start_run( CRASH_TEST_TYPE, array( 'do' => 'question' ) );
				note( "question $run->id" );
				$end = microtime( true ) + 8;
				while ( ! $run->is_over() && microtime( true ) < $end ) {
					WP_Run_Worker::work( $run->id, 30 );
					$run->refresh();
				}
				note( "over $run->id $run->state " . wp_json_encode( $run->result ) );
				if ( ! $run->is_over() ) {
					$run->end_by_cancel();
				}
			}
			break;
		case 'many-answers':
			log_in();
			$seen = 0;
			$end  = microtime( true ) + $args['seconds'];
			while ( $seen < $args['count'] && microtime( true ) < $end ) {
				$ids = array();
				foreach ( file( getenv( 'CRASH_TEST_LOG' ), FILE_IGNORE_NEW_LINES ) as $line ) {
					str_starts_with( $line, 'question ' ) && $ids[] = substr( $line, 9 );
				}
				if ( ! isset( $ids[ $seen ] ) ) {
					usleep( 300 );
					continue;
				}
				$run = wp_get_run( $ids[ $seen ] );
				while ( ! $run->get_questions() && ! $run->is_over() && microtime( true ) < $end ) {
					usleep( 200 );
					$run->refresh();
				}
				usleep( wp_rand( 0, 7000 ) );
				$answer = $run->answer( 'time-1', 0 === $seen % 2 );
				note( "answered {$ids[ $seen ]} " . ( is_wp_error( $answer ) ? $answer->get_error_code() : wp_json_encode( 0 === $seen % 2 ? 'yes' : 'no' ) ) );
				++$seen;
			}
			break;
	}
	echo "\n@@" . wp_json_encode( $out ) . "\n";
	exit( 0 );
}

/* The first process. */

$log = tempnam( sys_get_temp_dir(), 'crash-test' );
putenv( "CRASH_TEST_LOG=$log" );
putenv( "CRASH_TEST_ROOT=$root" );
$failed  = 0;
$noise   = array();
$wpdb->suppress_errors();
// All sites on a server share the names of locks.
$probe   = uniqid( 'crash_test_' );
$said    = $wpdb->get_var( $wpdb->prepare( 'SELECT IF( GET_LOCK( %s, 0 ), IS_FREE_LOCK( %s ), -1 )', $probe, $probe ) );
$is_real = '0' === (string) $said;
$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $probe ) );
$isolation = $wpdb->get_var( 'SELECT @@transaction_isolation' );
$wpdb->suppress_errors( false );
echo 'Database: ' . $wpdb->db_server_info() . ', ' . $isolation . ', locks: ' . ( $is_real ? 'yes' : 'NO' ) . "\n";
if ( ! $is_real ) {
	echo 'This needs a database with GET_LOCK(). It said ' . wp_json_encode( $said ) . " $wpdb->last_error\n";
	exit( 2 );
}

function spawn( array $args ): array {
	$process = proc_open( array( PHP_BINARY, __FILE__, 'child', wp_json_encode( $args ) ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	return array( $process, $pipes, $args['role'] );
}

/** Waits for a process, and returns what it said. Null when it died. */
function finish( array $child ): ?array {
	global $noise;
	list( $process, $pipes, $role ) = $child;
	$out   = stream_get_contents( $pipes[1] );
	$error = trim( stream_get_contents( $pipes[2] ) );
	proc_close( $process );
	if ( '' !== $error ) {
		$noise[] = "$role: " . substr( $error, 0, 600 );
	}
	return preg_match( '/@@(.*)$/m', $out, $match ) ? json_decode( $match[1], true ) : null;
}

function start( array $input ): string {
	$run = wp_start_run( CRASH_TEST_TYPE, $input );
	if ( is_wp_error( $run ) ) {
		throw new RuntimeException( $run->get_error_message() );
	}
	return $run->id;
}

/** As if the time of a dead worker was over, without waiting 15 seconds. Its lock is what decides then. */
function let_lease_end( string $id ): void {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET worker_until = UNIX_TIMESTAMP() - 1, not_before = 0 WHERE id = %s', $wpdb->runs, $id ) );
}

function check( bool $is_ok, string $what, $details = null ): void {
	global $failed;
	if ( ! $is_ok ) {
		++$failed;
		echo "  FAILED: $what " . wp_json_encode( $details ) . "\n";
	}
}

function clean( string $id ): void {
	$run = new WP_Run( row( $id ) );
	$run->is_over() || $run->end_by_cancel();
}

/** Workers one after another, until it is over or nobody can do anything. */
function drive( string $id, int $most = 6 ): array {
	for ( $i = 0; $i < $most; $i++ ) {
		let_lease_end( $id );
		finish( spawn( array( 'role' => 'work', 'id' => $id ) ) );
		if ( ! in_array( row( $id )['state'], array( 'queued', 'running' ), true ) ) {
			break;
		}
	}
	return row( $id );
}

function value( array $row ) {
	$value = WP_Run::decode( $row['result'] ?? 'null' );
	return is_wp_error( $value ) ? $value->get_error_code() : $value;
}

/** Somebody has answered, and the run waits. Nobody can answer again, so WP-Cron has to find it. */
function check_repair( string $id ): void {
	$again = finish( spawn( array( 'role' => 'answer', 'id' => $id, 'answer' => true ) ) );
	finish( spawn( array( 'role' => 'cron' ) ) );
	$row = drive( $id );
	check( 'completed' === $row['state'] && 'yes' === value( $row ), 'it goes on with the answer', array( $row['state'], value( $row ), 'answers' => count( answers( $id ) ), 'again' => $again ) );
	clean( $id );
}

$scenarios = array(
	'1. Six workers want the same run at the same moment'      => static function () {
		for ( $n = 0; $n < 12; $n++ ) {
			$id       = start( array( 'do' => 'hold', 'ms' => 150 ) );
			$at       = microtime( true ) + 2.5;
			$children = array_map( static fn() => spawn( array( 'role' => 'work', 'id' => $id, 'at' => $at ) ), range( 1, 6 ) );
			$worked   = array_filter( array_map( 'finish', $children ), static fn( $out ) => ! empty( $out['worked'] ) );
			check( 1 === count( $worked ) && 1 === count( lines( "start $id" ) ), 'exactly one', array( count( $worked ), lines( "start $id" ) ) );
			check( 'completed' === row( $id )['state'], 'it is done', row( $id )['state'] );
			clean( $id );
		}
	},
	'2. Two runs want the only place'                          => static function () {
		for ( $n = 0; $n < 8; $n++ ) {
			$ids      = array( start( array( 'do' => 'hold', 'ms' => 200 ) ), start( array( 'do' => 'hold', 'ms' => 200 ) ) );
			$at       = microtime( true ) + 2.5;
			$children = array();
			foreach ( array( 0, 1, 0, 1 ) as $which ) {
				$children[] = spawn( array( 'role' => 'work', 'id' => $ids[ $which ], 'at' => $at ) );
			}
			array_map( 'finish', $children );
			$open = 0;
			foreach ( lines( '' ) as $line ) {
				list( $what, $id ) = explode( ' ', $line . ' ' );
				if ( in_array( $id, $ids, true ) ) {
					$open += array( 'start' => 1, 'end' => -1 )[ $what ] ?? 0;
					check( $open <= 1, 'never two at once', $line );
				}
			}
			foreach ( $ids as $id ) {
				check( 'completed' === drive( $id )['state'] && 1 === count( lines( "start $id" ) ), 'each one once', lines( "start $id" ) );
				clean( $id );
			}
		}
	},
	'3. A worker says nothing for longer than its time, and is alive. Then it dies' => static function () {
		$id = start( array( 'do' => 'hold', 'ms' => 60000 ) );
		$a  = spawn( array( 'role' => 'work', 'id' => $id ) );
		sleep( 18 );
		check( row( $id )['worker_until'] < time(), 'The test itself: its time is over' );
		$b = finish( spawn( array( 'role' => 'work', 'id' => $id, 'seconds' => 1 ) ) );
		check( false === $b['worked'] && 1 === count( lines( "start $id" ) ), 'nobody takes it from a living worker', array( $b, lines( "start $id" ) ) );
		proc_terminate( $a[0], 9 );
		finish( $a );
		$c = spawn( array( 'role' => 'work', 'id' => $id ) );
		sleep( 3 );
		check( 2 === count( lines( "start $id" ) ), 'the next one takes it at once when it is dead', lines( "start $id" ) );
		proc_terminate( $c[0], 9 );
		finish( $c );
		clean( $id );
	},
	'4. A worker dies while it holds the lock. The next one waits for its time' => static function () {
		for ( $n = 0; $n < 3; $n++ ) {
			$id = start( array( 'do' => 'pay' ) );
			$a  = spawn( array( 'role' => 'work', 'id' => $id ) );
			for ( $i = 0; $i < 400 && ! lines( "paid $id" ); $i++ ) {
				usleep( 20000 );
			}
			proc_terminate( $a[0], 9 );
			finish( $a );
			$out = array_map( 'finish', array_map( static fn() => spawn( array( 'role' => 'work', 'id' => $id ) ), range( 1, 3 ) ) );
			check( ! array_filter( array_column( $out, 'worked' ) ), 'nobody takes it before its time is over', $out );
			$row = drive( $id );
			check( 'waiting' === $row['state'] && 1 === count( lines( "paid $id" ) ), 'nobody pays twice without a person', array( $row['state'], lines( "paid $id" ) ) );
			clean( $id );
		}
	},
	'5. PHP dies between the last question and waiting, and a person answers then' => static function () {
		for ( $n = 0; $n < 24; $n++ ) {
			$id = start( array( 'do' => 'question' ) );
			$a  = finish( spawn( array( 'role' => 'work', 'id' => $id, 'die_before' => true ) ) );
			check( null === $a && 'running' === row( $id )['state'], 'The test itself: it died', row( $id )['state'] );
			let_lease_end( $id );
			$at     = microtime( true ) + 1.5;
			$answer = 0 === $n % 2;
			$b      = spawn( array( 'role' => 'work', 'id' => $id, 'at' => $at, 'pause_before' => 0 === $n % 3 ? 0 : 30 ) );
			$person = finish( spawn( array( 'role' => 'answer', 'id' => $id, 'at' => $at + $n * 0.003 - 0.01, 'answer' => $answer ) ) );
			finish( $b );
			$row = drive( $id );
			check( true === $person['answer'] && 'completed' === $row['state'] && ( $answer ? 'yes' : 'no' ) === value( $row ), 'the answer counts, and it goes on', array( $n, $person, $row['state'], value( $row ), answers( $id ) ) );
			clean( $id );
		}
	},
	'6. A worker dies at any moment, and a person answers at any moment' => static function () {
		for ( $n = 0; $n < 24; $n++ ) {
			$id     = start( array( 'do' => 'question' ) );
			$answer = 0 === $n % 2;
			$at     = microtime( true ) + 1.5;
			$a      = spawn( array( 'role' => 'work', 'id' => $id, 'at' => $at, 'pause_before' => 5 ) );
			$person = spawn( array( 'role' => 'answer', 'id' => $id, 'at' => $at, 'answer' => $answer, 'wait' => wp_rand( 0, 30000 ) ) );
			wait_until( $at + 0.004 + $n * 0.0025 );
			proc_terminate( $a[0], 9 );
			finish( $a );
			$row    = drive( $id, 2 );
			$person = finish( $person );
			$row    = drive( $id );
			if ( true !== $person['answer'] ) {
				// It died before it asked, and the person gave up. They come again.
				$person = finish( spawn( array( 'role' => 'answer', 'id' => $id, 'answer' => $answer ) ) );
				$row    = drive( $id );
			}
			check( 'completed' === $row['state'] && ( $answer ? 'yes' : 'no' ) === value( $row ), 'the answer counts, and it goes on', array( $n, $person, $row['state'], value( $row ), answers( $id ) ) );
			clean( $id );
		}
	},
	'7. Many questions and answers without a death'            => static function () {
		$count    = 150;
		$children = array( spawn( array( 'role' => 'many-questions', 'count' => $count ) ), spawn( array( 'role' => 'many-answers', 'count' => $count, 'seconds' => 150 ) ) );
		array_map( 'finish', $children );
		$over = array();
		foreach ( lines( 'over ' ) as $line ) {
			list( , $id, $state, $result ) = explode( ' ', $line, 4 );
			$over[ $id ]                   = "$state $result";
		}
		$answered = 0;
		foreach ( lines( 'answered ' ) as $line ) {
			list( , $id, $said ) = explode( ' ', $line, 3 );
			++$answered;
			check( ( $over[ $id ] ?? '' ) === "completed $said", 'each answer counts', array( $said, $over[ $id ] ?? null ) );
		}
		check( $count === $answered, 'The test itself: all were answered', $answered );
	},
	'8. Two people answer at the same moment'                  => static function () {
		for ( $n = 0; $n < 10; $n++ ) {
			$id = start( array( 'do' => 'question' ) );
			finish( spawn( array( 'role' => 'work', 'id' => $id ) ) );
			$at   = microtime( true ) + 1.5;
			$both = array( spawn( array( 'role' => 'answer', 'id' => $id, 'at' => $at, 'answer' => true ) ), spawn( array( 'role' => 'answer', 'id' => $id, 'at' => $at, 'answer' => false ) ) );
			array_map( 'finish', $both );
			$row = drive( $id );
			check( 'completed' === $row['state'] && ( answers( $id )[0]['answer'] ? 'yes' : 'no' ) === value( $row ), 'the first one counts', array( answers( $id ), value( $row ) ) );
			clean( $id );
		}
	},
	'9. A worker dies again and again'                         => static function () {
		for ( $n = 0; $n < 5; $n++ ) {
			$id = start( array( 'do' => 'steps' ) );
			for ( $death = 0; $death < 8; $death++ ) {
				let_lease_end( $id );
				$at = microtime( true ) + 1.2;
				$a  = spawn( array( 'role' => 'work', 'id' => $id, 'at' => $at ) );
				wait_until( $at + wp_rand( 5, 120 ) / 1000 );
				proc_terminate( $a[0], 9 );
				finish( $a );
			}
			$row     = drive( $id );
			$results = array();
			foreach ( WP_Run_Store::get_events( $id, 0, PHP_INT_MAX, array( 'step' ) ) as $event ) {
				isset( $event['data']['result'] ) && $results[] = $event['data']['name'];
			}
			check( 'completed' === $row['state'] && 'done' === value( $row ), 'it gets done', array( $row['state'], value( $row ) ) );
			check( 10 === count( $results ) && 10 === count( array_unique( $results ) ), 'each step has one result', $results );
			$done = count( lines( "do $id" ) );
			check( $done >= 10 && $done <= 18, 'a step only runs again after a death in it', $done );
			check( (int) $row['worked'] >= 0, 'the time is not negative', $row['worked'] );
			clean( $id );
		}
	},
	'10. Eight visits at the same moment'                      => static function () {
		for ( $n = 0; $n < 6; $n++ ) {
			$id      = start( array( 'do' => 'hold', 'ms' => 1 ) );
			$at      = microtime( true ) + 2.5;
			$tickets = array_values( array_filter( array_column( array_map( 'finish', array_map( static fn() => spawn( array( 'role' => 'ticket', 'id' => $id, 'at' => $at ) ), range( 1, 8 ) ) ), 'ticket' ) ) );
			check( 1 === count( $tickets ), 'one ticket', count( $tickets ) );
			$at   = microtime( true ) + 2.5;
			$used = array_filter( array_column( array_map( 'finish', array_map( static fn() => spawn( array( 'role' => 'use', 'id' => $id, 'at' => $at, 'ticket' => $tickets[0] ?? '' ) ), range( 1, 8 ) ) ), 'used' ) );
			check( 1 === count( $used ), 'used once', count( $used ) );
			clean( $id );
		}
	},
	'11. Several processes write into the same log'            => static function () {
		$pause = (int) getenv( 'CRASH_TEST_PAUSE' );
		$names = array_slice( array( 'a', 'b', 'c', 'd', 'e', 'f' ), 0, (int) ( getenv( 'CRASH_TEST_WRITERS' ) ? getenv( 'CRASH_TEST_WRITERS' ) : 6 ) );
		$id    = start( array( 'do' => 'hold', 'ms' => 1 ) );
		$at    = microtime( true ) + 2.5;

		$children = array_map( static fn( $name ) => spawn( array( 'role' => 'append', 'id' => $id, 'at' => $at, 'count' => 100, 'pause' => $pause, 'name' => $name ) ), $names );
		$errors   = array_merge( ...array_map( static fn( $child ) => finish( $child )['errors'] ?? array(), $children ) );
		$events   = WP_Run_Store::get_events( $id, 0, PHP_INT_MAX, array( 'progress', 'said', 'answer', 'change' ) );
		$total    = 100 * count( $names );
		$progress = array_filter( $errors, static fn( string $error ): bool => str_starts_with( $error, 'progress: ' ) );
		// Nobody misses one line about how far it is.
		check( count( $progress ) <= $total / 100, 'at most one of a hundred lines about the progress is lost', count( $progress ) );
		check( count( $progress ) === count( $errors ), 'no answer, no word of the person and no change is lost', array_count_values( array_diff( $errors, $progress ) ) );
		check( $total === count( $events ) + count( $errors ) && count( $events ) === count( array_unique( array_column( $events, 'seq' ) ) ), 'whoever wrote knows what is missing, and no two have the same number', count( $events ) );
		$progress && print( '  Lost lines about the progress: ' . count( $progress ) . "\n" );
		clean( $id );
	},
	'12. A person cancels while a worker works'                => static function () {
		for ( $n = 0; $n < 8; $n++ ) {
			$id = start( array( 'do' => 'steps' ) );
			$at = microtime( true ) + 2;
			$a  = spawn( array( 'role' => 'work', 'id' => $id, 'at' => $at ) );
			$b  = spawn( array( 'role' => 'cancel', 'id' => $id, 'at' => $at + 0.01 + $n * 0.015 ) );
			finish( $b );
			finish( $a );
			$types = array_column( WP_Run_Store::get_events( $id, 0, PHP_INT_MAX ), 'type' );
			check( 'canceled' === row( $id )['state'] && 'canceled' === end( $types ), 'nothing is written after that', array( row( $id )['state'], array_slice( $types, -3 ) ) );
			clean( $id );
		}
	},
	'13. The worker dies right after it set the run to waiting, and the answer came right before' => static function () {
		$id = start( array( 'do' => 'question' ) );
		finish( spawn( array( 'role' => 'work', 'id' => $id, 'die_before' => true ) ) );
		let_lease_end( $id );
		$at     = microtime( true ) + 1.5;
		$b      = spawn( array( 'role' => 'work', 'id' => $id, 'at' => $at, 'pause_before' => 1500, 'die_after' => "state = 'waiting'" ) );
		$person = finish( spawn( array( 'role' => 'answer', 'id' => $id, 'at' => $at + 0.7, 'answer' => true ) ) );
		check( null === finish( $b ) && true === $person['answer'], 'The test itself: it died, and the answer is there', $person );
		check_repair( $id );
	},
	'14. PHP dies right after it stored the answer, before it wakes the run up' => static function () {
		$id = start( array( 'do' => 'question' ) );
		drive( $id );
		$person = finish( spawn( array( 'role' => 'answer', 'id' => $id, 'answer' => true, 'die_after' => "'answer'" ) ) );
		check( null === $person && 1 === count( answers( $id ) ), 'The test itself: it died, and the answer is there', $person );
		check_repair( $id );
	},
	'15. Two tabs say something while the turns of a conversation end' => static function () {
		log_in();
		$said = wp_say_in_conversation( 'start', array( 'type' => CRASH_TEST_TYPE . '-talk' ) );
		$id   = $said['run']->id;
		$at   = microtime( true ) + 2;
		$all  = array( spawn( array( 'role' => 'talk', 'at' => $at, 'seconds' => 8 ) ), spawn( array( 'role' => 'talk', 'at' => $at, 'seconds' => 8 ) ) );
		foreach ( array( 'a', 'b' ) as $name ) {
			$all[] = spawn( array( 'role' => 'say', 'at' => $at, 'id' => $id, 'name' => $name, 'count' => 150, 'cookie' => $_COOKIE[ LOGGED_IN_COOKIE ] ) );
		}
		array_map( 'finish', $all );
		$heard = array_count_values( lines( "heard $id" ) );
		check( array() === lines( "refused $id" ), 'nothing is refused', array_count_values( lines( "refused $id" ) ) );
		check( 301 === count( $heard ) && 1 === max( $heard ), 'everything is heard once', array( count( $heard ), max( $heard ) ) );
		check( lines( "new $id" ) && lines( "added $id" ), 'The test itself: both ways happened', array( count( lines( "new $id" ) ), count( lines( "added $id" ) ) ) );
		WP_Conversation::delete( $id );
	},
	'16. A turn begins to wait, and a person answers and says something' => static function () {
		log_in();
		$count  = 150;
		$cookie = $_COOKIE[ LOGGED_IN_COOKIE ];
		array_map( 'finish', array( spawn( array( 'role' => 'many-waits', 'count' => $count, 'cookie' => $cookie ) ), spawn( array( 'role' => 'many-words', 'count' => $count, 'cookie' => $cookie, 'seconds' => 60 ) ) ) );
		check( array() === lines( 'problem ' ), 'everything arrives', lines( 'problem ' ) );
		$states = array_count_values( array_map( static fn( string $line ): string => substr( $line, 43 ), lines( 'ended ' ) ) );
		check( array( 'completed' => $count ) === $states, 'none waits for good', $states );
		foreach ( lines( 'patience ' ) as $line ) {
			WP_Conversation::delete( substr( $line, 9 ) );
		}
	},
	'17. Six assistants change posts at the same time, and each change can go back' => static function () {
		$parts = array();
		for ( $n = 0; $n < 6; $n++ ) {
			$posts = array();
			for ( $i = 0; $i < 25; $i++ ) {
				$posts[] = wp_insert_post( array( 'post_title' => 'Old', 'post_content' => 'x', 'post_status' => 'draft' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line.
			}
			$parts[ wp_generate_uuid4() ] = $posts;
		}
		$at  = microtime( true ) + 2.5;
		$all = array();
		foreach ( $parts as $name => $posts ) {
			$all[] = spawn( array( 'role' => 'undoable', 'at' => $at, 'name' => $name, 'posts' => $posts ) );
		}
		$errors = array_merge( ...array_map( static fn( $child ) => finish( $child )['errors'] ?? array(), $all ) );
		wp_cache_flush();
		$titles = static fn( string $title ): int => count( array_filter( array_merge( ...array_values( $parts ) ), static fn( int $id ): bool => get_post( $id )->post_title === $title ) );
		$new    = $titles( 'New' );
		check( 150 === $new + count( $errors ), 'whatever did not happen was an error', array( $new, array_count_values( $errors ) ) );
		foreach ( array_keys( $parts ) as $name ) {
			wp_undo_change( $name );
		}
		wp_cache_flush();
		check( 0 === $titles( 'New' ), 'each change goes back', $titles( 'New' ) );
		array_map( static fn( int $id ) => wp_delete_post( $id, true ), array_merge( ...array_values( $parts ) ) );
	},
);

$only = getenv( 'CRASH_TEST_ONLY' );
foreach ( $scenarios as $name => $scenario ) {
	if ( $only && ! in_array( (string) (int) $name, explode( ',', $only ), true ) ) {
		continue;
	}
	$before = $failed;
	$start  = microtime( true );
	echo "$name\n";
	try {
		$scenario();
	} catch ( Throwable $error ) {
		++$failed;
		echo '  FAILED: ' . $error->getMessage() . ' in line ' . $error->getLine() . "\n";
	}
	printf( "  %s, %.0f seconds\n", $before === $failed ? 'ok' : ( $failed - $before ) . ' problems', microtime( true ) - $start );
}
if ( $noise ) {
	echo "What the processes said about errors:\n" . implode( "\n", array_slice( array_unique( $noise ), 0, 10 ) ) . "\n";
}
unlink( $log );
exit( $failed ? 1 : 0 );
