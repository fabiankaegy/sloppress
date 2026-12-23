<?php
/**
 * Abilities API: WP_Abilities_Block_Catalog class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Core class used to register the abilities that list what content can be made of.
 *
 * Registers `core/blocks-query`, `core/patterns-query`, and `core/design-tokens-get`. Their
 * results fit the input of `core/block-markup-create`.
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
	 * Prefix of the names of patterns that users created. The block editor uses the same.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private const USER_PATTERN_PREFIX = 'core/block/';

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$this->register_blocks_query();
		$this->register_patterns_query();
		$this->register_design_tokens_get();
	}

	/**
	 * Registers the `core/blocks-query` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_blocks_query(): void {
		$names = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
		$this->register_ability(
			'core/blocks-query',
			array(
				'label'            => __( 'Query Blocks' ),
				'description'      => __( 'Lists the blocks of this site that people can insert, with a name, title, and description. Request the ones you want to use with `where.names` to also get their attributes, styles, and rules for inner blocks, before you use them in `core/block-markup-create`.' ),
				'input_schema'     => $this->get_query_input_schema(
					__( 'Only return the blocks with these names, such as `core/heading`, with all details. Names that do not exist are left out.' ),
					__( 'Only return blocks with all of these words in their name, title, description, or keywords.' )
				),
				'output_schema'    => $this->get_list_output_schema(
					array(
						'name'                 => array( 'type' => 'string' ),
						'title'                => array( 'type' => 'string' ),
						'description'          => array( 'type' => 'string' ),
						'can_create'           => array(
							'type'        => 'boolean',
							'description' => __( 'Whether `core/block-markup-create` can create this block. If not, only the editor can.' ),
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
					array( 'name', 'title', 'description', 'can_create' )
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
				'description'      => __( 'Lists the block patterns of this site: the ones from the theme and plugins, and the ones that people created. Patterns are ready-made sections that fit the design of the site, so prefer them over building the same from single blocks. Request a pattern with `where.names` to also get its content.' ),
				'input_schema'     => $this->get_query_input_schema(
					__( 'Only return the patterns with these names, with their content. Names that do not exist are left out.' ),
					__( 'Only return patterns with all of these words in their name, title, description, keywords, or categories.' )
				),
				'output_schema'    => $this->get_list_output_schema(
					array(
						'name'           => array( 'type' => 'string' ),
						'title'          => array( 'type' => 'string' ),
						'description'    => array( 'type' => 'string' ),
						'categories'     => $names,
						'synced'         => array(
							'type'        => 'boolean',
							'description' => __( 'Whether the pattern stays connected. Its content is then a reference, and changes to the pattern show up everywhere. Otherwise the content is a copy that can be changed.' ),
						),
						'block_types'    => $names + array( 'description' => __( 'The blocks that the pattern is made for, such as `core/template-part/header`.' ) ),
						'post_types'     => $names + array( 'description' => __( 'The pattern is only available in these post types.' ) ),
						'template_types' => $names + array( 'description' => __( 'The templates that the pattern is made for.' ) ),
						'content'        => array(
							'type'        => 'string',
							'description' => __( 'The block markup to insert.' ),
						),
					),
					array( 'name', 'title', 'description', 'categories', 'synced' )
				),
				'execute_callback' => function ( $input = array() ): array {
					return $this->query( rest_sanitize_object( $input ), array_merge( $this->get_registered_patterns(), $this->get_user_patterns() ), array( $this, 'get_pattern_details' ) );
				},
			)
		);
	}

	/**
	 * Registers the `core/design-tokens-get` ability.
	 *
	 * @since 7.3.0
	 */
	private function register_design_tokens_get(): void {
		$types = array_keys( $this->get_presets() );
		$this->register_ability(
			'core/design-tokens-get',
			array(
				'label'            => __( 'Get Design Tokens' ),
				'description'      => __( 'Returns the colors, font sizes, spacing, and other values that the design of this site is made of, and the widths of its layout. Use these instead of your own values. Attributes such as `backgroundColor`, `textColor`, `borderColor`, `gradient`, `fontSize`, and `fontFamily` take the `slug` of a token. The `style` attribute takes its `style_value`.' ),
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
							'description' => __( 'Only return tokens of these types. Returns all of them if omitted or empty.' ),
						),
					),
					'default'              => array(),
				),
				'output_schema'    => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'tokens', 'layout' ),
					'properties'           => array(
						'tokens' => array(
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
						'layout' => array(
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
	 * @param array[]              $items       List of items, each with the `item` to return, the `source` for the
	 *                                          details, a list of more `keywords`, and whether it is `insertable`.
	 * @param callable             $get_details Returns more properties for a source.
	 * @return array{items: array[]} Output of the ability.
	 */
	private function query( array $input, array $items, callable $get_details ): array {
		$where = WP_Abilities_Utils::get_input_object( $input, 'where' ) ?? array();
		$words = wp_parse_list( mb_strtolower( $where['search'] ?? '' ) );

		$result = array();
		foreach ( $items as $entry ) {
			$item = $entry['item'];
			if ( isset( $where['names'] ) ? ! in_array( $item['name'], $where['names'], true ) : ! $entry['insertable'] ) {
				continue;
			}
			$text = mb_strtolower( implode( ' ', array_merge( array( $item['name'], $item['title'], $item['description'] ), $entry['keywords'] ) ) );
			foreach ( $words as $word ) {
				if ( ! str_contains( $text, $word ) ) {
					continue 2;
				}
			}
			$result[] = isset( $where['names'] ) ? $item + $get_details( $entry['source'] ) : $item;
		}
		return array( 'items' => $result );
	}

	/**
	 * Returns the registered blocks.
	 *
	 * @since 7.3.0
	 *
	 * @return array[] List for `query()`.
	 */
	private function get_blocks(): array {
		$blocks = array();
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $block_type ) {
			$item = array(
				'name'        => $block_type->name,
				'title'       => $block_type->title,
				'description' => $block_type->description,
				'can_create'  => WP_Block_Markup::can_create( $block_type->name ),
			);

			$blocks[] = array(
				'item'       => $item + array_filter(
					array(
						'parent'   => $block_type->parent,
						'ancestor' => $block_type->ancestor,
					)
				),
				'source'     => $block_type,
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
	 * @param WP_Block_Type $block_type Block type.
	 * @return array<string, mixed> More properties for the block.
	 */
	private function get_block_details( WP_Block_Type $block_type ): array {
		$details = WP_Block_Markup::describe( $block_type );

		// Blocks have styles from `block.json`, and from `register_block_style()`.
		$styles = array_column( $block_type->styles, 'label', 'name' );
		foreach ( WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( $block_type->name ) as $style ) {
			$styles[ $style['name'] ] = $style['label'] ?? $style['name'];
		}
		foreach ( $styles as $name => $label ) {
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
		$patterns = array();
		foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			$item = array(
				'name'        => $pattern['name'],
				'title'       => $pattern['title'],
				'description' => $pattern['description'] ?? '',
				'categories'  => array_values( $pattern['categories'] ?? array() ),
				'synced'      => false,
			);

			$patterns[] = array(
				'item'       => $item + array_filter(
					array(
						'block_types'    => $pattern['blockTypes'] ?? null,
						'post_types'     => $pattern['postTypes'] ?? null,
						'template_types' => $pattern['templateTypes'] ?? null,
					)
				),
				'source'     => $pattern['content'],
				'keywords'   => array_merge( $pattern['keywords'] ?? array(), $item['categories'] ),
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
			$categories = get_the_terms( $post, 'wp_pattern_category' );
			$categories = is_array( $categories ) ? $categories : array();
			$is_synced  = 'unsynced' !== get_post_meta( $post->ID, 'wp_pattern_sync_status', true );
			$patterns[] = array(
				'item'       => array(
					'name'        => self::USER_PATTERN_PREFIX . $post->ID,
					'title'       => $post->post_title,
					'description' => $post->post_excerpt,
					'categories'  => wp_list_pluck( $categories, 'slug' ),
					'synced'      => $is_synced,
				),
				'source'     => $is_synced ? get_comment_delimited_block_content( 'core/block', array( 'ref' => $post->ID ), '' ) : $post->post_content,
				'keywords'   => wp_list_pluck( $categories, 'name' ),
				'insertable' => true,
			);
		}
		return $patterns;
	}

	/**
	 * Returns what is needed to use a pattern.
	 *
	 * The editor also updates outdated blocks when it inserts a pattern, and many themes have them.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Content of the pattern.
	 * @return array{content: string} More properties for the pattern.
	 */
	private function get_pattern_details( string $content ): array {
		// The editor also gets the content of the patterns inside of a pattern, instead of references.
		if ( has_block( 'core/pattern', $content ) ) {
			$content = serialize_blocks( resolve_pattern_blocks( parse_blocks( $content ) ) );
		}
		return array( 'content' => WP_Block_Markup::update( trim( $content ) ) );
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
		$settings = wp_get_global_settings();
		$tokens   = array();
		foreach ( $this->get_presets() as $type => $preset ) {
			if ( $types && ! in_array( $type, $types, true ) ) {
				continue;
			}

			$origins = _wp_array_get( $settings, $preset['path'], array() );
			// Themes can hide the default ones in the editor.
			if ( $preset['prevent_override'] && ! _wp_array_get( $settings, $preset['prevent_override'], true ) ) {
				unset( $origins['default'] );
			}

			// The later ones replace the ones before.
			$by_slug = array();
			foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
				$by_slug = array_replace( $by_slug, array_column( $origins[ $origin ] ?? array(), null, 'slug' ) );
			}

			foreach ( $by_slug as $slug => $values ) {
				$value = $values[ $preset['value_key'] ] ?? null;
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

		return array(
			'tokens' => $tokens,
			'layout' => (object) array_filter(
				array(
					'content_size' => $settings['layout']['contentSize'] ?? null,
					'wide_size'    => $settings['layout']['wideSize'] ?? null,
				)
			),
		);
	}

	/**
	 * Returns the presets that `theme.json` supports, by the name in their CSS custom property.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, array{path: string[], prevent_override: string[]|false, value_key: string}> Presets.
	 */
	private function get_presets(): array {
		$presets = array();
		foreach ( WP_Theme_JSON::PRESETS_METADATA as $preset ) {
			// The presets without a custom property or a key for the value are the duotones and font sizes.
			$type             = $preset['css_vars'] ? str_replace( array( '--wp--preset--', '--$slug' ), '', $preset['css_vars'] ) : end( $preset['path'] );
			$presets[ $type ] = array(
				'path'             => $preset['path'],
				'prevent_override' => $preset['prevent_override'],
				'value_key'        => $preset['value_key'] ?? ( 'duotone' === $type ? 'colors' : 'size' ),
			);
		}
		return $presets;
	}
}
