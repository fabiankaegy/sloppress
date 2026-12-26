<?php

require_once __DIR__ . '/mcpTestCase.php';

/**
 * The rules of a site for apps, together with the questions of the MCP server.
 *
 * @group mcp
 * @group abilities-api
 */
class Tests_MCP_WpMcpAbilityRules extends WP_MCP_TestCase {

	public function set_up() {
		parent::set_up();
		$this->log_in( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$this->capabilities = array( 'elicitation' => array() );
		list( , $item )     = WP_Application_Passwords::create_new_application_password( get_current_user_id(), array( 'name' => 'Notebook' ) );

		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no_requests' ) );
	}

	public function tear_down() {
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		parent::tear_down();
	}

	/**
	 * There is nothing to agree to: a person decides about a proposal later, and nobody can agree to what is off.
	 *
	 * @testWith ["review"]
	 *           ["off"]
	 *
	 * @param string $choice The rule for new users.
	 */
	public function test_nobody_is_asked_when_a_rule_says_no( $choice ) {
		wp_update_ability_access_settings( 'everyone', '', array( 'abilities' => array( 'core/user-create' => $choice ) ) );
		$input  = array(
			'name'      => 'core-user-create',
			'arguments' => array(
				'data' => array(
					'username' => 'mara',
					'email'    => 'mara@example.com',
				),
			),
		);
		$answer = $this->send( 'tools/call', array( 'name' => 'run-tool', 'arguments' => $input ) )->get_data(); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertTrue( isset( $answer['error'] ) || ! empty( $answer['result']['isError'] ), wp_json_encode( $answer ) );
		$this->assertSame( array(), WP_Run_Store::find_requests( get_current_user_id() ) );
		$this->assertFalse( username_exists( 'mara' ) );
	}

	/**
	 * It has another name, and asks in its own way. The rule is about what visitors see.
	 */
	public function test_a_rule_against_publishing_counts_for_many_posts() {
		wp_update_ability_access_settings( 'everyone', '', array( 'abilities' => array( 'core/content-update-many' => 'off' ) ) );
		$post  = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$input = array(
			'where' => array(
				'type' => 'post',
				'ids'  => array( $post ),
			),
			'data'  => array( 'status' => 'publish' ),
		);
		$data  = $this->send( 'tools/call', array( 'name' => 'core-content-update-many', 'arguments' => $input ) )->get_data(); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertArrayNotHasKey( 'inputRequests', $data['result'] ?? array() );
		$this->assertSame( 'draft', get_post_status( $post ) );
	}

	/**
	 * One question, although both the ability and the rules ask.
	 */
	public function test_many_posts_need_one_yes() {
		$post  = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$input = array(
			'where' => array(
				'type' => 'post',
				'ids'  => array( $post ),
			),
			'data'  => array( 'status' => 'publish' ),
		);
		$asked = $this->call( 'core-content-update-many', $input );
		$this->assertSame( 'input_required', $asked['resultType'] );
		$this->assertCount( 1, $asked['inputRequests'] );
		$answer = array(
			'requestState'   => $asked['requestState'],
			'inputResponses' => array( array_key_first( $asked['inputRequests'] ) => array( 'action' => 'accept' ) ),
		);
		$result = $this->call( 'core-content-update-many', $input, $answer );
		$this->assertSame( 'complete', $result['resultType'], wp_json_encode( $result ) );
		$this->assertSame( 'publish', get_post_status( $post ) );
	}
}
