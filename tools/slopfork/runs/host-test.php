<?php
/**
 * Plugin Name: Runs: test of a host
 * Description: Work that shows whether long work gets lost on this host. Only for a test site. See host-test.mjs next to this file.
 *
 * It needs no AI provider. The text comes from the clock: piece 5 is there five intervals after the start, whether
 * somebody asks for it or not, like the job of a provider that goes on in the background.
 */

add_action(
	'init',
	static function () {
		wp_register_run_type(
			'host-test/work',
			array(
				'label'               => 'Host test',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'show_in_rest'        => true,
				'callback'            => 'host_test_work',
			)
		);
	}
);

function host_test_work( WP_Run $run ) {
	$input = $run->input;
	$start = $run->step( 'start', static fn() => microtime( true ), array( 'repeat' => true ) );

	foreach ( range( 1, $input['steps'] ) as $i ) {
		// Something that must not happen twice. Each time adds a row.
		$run->step( "once-$i", static function () use ( $run, $i ) {
				add_user_meta( $run->user_id, 'host_test_' . $run->id, $i );
				// PHP can also die between what happens and what the log says about it.
				usleep( 300000 );
			} );

		$run->step(
			"text-$i",
			static function () use ( $run, $input, $start, $i ) {
				$to = (int) round( $input['pieces'] * $i / $input['steps'] );
				$at = $run->get_last_event( 'text' )['data']['cursor'] ?? 0;
				while ( $at < $to ) {
					if ( ! $run->has_time() ) {
						$run->pause();
					}
					$ready = min( $to, (int) ( ( microtime( true ) - $start ) * 1000 / $input['interval'] ) );
					$text  = '';
					while ( $at < $ready ) {
						++$at;
						$text .= sprintf( '[%d|%d] ', $at, 1000 * $start + $at * $input['interval'] );
					}
					if ( '' !== $text ) {
						$run->append(
							'text',
							array(
								'text'   => $text,
								'cursor' => $at,
							)
						);
					}
					usleep( 200000 );
				}
			},
			array( 'repeat' => 20 )
		);
	}
	$run->step( 'clean-up', static fn() => true, array( 'repeat' => true ) );

	return array( 'once' => array_map( 'intval', get_user_meta( $run->user_id, 'host_test_' . $run->id ) ) );
}

add_action(
	'wp_run_ended',
	static function ( WP_Run $run ) {
		delete_user_meta( $run->user_id, 'host_test_' . $run->id );
	}
);
