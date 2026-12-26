<?php

declare( strict_types=1 );

/**
 * Tests for the abilities that list blocks, patterns, and design tokens.
 *
 * @covers WP_Abilities_Block_Catalog
 * @covers WP_Block_Type_Details
 * @covers WP_Block_Pattern_Content
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreBlockCatalogAbilities extends WP_UnitTestCase {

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
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
	}

	/**
	 * Runs one of the query abilities.
	 *
	 * @param string $what  What to list, such as `patterns`.
	 * @param array  $where Optional. The filters. Default empty array.
	 * @return array<string, array> Items by name.
	 */
	private function query( string $what, array $where = array() ): array {
		$result = wp_get_ability( "core/{$what}-query" )->execute( $where ? array( 'where' => $where ) : array() );
		$this->assertNotWPError( $result );
		return array_column( $result['items'], null, 'name' );
	}

	private function get_tokens( array $input = array() ): array {
		$result = wp_get_ability( 'core/design-tokens-get' )->execute( $input );
		$this->assertNotWPError( $result );
		return $result;
	}

	public function test_need_a_user_who_can_edit_posts() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		foreach ( array( 'core/block-types-query', 'core/patterns-query', 'core/bits-query', 'core/design-tokens-get' ) as $name ) {
			$result = wp_get_ability( $name )->execute( array() );
			$this->assertWPError( $result );
			$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
		}
	}

	public function test_lists_the_blocks_that_people_can_insert() {
		$blocks = $this->query( 'block-types' );

		$this->assertSame( array( 'name', 'title', 'description' ), array_keys( $blocks['core/paragraph'] ) );
		$this->assertFalse( $blocks['core/legacy-widget']['can_create'] );
		$this->assertSame( array( 'core/list' ), $blocks['core/list-item']['parent'] );
		$this->assertArrayNotHasKey( 'core/text-columns', $blocks );
	}

	public function test_searches_for_all_words() {
		$this->assertSame( array( 'core/list-item' ), array_keys( $this->query( 'block-types', array( 'search' => 'INDIVIDUAL list' ) ) ) );
		$this->assertSame( array(), $this->query( 'block-types', array( 'search' => 'no-such-block' ) ) );
	}

	public function test_returns_the_details_of_blocks() {
		register_block_style(
			'core/table',
			array(
				'name'  => 'fancy',
				'label' => 'Fancy',
			)
		);
		$blocks = $this->query( 'block-types', array( 'names' => array( 'core/table', 'core/group', 'core/missing-block', 'core/text-columns' ) ) );
		unregister_block_style( 'core/table', 'fancy' );

		$this->assertSameSets( array( 'core/table', 'core/group', 'core/text-columns' ), array_keys( $blocks ) );

		$table = $blocks['core/table'];
		$this->assertFalse( $table['accepts_inner_blocks'] );
		$this->assertSame( array( 'type' => 'rich-text' ), $table['attributes']['caption'] );
		$this->assertSame( 'rich-text', $table['attributes']['body']['items']['properties']['cells']['items']['properties']['content']['type'] );
		$this->assertContains(
			array(
				'name'  => 'fancy',
				'label' => 'Fancy',
			),
			$table['styles']
		);

		$this->assertTrue( $blocks['core/group']['accepts_inner_blocks'] );
		$this->assertContains( 'spacing.padding', $blocks['core/group']['style_properties'] );
		$this->assertContains( 'color.background', $blocks['core/group']['style_properties'] );
	}

	public function test_describes_the_states_of_a_block() {
		$blocks = $this->query( 'block-types', array( 'names' => array( 'core/accordion-item', 'core/paragraph' ) ) );

		$this->assertSame(
			array(
				array(
					'name'  => '-open',
					'label' => 'Open',
				),
			),
			$blocks['core/accordion-item']['states']
		);
		$this->assertArrayNotHasKey( 'states', $blocks['core/paragraph'] );
	}

	public function test_style_properties_follow_the_supports() {
		$this->assertSame( array(), $this->get_style_properties( array( 'customCSS' => false ) ) );
		$this->assertSame(
			array( 'color.background', 'color.text' ),
			$this->get_style_properties(
				array(
					'color'     => true,
					'customCSS' => false,
				)
			)
		);
		$this->assertSame(
			array( 'spacing.blockGap', 'shadow', 'css', 'color.text', 'color.duotone', 'spacing.margin' ),
			$this->get_style_properties(
				array(
					'color'   => array( 'background' => false ),
					'filter'  => array( 'duotone' => true ),
					'shadow'  => true,
					'spacing' => array(
						'blockGap' => true,
						'margin'   => array( 'top' ),
						'padding'  => false,
					),
				)
			)
		);
	}

	private function get_style_properties( array $supports ): array {
		$block_type = new WP_Block_Type(
			'test/block',
			array(
				'supports'   => $supports,
				'attributes' => array( 'style' => array( 'type' => 'object' ) ),
			)
		);
		return WP_Block_Type_Details::describe( $block_type )['style_properties'];
	}

	public function test_describes_blocks_from_plugins() {
		register_block_type(
			'test/block',
			array(
				'title'      => 'Test',
				'attributes' => array( 'size' => array( 'type' => 'string' ) ),
			)
		);
		$block = $this->query( 'block-types', array( 'names' => array( 'test/block' ) ) )['test/block'];
		unregister_block_type( 'test/block' );

		$this->assertFalse( $block['can_create'] );
		$this->assertArrayNotHasKey( 'accepts_inner_blocks', $block );
		$this->assertSame( array( 'type' => 'string' ), $block['attributes']['size'] );
	}

	/**
	 * The list must not promise anything that `create()` refuses.
	 */
	public function test_blocks_can_be_created_with_the_listed_defaults() {
		$names = array_keys( array_filter( $this->query( 'block-types' ), static fn( array $block ): bool => $block['can_create'] ?? true ) );
		$this->assertGreaterThan( 90, count( $names ) );

		foreach ( array_chunk( $names, 50 ) as $chunk ) {
			foreach ( $this->query( 'block-types', array( 'names' => $chunk ) ) as $name => $block ) {
				$attributes = array();
				foreach ( $block['attributes'] as $attribute => $schema ) {
					if ( isset( $schema['default'] ) ) {
						$attributes[ $attribute ] = json_decode( json_encode( $schema['default'] ), true );
					}
				}
				if ( 'core/code' === $name ) {
					$attributes['content'] = 'This block needs text.';
				}
				$this->assertNotWPError(
					WP_Block_Markup::create(
						array(
							array(
								'name'        => $name,
								'attributes'  => $attributes,
								'innerBlocks' => $block['accepts_inner_blocks'] ? array( array( 'name' => 'core/spacer' ) ) : array(),
							),
						)
					)
				);
			}
		}
	}

	public function test_lists_registered_patterns() {
		register_block_pattern(
			'test/inner',
			array(
				'title'    => 'Inner',
				'content'  => '<!-- wp:heading --><h2>Old</h2><!-- /wp:heading -->',
				'inserter' => false,
			)
		);
		register_block_pattern(
			'test/outer',
			array(
				'title'      => 'Outer',
				'categories' => array( 'banner', 'query' ),
				'postTypes'  => array( 'page' ),
				'content'    => '<!-- wp:pattern {"slug":"test/inner"} /-->',
			)
		);
		$list    = $this->query( 'patterns', array( 'search' => 'outer banner' ) );
		$all     = $this->query( 'patterns' );
		$details = $this->query( 'patterns', array( 'names' => array( 'test/inner', 'test/outer' ) ) );
		unregister_block_pattern( 'test/inner' );
		unregister_block_pattern( 'test/outer' );

		$this->assertSame(
			array(
				'test/outer' => array(
					'name'       => 'test/outer',
					'title'      => 'Outer',
					'categories' => array( 'banner', 'posts' ),
					'post_types' => array( 'page' ),
				),
			),
			$list
		);
		$this->assertArrayNotHasKey( 'test/inner', $all );

		// The content has the inner pattern, with the outdated heading updated, and the name of the outer one.
		$html = "\n<h2 class=\"wp-block-heading\">Old</h2>\n<!-- /wp:heading -->";
		$this->assertSame( "<!-- wp:heading {\"metadata\":{\"patternName\":\"test/inner\",\"name\":\"Inner\"}} -->{$html}", $details['test/inner']['content'] );
		$this->assertSame( "<!-- wp:heading {\"metadata\":{\"patternName\":\"test/outer\",\"name\":\"Inner\",\"categories\":[\"banner\",\"posts\"]}} -->{$html}", $details['test/outer']['content'] );
	}

	public function test_only_patterns_with_one_block_get_a_name() {
		$content = "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->";
		register_block_pattern(
			'test/two',
			array(
				'title'   => 'Two',
				'content' => "{$content}\n\n{$content}",
			)
		);
		$pattern = $this->query( 'patterns', array( 'names' => array( 'test/two' ) ) )['test/two'];
		unregister_block_pattern( 'test/two' );

		$this->assertSame( "{$content}\n\n{$content}", $pattern['content'] );
	}

	public function test_returns_a_reference_for_a_synced_pattern() {
		register_block_pattern(
			'test/synced',
			array(
				'title'   => 'Synced',
				'content' => '<!-- wp:separator /-->',
				'synced'  => true,
			)
		);
		$pattern = $this->query( 'patterns', array( 'names' => array( 'test/synced' ) ) )['test/synced'];
		unregister_block_pattern( 'test/synced' );

		$this->assertTrue( $pattern['synced'] );
		$this->assertSame( '<!-- wp:block {"ref":"test/synced"} /-->', $pattern['content'] );
	}

	/**
	 * An agent only knows what a pattern can change from here.
	 */
	public function test_says_what_a_synced_pattern_can_change() {
		register_block_pattern(
			'test/component',
			array(
				'title'   => 'Component',
				'synced'  => true,
				'content' => '<!-- wp:group {"metadata":{"options":{"side":{"label":"Side","default":"1","choices":[{"value":"0","label":"Left"},{"value":"1","label":"Right","attributes":{"align":"right"}}]}}}} --><div class="wp-block-group">'
					. '<!-- wp:heading {"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><h2 class="wp-block-heading">Sample</h2><!-- /wp:heading -->'
					. '<!-- wp:image {"metadata":{"name":"Picture","bindings":{"url":{"source":"core/pattern-overrides"}}}} --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->'
					. '<!-- wp:buttons {"metadata":{"name":"Actions","slot":{"type":"repeat","max":2,"optional":true}}} --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Go</a></div><!-- /wp:button --></div><!-- /wp:buttons -->'
					. '</div><!-- /wp:group -->',
			)
		);
		$pattern = $this->query( 'patterns', array( 'names' => array( 'test/component' ) ) )['test/component'];
		$content = WP_Block_Markup::create( array( $pattern['example'] ) );
		unregister_block_pattern( 'test/component' );

		$this->assertSame(
			array(
				'content' => array(
					'Title'   => array(
						'block'      => 'core/heading',
						'attributes' => array( 'content' ),
					),
					'Picture' => array(
						'block'      => 'core/image',
						'attributes' => array( 'url' ),
					),
				),
				'options' => array(
					'side' => array(
						'label'   => 'Side',
						'default' => '1',
						'choices' => array( 'Left', 'Right' ),
					),
				),
				'slots'   => array(
					'Actions' => array(
						'type'     => 'repeat',
						'max'      => 2,
						'optional' => true,
						'accepts'  => array( 'core/button' ),
					),
				),
			),
			json_decode( wp_json_encode( $pattern['parts'] ), true )
		);
		$this->assertSame(
			'<!-- wp:block {"ref":"test/component","content":{"Title":{"content":"Sample"},"Picture":{"url":""}},"options":{"side":"1"}} -->'
			. "\n<!-- wp:slot {\"name\":\"Actions\"} -->\n<!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\">Go</a></div>\n<!-- /wp:button -->\n<!-- /wp:slot -->\n<!-- /wp:block -->",
			$content
		);
	}

	public function test_lists_patterns_from_users() {
		$args     = array(
			'post_type'    => 'wp_block',
			'post_title'   => 'Mine',
			'post_content' => '<!-- wp:separator /-->',
		);
		$synced   = self::factory()->post->create( $args );
		$unsynced = self::factory()->post->create( $args );
		update_post_meta( $unsynced, 'wp_pattern_sync_status', 'unsynced' );
		$draft  = self::factory()->post->create( array( 'post_status' => 'draft' ) + $args );
		$secret = self::factory()->post->create( array( 'post_password' => 'secret' ) + $args );

		$patterns = $this->query( 'patterns', array( 'names' => array( "core/block/{$synced}", "core/block/{$unsynced}", "core/block/{$draft}", "core/block/{$secret}" ) ) );

		$this->assertCount( 2, $patterns );
		$this->assertTrue( $patterns[ "core/block/{$synced}" ]['synced'] );
		$this->assertSame( "<!-- wp:block {\"ref\":{$synced}} /-->", $patterns[ "core/block/{$synced}" ]['content'] );
		$this->assertArrayNotHasKey( 'synced', $patterns[ "core/block/{$unsynced}" ] );
		$this->assertStringStartsWith( "<!-- wp:separator {\"metadata\":{\"categories\":[],\"patternName\":\"core/block/{$unsynced}\",\"name\":\"Mine\"}} /-->", $patterns[ "core/block/{$unsynced}" ]['content'] );
	}

	private function get_bits(): array {
		return array_column( $this->query( 'bits' ), null, 'label' );
	}

	public function test_lists_live_values() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		// Any source with `fields` works, also one that the list does not know.
		register_block_bindings_source(
			'test/facts',
			array(
				'label'              => 'Facts',
				'get_value_callback' => static fn( $args ) => 'phone' === $args['key'] ? '1 < 2' : 'https://example.com/shop?a=1',
				'fields'             => array(
					array(
						'label' => 'Phone & fax',
						'args'  => array( 'key' => 'phone' ),
					),
					array(
						'label' => 'Shop',
						'type'  => 'url',
						'args'  => array( 'key' => 'shop' ),
					),
				),
			)
		);
		register_post_meta(
			'page',
			'ticket_url',
			array(
				'type'         => 'string',
				'label'        => 'Tickets',
				'show_in_rest' => array( 'schema' => array( 'format' => 'uri' ) ),
			)
		);
		$bits = $this->get_bits();
		unregister_post_meta( 'page', 'ticket_url' );
		unregister_block_bindings_source( 'test/facts' );

		$this->assertSame(
			array(
				'label'  => 'Phone & fax',
				'source' => 'Facts',
				'html'   => '<data class="wp-bit" value="test/facts" data-key="phone">1 &lt; 2</data>',
			),
			$bits['Phone & fax']
		);
		$this->assertSame(
			array(
				'label'  => 'Shop',
				'source' => 'Facts',
				'url'    => 'https://example.com/shop?a=1#wp-bit=test/facts&key=shop',
			),
			$bits['Shop']
		);
		$this->assertSame(
			array(
				'label'      => 'Tickets',
				'source'     => 'Post Meta',
				'url'        => '#wp-bit=core/post-meta&key=ticket_url',
				'post_types' => array( 'page' ),
			),
			$bits['Tickets']
		);
		$this->assertSame( '<data class="wp-bit" value="core/post-data" data-field="date">Publish date</data>', $bits['Publish date']['html'] );
		$this->assertSame(
			array(
				'format' => array(
					'label' => 'Date format',
					'type'  => 'string',
				),
			),
			$bits['Publish date']['settings']
		);
	}

	public function test_does_not_offer_removed_live_values() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		register_block_bindings_source(
			'test/facts',
			array(
				'label'              => 'Facts',
				'get_value_callback' => '__return_empty_string',
				'fields'             => array(
					array(
						'label'   => 'Old price',
						'args'    => array( 'key' => 'price' ),
						'removed' => true,
					),
				),
			)
		);
		$bits     = $this->get_bits();
		$problems = WP_Block_Markup::validate( "<!-- wp:paragraph -->\n<p><data class=\"wp-bit\" value=\"test/facts\" data-key=\"price\">24 €</data></p>\n<!-- /wp:paragraph -->" );
		unregister_block_bindings_source( 'test/facts' );

		$this->assertArrayNotHasKey( 'Old price', $bits );
		$this->assertSame( array(), $problems, 'Texts that already have the value stay valid.' );
	}

	public function test_live_values_work_in_blocks() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		foreach ( $this->get_bits() as $label => $bit ) {
			$html   = $bit['html'] ?? sprintf( '<a href="%s">Link</a>', esc_attr( $bit['url'] ) );
			$blocks = array(
				array(
					'name'       => 'core/paragraph',
					'attributes' => array( 'content' => "See {$html}." ),
				),
			);
			$this->assertSame( array(), WP_Block_Markup::validate( WP_Block_Markup::create( $blocks ) ), $label );
		}
	}

	public function test_returns_the_design_tokens() {
		$theme = static function ( WP_Theme_JSON_Data $data ): WP_Theme_JSON_Data {
			return $data->update_with(
				array(
					'version'  => 3,
					'settings' => array(
						'color'  => array(
							'defaultPalette' => false,
							'palette'        => array(
								array(
									'slug'  => 'brand',
									'name'  => 'Brand',
									'color' => '#123456',
								),
							),
						),
						'layout' => array( 'contentSize' => '600px' ),
					),
				)
			);
		};
		add_filter( 'wp_theme_json_data_theme', $theme );
		wp_clean_theme_json_cache();
		$result = $this->get_tokens( array( 'types' => array( 'color' ) ) );
		remove_filter( 'wp_theme_json_data_theme', $theme );
		wp_clean_theme_json_cache();

		$this->assertSame(
			array(
				array(
					'type'        => 'color',
					'slug'        => 'brand',
					'name'        => 'Brand',
					'value'       => '#123456',
					'style_value' => 'var:preset|color|brand',
				),
			),
			$result['tokens']
		);
		$this->assertSame( '600px', $result['layout']->content_size );
	}

	/**
	 * Fails when upstream adds a type of preset that works differently.
	 */
	public function test_tokens_work_in_the_style_attribute() {
		$paths      = array(
			'aspect-ratio'  => array( 'dimensions', 'aspectRatio' ),
			'color'         => array( 'color', 'background' ),
			'gradient'      => array( 'color', 'gradient' ),
			'font-size'     => array( 'typography', 'fontSize' ),
			'font-family'   => array( 'typography', 'fontFamily' ),
			'text-shadow'   => array( 'typography', 'textShadow' ),
			'spacing'       => array( 'spacing', 'padding' ),
			'shadow'        => array( 'shadow' ),
			'border-radius' => array( 'border', 'radius' ),
			'dimension'     => array( 'dimensions', 'minHeight' ),
		);
		$stylesheet = wp_get_global_stylesheet( array( 'variables' ) );
		$types      = array();
		foreach ( $this->get_tokens()['tokens'] as $token ) {
			$types[ $token['type'] ] = true;
			if ( 'duotone' === $token['type'] ) {
				// WP_Duotone reads these.
				$this->assertSame( "var:preset|duotone|{$token['slug']}", $token['style_value'] );
				continue;
			}
			$style = array();
			_wp_array_set( $style, $paths[ $token['type'] ], $token['style_value'] );
			$css = wp_style_engine_get_styles( $style )['css'];
			if ( 'aspect-ratio' === $token['type'] ) {
				$this->assertStringContainsString( $token['value'], $css );
			} else {
				$this->assertSame( 1, preg_match( '~var\((--wp--preset--[^)]+)\)~', $css, $matches ), $css );
				$this->assertStringContainsString( "{$matches[1]}:", $stylesheet );
			}
		}
		$this->assertArrayHasKey( 'color', $types );
		$this->assertArrayHasKey( 'spacing', $types );
	}

	/**
	 * Returns the abilities that are essential.
	 *
	 * @return WP_Ability[] Abilities by name.
	 */
	private static function get_essential(): array {
		return array_filter( wp_get_abilities(), static fn( WP_Ability $ability ): bool => true === $ability->get_meta_item( 'essential' ) );
	}

	public function test_the_essential_abilities_are_the_ones_that_most_requests_need() {
		$this->assertEqualSets(
			array(
				'core/block-types-query',
				'core/content-blocks-get',
				'core/content-blocks-query',
				'core/content-blocks-update',
				'core/content-create',
				'core/content-query',
				'core/design-tokens-get',
				'core/patterns-query',
				'core/uses-get',
			),
			array_keys( self::get_essential() )
		);
	}

	/**
	 * They are part of every conversation. Shorten one before you add another one.
	 */
	public function test_the_descriptions_of_the_essential_abilities_stay_short() {
		$essential = self::get_essential();
		$size      = 0;
		$this->assertNotEmpty( $essential );
		foreach ( $essential as $ability ) {
			$this->assertTrue( $ability->get_meta_item( 'public' ), $ability->get_name() );
			$size += strlen( $ability->get_description() . wp_json_encode( $ability->get_input_schema() ) );
		}
		$this->assertLessThan( 18000, $size );
	}
}
