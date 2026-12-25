<?php
/**
 * Tests for the abilities `core/styles-get` and `core/styles-update`.
 *
 * @package WordPress
 * @subpackage Abilities_API
 *
 * @covers WP_Abilities_Styles
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreStylesAbilities extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	public static function tear_down_after_class(): void {
		add_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		add_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}

		parent::tear_down_after_class();
	}

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		switch_theme( 'block-theme' );
		wp_clean_theme_json_cache();
	}

	public function tear_down(): void {
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	private function update( array $input ) {
		return wp_get_ability( 'core/styles-update' )->execute( $input );
	}

	/**
	 * Changes a color of an element.
	 */
	private function set_color( string $element, string $value, array $more = array() ) {
		return $this->update(
			array(
				'changes' => array(
					$more + array(
						'element' => $element,
						'style'   => array( 'color' => array( 'text' => $value ) ),
					),
				),
			)
		);
	}

	private static function to_array( $value ): array {
		return json_decode( wp_json_encode( $value ), true );
	}

	public function test_changes_styles_and_takes_it_back() {
		$first  = $this->set_color( 'heading', '#112233' );
		$second = $this->update(
			array(
				'changes' => array(
					array(
						'element' => 'button',
						'state'   => 'hover',
						'style'   => array( 'color' => array( 'background' => '#7a1f1f' ) ),
					),
					array(
						'block' => 'core/quote',
						'size'  => 'mobile',
						'style' => array( 'spacing' => array( 'padding' => array( 'top' => '1px' ) ) ),
					),
				),
			)
		);
		$css    = wp_get_global_stylesheet();

		$this->assertNotWPError( $second );
		// The first change is still there.
		$this->assertSame(
			array(
				'elements' => array(
					'heading' => array( 'color' => array( 'text' => '#112233' ) ),
					'button'  => array( ':hover' => array( 'color' => array( 'background' => '#7a1f1f' ) ) ),
				),
				'blocks'   => array( 'core/quote' => array( '@mobile' => array( 'spacing' => array( 'padding' => array( 'top' => '1px' ) ) ) ) ),
			),
			self::to_array( $second['changed'] )
		);
		$this->assertStringContainsString( 'h1, h2, h3, h4, h5, h6{color: #112233;', $css );
		$this->assertMatchesRegularExpression( '/wp-element-button:hover[^{]*\{background-color: #7a1f1f;/', $css );

		$this->assertSame( 'content_changed', $this->update( array( 'undo' => $first['revision'] ) )->get_error_code() );
		$undone = $this->update( array( 'undo' => $second['revision'] ) );
		$this->assertSame( array( 'elements' => array( 'heading' => array( 'color' => array( 'text' => '#112233' ) ) ) ), self::to_array( $undone['changed'] ) );
		$this->assertStringNotContainsString( '#7a1f1f', wp_get_global_stylesheet() );
	}

	public function test_null_goes_back_to_the_theme() {
		$this->set_color( 'heading', '#112233' );
		$result = $this->update(
			array(
				'changes' => array(
					array(
						'element' => 'heading',
						'style'   => array( 'color' => array( 'text' => null ) ),
					),
				),
			)
		);

		$this->assertSame( array(), self::to_array( $result['changed'] ) );
	}

	/**
	 * WordPress leaves out what it does not know, without a word.
	 */
	public function test_says_everything_that_is_wrong_and_saves_nothing() {
		$get_change = static fn( array $change ): array => $change + array( 'style' => array( 'color' => array( 'text' => 'red' ) ) );
		$error      = $this->update(
			array(
				'changes' => array(
					$get_change( array( 'element' => 'heading' ) ),
					$get_change( array( 'block' => 'core/headline' ) ),
					$get_change(
						array(
							'element' => 'heading',
							'size'    => '@phone',
						)
					),
					$get_change(
						array(
							'element' => 'heading',
							'state'   => ':hover',
						)
					),
					$get_change(
						array(
							'block'     => 'core/button',
							'variation' => 'nope',
						)
					),
					array( 'style' => array( 'colour' => array( 'text' => 'red' ) ) ),
					array( 'style' => array( 'css' => 'body { display: none; }' ) ),
					array( 'style' => array( 'color' => array( 'text' => 'var:preset|color|nope' ) ) ),
				),
				'tokens'  => array(
					array(
						'type'  => 'color',
						'slug'  => 'nope',
						'value' => '#123456',
					),
				),
			)
		);
		$messages   = implode( "\n", $error->get_error_messages() );

		$this->assertWPError( $error );
		foreach ( array(
			'changes[1]: There is no block with this name. Did you mean `core/heading`',
			'changes[2]: This site has no screen size with the name "@phone". It has: @mobile, @tablet.',
			'Unknown key ":hover" under "styles.elements.heading".',
			'changes[4]: This block has no style with the name "nope". It has: ',
			'Unknown key "colour" under "styles".',
			'changes[6].style.css: ',
			'changes[7].style.color.text: This site has no color with the slug "nope". There are: ',
			'tokens[0].slug: This site has no color with the slug "nope". It has: ',
		) as $message ) {
			$this->assertStringContainsString( $message, $messages );
		}
		$this->assertSame( array(), self::to_array( wp_get_ability( 'core/styles-get' )->execute( array() )['changed'] ) );
	}

	public function test_changes_the_value_of_a_token() {
		$token  = static fn( string $value ): array => array(
			'tokens' => array(
				array(
					'type'  => 'color',
					'slug'  => 'light',
					'value' => $value,
				),
			),
		);
		$before = WP_Block_Design_Tokens::get( 'color' );
		$result = $this->update( $token( '#abcdef' ) );
		$after  = WP_Block_Design_Tokens::get( 'color' );

		$this->assertArrayHasKey( 'light', $before );
		$this->assertNotWPError( $result );
		$this->assertStringContainsString( '--wp--preset--color--light: #abcdef;', wp_get_global_stylesheet() );
		$this->assertSame( array_keys( $before ), array_keys( $after ) );
		$this->assertSame( $before['dark'] ?? null, $after['dark'] ?? null );
	}

	/**
	 * "All headings are green" is only true without these.
	 */
	public function test_names_the_places_with_their_own_value() {
		$own = self::factory()->post->create(
			array(
				'post_title'   => 'Own color',
				'post_content' => '<!-- wp:group {"style":{"elements":{"heading":{"color":{"text":"#ff0000"}}}}} --><div class="wp-block-group"><!-- wp:heading {"style":{"color":{"text":"#00ff00"}}} --><h2>A</h2><!-- /wp:heading --></div><!-- /wp:group -->',
			)
		);
		self::factory()->post->create( array( 'post_content' => '<!-- wp:heading {"style":{"typography":{"fontSize":"20px"}}} --><h2>B</h2><!-- /wp:heading -->' ) );
		$this->set_color( 'h2', '#0000ff' );
		$result = $this->set_color( 'heading', '#112233' );

		$this->assertSame(
			array(
				array(
					'change'    => 'heading: color.text',
					'in_styles' => array( 'h2' ),
				),
				array(
					'change' => 'heading: color.text',
					'blocks' => 2,
					'items'  => array(
						array(
							'type'  => 'post',
							'id'    => $own,
							'title' => 'Own color',
						),
					),
				),
			),
			$result['exceptions']
		);
	}

	public function test_says_where_a_text_is_hard_to_read() {
		register_block_style(
			'core/group',
			array(
				'name'       => 'dark-section',
				'label'      => 'Dark section',
				'style_data' => array( 'color' => array( 'background' => '#111111' ) ),
			)
		);
		$this->update(
			array(
				'changes' => array(
					array(
						'style' => array(
							'color' => array(
								'background' => '#fff',
								'text'       => '#000',
							),
						),
					),
					array(
						'block'     => 'core/group',
						'variation' => 'dark-section',
						'style'     => array( 'color' => array( 'background' => '#111111' ) ),
					),
				),
			)
		);
		$dark    = $this->set_color( 'heading', '#1f4d2b' );
		$light   = $this->set_color( 'heading', '#eeeeee' );
		$section = $this->set_color(
			'heading',
			'#eeeeee',
			array(
				'block'     => 'core/group',
				'variation' => 'dark-section',
			)
		);
		unregister_block_style( 'core/group', 'dark-section' );

		$this->assertSame( array( 'heading in dark-section (core/group): the contrast is 1.9, and should be at least 3' ), $dark['low_contrast'] );
		$this->assertSame( array( 'heading: the contrast is 1.2, and should be at least 3' ), $light['low_contrast'] );
		$this->assertArrayNotHasKey( 'low_contrast', $section );
	}

	public function test_suggests_tokens_with_the_same_value() {
		$value = WP_Block_Design_Tokens::get( 'color' )['light']['color'];

		$this->assertStringContainsString( "`{$value}` = `var:preset|color|light`", $this->set_color( 'heading', $value )['hint'] );
	}

	public function test_returns_the_styles_of_a_target() {
		$this->set_color( 'button', '#112233', array( 'state' => ':hover' ) );
		$button = wp_get_ability( 'core/styles-get' )->execute( array( 'element' => 'button' ) );

		$this->assertSame( array( ':hover' => array( 'color' => array( 'text' => '#112233' ) ) ), self::to_array( $button['changed'] ) );
		$this->assertContains( ':hover', $button['states'] );
		$this->assertSame( array( ':hover', ':focus', ':focus-visible', ':active' ), array_slice( wp_get_ability( 'core/styles-get' )->execute( array( 'block' => 'core/button' ) )['states'], 0, 4 ) );
	}

	/**
	 * Every visitor sees a change at once.
	 */
	public function test_need_somebody_who_can_change_the_design() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertWPError( $this->set_color( 'heading', '#112233' ) );
		$this->assertWPError( wp_get_ability( 'core/styles-get' )->execute( array() ) );
	}
}
