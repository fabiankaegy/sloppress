<?php

/**
 * Tests that nobody loses the global styles of somebody else.
 *
 * @group themes
 * @group global-styles
 *
 * @covers WP_Unchanged_Global_Styles
 */
class Tests_Theme_WpUnchangedGlobalStyles extends WP_UnitTestCase {

	/** What only someone with `unfiltered_html` can write. */
	const STYLES   = array(
		'css'    => '.brand > a { color: red; }',
		'color'  => array(
			'text'       => '#123456',
			'background' => 'light-dark(#fff, #000)',
		),
		'blocks' => array( 'core/quote' => array( 'css' => 'padding: 3em;' ) ),
	);
	const SETTINGS = array(
		'color'      => array(
			'custom'  => false,
			'palette' => array(
				'custom' => array(
					array(
						'name'  => 'Sand & Sea',
						'slug'  => 'sand-sea',
						'color' => '#abcdef',
					),
				),
			),
		),
		'typography' => array( 'fluid' => true ),
	);

	private $post_id;

	public function set_up() {
		parent::set_up();
		switch_theme( 'block-theme' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->post_id = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		kses_remove_filters();
		$this->save( self::STYLES, self::SETTINGS );
		// The administrator of one site in a network. The filters are the ones that init sets for them.
		add_filter( 'map_meta_cap', array( $this, 'take_unfiltered_html' ), 10, 2 );
		kses_init();
	}

	public function tear_down() {
		kses_remove_filters();
		WP_Theme_JSON_Resolver::clean_cached_data();
		parent::tear_down();
	}

	public function take_unfiltered_html( $caps, $cap ) {
		return in_array( $cap, array( 'unfiltered_html', 'edit_css' ), true ) ? array( 'do_not_allow' ) : $caps;
	}

	private function save( $styles, $settings ) {
		$request = new WP_REST_Request( 'POST', "/wp/v2/global-styles/$this->post_id" );
		$request->set_param( 'styles', $styles );
		$request->set_param( 'settings', $settings );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		return $response->get_data()['removed'] ?? array();
	}

	private function get_config( $post_id = null ) {
		return json_decode( get_post( $post_id ?? $this->post_id )->post_content, true );
	}

	public function test_what_is_stored_stays_when_someone_changes_something_else() {
		$styles = array( 'color' => array( 'text' => '#654321' ) + self::STYLES['color'] ) + self::STYLES;

		$this->assertSame( array(), $this->save( $styles, self::SETTINGS ) );

		$config = $this->get_config();
		$this->assertEquals( $styles, $config['styles'] );
		$this->assertEquals( self::SETTINGS, $config['settings'] );
	}

	public function test_the_revision_has_all_of_it_too() {
		$this->save( array( 'color' => array( 'text' => '#654321' ) + self::STYLES['color'] ) + self::STYLES, self::SETTINGS );

		$revision = current( wp_get_post_revisions( $this->post_id ) );
		$this->assertSame( self::STYLES['css'], $this->get_config( $revision->ID )['styles']['css'] );
		$this->assertSame( '#654321', $this->get_config( $revision->ID )['styles']['color']['text'] );
	}

	/**
	 * The filter of WordPress is a security rule.
	 *
	 * @dataProvider data_refused
	 */
	public function test_nobody_adds_what_the_filter_refuses( $path, $value, $expected, $place ) {
		$config = array(
			'styles'   => self::STYLES,
			'settings' => self::SETTINGS,
		);
		_wp_array_set( $config, $path, $value );

		$this->assertSame( array( $place ), $this->save( $config['styles'], $config['settings'] ) );
		$this->assertEquals( $expected, _wp_array_get( $this->get_config(), $path ) );
	}

	public function data_refused() {
		$new_color = array(
			'name'  => '<b>Red</b>',
			'slug'  => 'red',
			'color' => '#ff0000',
		);
		$old_color = self::SETTINGS['color']['palette']['custom'][0];
		return array(
			'other CSS does not replace the old one' => array( array( 'styles', 'css' ), 'body { display: none; }', self::STYLES['css'], 'styles.css' ),
			'CSS at another place'                   => array( array( 'styles', 'blocks', 'core/group', 'css' ), self::STYLES['css'], null, 'styles.blocks.core/group.css' ),
			'a stored value at another place'        => array( array( 'styles', 'elements', 'link', 'color', 'text' ), self::STYLES['color']['background'], null, 'styles.elements.link.color.text' ),
			'an unsafe value'                        => array( array( 'styles', 'typography', 'fontSize' ), 'expression(alert(1))', null, 'styles.typography.fontSize' ),
			'a setting'                              => array( array( 'settings', 'color', 'customGradient' ), false, null, 'settings.color.customGradient' ),
			'a setting that was on'                  => array( array( 'settings', 'typography', 'fluid' ), false, true, 'settings.typography.fluid' ),
			'one color next to a stored one'         => array( array( 'settings', 'color', 'palette', 'custom' ), array( $old_color, $new_color ), array( $old_color ), 'settings.color.palette.custom.red' ),
			'a stored color with another value'      => array( array( 'settings', 'color', 'palette', 'custom' ), array( array( 'color' => 'url(//example.org)' ) + $old_color ), array( $old_color ), 'settings.color.palette.custom.sand-sea' ),
		);
	}

	public function test_what_somebody_removed_in_the_meantime_stays_away() {
		global $wpdb;
		get_post( $this->post_id );
		// Another request, so the cache of this one does not know about it.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_content' => wp_json_encode(
					array(
						'styles'                      => array( 'color' => array( 'text' => '#123456' ) ),
						'isGlobalStylesUserThemeJSON' => true,
						'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
					)
				),
			),
			array( 'ID' => $this->post_id )
		);

		$this->assertContains( 'styles.css', $this->save( self::STYLES, array() ) );
		$this->assertArrayNotHasKey( 'css', $this->get_config()['styles'] );
	}

	public function test_an_object_does_not_mix_with_a_stored_list() {
		$settings = self::SETTINGS;

		$settings['color']['palette']['custom'] = array(
			'x' => 1,
			'0' => array( 'name' => '<b>' ),
		);
		$this->assertSame( array( 'settings.color.palette.custom' ), $this->save( self::STYLES, $settings ) );
		$this->assertEquals( self::SETTINGS['color']['palette'], $this->get_config()['settings']['color']['palette'] );
	}

	public function test_a_stored_text_has_no_parts() {
		$styles = self::STYLES;

		// The first character of what is stored there.
		$styles['color']['background'] = array(
			'0' => 'l',
			'x' => 'b',
		);
		$this->assertSame( array( 'styles.color.background.0', 'styles.color.background.x' ), $this->save( $styles, self::SETTINGS ) );
		$this->assertSame( self::STYLES['color']['background'], $this->get_config()['styles']['color']['background'] );
	}

	public function test_someone_can_still_delete_everything() {
		$this->assertSame( array(), $this->save( array(), array() ) );
		$this->assertArrayNotHasKey( 'styles', array_filter( $this->get_config() ) );
	}

	public function test_an_empty_list_is_a_choice() {
		$settings = self::SETTINGS + array( 'typography' => array() );

		$settings['typography']['fontFamilies']['theme'] = array();
		$this->assertSame( array(), $this->save( self::STYLES, $settings ) );
		$this->assertSame( array(), $this->get_config()['settings']['typography']['fontFamilies']['theme'] );
	}

	public function test_other_posts_are_filtered_as_before() {
		$id = self::factory()->post->create( array( 'post_content' => wp_slash( get_post( $this->post_id )->post_content ) ) );
		$this->assertArrayNotHasKey( 'css', $this->get_config( $id )['styles'] );
	}
}
