<?php

/**
 * Tests where the addresses of the Site Editor lead.
 *
 * @group admin
 */
class Tests_Admin_WpAdminAppSiteEditor extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		switch_theme( 'block-theme' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		unregister_block_pattern( 'acme/hero' );
		unset( $GLOBALS['submenu'] );
		parent::tear_down();
	}

	/**
	 * @covers ::wp_get_site_editor_replacement
	 * @dataProvider data_screens
	 *
	 * @param string $old      The arguments of the old address.
	 * @param string $expected The new address.
	 */
	public function test_an_address_leads_to_the_same_part( $old, $expected ) {
		$this->assertSame( $expected, $this->replace( $old ) );
	}

	/**
	 * A row for each one in `tools/slopfork/site-screens.md`, in the three forms that addresses had.
	 */
	public function data_screens() {
		$templates = 'themes.php?page=templates';
		$parts     = 'themes.php?page=templates&type=wp_template_part';
		$patterns  = 'themes.php?page=patterns';
		$styles    = 'themes.php?page=styles';
		return array(
			'nothing'                     => array( '', $templates ),
			'home'                        => array( 'p=/', $templates ),
			'home, in the editor'         => array( 'p=/&canvas=edit', $templates ),
			'something unknown'           => array( 'p=/what/is/this', $templates ),
			'home, with the styles open'  => array( 'styles=open', $styles ),
			'styles'                      => array( 'p=/styles', $styles ),
			'styles, old'                 => array( 'path=/wp_global_styles&canvas=edit', $styles ),
			'a section of the styles'     => array( 'p=%2Fstyles&section=%2Fblocks%2Fcore%252Fbutton', "$styles&section=%2Fblocks%2Fcore%252Fbutton" ),
			'the Style Book'              => array( 'p=/stylebook', "$styles&preview=stylebook" ),
			'the Style Book, as a view'   => array( 'p=/styles&preview=stylebook', "$styles&preview=stylebook" ),
			'templates'                   => array( 'p=/template', $templates ),
			'templates, older'            => array( 'postType=wp_template', $templates ),
			'templates, oldest'           => array( 'path=/wp_template', $templates ),
			'templates of an author'      => array( 'p=/template&activeView=Acme%20Shop', "$templates&author=Acme%20Shop" ),
			'template parts'              => array( 'p=/pattern&postType=wp_template_part&categoryId=all-parts', $parts ),
			'template parts of an area'   => array( 'p=/pattern&postType=wp_template_part&categoryId=header', "$parts&area=header" ),
			'template parts, older'       => array( 'postType=wp_template_part', $parts ),
			'template parts, oldest'      => array( 'path=/wp_template_part/all', $parts ),
			'patterns'                    => array( 'p=/pattern', $patterns ),
			'patterns, older'             => array( 'postType=wp_block', $patterns ),
			'patterns, oldest'            => array( 'path=/patterns', $patterns ),
			'patterns of a category'      => array( 'p=/pattern&postType=wp_block&categoryId=about', "$patterns&category=about" ),
			'patterns of a group'         => array( 'p=/pattern&categoryId=my-patterns', "$patterns&group=my-patterns" ),
			'all patterns, with a search' => array( 'p=/pattern&categoryId=all-patterns&search=big%20hero&pageNumber=2', "$patterns&s=big%20hero&paged=2" ),
			'navigation'                  => array( 'p=/navigation', 'themes.php?page=navigation' ),
			'navigation, older'           => array( 'postType=wp_navigation', 'themes.php?page=navigation' ),
			'navigation, oldest'          => array( 'path=/navigation', 'themes.php?page=navigation' ),
			'pages'                       => array( 'p=/page', 'edit.php?post_type=page' ),
			'pages, older'                => array( 'postType=page&layout=list', 'edit.php?post_type=page' ),
			'drafts of pages'             => array( 'p=/page&activeView=drafts', 'edit.php?post_type=page&post_status=draft' ),
			'identity'                    => array( 'p=/identity', 'options-general.php' ),
			'a theme that is not active'  => array( 'wp_theme_preview=acme&return=themes.php', "$styles&wp_theme_preview=acme&return=themes.php" ),
			'templates of such a theme'   => array( 'p=/template&wp_theme_preview=acme', "$templates&wp_theme_preview=acme" ),
			'an argument of a plugin'     => array( 'p=/template&acme-tour=1&page=evil', "$templates&acme-tour=1" ),
		);
	}

	private function replace( $old ) {
		wp_parse_str( $old, $query );
		return wp_get_site_editor_replacement( $query );
	}

	/**
	 * @covers ::wp_get_site_editor_replacement
	 */
	public function test_templates_open_in_the_editor() {
		$editor = 'post.php?post_type=wp_template&template=block-theme%2F%2Findex&action=edit';
		$this->assertSame( $editor, $this->replace( 'p=/wp_template/block-theme//index&canvas=edit' ) );
		$this->assertSame( $editor, $this->replace( 'postType=wp_template&postId=block-theme//index&canvas=edit' ) );
		$this->assertSame( $editor . '&acme=1', $this->replace( 'postType=wp_template&postId=block-theme//index&acme=1' ) );
		$this->assertSame(
			'post.php?post_type=wp_template_part&template=block-theme%2F%2Fsmall-header&action=edit',
			$this->replace( 'p=/wp_template_part/block-theme//small-header' )
		);
		$this->assertSame( 'themes.php?page=templates', $this->replace( 'p=/wp_template/block-theme//gone' ), 'The list, when it does not exist.' );
		$this->assertSame( 'themes.php?page=templates&type=wp_template_part', $this->replace( 'p=/wp_template_part/block-theme//gone' ) );
	}

	/**
	 * @covers ::wp_get_site_editor_replacement
	 */
	public function test_posts_open_in_the_editor() {
		foreach ( array( 'page', 'wp_block' ) as $type ) {
			$id = self::factory()->post->create( array( 'post_type' => $type ) );
			$this->assertSame( "post.php?post=$id&action=edit", $this->replace( "p=/$type/$id&canvas=edit" ) );
			$this->assertSame( "post.php?post=$id&action=edit", $this->replace( "postType=$type&postId=$id" ) );
			wp_trash_post( $id );
			$this->assertStringNotContainsString( 'post.php', $this->replace( "p=/$type/$id" ) );
		}
		$id = self::factory()->post->create( array( 'post_type' => 'wp_navigation' ) );
		$this->assertSame( "themes.php?page=navigation&menu=$id", $this->replace( "p=/wp_navigation/$id" ) );
		$this->assertSame( "post.php?post=$id&action=edit", $this->replace( "p=/wp_navigation/$id&canvas=edit" ) );
		$this->assertStringNotContainsString( 'post.php', $this->replace( "p=/page/$id" ), 'It is not a page.' );
	}

	/**
	 * @covers ::wp_get_site_editor_replacement
	 */
	public function test_patterns_from_code_open_by_their_name() {
		register_block_pattern(
			'acme/hero',
			array(
				'title'   => 'Hero',
				'content' => '',
				'synced'  => true,
			)
		);
		$this->assertSame( 'post.php?post_type=wp_block&template=acme%2Fhero&action=edit', $this->replace( 'p=/wp_block/acme/hero&canvas=edit' ) );
		$this->assertSame( 'themes.php?page=patterns&pattern=acme%2Fgone', $this->replace( 'p=/wp_block/acme/gone' ) );
	}

	/**
	 * @covers ::wp_get_site_editor_replacement
	 */
	public function test_a_classic_theme_leads_to_what_it_has() {
		switch_theme( 'default' );
		remove_theme_support( 'editor-styles' );
		remove_theme_support( 'block-template-parts' );
		$this->assertSame( 'themes.php?page=patterns', $this->replace( '' ) );
		$this->assertSame( 'themes.php?page=patterns', $this->replace( 'p=/template' ) );
		$this->assertSame( 'themes.php?page=patterns', $this->replace( 'p=/styles' ) );
		$this->assertSame( 'themes.php?page=patterns', $this->replace( 'p=/pattern&postType=wp_template_part' ) );

		add_theme_support( 'editor-styles' );
		$this->assertSame( 'themes.php?page=styles', $this->replace( '' ) );
		remove_theme_support( 'editor-styles' );
	}

	/**
	 * @covers ::wp_get_site_editor_replacement
	 */
	public function test_identity_is_only_for_people_who_can_change_it() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$user->add_cap( 'edit_theme_options' );
		wp_set_current_user( $user->ID );
		$this->assertSame( 'themes.php?page=templates', $this->replace( 'p=/identity' ) );
	}

	/**
	 * @covers ::wp_get_site_editor_replacement
	 */
	public function test_never_leads_to_another_site() {
		foreach ( array( 'p=//example.org/x', 'path=//example.org', 'postType=//example.org&postId=1', 'p[]=x&postType[]=y', 'p=/styles&section=//example.org' ) as $old ) {
			$new = $this->replace( $old );
			$this->assertMatchesRegularExpression( '/^(themes|edit|post|options-general)\.php(\?|$)/', $new );
		}
	}

	/**
	 * @covers ::wp_admin_app_order_appearance_menu
	 */
	public function test_the_screens_are_after_the_themes() {
		$GLOBALS['submenu'] = array(
			'themes.php' => array_map(
				static fn( $file ) => array( $file, 'edit_theme_options', $file ),
				array( 'themes.php', 'font-library.php', 'navigation', 'styles', 'patterns', 'widgets.php', 'templates' )
			),
		);
		wp_admin_app_order_appearance_menu();
		$this->assertSame(
			array( 'themes.php', 'styles', 'templates', 'patterns', 'navigation', 'font-library.php', 'widgets.php' ),
			array_column( $GLOBALS['submenu']['themes.php'], 2 )
		);
	}

	/**
	 * @covers ::wp_admin_app_remove_site_editor_page
	 */
	public function test_there_is_no_entry_in_the_menu() {
		$GLOBALS['submenu'] = array(
			'themes.php' => array(
				5 => array( 'Themes', 'switch_themes', 'themes.php' ),
				7 => array( 'Editor', 'edit_theme_options', 'site-editor.php' ),
			),
		);
		add_filter( 'admin_app_screens', '__return_empty_array' );
		wp_admin_app_remove_site_editor_page();
		$this->assertCount( 2, $GLOBALS['submenu']['themes.php'], 'Without the app, the Site Editor is there.' );
		remove_filter( 'admin_app_screens', '__return_empty_array' );

		wp_admin_app_remove_site_editor_page();
		$this->assertSame( array( 'themes.php' ), array_column( $GLOBALS['submenu']['themes.php'], 2 ) );
	}

	/**
	 * @covers ::wp_get_site_editor_screen_origin
	 */
	public function test_the_screens_lead_back_without_the_app() {
		$get = static function ( $query ) {
			wp_parse_str( $query, $args );
			return wp_get_site_editor_screen_origin( $args );
		};
		foreach ( array( 'page=styles', 'page=styles&section=%2Frevisions', 'page=templates', 'page=templates&type=wp_template_part', 'page=patterns', 'page=navigation' ) as $query ) {
			$old = $get( $query );
			// Both ways are the same, so nobody ends up somewhere else.
			$this->assertSame( "themes.php?$query", $this->replace( (string) wp_parse_url( $old, PHP_URL_QUERY ) ) );
		}
		$this->assertSame( 'site-editor.php?wp_theme_preview=acme%2Fone', $get( 'page=styles&wp_theme_preview=acme%2Fone' ) );
		$this->assertNull( $get( 'page=of-a-plugin' ) );

		switch_theme( 'default' );
		$this->assertSame( 'nav-menus.php', $get( 'page=navigation' ) );
	}

	/**
	 * @covers ::wp_admin_app_add_styles_page
	 * @covers ::wp_admin_app_add_templates_page
	 * @covers ::wp_admin_app_add_patterns_page
	 * @covers ::wp_admin_app_add_navigation_page
	 */
	public function test_the_menu_does_not_have_them_without_the_app() {
		add_filter( 'admin_app_screens', '__return_empty_array' );
		$GLOBALS['submenu'] = array( 'themes.php' => array( array( 'Menus', 'edit_theme_options', 'nav-menus.php' ) ) );

		wp_admin_app_add_styles_page();
		wp_admin_app_add_templates_page();
		wp_admin_app_add_patterns_page();
		wp_admin_app_add_navigation_page();

		$this->assertSame( array( 'nav-menus.php' ), array_column( $GLOBALS['submenu']['themes.php'], 2 ) );
	}

	/**
	 * @covers ::wp_admin_app_call_function
	 */
	public function test_someone_without_the_rights_can_call_no_function_of_these_screens() {
		wp_admin_app_register_navigation_functions();
		wp_admin_app_register_pattern_functions();
		wp_admin_app_register_template_functions();
		wp_admin_app_register_font_functions();
		wp_admin_app_register_connector_functions();
		wp_admin_app_register_uses_function();
		$names = preg_grep( '#^(navigation|patterns|templates|fonts|connectors|uses)/#', array_keys( $GLOBALS['wp_admin_app_functions'] ) );
		$this->assertGreaterThan( 15, count( $names ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( $names as $name ) {
			// Those of two screens check the rights for a post type.
			$arguments = str_starts_with( $name, 'templates/' ) ? array( 'wp_template' ) : array( 'wp_block' );
			$result    = wp_admin_app_call_function( $name, $arguments );
			$this->assertWPError( $result, $name );
			$this->assertSame( 'not_allowed', $result->get_error_code(), $name );
		}
	}
}
