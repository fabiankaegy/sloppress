<?php
/**
 * Plugin Name: A request
 * Description: Changes a post, asks for a fact, and then asks before it publishes. Only for tests.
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
	}
);
