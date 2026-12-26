<?php
/**
 * Plugin Name: A request
 * Description: Changes a post, asks for a fact, and then asks before it publishes. Another one has a limit for its time. Only for tests.
 */

add_action(
	'init',
	static function () {
		// The file of the test before can still be there.
		if ( WP_Run_Types_Registry::get_instance()->get( 'test/request' ) ) {
			return;
		}
		wp_register_run_type(
			'test/request',
			array(
				'label'               => 'Request',
				'show_in_rest'        => true,
				'is_request'          => true,
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'callback'            => static function ( WP_Run $run ) {
					$id = $run->input['post'];
					$run->step(
						'change',
						static function () use ( $id ) {
							$ability = wp_get_ability( 'core/content-update' );
							$ability->execute(
								array(
									'where' => array(
										'type' => 'post',
										'id'   => $id,
									),
									'data'  => array( 'title' => 'New opening hours' ),
								)
							);
						}
					);
					$hours = $run->ask(
						'hours',
						array(
							'message'  => 'When do you open on Sunday?',
							'button'   => 'Answer',
							'fields'   => array(
								'answer' => array(
									'type'     => 'string',
									'examples' => array( 'At 10', 'We are closed' ),
								),
							),
							'required' => array( 'answer' ),
						)
					);
					$run->ask(
						'publish',
						array(
							'message' => 'Publish “New opening hours”?',
							'button'  => 'Publish',
							'asker'   => 'The app “Notebook” asks:',
							'parts'   => array(
								'heading' => 'Publish “New opening hours”?',
								'changes' => array(
									array(
										'label' => 'Title',
										'from'  => 'Old opening hours',
										'to'    => 'New opening hours',
									),
								),
								'notes'   => 'Visitors see it right away.',
							),
							'object'  => array(
								'type' => 'post',
								'id'   => $id,
							),
						)
					);
					return array( 'text' => 'Sunday: ' . ( $hours['content']['answer'] ?? 'unknown' ) );
				},
			)
		);
		wp_register_run_type(
			'test/time',
			array(
				'label'               => 'Request with a limit',
				'show_in_rest'        => true,
				'is_request'          => true,
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'callback'            => static function ( WP_Run $run ) {
					$question = array(
						'schema' => array( 'type' => 'boolean' ),
						'button' => 'Go on for 1 hour more',
					);
					for ( $i = 1; $i <= 12; $i++ ) {
						$run->step( "work-$i", static fn() => usleep( 500000 ), array( 'repeat' => true ) );
						if ( $run->ask_early( 'time', array( 'message' => 'Its time is over soon. Can it go on?' ) + $question ) ) {
							return array( 'text' => 'All pages are new.' );
						}
					}
					return $run->ask(
						'time',
						array(
							'message' => 'The time is over. Can it go on?',
							'missing' => 'The pages 4 and 5.',
						) + $question
					) ? array( 'text' => 'All pages are new.' ) : new WP_Error( 'agent_stopped', 'The time was over.', array( 'missing' => 'The pages 4 and 5.' ) );
				},
			)
		);
	}
);
