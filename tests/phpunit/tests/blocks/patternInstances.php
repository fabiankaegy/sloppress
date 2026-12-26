<?php
/**
 * Tests for the options and slots of synced patterns.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 */
class Tests_Blocks_PatternInstances extends WP_UnitTestCase {
	const CARD  = 'synced-patterns-theme/card';
	const CARDS = 'synced-patterns-theme/cards';

	public function set_up() {
		parent::set_up();

		foreach ( array( self::CARD, self::CARDS ) as $slug ) {
			register_block_pattern(
				$slug,
				array(
					'title'    => $slug,
					'synced'   => true,
					'filePath' => DIR_TESTDATA . '/synced-patterns/synced-patterns-theme/patterns/' . basename( $slug ) . '.php',
				)
			);
		}
	}

	public function tear_down() {
		unregister_block_pattern( self::CARD );
		unregister_block_pattern( self::CARDS );

		parent::tear_down();
		// A test can change it with a filter, which is gone now.
		wp_clean_theme_json_cache();
	}

	private function render_card( $options ) {
		return do_blocks(
			get_comment_delimited_block_content(
				'core/block',
				array_filter(
					array(
						'ref'     => self::CARD,
						'options' => $options,
					)
				),
				''
			)
		);
	}

	private function get_card_markup( $title ) {
		return '<!-- wp:block {"ref":"' . self::CARD . '","content":{"Title":{"content":"' . $title . '"}}} /-->';
	}

	private function render_cards( $slots ) {
		return do_blocks( '<!-- wp:block {"ref":"' . self::CARDS . '"} -->' . $slots . '<!-- /wp:block -->' );
	}

	/**
	 * Applies the choices of the option `test` to a block, like an instance that chose `b`.
	 */
	private function apply_choice( $markup, $choice ) {
		$blocks = parse_blocks( $markup );

		$blocks[0]['attrs']['metadata']['options']['test']['choices'] = array(
			array( 'value' => 'a' ),
			array( 'value' => 'b' ) + $choice,
		);

		return wp_apply_pattern_instance( $blocks, array( 'test' => 'b' ), array() )[0];
	}

	/**
	 * Applies a choice of the preset "backgrounds" to a block, and returns the block.
	 */
	private function apply_preset( $attributes, $option, $values ) {
		$attributes['metadata'] = array( 'options' => array( 'color' => $option ) );
		$markup                 = get_comment_delimited_block_content( 'core/group', $attributes, '<div class="wp-block-group ' . esc_attr( $attributes['className'] ?? '' ) . '"></div>' );

		return wp_apply_pattern_instance( parse_blocks( $markup ), $values, array() )[0];
	}

	private function add_presets() {
		add_filter(
			'wp_theme_json_data_theme',
			static function ( $theme_json ) {
				$choice = static function ( $value, $class_name ) {
					return array(
						'value'      => $value,
						'label'      => ucfirst( $value ),
						'attributes' => array( 'className' => $class_name ),
					);
				};
				foreach ( array( array( 'one', 'two', 'three' ), array( 'grey', 'violet' ) ) as $values ) {
					$theme_json->update_with(
						array(
							'version'  => 3,
							'settings' => array(
								'patternOptions' => array(
									'backgrounds' => array(
										'label'   => 'Background',
										'choices' => array(
											array( 'value' => 'none' ),
											...array_map(
												static function ( $value ) use ( $choice ) {
													return $choice( $value, 'is-style-' . $value . ' is-' . $value );
												},
												$values
											),
										),
									),
								),
							),
						)
					);
				}
				return $theme_json;
			}
		);
		wp_clean_theme_json_cache();
	}

	public function test_gets_the_choices_of_a_preset_from_the_theme() {
		$this->add_presets();
		$option = array( 'preset' => 'backgrounds' );

		$options = wp_get_pattern_options( parse_blocks( '<!-- wp:group {"metadata":{"options":{"color":{"preset":"backgrounds","default":"violet"}}}} /-->' ) );
		$this->assertSame(
			array(
				'color' => array(
					'label'   => 'Background',
					'default' => 'violet',
					'choices' => array(
						'none'   => 'none',
						'grey'   => 'Grey',
						'violet' => 'Violet',
					),
				),
			),
			$options,
			'A preset replaces the one that it overrides as a whole.'
		);

		$attributes = array( 'className' => 'is-grey card is-style-grey' );
		$violet     = $this->apply_preset( $attributes, $option, array( 'color' => 'violet' ) );
		$this->assertSame( 'card is-style-violet is-violet', $violet['attrs']['className'] );
		$this->assertStringContainsString( 'class="wp-block-group card is-style-violet is-violet"', $violet['innerContent'][0] );

		// The first choice sets nothing, so it takes away what the others set.
		$none = $this->apply_preset( $attributes, $option, array() );
		$this->assertSame( 'card', $none['attrs']['className'] );
	}

	public function test_keeps_the_look_of_the_block_without_the_preset() {
		$block = $this->apply_preset( array( 'className' => 'is-style-grey' ), array( 'preset' => 'missing' ), array( 'color' => 'violet' ) );
		$this->assertSame( 'is-style-grey', $block['attrs']['className'] );
	}

	public function test_collects_options_with_their_labels() {
		$options = wp_get_pattern_options( parse_blocks( wp_get_synced_pattern( self::CARD )->post_content ) );

		$this->assertSame(
			array(
				'tone'  => array(
					'label'   => 'Tone',
					'default' => null,
					'choices' => array(
						'light' => 'Light',
						'dark'  => 'Dark',
					),
				),
				'label' => array(
					'label'   => 'Label',
					'default' => null,
					'choices' => array(
						'show' => 'show',
						'hide' => 'hide',
					),
				),
			),
			$options
		);
	}

	public function test_chosen_option_replaces_classes_in_saved_html() {
		$output = $this->render_card( array( 'tone' => 'dark' ) );
		$card   = new WP_HTML_Tag_Processor( $output );

		$this->assertTrue( $card->next_tag( array( 'class_name' => 'card' ) ) );
		$this->assertTrue( $card->has_class( 'has-black-background-color' ) );
		$this->assertTrue( $card->has_class( 'has-background' ) );
		$this->assertFalse( $card->has_class( 'has-white-background-color' ) );
		$this->assertFalse( $card->has_class( 'has-black-color' ), 'An attribute that is null should be removed.' );
		$this->assertFalse( $card->has_class( 'has-text-color' ) );
	}

	/**
	 * @dataProvider data_values_without_effect
	 */
	public function test_values_that_the_pattern_does_not_have_mean_the_default( $options ) {
		$this->assertSame(
			wp_strip_all_tags( $this->render_card( array() ) ),
			wp_strip_all_tags( $this->render_card( $options ) )
		);
		$this->assertStringContainsString( 'has-white-background-color', $this->render_card( $options ) );
	}

	public function data_values_without_effect() {
		return array(
			'default'        => array( array( 'tone' => 'light' ) ),
			'unknown value'  => array( array( 'tone' => 'pink' ) ),
			'unknown option' => array( array( 'size' => 'large' ) ),
			'wrong type'     => array( array( 'tone' => array( 'dark' ) ) ),
		);
	}

	public function test_default_can_be_another_choice_than_the_first() {
		$paragraph = '<!-- wp:paragraph {"metadata":{"options":{"tone":{"default":"dark","choices":[{"value":"light","attributes":{"className":"light"}},{"value":"dark"},{"value":"pink","attributes":{"className":"pink"}}]}}}} --><p>Text</p><!-- /wp:paragraph -->';
		$apply     = static function ( $options ) use ( $paragraph ) {
			return wp_apply_pattern_instance( parse_blocks( $paragraph ), $options, array() )[0]['attrs']['className'] ?? 'dark';
		};

		$this->assertSame( 'dark', $apply( array() ) );
		$this->assertSame( 'dark', $apply( array( 'tone' => 'unknown' ) ) );
		$this->assertSame( 'light', $apply( array( 'tone' => 'light' ) ) );
	}

	public function test_option_hides_a_block() {
		$this->assertStringContainsString( '<p class="wp-block-paragraph">Label</p>', $this->render_card( array( 'label' => 'show' ) ) );

		$output = $this->render_card( array( 'label' => 'hide' ) );
		$this->assertStringNotContainsString( 'Label', $output );
		$this->assertStringContainsString( 'Default title', $output, 'The blocks after a hidden block should stay.' );
	}

	public function test_option_moves_the_media_of_media_and_text() {
		$markup = '<!-- wp:media-text {"mediaWidth":30} --><div class="wp-block-media-text is-stacked-on-mobile" style="grid-template-columns:30% auto"><figure class="wp-block-media-text__media"></figure><div class="wp-block-media-text__content"></div></div><!-- /wp:media-text -->';
		$block  = $this->apply_choice( $markup, array( 'attributes' => array( 'mediaPosition' => 'right' ) ) );

		$this->assertStringContainsString( 'has-media-on-the-right', $block['innerContent'][0] );
		$this->assertStringContainsString( 'grid-template-columns:auto 30%', $block['innerContent'][0] );
	}

	public function test_option_changes_only_the_styles_it_is_about() {
		$markup = '<!-- wp:group {"style":{"spacing":{"padding":{"top":"1px"}}}} --><div class="wp-block-group theirs" id="mine" style="padding-top:1px;--custom:url(data:a;b)"></div><!-- /wp:group -->';
		$block  = $this->apply_choice( $markup, array( 'attributes' => array( 'style' => array( 'spacing' => array( 'padding' => array( 'left' => '2px' ) ) ) ) ) );

		$this->assertSame(
			'<div class="wp-block-group theirs" id="mine" style="--custom:url(data:a;b);padding-top:1px;padding-left:2px"></div>',
			$block['innerContent'][0]
		);
	}

	public function test_option_removes_a_single_style() {
		$markup = '<!-- wp:group {"style":{"spacing":{"padding":{"top":"1px"}}}} --><div class="wp-block-group theirs" id="mine" style="padding-top:1px;--custom:url(data:a;b)"></div><!-- /wp:group -->';
		$block  = $this->apply_choice(
			$markup,
			array(
				'attributes' => array(
					'style' => array(
						'spacing' => array(
							'padding' => array(
								'top'  => null,
								'left' => '2px',
							),
						),
					),
				),
			)
		);

		$this->assertSame(
			'<div class="wp-block-group theirs" id="mine" style="--custom:url(data:a;b);padding-left:2px"></div>',
			$block['innerContent'][0]
		);
	}

	/**
	 * @dataProvider data_pattern_changes
	 */
	public function test_merges_the_attributes_of_a_choice( $attributes, $changes, $expected ) {
		$this->assertSame( $expected, _wp_apply_pattern_changes( $attributes, $changes ) );
	}

	public function data_pattern_changes() {
		return array(
			'nested value'      => array(
				array( 'style' => array( 'color' => array( 'text' => 'red' ) ) ),
				array( 'style' => array( 'color' => array( 'background' => 'blue' ) ) ),
				array(
					'style' => array(
						'color' => array(
							'text'       => 'red',
							'background' => 'blue',
						),
					),
				),
			),
			'last nested value' => array(
				array(
					'align' => 'wide',
					'style' => array( 'color' => array( 'text' => 'red' ) ),
				),
				array( 'style' => array( 'color' => array( 'text' => null ) ) ),
				array( 'align' => 'wide' ),
			),
			'list'              => array(
				array( 'items' => array( 1, 2, 3 ) ),
				array( 'items' => array( 4 ) ),
				array( 'items' => array( 4 ) ),
			),
			'missing value'     => array(
				array( 'align' => 'wide' ),
				array( 'style' => array( 'color' => array( 'text' => null ) ) ),
				array( 'align' => 'wide' ),
			),
		);
	}

	/**
	 * Some blocks save their styles on an element inside of them, and other attributes are only in the HTML.
	 *
	 * @dataProvider data_blocks_that_save_their_own_html
	 */
	public function test_option_changes_what_a_block_saves_itself( $markup, $attributes, $expected ) {
		$block = $this->apply_choice( $markup, compact( 'attributes' ) );

		$this->assertSame( $expected, trim( implode( '…', array_filter( $block['innerContent'] ) ) ) );
		$this->assertNotContains( 'invalid_markup', array_column( WP_Block_Markup::validate( serialize_block( $block ) ), 'code' ) );
	}

	public function data_blocks_that_save_their_own_html() {
		return array(
			'colors of a button'      => array(
				'<!-- wp:button {"textColor":"base"} --><div class="wp-block-button"><a class="wp-block-button__link has-base-color has-text-color wp-element-button" href="/a/">Go</a></div><!-- /wp:button -->',
				array(
					'backgroundColor' => 'base',
					'textColor'       => 'contrast',
				),
				'<div class="wp-block-button"><a class="wp-block-button__link has-contrast-color has-base-background-color has-text-color has-background wp-element-button" href="/a/">Go</a></div>',
			),
			'color that is removed'   => array(
				'<!-- wp:button {"textColor":"base"} --><div class="wp-block-button"><a class="wp-block-button__link has-base-color has-text-color wp-element-button" href="/a/">Go</a></div><!-- /wp:button -->',
				array( 'textColor' => null ),
				'<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/a/">Go</a></div>',
			),
			'level of a heading'      => array(
				'<!-- wp:heading --><h2 class="wp-block-heading">Title</h2><!-- /wp:heading -->',
				array( 'level' => 3 ),
				'<h3 class="wp-block-heading">Title</h3>',
			),
			'block with inner blocks' => array(
				'<!-- wp:cover {"overlayColor":"contrast","isUserOverlayColor":true} --><div class="wp-block-cover"><span aria-hidden="true" class="wp-block-cover__background has-contrast-background-color has-background-dim-100 has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->',
				array( 'overlayColor' => 'base' ),
				'<div class="wp-block-cover"><span aria-hidden="true" class="wp-block-cover__background has-base-background-color has-background-dim-100 has-background-dim"></span><div class="wp-block-cover__inner-container">…</div></div>',
			),
		);
	}

	/**
	 * @expectedIncorrectUsage _wp_update_static_block_wrapper
	 */
	public function test_option_that_cannot_work_is_reported() {
		$this->apply_choice( '<!-- wp:my-plugin/static --><p>Text</p><!-- /wp:my-plugin/static -->', array( 'attributes' => array( 'level' => 3 ) ) );
	}

	public function test_option_can_choose_an_option_of_a_nested_pattern() {
		$block = $this->apply_choice( '<!-- wp:block {"ref":"' . self::CARD . '"} /-->', array( 'attributes' => array( 'options' => array( 'tone' => 'dark' ) ) ) );

		$this->assertStringContainsString( 'has-black-background-color', render_block( $block ) );
	}

	public function test_slot_shows_the_blocks_of_the_pattern_by_default() {
		$output = do_blocks( '<!-- wp:block {"ref":"' . self::CARDS . '"} /-->' );

		$this->assertStringContainsString( 'Example', $output );
	}

	public function test_slot_shows_the_blocks_of_the_instance() {
		$output = $this->render_cards( '<!-- wp:slot {"name":"Cards"} -->' . $this->get_card_markup( 'One' ) . $this->get_card_markup( 'Two' ) . '<!-- /wp:slot -->' );
		$cards  = strpos( $output, 'wp-block-group cards' );

		$this->assertStringNotContainsString( 'Example', $output );
		$this->assertSame( 1, substr_count( $output, '>One<' ), 'Blocks in a slot should not render twice.' );
		$this->assertGreaterThan( $cards, strpos( $output, '>One<' ), 'Blocks should render inside of the container.' );
		$this->assertGreaterThan( strpos( $output, '>One<' ), strpos( $output, '>Two<' ) );
		$this->assertStringContainsString( 'Default cards title', $output );
	}

	public function test_overrides_do_not_apply_to_the_blocks_of_the_instance() {
		$item = '<!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><p>%s</p><!-- /wp:paragraph -->';
		register_block_pattern(
			'synced-patterns-theme/list',
			array(
				'title'   => 'List',
				'synced'  => true,
				'content' => '<!-- wp:group {"metadata":{"name":"Items","slot":{"type":"repeat"}}} --><div class="wp-block-group">' . sprintf( $item, 'Default' ) . '</div><!-- /wp:group -->',
			)
		);
		$instance = '<!-- wp:block {"ref":"synced-patterns-theme/list","content":{"Text":{"content":"Mine"}}} -->%s<!-- /wp:block -->';
		$default  = do_blocks( sprintf( $instance, '' ) );
		$changed  = do_blocks( sprintf( $instance, '<!-- wp:slot {"name":"Items"} -->' . sprintf( $item, 'One' ) . sprintf( $item, 'Two' ) . '<!-- /wp:slot -->' ) );
		unregister_block_pattern( 'synced-patterns-theme/list' );

		$this->assertStringContainsString( 'Mine', $default, 'What the instance had before the pattern got the slot should stay.' );
		$this->assertStringContainsString( 'One', $changed );
		$this->assertStringContainsString( 'Two', $changed );
		$this->assertStringNotContainsString( 'Mine', $changed );
	}

	public function test_empty_slot_stays_empty() {
		$output = $this->render_cards( '<!-- wp:slot {"name":"Cards"} /-->' );

		$this->assertStringContainsString( 'wp-block-group cards', $output );
		$this->assertStringNotContainsString( 'Example', $output );
	}

	public function test_fills_a_container_that_the_pattern_leaves_empty() {
		$pattern = parse_blocks( '<!-- wp:group {"metadata":{"name":"Block","slot":{"type":"free","name":"Area"}}} --><div class="wp-block-group"></div><!-- /wp:group -->' );
		$blocks  = wp_apply_pattern_instance( $pattern, array(), array( 'Area' => parse_blocks( '<!-- wp:paragraph --><p>Mine</p><!-- /wp:paragraph -->' ) ) );

		$this->assertMatchesRegularExpression( '#<div class="wp-block-group[^"]*"><p[^>]*>Mine</p></div>#', render_block( $blocks[0] ) );
	}

	/**
	 * @dataProvider data_optional_slots
	 *
	 * @param string $initial  What the pattern has in the slot.
	 * @param array  $slots    Slots of the instance.
	 * @param string $expected Expected output.
	 */
	public function test_optional_slot_shows_only_with_blocks( $initial, $slots, $expected ) {
		$pattern = parse_blocks( '<!-- wp:group {"metadata":{"name":"Area","slot":{"type":"free","optional":true}}} --><div class="wp-block-group">' . $initial . '</div><!-- /wp:group --><!-- wp:html -->After<!-- /wp:html -->' );
		$output  = implode( '', array_map( 'render_block', wp_apply_pattern_instance( $pattern, array(), $slots ) ) );

		$this->assertStringEndsWith( 'After', $output );
		$this->assertSame( $expected, wp_strip_all_tags( substr( $output, 0, -5 ) ) );
		$this->assertSame( '' !== $expected, str_contains( $output, 'wp-block-group' ) );
	}

	public function data_optional_slots() {
		$paragraph = '<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->';

		return array(
			'nothing by default'    => array( '', array(), '' ),
			'filled'                => array( '', array( 'Area' => parse_blocks( sprintf( $paragraph, 'Mine' ) ) ), 'Mine' ),
			'something by default'  => array( sprintf( $paragraph, 'Default' ), array(), 'Default' ),
			'emptied by the editor' => array( sprintf( $paragraph, 'Default' ), array( 'Area' => array() ), '' ),
		);
	}

	/**
	 * @dataProvider data_shared_options
	 *
	 * @param string $first   Choice of the first card in the pattern, as JSON.
	 * @param array  $options What the instance chose.
	 * @param bool   $is_dark Whether the cards should be dark.
	 */
	public function test_slot_sets_options_of_the_patterns_in_it( $first, $options, $is_dark ) {
		$pattern = parse_blocks( '<!-- wp:group {"metadata":{"name":"Area","slot":{"type":"free","sharedOptions":["tone",{}]}}} --><div class="wp-block-group"><!-- wp:block {"ref":"' . self::CARD . '","options":' . $first . '} /--></div><!-- /wp:group -->' );
		$slot    = '<!-- wp:block {"ref":"' . self::CARD . '","options":{"tone":"%s","label":"hide"}} /--><!-- wp:group --><div class="wp-block-group"><!-- wp:block {"ref":"' . self::CARD . '"} /--></div><!-- /wp:group -->';
		$blocks  = wp_apply_pattern_instance( $pattern, $options, array( 'Area' => parse_blocks( sprintf( $slot, $is_dark ? 'light' : 'dark' ) ) ) );
		$output  = render_block( $blocks[0] );

		$this->assertSame( 2, substr_count( $output, $is_dark ? 'has-black-background-color' : 'has-white-background-color' ) );
		$this->assertStringNotContainsString( $is_dark ? 'has-white-background-color' : 'has-black-background-color', $output );
		$this->assertSame( 1, substr_count( $output, '>Label<' ), 'Other options should stay with the card.' );
	}

	public function data_shared_options() {
		return array(
			'the first choice'             => array( '{}', array(), false ),
			'what the pattern has'         => array( '{"tone":"dark"}', array(), true ),
			'what the instance chose'      => array( '{}', array( 'tone' => 'dark' ), true ),
			'a choice that does not exist' => array( '{"tone":"dark"}', array( 'tone' => 'pink' ), false ),
		);
	}

	public function test_shared_option_can_change_the_pattern_too() {
		$pattern = parse_blocks( '<!-- wp:group {"metadata":{"name":"Area","slot":{"type":"free","sharedOptions":["tone"]},"options":{"tone":{"choices":[{"value":"light"},{"value":"dark","attributes":{"className":"is-dark"}}]}}}} --><div class="wp-block-group"><!-- wp:block {"ref":"' . self::CARD . '"} /--></div><!-- /wp:group -->' );
		$output  = render_block( wp_apply_pattern_instance( $pattern, array( 'tone' => 'dark' ), array() )[0] );

		$this->assertStringContainsString( 'is-dark', $output );
		$this->assertStringContainsString( 'has-black-background-color', $output );
	}

	public function test_slot_shows_more_items_than_the_pattern_allows() {
		$output = $this->render_cards( '<!-- wp:slot {"name":"Cards"} -->' . str_repeat( $this->get_card_markup( 'One' ), 4 ) . '<!-- /wp:slot -->' );

		$this->assertSame( 4, substr_count( $output, '>One<' ) );
	}

	/**
	 * @dataProvider data_metadata_that_is_not_a_slot
	 *
	 * @param string $slot Value of `slot` as JSON.
	 */
	public function test_container_stays_closed_without_a_supported_type( $slot ) {
		$pattern = parse_blocks( '<!-- wp:group {"metadata":{"name":"Area","slot":' . $slot . '}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Fixed</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$blocks  = wp_apply_pattern_instance( $pattern, array(), array( 'Area' => array() ) );

		$this->assertStringContainsString( 'Fixed', render_block( $blocks[0] ) );
	}

	public function data_metadata_that_is_not_a_slot() {
		return array(
			array( 'true' ),
			array( '"Area"' ),
			array( '{}' ),
			array( '{"optional":true}' ),
			array( '{"type":"extend"}' ),
		);
	}

	public function test_slot_content_shows_without_the_pattern() {
		$output = do_blocks( '<!-- wp:block {"ref":"synced-patterns-theme/gone"} --><!-- wp:slot {"name":"Cards"} --><!-- wp:paragraph --><p>Mine</p><!-- /wp:paragraph --><!-- /wp:slot --><!-- /wp:block -->' );

		$this->assertStringContainsString( 'Mine', $output );
	}

	public function test_slots_and_options_survive_filtering_for_users_without_unfiltered_html() {
		$content = '<!-- wp:block {"ref":"' . self::CARDS . '","options":{"tone":"dark"}} -->' . "\n" .
			'<!-- wp:slot {"name":"Cards"} -->' . "\n" . $this->get_card_markup( 'One' ) . "\n" . '<!-- /wp:slot -->' . "\n" . '<!-- /wp:block -->';

		$this->assertSame( $content, wp_unslash( wp_filter_post_kses( wp_slash( $content ) ) ) );
	}
}
