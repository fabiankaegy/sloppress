<?php

declare( strict_types=1 );

/**
 * Tests for who counts as an app in the REST API.
 *
 * It is a class of its own, because a separate process installs WordPress again, and the users of a class are gone then.
 *
 * @covers ::wp_get_ability_callers
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpGetAbilityCallers extends WP_UnitTestCase {

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_an_unknown_login_in_the_rest_api_is_an_app(): void {
		define( 'REST_REQUEST', true );
		$GLOBALS['wp_rest_auth_cookie'] = 'malformed';
		$this->assertSame( array( array( 'type' => 'app' ) ), wp_get_ability_callers() );
		$GLOBALS['wp_rest_auth_cookie'] = true;
		$this->assertSame( array(), wp_get_ability_callers(), 'Somebody who clicks in the admin.' );
		add_filter( 'wp_ability_request_caller', '__return_null' );
		$GLOBALS['wp_rest_auth_cookie'] = null;
		$this->assertCount( 1, wp_get_ability_callers(), 'A filter can not make an app a person.' );
	}
}
