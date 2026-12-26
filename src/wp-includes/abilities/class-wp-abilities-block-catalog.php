<?php
/**
 * Abilities API: WP_Abilities_Block_Catalog class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

// Registering the abilities needs the types of tokens. The rest is only loaded when an ability runs.
require_once ABSPATH . WPINC . '/class-wp-block-design-tokens.php';

/**
 * Core class used to register the abilities that list what content can be made of.
 *
 * Registers `core/block-types-query`, `core/patterns-query`, `core/bits-query`, and
 * `core/design-tokens-get`. Their results fit the input of `core/block-markup-create`.
 *
 * The lists are short by default, so that an agent can read all of them. Attributes and
 * content are only returned for the blocks and patterns that `where.names` asks for.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Block_Catalog {

	/**
	 * How many blocks or patterns can be requested by name.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const MAX_NAMES = 50;

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$this->register_block_types_query();
		$this->register_patterns_query();
		$this->register_bits_query();
		$this->register_design_tokens_get();
	}

	/**
	 * Registers the `core/block-types-query` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_block_types_query(): void {
		$names = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
		$this->register_ability(
			'core/block-types-query',
			array(
				'label'            => __( 'Query Block Types' ),
				'description'      => __( 'Lists the blocks of this site. Ask for the ones that you want to use with `where.names` to get their attributes, styles, and rules for inner blocks.' ),
				'input_schema'     => $this->get_query_input_schema(
					__( 'Only these blocks, such as `core/heading`, with all details.' ),
					__( 'Words that are all in the name, title, description, or keywords.' )
				),
				'output_schema'    => $this->get_list_output_schema(
					array(
						'name'                 => array( 'type' => 'string' ),
						'title'                => array( 'type' => 'string' ),
						'description'          => array( 'type' => 'string' ),
						'can_create'           => array(
							'type'        => 'boolean',
							'description' => __( 'False if only the editor can create this block. Left out otherwise.' ),
						),
						'parent'               => $names + array( 'description' => __( 'The block must be directly inside one of these blocks.' ) ),
						'ancestor'             => $names + array( 'description' => __( 'The block must be somewhere inside one of these blocks.' ) ),
						'accepts_inner_blocks' => array(
							'type'        => 'boolean',
							'description' => __( 'Whether the block can have `innerBlocks`. Left out if only the editor knows.' ),
						),
						'allowed_blocks'       => $names + array( 'description' => __( 'Only these blocks can be directly inside the block.' ) ),
						'attributes'           => array(
							'type'                 => 'object',
							'description'          => __( 'The attributes by name, each with its `type`, and with `enum`, `default`, and `items` if it has them. The type `rich-text` is a string with inline HTML.' ),
							'additionalProperties' => array( 'type' => 'object' ),
						),
						'style_properties'     => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'What the `style` attribute can have, as paths. For example, `spacing.padding` means `{"style":{"spacing":{"padding":{"top":"var:preset|spacing|40"}}}}`. Use the values from `core/design-tokens-get`.' ),
						),
						'states'               => array(
							'type'        => 'array',
							'description' => __( 'States that the block can be in, such as an open accordion item. Each one can have styles in the `style` attribute, under its name: `{"style":{"-open":{"color":{"background":"var:preset|color|contrast"}}}}`. A block inside of it can be hidden in the state with `{"metadata":{"blockVisibility":{"states":{"core/query":{"-no-results":false}}}}}`.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'properties'           => array(
									'name'  => array( 'type' => 'string' ),
									'label' => array( 'type' => 'string' ),
								),
							),
						),
						'styles'               => array(
							'type'        => 'array',
							'description' => __( 'Looks of the block. To use one, set the `className` attribute to `is-style-` and the name.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'properties'           => array(
									'name'  => array( 'type' => 'string' ),
									'label' => array( 'type' => 'string' ),
								),
							),
						),
					),
					array( 'name', 'title' )
				),
				'execute_callback' => function ( $input = array() ): array {
					return $this->query( rest_sanitize_object( $input ), $this->get_blocks(), array( $this, 'get_block_details' ) );
				},
			)
		);
	}

	/**
	 * Registers the `core/patterns-query` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_patterns_query(): void {
		$names = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
		$this->register_ability(
			'core/patterns-query',
			array(
				'label'            => __( 'Query Patterns' ),
				'description'      => __( 'Lists the block patterns of this site: ready-made sections that fit its design, so prefer them over building the same from single blocks. Ask for some with `where.names` to get their content. For synced patterns, this also returns what you can change in them, and an `example` block to insert: replace its sample texts, and leave out what should stay like in the pattern.' ),
				'input_schema'     => $this->get_query_input_schema(
					__( 'Only these patterns, with their content.' ),
					__( 'Words that are all in the name, title, description, keywords, or categories.' )
				),
				'output_schema'    => $this->get_list_output_schema(
					array(
						'name'           => array( 'type' => 'string' ),
						'title'          => array( 'type' => 'string' ),
						'description'    => array( 'type' => 'string' ),
						'categories'     => $names,
						'synced'         => array(
							'type'        => 'boolean',
							'description' => __( 'True if the pattern stays connected. Its content is then a reference, and changes to the pattern show up everywhere. Left out if the content is a copy that can be changed.' ),
						),
						'block_types'    => $names + array( 'description' => __( 'The blocks that the pattern is made for, such as `core/template-part/header`.' ) ),
						'post_types'     => $names + array( 'description' => __( 'The pattern is only available in these post types.' ) ),
						'template_types' => $names + array( 'description' => __( 'The templates that the pattern is made for.' ) ),
						'content'        => array(
							'type'        => 'string',
							'description' => __( 'The block markup to insert.' ),
						),
						'parts'          => array(
							'type'        => 'object',
							'description' => __( 'What an instance of the synced pattern can change: `content` by the name of the block, `options` with their `choices`, and `slots`, which take blocks.' ),
						),
						'example'        => array(
							'type'        => 'object',
							'description' => __( 'An instance of the synced pattern with everything that it can change, and with the values of the pattern.' ),
						),
					),
					array( 'name', 'title' )
				),
				'execute_callback' => function ( $input = array() ): array {
					return $this->query( rest_sanitize_object( $input ), array_merge( $this->get_registered_patterns(), $this->get_user_patterns() ), array( $this, 'get_pattern_details' ) );
				},
			)
		);
	}

	/**
	 * Registers the `core/bits-query` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_bits_query(): void {
		$this->register_ability(
			'core/bits-query',
			array(
				'label'            => __( 'Query Bits' ),
				'description'      => __( 'Lists live values for any text: facts of the site, such as its title, and fields of the post, such as its author or date. Use these instead of writing a value that can change, and to look up facts. Put the `html` into the text of a block, or the `url` into a link.' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'    => $this->get_list_output_schema(
					array(
						'label'      => array( 'type' => 'string' ),
						'source'     => array(
							'type'        => 'string',
							'description' => __( 'What has the value, such as the site, or the post or term that the text is shown for.' ),
						),
						'html'       => array(
							'type'        => 'string',
							'description' => __( 'For the text of a block. Visitors see the current value instead. The text in it is the value of now, or only an example if that depends on the post. It is shown if there is no value, so write one that fits the sentence.' ),
						),
						'url'        => array(
							'type'        => 'string',
							'description' => __( 'For the address of a link. Visitors get the current one. The part before `#` is used if there is none.' ),
						),
						'settings'   => array(
							'type'                 => 'object',
							'description'          => __( 'How the value can be shown. To use a setting, add it to `html` as an attribute, such as `data-format="F j"`, or to `url`, such as `&format=F%20j`.' ),
							'additionalProperties' => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'properties'           => array(
									'label'  => array( 'type' => 'string' ),
									'type'   => array( 'type' => 'string' ),
									'values' => array(
										'type'        => 'array',
										'description' => __( 'The only values that are allowed.' ),
									),
								),
							),
						),
						'post_types' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Only posts of these types have the value.' ),
						),
					),
					array( 'label', 'source' )
				),
				'execute_callback' => fn(): array => array( 'items' => $this->get_bits() ),
			)
		);
	}

	/**
	 * Registers the `core/design-tokens-get` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_design_tokens_get(): void {
		$types = array_keys( WP_Block_Design_Tokens::get_types() );
		$this->register_ability(
			'core/design-tokens-get',
			array(
				'label'            => __( 'Get Design Tokens' ),
				'description'      => __( 'Returns the colors, sizes, spacing, and other values of the design of this site. Use these instead of your own. Attributes such as `backgroundColor`, `textColor`, `fontSize`, and `fontFamily` take the `slug`, and the `style` attribute takes the `style_value`.' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'types' => array(
							'type'        => 'array',
							'uniqueItems' => true,
							'items'       => array(
								'type' => 'string',
								'enum' => $types,
							),
						),
					),
					'default'              => array(),
				),
				'output_schema'    => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'tokens', 'layout', 'screen_sizes', 'post_states' ),
					'properties'           => array(
						'tokens'       => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'type', 'slug', 'name', 'value', 'style_value' ),
								'properties'           => array(
									'type'        => array(
										'type' => 'string',
										'enum' => $types,
									),
									'slug'        => array( 'type' => 'string' ),
									'name'        => array( 'type' => 'string' ),
									'value'       => array(
										'type'        => array( 'string', 'array' ),
										'items'       => array( 'type' => 'string' ),
										'description' => __( 'The CSS value, or the list of colors of a duotone.' ),
									),
									'style_value' => array(
										'type'        => 'string',
										'description' => __( 'The value for the `style` attribute of a block.' ),
									),
								),
							),
						),
						'screen_sizes' => array(
							'type'        => 'array',
							'description' => __( 'Styles without a screen size are for all of them. A block can have others for one size, under its name: `{"style":{"@mobile":{"spacing":{"padding":{"top":"var:preset|spacing|20"}}}}}`. To hide a block at a size, use the name without the `@`: `{"metadata":{"blockVisibility":{"viewport":{"mobile":false}}}}`. It is still on the page then, and everybody can find it, so never hide what only some people may see, such as a price for members.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'name', 'label', 'media_query' ),
								'properties'           => array(
									'name'        => array( 'type' => 'string' ),
									'label'       => array( 'type' => 'string' ),
									'media_query' => array( 'type' => 'string' ),
								),
							),
						),
						'post_states'  => array(
							'type'        => 'array',
							'description' => __( 'A block in a list of posts or a template can look different when its post is in one of these states, with styles under its name: `{"style":{"-no-image":{"color":{"background":"var:preset|color|accent-1"}}}}`. To hide a block in a state, or to show it only then, use `{"metadata":{"blockVisibility":{"states":{"post":{"-no-image":false}}}}}` or `true`. With `true` for several states, one of them is enough. A block around several blocks can react too, and two states at once add up: `-empty-…` are fields without a value, so that one column can be left when a text is missing. Posts also have a state for each term, `-<taxonomy>-<slug>`, such as `-category-news`, or `-category-news--opinion` for one of several terms. `-first` is the first post of a list, on its first page; `{"-first":{"layout":{"columnSpan":2}}}` in the styles of the card makes it wider in a grid. A state that `needs_text` also needs a block with a text that only shows in it, because not everyone sees a color. A state is only design and does not protect content.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'name', 'label', 'post_types', 'needs_text' ),
								'properties'           => array(
									'name'       => array( 'type' => 'string' ),
									'label'      => array( 'type' => 'string' ),
									'post_types' => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
									'needs_text' => array( 'type' => 'boolean' ),
								),
							),
						),
						'layout'       => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'content_size' => array(
									'type'        => 'string',
									'description' => __( 'The default width of content.' ),
								),
								'wide_size'    => array(
									'type'        => 'string',
									'description' => __( 'The width of blocks with the `align` attribute set to `wide`.' ),
								),
							),
						),
					),
				),
				'execute_callback' => function ( $input = array() ): array {
					return $this->get_design_tokens( rest_sanitize_object( $input )['types'] ?? array() );
				},
			)
		);
	}

	/**
	 * Registers a read-only ability for users who can edit posts.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $name Name of the ability.
	 * @param array<string, mixed> $args Arguments that are different for each ability.
	 */
	private function register_ability( string $name, array $args ): void {
		wp_register_ability(
			$name,
			$args + array(
				'category'              => 'content',
				'required_capabilities' => array( 'edit_posts' ),
				'meta'                  => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
					'essential'   => 'core/bits-query' !== $name,
				),
			)
		);
	}

	/**
	 * Returns the input schema for a list.
	 *
	 * @since 7.3.0
	 *
	 * @param string $names_description  Description of `where.names`.
	 * @param string $search_description Description of `where.search`.
	 * @return array<string, mixed> JSON Schema.
	 */
	private function get_query_input_schema( string $names_description, string $search_description ): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'where' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'names'  => array(
							'type'        => 'array',
							'uniqueItems' => true,
							'minItems'    => 1,
							'maxItems'    => self::MAX_NAMES,
							'items'       => array( 'type' => 'string' ),
							'description' => $names_description,
						),
						'search' => array(
							'type'        => 'string',
							'description' => $search_description,
						),
					),
				),
			),
			'default'              => array(),
		);
	}

	/**
	 * Returns the output schema for a list.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, array> $properties Schemas of the properties of an item.
	 * @param string[]             $required   Properties that every item has.
	 * @return array<string, mixed> JSON Schema.
	 */
	private function get_list_output_schema( array $properties, array $required ): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'items' ),
			'properties'           => array(
				'items' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => $required,
						'properties'           => $properties,
					),
				),
				'hint'  => array(
					'type'        => 'string',
					'description' => __( 'What to do when nothing was found.' ),
				),
			),
		);
	}

	/**
	 * Filters a list.
	 *
	 * Items that people cannot insert are only returned when they are requested by name.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input       Input of the ability.
	 * @param array[]              $items       List of items, each with the `item` to return, a list of more `keywords`,
	 *                                          and whether it is `insertable`.
	 * @param callable             $get_details Returns more properties for the name of an item.
	 * @return array{items: array[], hint?: string} Output of the ability.
	 */
	private function query( array $input, array $items, callable $get_details ): array {
		$where = WP_Abilities_Utils::get_input_object( $input, 'where' ) ?? array();
		$words = wp_parse_list( $where['search'] ?? '' );

		$result = array();
		foreach ( $items as $entry ) {
			$item = $entry['item'];
			if ( isset( $where['names'] ) ? ! in_array( $item['name'], $where['names'], true ) : ! $entry['insertable'] ) {
				continue;
			}
			$text = implode( ' ', array_merge( array( $item['name'], $item['title'], $item['description'] ), $entry['keywords'] ) );
			foreach ( $words as $word ) {
				if ( 1 !== preg_match( '/' . preg_quote( $word, '/' ) . '/iu', $text ) ) {
					continue 2;
				}
			}
			$item = isset( $where['names'] ) ? $item + $get_details( $item['name'] ) : $item;
			// There are more than a hundred, so what is empty or like the others is left out.
			if ( true === ( $item['can_create'] ?? null ) ) {
				unset( $item['can_create'] );
			}
			if ( false === ( $item['synced'] ?? null ) ) {
				unset( $item['synced'] );
			}
			if ( ! isset( $where['names'] ) ) {
				unset( $item['block_types'], $item['template_types'] );
			}
			$result[] = array_filter( $item, static fn( $value ): bool => '' !== $value && array() !== $value );
		}
		if ( $result ) {
			// The ones that the site made for itself.
			usort( $result, static fn( array $a, array $b ): int => (int) isset( $b['synced'] ) <=> (int) isset( $a['synced'] ) );
			return array( 'items' => $result );
		}
		if ( ! isset( $where['names'] ) ) {
			$hint = __( 'Nothing has all of these words. Try fewer or other words, or leave out `search` for the whole list.' );
		} else {
			$names = array();
			foreach ( $items as $entry ) {
				$names[ $entry['item']['name'] ] = array_merge( array( $entry['item']['title'] ), $entry['keywords'] );
			}
			$hint = __( 'There is nothing with this name.' ) . WP_Block_Type_Details::suggest( (string) $where['names'][0], $names );
		}
		return array(
			'items' => array(),
			'hint'  => $hint,
		);
	}

	/**
	 * Returns the registered blocks.
	 *
	 * @since 7.3.0
	 *
	 * @return array[] List for `query()`.
	 */
	private function get_blocks(): array {
		WP_Block_Markup::load();

		$blocks = array();
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $block_type ) {
			$item = array(
				'name'        => $block_type->name,
				'title'       => $block_type->title,
				'description' => $block_type->description,
				'can_create'  => WP_Block_Type_Details::can_create( $block_type->name ),
			);

			$blocks[] = array(
				'item'       => $item + array_filter(
					array(
						'parent'   => $block_type->parent,
						'ancestor' => $block_type->ancestor,
					)
				),
				'keywords'   => $block_type->keywords,
				'insertable' => block_has_support( $block_type, 'inserter', true ),
			);
		}
		return $blocks;
	}

	/**
	 * Returns what is needed to use a block.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name.
	 * @return array<string, mixed> More properties for the block.
	 */
	private function get_block_details( string $name ): array {
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$details    = WP_Block_Type_Details::describe( $block_type );

		foreach ( WP_Block_Type_Details::get_styles( $block_type ) as $name => $label ) {
			$details['styles'][] = array(
				'name'  => (string) $name,
				'label' => $label,
			);
		}

		if ( $block_type->allowed_blocks ) {
			$details['allowed_blocks'] = $block_type->allowed_blocks;
		}
		return $details;
	}

	/**
	 * Returns the patterns that the theme and plugins registered.
	 *
	 * Patterns from the WordPress.org directory are not included, because they do not belong
	 * to the site, and need a request.
	 *
	 * @since 7.3.0
	 *
	 * @return array[] List for `query()`.
	 */
	private function get_registered_patterns(): array {
		WP_Block_Markup::load();

		$patterns = array();
		foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			$categories = WP_Block_Pattern_Content::get_categories( $pattern );
			$item       = array(
				'name'        => $pattern['name'],
				'title'       => $pattern['title'],
				'description' => $pattern['description'] ?? '',
				'categories'  => $categories,
				'synced'      => ! empty( $pattern['synced'] ),
			);

			$patterns[] = array(
				'item'       => $item + array_filter(
					array(
						'block_types'    => $pattern['blockTypes'] ?? null,
						'post_types'     => $pattern['postTypes'] ?? null,
						'template_types' => $pattern['templateTypes'] ?? null,
					)
				),
				'keywords'   => array_merge( $pattern['keywords'] ?? array(), $categories ),
				'insertable' => $pattern['inserter'] ?? true,
			);
		}
		return $patterns;
	}

	/**
	 * Returns the patterns that users created.
	 *
	 * @since 7.3.0
	 *
	 * @return array[] List for `query()`.
	 */
	private function get_user_patterns(): array {
		WP_Block_Markup::load();

		$posts = get_posts(
			array(
				'post_type'    => 'wp_block',
				'has_password' => false,
				'numberposts'  => -1,
				'orderby'      => 'title',
				'order'        => 'ASC',
			)
		);

		$patterns = array();
		foreach ( $posts as $post ) {
			$categories = WP_Block_Pattern_Content::get_user_categories( $post );
			$patterns[] = array(
				'item'       => array(
					'name'        => WP_Block_Pattern_Content::USER_PATTERN_PREFIX . $post->ID,
					'title'       => $post->post_title,
					'description' => $post->post_excerpt,
					'categories'  => wp_list_pluck( $categories, 'slug' ),
					'synced'      => WP_Block_Pattern_Content::is_synced( $post ),
				),
				'keywords'   => wp_list_pluck( $categories, 'name' ),
				'insertable' => true,
			);
		}
		return $patterns;
	}

	/**
	 * Returns what is needed to use a pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the pattern.
	 * @return array<string, mixed> More properties for the pattern.
	 */
	private function get_pattern_details( string $name ): array {
		$content = (string) WP_Block_Pattern_Content::get( $name );
		$block   = parse_blocks( $content )[0] ?? array();
		// Only a synced pattern is a reference to itself.
		$ref = 'core/block' === ( $block['blockName'] ?? '' ) ? $block['attrs']['ref'] ?? null : null;
		return array( 'content' => $content ) + ( in_array( $name, array( $ref, WP_Block_Pattern_Content::USER_PATTERN_PREFIX . $ref ), true ) ? WP_Block_Pattern_Parts::describe( $ref ) : array() );
	}

	/**
	 * Returns the live values that text can have.
	 *
	 * @since 7.3.0
	 *
	 * @return array[] One item for each field of a block bindings source.
	 */
	private function get_bits(): array {
		$block = new WP_Block( array( 'blockName' => 'core/paragraph' ) );
		$items = array();
		foreach ( get_all_registered_block_bindings_sources() as $source ) {
			foreach ( $source->get_fields() ?? array() as $field ) {
				// Texts that have it still work, but nobody should add it anymore.
				if ( ! empty( $field['removed'] ) || ! in_array( $field['type'], array( 'string', 'date', 'url' ), true ) ) {
					continue;
				}
				$attributes = array();
				foreach ( $field['args'] as $name => $value ) {
					$attributes[ _wp_get_bit_attribute_name( $name ) ] = (string) $value;
				}
				$bit      = array(
					'name'       => $source->name,
					'attributes' => $attributes,
					'is_linked'  => false,
				);
				$has_post = ! empty( $source->uses_context );
				$item     = array(
					'label'  => $field['label'],
					'source' => $source->label,
				);
				if ( 'url' === $field['type'] ) {
					$fallback    = $has_post ? '' : (string) _wp_get_bit_url( $bit, $block );
					$item['url'] = "{$fallback}#wp-bit={$source->name}&" . http_build_query( $attributes, '', '&', PHP_QUERY_RFC3986 );
				} else {
					$fallback = $has_post ? esc_html( $field['label'] ) : wp_strip_all_tags( (string) _wp_get_bit_html( $bit, $block ) );
					$html     = '';
					foreach ( $attributes as $name => $value ) {
						$html .= sprintf( ' data-%s="%s"', $name, esc_attr( $value ) );
					}
					$item['html'] = sprintf( '<data class="wp-bit" value="%s"%s>%s</data>', esc_attr( $source->name ), $html, $fallback );
				}

				foreach ( $field['settings'] as $name => $setting ) {
					$setting['type'] = $setting['type'] ?? 'string';
					if ( isset( $setting['elements'] ) ) {
						$setting['values'] = array_column( $setting['elements'], 'value' );
					}
					$item['settings'][ _wp_get_bit_attribute_name( $name ) ] = array_intersect_key( $setting, array_flip( array( 'label', 'type', 'values' ) ) );
				}
				if ( $field['post_types'] ) {
					$item['post_types'] = array_values( $field['post_types'] );
				}
				$items[] = $item;
			}
		}
		return $items;
	}

	/**
	 * Returns the design tokens of the site.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $types Types of tokens, or an empty array for all of them.
	 * @return array{tokens: array[], layout: stdClass} Output of the ability.
	 */
	private function get_design_tokens( array $types ): array {
		$tokens = array();
		foreach ( WP_Block_Design_Tokens::get_types() as $type => $metadata ) {
			if ( $types && ! in_array( $type, $types, true ) ) {
				continue;
			}

			foreach ( WP_Block_Design_Tokens::get( $type ) as $slug => $values ) {
				$value = $values[ $metadata['value_key'] ] ?? null;
				if ( null === $value || ! isset( $values['slug'] ) ) {
					continue;
				}
				$tokens[] = array(
					'type'        => $type,
					'slug'        => (string) $slug,
					'name'        => $values['name'] ?? (string) $slug,
					'value'       => is_array( $value ) ? $value : (string) $value,
					// There is no CSS custom property for these in the style engine.
					'style_value' => 'aspect-ratio' === $type ? (string) $value : "var:preset|{$type}|{$slug}",
				);
			}
		}

		$settings     = wp_get_global_settings();
		$screen_sizes = array();
		foreach ( WP_Viewport_Sizes::get_all( $settings['viewport'] ?? null ) as $name => $size ) {
			if ( 'desktop' !== $name ) {
				$screen_sizes[] = array( 'name' => "@{$name}" ) + $size;
			}
		}

		$post_states = array();
		foreach ( _wp_add_content_states_to_editor( array() )['contentStates'] as $state ) {
			$post_states[] = array(
				'name'       => $state['name'],
				'label'      => $state['label'],
				'post_types' => $state['postTypes'],
				'needs_text' => $state['needsText'],
			);
		}

		return array(
			'tokens'       => $tokens,
			'screen_sizes' => $screen_sizes,
			'post_states'  => $post_states,
			'layout'       => (object) array_filter(
				array(
					'content_size' => $settings['layout']['contentSize'] ?? null,
					'wide_size'    => $settings['layout']['wideSize'] ?? null,
				)
			),
		);
	}
}
