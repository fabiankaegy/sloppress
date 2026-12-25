<?php

/**
 * Tests the groups of block templates.
 *
 * @group block-templates
 */
class Tests_Block_Templates_WpBlockTemplateGroups extends WP_UnitTestCase {

	public function tear_down() {
		unset( $GLOBALS['wp_block_template_groups'] );
		parent::tear_down();
	}

	private function get_group( $slug, $args = array() ) {
		$template             = new WP_Block_Template();
		$template->slug       = $slug;
		$template->type       = 'wp_template';
		$template->theme      = 'block-theme';
		$template->source     = 'theme';
		$template->is_custom  = false;
		$template->post_types = array();
		foreach ( $args as $name => $value ) {
			$template->$name = $value;
		}
		return wp_get_block_template_group( $template );
	}

	/**
	 * @covers ::wp_get_block_template_group
	 * @dataProvider data_slugs
	 *
	 * @param string $slug     The slug.
	 * @param string $expected The name of the group.
	 */
	public function test_the_slug_says_what_a_template_is_for( $slug, $expected ) {
		$this->assertSame( $expected, $this->get_group( $slug )['name'] );
	}

	public function data_slugs() {
		return array(
			array( 'front-page', 'pages' ),
			array( 'page', 'pages' ),
			array( 'page-about', 'pages' ),
			array( '404', 'pages' ),
			array( 'home', 'blog' ),
			array( 'single', 'blog' ),
			array( 'single-post-hello', 'blog' ),
			array( 'category-news', 'blog' ),
			array( 'taxonomy-post_format-post-format-quote', 'blog' ),
			array( 'index', 'general' ),
			array( 'something', 'general' ),
		);
	}

	/**
	 * @covers ::wp_get_block_template_group
	 */
	public function test_someone_picks_a_custom_template_for_a_page_or_a_post() {
		$this->assertSame( 'pages', $this->get_group( 'wide', array( 'is_custom' => true ) )['name'] );
		$this->assertSame(
			'blog',
			$this->get_group(
				'page-long-read',
				array(
					'is_custom'  => true,
					'post_types' => array( 'post' ),
				)
			)['name']
		);
	}

	/**
	 * @covers ::wp_get_block_template_group
	 * @covers ::_wp_get_block_template_post_type
	 */
	public function test_post_types_and_plugins_have_their_own() {
		register_post_type( 'my-event', array( 'labels' => array( 'name' => 'Events' ) ) );
		register_taxonomy( 'event_kind', 'my-event' );
		foreach ( array( 'single-my-event', 'archive-my-event', 'single-my-event-party', 'taxonomy-event_kind-big' ) as $slug ) {
			$this->assertSame(
				array(
					'name'  => 'type:my-event',
					'label' => 'Events',
				),
				$this->get_group( $slug ),
				$slug
			);
		}
		$this->assertSame( 'plugin:acme', $this->get_group( 'page-cart', array( 'plugin' => 'acme' ) )['name'] );

		wp_register_block_template_group(
			'acme/store',
			array(
				'label' => 'Store',
				'slugs' => array( 'page-cart', 'single-my-event' ),
			)
		);
		$this->assertSame( 'Store', $this->get_group( 'page-cart', array( 'plugin' => 'acme' ) )['label'] );
		$this->assertSame( 'Store', $this->get_group( 'single-my-event-party' )['label'] );
		$this->assertSame( array( 'pages', 'blog', 'acme/store', 'general' ), array_keys( wp_get_block_template_groups() ) );

		wp_unregister_block_template_group( 'acme/store' );
		$this->assertSame( 'type:my-event', $this->get_group( 'single-my-event' )['name'] );
		wp_unregister_block_template_group( 'blog' );
		$this->assertSame( 'general', $this->get_group( 'home' )['name'], 'It never disappears.' );

		unregister_taxonomy( 'event_kind' );
		unregister_post_type( 'my-event' );
	}

	/**
	 * @covers ::wp_is_homepage_block_template
	 */
	public function test_knows_the_template_of_the_homepage() {
		$templates = array_map(
			static function ( $slug ) {
				$template       = new WP_Block_Template();
				$template->slug = $slug;
				return $template;
			},
			array( 'home', 'page', 'index' )
		);
		$get       = static fn() => array_values( wp_list_pluck( array_filter( $templates, static fn( $template ) => wp_is_homepage_block_template( $template, $templates ) ), 'slug' ) );
		$this->assertSame( array( 'home' ), $get() );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->assertSame( array( 'page' ), $get() );
	}

	/**
	 * @covers ::wp_name_block_template_types
	 */
	public function test_names_are_words_that_people_know() {
		$types = get_default_block_template_types();
		$this->assertSame( 'Homepage', $types['front-page']['title'] );
		$this->assertSame( 'Latest posts', $types['home']['title'] );

		add_filter( 'admin_app_screens', '__return_empty_array' );
		$this->assertSame( 'Front Page', get_default_block_template_types()['front-page']['title'] );
	}
}
