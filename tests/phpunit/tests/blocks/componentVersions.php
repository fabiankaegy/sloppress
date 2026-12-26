<?php
/**
 * Tests for the versions of a component.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 *
 * @covers ::wp_get_component_versions
 */
class Tests_Blocks_ComponentVersions extends WP_UnitTestCase {
	const NAME = 'tests/component';

	public function set_up() {
		parent::set_up();
		add_filter(
			'wp_theme_json_data_theme',
			static fn( $data ) => $data->update_with(
				array(
					'version'  => 3,
					'settings' => array(
						'viewport' => array(
							'mobile' => '480px',
							'tablet' => '1024px',
							'wide'   => array(
								'label' => 'Extra large',
								'min'   => '1600px',
							),
						),
					),
				)
			)
		);
		wp_clean_theme_json_cache();
	}

	public function tear_down() {
		if ( WP_Block_Patterns_Registry::get_instance()->is_registered( self::NAME ) ) {
			unregister_block_pattern( self::NAME );
		}
		unset( $_GET['token'], $_GET['expires'] );
		parent::tear_down();
		wp_clean_theme_json_cache();
	}

	private function get_versions( $content ) {
		register_block_pattern(
			self::NAME,
			array(
				'title'   => 'Component',
				'synced'  => true,
				'content' => $content,
			)
		);
		return wp_get_component_versions( self::NAME );
	}

	private function get_summary( $versions ) {
		return array_map( static fn( $version ) => array( $version['group'], $version['label'], $version['width'] ), $versions );
	}

	public function test_has_each_size_with_a_width_that_shows_it() {
		$this->assertSame(
			array(
				array( 'Sizes', 'Extra large', 1601 ),
				array( 'Sizes', 'Desktop', 1280 ),
				array( 'Sizes', 'Tablet', 1023 ),
				array( 'Sizes', 'Mobile', 479 ),
			),
			$this->get_summary( $this->get_versions( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ) )
		);
	}

	public function test_has_each_state_once_and_in_a_size_only_when_designed() {
		$item     = static fn( $style ) => '<!-- wp:accordion-item ' . wp_json_encode( array( 'style' => $style ) ) . ' --><div class="wp-block-accordion-item"></div><!-- /wp:accordion-item -->';
		$versions = $this->get_versions(
			$item( (object) array() ) . $item(
				array(
					'-open'   => array( 'color' => array( 'background' => '#eee' ) ),
					'@mobile' => array( '-open' => array( 'color' => array( 'background' => '#ddd' ) ) ),
				)
			)
		);
		$this->assertSame(
			array(
				array( 'States', 'Open', 1280 ),
				array( 'States', 'Open, Mobile', 479 ),
			),
			array_slice( $this->get_summary( $versions ), 4 )
		);
		$this->assertSame( 1, $versions[4]['state']['index'], 'The block that someone designed should show the state.' );
		$this->assertSame( '-open', $versions[4]['state']['name'] );
	}

	public function test_has_each_choice_alone() {
		$options  = array(
			'style' => array(
				'label'   => 'Style',
				'default' => 'night',
				'choices' => array(
					array(
						'value' => 'plain',
						'label' => 'Plain',
					),
					array(
						'value'      => 'night',
						'attributes' => array( 'className' => 'is-night' ),
					),
				),
			),
			'side'  => array(
				'choices' => array(
					array( 'value' => 'left' ),
					array(
						'value'      => 'right',
						'attributes' => array( 'className' => 'is-right' ),
					),
				),
			),
		);
		$versions = $this->get_versions( '<!-- wp:group ' . wp_json_encode( array( 'metadata' => array( 'options' => $options ) ) ) . ' --><div class="wp-block-group"></div><!-- /wp:group -->' );
		$this->assertSame(
			array(
				array( 'Style', 'Plain', 1280 ),
				array( 'side', 'right', 1280 ),
			),
			array_slice( $this->get_summary( $versions ), 4 )
		);
		$this->assertSame( array( 'side' => 'right' ), $versions[5]['options'] );
		$this->assertStringContainsString( 'options[side]=right', urldecode( $versions[5]['url'] ) );
	}

	public function test_says_when_the_pattern_does_not_exist() {
		$this->assertWPError( wp_get_component_versions( 'tests/missing' ) );
		$this->assertWPError( wp_get_component_versions( 'core/block/' . self::factory()->post->create() ) );
	}

	/**
	 * @covers ::_wp_has_component_check_token
	 */
	public function test_a_token_is_only_for_one_pattern_and_some_minutes() {
		wp_parse_str( wp_parse_url( wp_get_component_check_url( self::NAME ), PHP_URL_QUERY ), $args );
		$_GET['token']   = $args['token'];
		$_GET['expires'] = $args['expires'];
		$this->assertTrue( _wp_has_component_check_token( self::NAME ) );
		$this->assertFalse( _wp_has_component_check_token( 'tests/other' ) );

		$_GET['expires'] = (string) ( $args['expires'] + 1 );
		$this->assertFalse( _wp_has_component_check_token( self::NAME ), 'Nobody can make it last longer.' );

		$_GET['expires'] = (string) ( time() - 1 );
		$_GET['token']   = _wp_get_component_check_token( self::NAME, time() - 1 );
		$this->assertFalse( _wp_has_component_check_token( self::NAME ), 'It ends.' );

		$_GET['token'] = array( 'x' );
		$this->assertFalse( _wp_has_component_check_token( self::NAME ) );
	}
}
