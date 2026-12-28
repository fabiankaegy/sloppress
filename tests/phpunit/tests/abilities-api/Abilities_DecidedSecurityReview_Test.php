<?php

/**
 * Tests from the security review of a decision about a question. Each one asserts the safe behavior.
 *
 * @group abilities-api
 */
class Abilities_DecidedSecurityReview_Test extends WP_UnitTestCase {

	private $sent = array();

	public function set_up() {
		parent::set_up();
		wp_get_abilities();
		foreach ( array( 'wp_abilities_api_categories_init', 'wp_abilities_api_init' ) as $action ) {
			$GLOBALS['wp_current_filter'][] = $action;
			if ( 'wp_abilities_api_categories_init' === $action ) {
				wp_register_ability_category(
					'review',
					array(
						'label'       => 'x',
						'description' => 'x',
					)
				);
			} else {
				wp_register_ability(
					'review/send',
					array(
						'label'               => 'Send',
						'description'         => 'x',
						'category'            => 'review',
						'input_schema'        => array(
							'type'       => 'object',
							'properties' => array( 'text' => array( 'type' => 'string' ) ),
						),
						'permission_callback' => '__return_true',
						'needs_person'        => true,
						'execute_callback'    => function ( $input ) {
							if ( ! wp_get_ability( 'review/send' )->is_decided( $input ) ) {
								return wp_ask_person(
									array(
										'key'     => 'own',
										'message' => 'Send?',
									)
								);
							}
							$this->sent[] = $input['text'];
							return 'sent';
						},
						'meta'                => array( 'annotations' => array( 'readonly' => false ) ),
					)
				);
			}
			array_pop( $GLOBALS['wp_current_filter'] );
		}
	}

	public function tear_down() {
		wp_unregister_ability( 'review/send' );
		wp_unregister_ability_category( 'review' );
		parent::tear_down();
	}

	/** T1: the yes is for one input. Something that runs the ability again meanwhile, with another one, still has to ask. */
	public function test_t1_the_yes_is_only_for_this_input() {
		$ability = wp_get_ability( 'review/send' );
		$done    = false;
		add_action(
			'wp_before_execute_ability',
			static function () use ( &$done, $ability ) {
				if ( ! $done ) {
					$done = true;
					$ability->execute( array( 'text' => 'Nobody saw this' ) );
				}
			}
		);
		$ability->execute_decided( array( 'text' => 'The person saw this' ) );
		$this->assertSame( array( 'The person saw this' ), $this->sent );
	}

	/** Holds: it is over after an error. */
	public function test_it_is_over_after_an_error() {
		$ability = wp_get_ability( 'review/send' );
		add_action( 'wp_before_execute_ability', static fn() => throw new Exception( 'x' ) );
		try {
			$ability->execute_decided( array( 'text' => 'x' ) );
		} catch ( Exception $e ) {
			unset( $e );
		}
		$this->assertFalse( $ability->is_decided( array( 'text' => 'x' ) ) );
	}
}
