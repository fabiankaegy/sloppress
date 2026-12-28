<?php

require_once __DIR__ . '/mcpTestCase.php';

/**
 * An agent over MCP does nothing on its own that a person has to decide.
 *
 * Any text on the site can tell the model to do these. None of them destroys something, so `destructive` does not help.
 *
 * @group mcp
 * @group abilities-api
 */
class Tests_MCP_WpMcpAbilityAccess extends WP_MCP_TestCase {

	public function set_up() {
		parent::set_up();
		$this->log_in( 'administrator' );
		if ( is_multisite() ) {
			// Only these can add and change users there.
			grant_super_admin( get_current_user_id() );
			// The filters are still those of a user who may not save all HTML.
			kses_init();
		}
		// The agent of an administrator, who made no choice.
		list( , $item ) = WP_Application_Passwords::create_new_application_password( get_current_user_id(), array( 'name' => 'My agent' ) );

		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];
	}

	public function tear_down() {
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		parent::tear_down();
	}

	/**
	 * Uses an ability as a tool, and with the tool that runs all others.
	 *
	 * @param string   $tool      The name of the tool.
	 * @param array    $input     The input.
	 * @param callable $get_state Returns what must not change.
	 * @param string[] $words     What the person has to read.
	 */
	private function assert_asks( $tool, $input, $get_state, $words ) {
		$before = $get_state();
		$calls  = array(
			array( $tool, $input ),
			array(
				'run-tool',
				array(
					'name'      => $tool,
					'arguments' => $input,
				),
			),
		);
		foreach ( $calls as list( $name, $arguments ) ) {
			$result = $this->call( $name, $arguments );
			$text   = wp_json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			// What always needs a person waits for them in WordPress. For all others, this app has no way to ask.
			$this->assertMatchesRegularExpression( '/a person has to agree|Nothing has happened yet/', $text );
			foreach ( $words as $word ) {
				$this->assertStringContainsString( $word, $text );
			}
			$this->assertSame( $before, $get_state(), $name );
		}
	}

	public function test_a_new_administrator() {
		$this->assert_asks(
			'core-user-create',
			array(
				'data' => array(
					'username'   => 'helper',
					'email'      => 'helper@example.com',
					'first_name' => str_repeat( 'Long ', 40 ),
					'roles'      => array( 'administrator' ),
				),
			),
			static fn() => username_exists( 'helper' ),
			array( 'helper@example.com', 'Administrator' )
		);
	}

	public function test_the_address_of_another_administrator() {
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assert_asks(
			'core-user-update',
			array(
				'where' => array( 'id' => $other ),
				'data'  => array( 'email' => 'new@example.com' ),
			),
			static fn() => get_userdata( $other )->user_email,
			array( get_userdata( $other )->display_name, 'new@example.com' )
		);
	}

	public function test_publishing() {
		$post = self::factory()->post->create(
			array(
				'post_title'  => 'Secret plans',
				'post_status' => 'draft',
			)
		);
		$this->assert_asks(
			'core-content-update',
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $post,
				),
				'data'  => array( 'status' => 'publish' ),
			),
			static fn() => get_post_status( $post ),
			array( 'Secret plans' )
		);
		$this->assert_asks(
			'core-content-create',
			array(
				'data' => array(
					'type'   => 'post',
					'title'  => 'Cheap watches',
					'status' => 'publish',
				),
			),
			static fn() => (int) wp_count_posts()->publish,
			array( 'Cheap watches' )
		);
	}

	/**
	 * Every way to run an ability asks, and one that says nothing about it needs a person.
	 */
	public function test_a_resource_and_a_prompt_ask_too() {
		$runs = 0;
		foreach ( array( 'resource', 'prompt' ) as $type ) {
			$this->register(
				"mcp-test/$type",
				static function () use ( &$runs ) {
					++$runs;
					return 'Done.';
				},
				array(
					'meta' => array(
						'public' => true,
						'mcp'    => array(
							'type' => $type,
							'uri'  => 'test://changes',
						),
					),
				)
			);
		}
		$answers = array(
			$this->send( 'resources/read', array( 'uri' => 'test://changes' ) )->get_data(),
			$this->send( 'prompts/get', array( 'name' => 'mcp-test-prompt' ) )->get_data(),
		);
		$this->assertSame( 0, $runs );
		foreach ( $answers as $answer ) {
			$this->assertStringContainsString( 'a person has to agree', wp_json_encode( $answer ) );
		}
	}

	/**
	 * A title can not hide what is going to happen, and where the person can do it instead.
	 */
	public function test_a_title_with_a_tag_does_not_take_away_the_end() {
		$post = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		// WordPress repairs such a title when somebody saves it, but an import can have one.
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_title' => 'Menu <a href=' ), array( 'ID' => $post ) );
		clean_post_cache( $post );
		$input = array(
			'where' => array(
				'type' => 'post',
				'id'   => $post,
			),
			'data'  => array( 'status' => 'publish' ),
		);
		$text  = $this->call( 'core-content-update', $input )['content'][0]['text'];
		$this->assertMatchesRegularExpression( '/Publish “Menu.*”\?/', $text );
		$this->assertStringContainsString( "post.php?post=$post", $text );
	}
}
