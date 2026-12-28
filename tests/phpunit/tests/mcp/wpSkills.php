<?php

require_once __DIR__ . '/mcpTestCase.php';

/**
 * Skills, and how apps get them.
 *
 * @group mcp
 * @covers WP_Skills_Registry
 * @covers WP_MCP_Skills
 * @covers WP_Site_Content_Skill
 */
class Tests_MCP_Skills extends WP_MCP_TestCase {

	public function set_up() {
		parent::set_up();
		$this->log_in( 'editor' );
	}

	public function test_an_app_with_skills_gets_them_as_the_protocol_says() {
		$this->capabilities = array( 'extensions' => array( self::SKILLS => (object) array() ) );
		$skills             = $this->get_result( 'skills/list' )['skills'];
		$this->assertNotEmpty( $skills );
		$this->assertNotContains( 'read-skill', $this->get_tool_names() );
	}

	public function test_other_apps_get_a_tool_with_the_same_text() {
		$this->assertContains( 'read-skill', $this->get_tool_names() );
		$text = $this->call( 'read-skill', array( 'name' => 'site/site-content' ) )['content'][0]['text'];
		$this->assertSame( wp_get_skill_file( 'site/site-content', 'SKILL.md' ), $text );
	}

	/**
	 * @dataProvider data_wrong_files
	 */
	public function test_no_other_files_can_be_read( $file ) {
		$this->assertNull( wp_get_skill_file( 'site/site-content', $file ) );
	}

	public function data_wrong_files() {
		return array( array( '../wp-config.php' ), array( '/etc/hosts' ), array( 'references/../../SKILL.md' ), array( '' ) );
	}
}
