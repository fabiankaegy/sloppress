<?php
/**
 * Abilities API: WP_Abilities_Styles class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the abilities that read and change the look of the whole site.
 *
 * These are the global styles of `theme.json`. The values have the format of the `style` attribute of a block.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Styles {

	/**
	 * Blocks that show an element, so that they can have a value of their own for it.
	 *
	 * @since 7.3.0
	 */
	private const BLOCKS_OF_ELEMENTS = array(
		'heading' => array( 'core/heading', 'core/post-title', 'core/site-title', 'core/query-title', 'core/comments-title', 'core/term-name' ),
		'button'  => array( 'core/button', 'core/search', 'core/file', 'core/post-comments-form', 'core/loginout' ),
	);

	/**
	 * Attributes that also set a style, by the path of the style.
	 *
	 * @since 7.3.0
	 */
	private const ATTRIBUTES = array(
		'color.text'            => array( 'textColor' ),
		'color.background'      => array( 'backgroundColor', 'gradient' ),
		'color.gradient'        => array( 'backgroundColor', 'gradient' ),
		'border.color'          => array( 'borderColor' ),
		'typography.fontSize'   => array( 'fontSize' ),
		'typography.fontFamily' => array( 'fontFamily' ),
	);

	/**
	 * How many posts to look at for blocks with their own values.
	 *
	 * @since 7.3.0
	 */
	private const MAX_POSTS = 1000;

	/**
	 * How many places with their own value to name.
	 *
	 * @since 7.3.0
	 */
	private const MAX_PLACES = 10;

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$target = array(
			'element' => array(
				'type'        => 'string',
				'enum'        => array_keys( WP_Theme_JSON::ELEMENTS ),
				'description' => __( 'A part that many blocks have, such as every heading, button, or link.' ),
			),
			'block'   => array(
				'type'        => 'string',
				'description' => __( 'All blocks of a type, such as `core/quote`. With `element`, only this element in them.' ),
			),
			'variation' => array(
				'type'        => 'string',
				'description' => __( 'Only for `block`: one of its styles, such as `outline`.' ),
			),
			'size'    => array(
				'type'        => 'string',
				'description' => __( 'Only at a screen size of `core/design-tokens-get`, such as `@mobile`.' ),
			),
			'state'   => array(
				'type'        => 'string',
				'description' => __( 'Only in a state, such as `:hover`.' ),
			),
		);

		wp_register_ability(
			'core/styles-get',
			array(
				'label'                 => __( 'Get Styles of the Site' ),
				'description'           => __( 'Returns the look of the whole site: the styles of all headings, buttons, and links, and of each type of block. Without a target, returns the basic styles, the elements, and the names of the blocks and styles that have their own. `changed` is what this site changed in the styles of its theme.' ),
				'category'              => 'site',
				'input_schema'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => $target,
					'default'              => array(),
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'styles'  => array( 'type' => 'object' ),
						'changed' => array( 'type' => 'object' ),
						'blocks'  => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'states'  => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
				'execute_callback'      => static fn( $input = array() ) => self::get( rest_sanitize_object( $input ) ),
				'required_capabilities' => array( 'edit_theme_options' ),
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

		wp_register_ability(
			'core/styles-update',
			array(
				'label'                 => __( 'Update Styles of the Site' ),
				'description'           => __( 'Changes the look of the whole site at once, also for what someone writes later: the color of all headings, what buttons look like when someone points at them, the spacing of a block, or the value of a color of the theme. Visitors see it immediately. Prefer the tokens of `core/design-tokens-get`, such as `var:preset|color|contrast`, over your own values. Send all changes in one call: either all of them are saved, or none. `exceptions` in the answer has the places that have a value of their own, so they do not look different now, and `low_contrast` where a text is hard to read. Tell the person about both.' ),
				'category'              => 'site',
				'input_schema'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'minProperties'        => 1,
					'properties'           => array(
						'changes' => array(
							'type'     => 'array',
							'minItems' => 1,
							'items'    => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'style' ),
								'properties'           => $target + array(
									'style' => array(
										'type'        => 'object',
										'description' => __( 'Only what is different, in the format of the `style` attribute of a block, such as `{"color":{"text":"var:preset|color|contrast"}}`. Null goes back to the value of the theme. Without a target, it is for the whole page.' ),
									),
								),
							),
						),
						'tokens'  => array(
							'type'        => 'array',
							'minItems'    => 1,
							'description' => __( 'New values for tokens that exist. They change everywhere they are used.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'type', 'slug', 'value' ),
								'properties'           => array(
									'type'  => array(
										'type' => 'string',
										'enum' => array( 'color', 'gradient', 'font-size', 'spacing', 'shadow' ),
									),
									'slug'  => array( 'type' => 'string' ),
									'value' => array( 'type' => 'string' ),
								),
							),
						),
						'undo'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'The `revision` of a change that should be taken back. Not together with other changes.' ),
						),
					),
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'changed'    => array(
							'type'        => 'object',
							'description' => __( 'Everything that this site changed in the styles of its theme.' ),
						),
						'exceptions' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
						'low_contrast' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Where the text is hard to read now.' ),
						),
						'hint'       => array( 'type' => 'string' ),
						'revision'   => array(
							'type'        => 'integer',
							'description' => __( 'The change, for `undo`.' ),
						),
					),
				),
				'execute_callback'      => static fn( $input ) => self::update( json_decode( wp_json_encode( $input ), true ) ),
				'required_capabilities' => array( 'edit_theme_options' ),
				'meta'                  => array(
					'annotations' => array(
						'readonly'    => false,
						// There is a revision of what it was before.
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Returns styles.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, string> $input Target.
	 * @return array<string, mixed>|WP_Error Output of the ability.
	 */
	private static function get( array $input ) {
		WP_Block_Markup::load();
		$all     = WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data()['styles'] ?? array();
		$changed = WP_Theme_JSON_Resolver::get_user_data()->get_raw_data()['styles'] ?? array();
		if ( ! $input ) {
			$blocks = array();
			foreach ( $all['blocks'] ?? array() as $name => $styles ) {
				if ( array_diff_key( $styles, array( 'variations' => true ) ) ) {
					$blocks[] = $name;
				}
				foreach ( array_keys( $styles['variations'] ?? array() ) as $variation ) {
					$blocks[] = "{$name}, {$variation}";
				}
			}
			return array(
				'styles'  => (object) array_diff_key( $all, array( 'blocks' => true ) ),
				'changed' => (object) $changed,
				'blocks'  => $blocks,
			);
		}

		$path = self::get_path( $input );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$output = array(
			'styles'  => (object) _wp_array_get( $all, $path, array() ),
			'changed' => (object) _wp_array_get( $changed, $path, array() ),
		);
		$states = isset( $input['block'] ) && ! isset( $input['element'] )
			? array_merge( WP_Theme_JSON::VALID_BLOCK_PSEUDO_SELECTORS[ $input['block'] ] ?? array(), WP_Theme_JSON::get_block_custom_states( $input['block'] ) )
			: WP_Theme_JSON::VALID_ELEMENT_PSEUDO_SELECTORS[ $input['element'] ?? '' ] ?? array();
		return $states ? $output + array( 'states' => $states ) : $output;
	}

	/**
	 * Changes styles.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed>|WP_Error Output of the ability, or an error if nothing was saved.
	 */
	private static function update( array $input ) {
		WP_Block_Markup::load();
		if ( isset( $input['undo'] ) && count( $input ) > 1 ) {
			return self::get_error( 'invalid_edit', __( '`undo` can not be together with other changes.' ) );
		}

		$id = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			return self::get_error( 'styles_not_found', __( 'The styles of this site can not be changed.' ) );
		}
		return WP_Abilities_Content_Blocks::run_alone(
			array( 'where' => compact( 'id' ) ),
			static function () use ( $id, $input ) {
				$post   = get_post( $id );
				$change = isset( $input['undo'] ) ? WP_Abilities_Content_Blocks::get_undo( $post, $input['undo'] ) : self::apply( $post, $input );
				if ( is_wp_error( $change ) ) {
					return $change;
				}
				$output = array();
				if ( $change['content'] !== $post->post_content ) {
					$revision = WP_Abilities_Content_Blocks::save( $post, $change['content'], $change['summary'] );
					if ( is_wp_error( $revision ) ) {
						return $revision;
					}
					$output = $revision ? compact( 'revision' ) : array();
					WP_Theme_JSON_Resolver::clean_cached_data();
					wp_clean_theme_json_cache();
					WP_Abilities_Content_Blocks::report_change(
						'update',
						$post,
						$revision ? array(
							'revision' => $revision,
							'undo'     => array(
								'ability' => 'core/styles-update',
								'input'   => array( 'undo' => $revision ),
							),
						) : array()
					);
				}

				$exceptions = self::find_exceptions( $input['changes'] ?? array() );
				$hint       = self::find_equal_tokens( $input['changes'] ?? array() );

				$low_contrast = self::find_low_contrast( $input['changes'] ?? array() );
				return array( 'changed' => (object) ( WP_Theme_JSON_Resolver::get_user_data()->get_raw_data()['styles'] ?? array() ) )
					+ ( $exceptions ? compact( 'exceptions' ) : array() )
					+ ( $low_contrast ? compact( 'low_contrast' ) : array() )
					+ ( $hint ? compact( 'hint' ) : array() )
					+ $output;
			}
		);
	}

	/**
	 * Applies changes to the content of the post with the styles.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, string>|WP_Error The new `content` and a `summary`, or an error.
	 */
	private static function apply( WP_Post $post, array $input ) {
		$config = json_decode( $post->post_content, true );
		if ( ! is_array( $config ) || empty( $config['isGlobalStylesUserThemeJSON'] ) ) {
			$config = array(
				'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
				'isGlobalStylesUserThemeJSON' => true,
			);
		}
		$before    = $config;
		$summaries = array();
		$errors    = new WP_Error();

		foreach ( $input['changes'] ?? array() as $index => $change ) {
			$path = self::get_path( $change );
			if ( is_wp_error( $path ) ) {
				$errors->add( $path->get_error_code(), "changes[{$index}]: " . $path->get_error_message() );
				continue;
			}
			if ( array_key_exists( 'css', $change['style'] ) ) {
				$errors->add( 'unsupported_style', "changes[{$index}].style.css: " . __( 'CSS can only be changed in the editor, because nothing can check what it does. It is also no way to show something only to some people, such as prices for members: what CSS hides is still on the page, and everybody can find it.' ) );
				continue;
			}
			foreach ( self::find_unknown_tokens( $change['style'], "changes[{$index}].style" ) as $message ) {
				$errors->add( 'unknown_value', $message );
			}
			$path = array_merge( array( 'styles' ), $path );
			_wp_array_set( $config, $path, self::merge( _wp_array_get( $config, $path, array() ), $change['style'] ) );
			$summaries[] = self::describe( $change );
		}
		foreach ( $input['tokens'] ?? array() as $index => $token ) {
			$metadata = WP_Block_Design_Tokens::get_types()[ $token['type'] ];
			$settings = WP_Theme_JSON_Resolver::get_merged_data()->get_settings();
			$origins  = _wp_array_get( $settings, $metadata['path'], array() );
			$found    = false;
			foreach ( array( 'custom', 'theme', 'default' ) as $origin ) {
				$presets = _wp_array_get( $config, array_merge( array( 'settings' ), $metadata['path'], array( $origin ) ), $origins[ $origin ] ?? array() );
				$key     = array_search( $token['slug'], array_column( $presets, 'slug' ), true );
				if ( false !== $key ) {
					$presets                               = array_values( $presets );
					$presets[ $key ][ $metadata['value_key'] ] = $token['value'];
					_wp_array_set( $config, array_merge( array( 'settings' ), $metadata['path'], array( $origin ) ), $presets );
					$summaries[] = "{$token['type']} {$token['slug']}";
					$found       = true;
					break;
				}
			}
			if ( ! $found ) {
				/* translators: 1: Type of a design token, such as "color". 2: Slug of a design token. */
				$errors->add( 'unknown_value', "tokens[{$index}].slug: " . sprintf( __( 'This site has no %1$s with the slug "%2$s".' ), $token['type'], $token['slug'] ) . ' ' . __( 'It has:' ) . ' ' . implode( ', ', array_keys( WP_Block_Design_Tokens::get( $token['type'] ) ) ) . '.' );
			}
		}

		// WordPress leaves out what it does not know, without a word.
		$get_messages = static fn( array $data ): array => array_column( WP_Theme_JSON_Sanitizer::collect( static fn() => new WP_Theme_JSON( $data, 'custom' ) ), 'message' );
		foreach ( array_diff( $get_messages( $config ), $get_messages( $before ) ) as $message ) {
			$errors->add( 'unsupported_style', $message );
		}
		if ( ! $errors->has_errors() ) {
			$config = array_filter( self::remove_empty( $config ), static fn( $value ) => array() !== $value );
			// The same flags as in WP_REST_Global_Styles_Controller.
			return array(
				'content' => $config === $before ? $post->post_content : wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ),
				/* translators: %s: List of what was changed, for example "heading: color.text". */
				'summary' => sprintf( __( 'Changed styles: %s.' ), wp_sprintf( '%l', $summaries ) ),
			);
		}
		$errors->add_data( array( 'status' => 400 ) );
		return $errors;
	}

	/**
	 * Returns where the styles of a target are.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $target Target.
	 * @return string[]|WP_Error Keys in `styles`, or an error if there is no such target.
	 */
	private static function get_path( array $target ) {
		$path  = array();
		$size  = isset( $target['size'] ) ? '@' . ltrim( $target['size'], '@' ) : null;
		$state = $target['state'] ?? null;
		if ( null !== $state && preg_match( '/^[a-z]/', $state ) ) {
			$state = ":{$state}";
		}
		$sizes = array_keys( WP_Theme_JSON::get_viewport_media_queries( wp_get_global_settings( array( 'viewport' ) ) ) );
		if ( null !== $size && ! in_array( $size, $sizes, true ) ) {
			/* translators: %s: Name of a screen size, such as "@mobile". */
			return self::get_error( 'unknown_value', sprintf( __( 'This site has no screen size with the name "%s".' ), $size ) . ' ' . __( 'It has:' ) . ' ' . implode( ', ', $sizes ) . '.' );
		}

		$block = $target['block'] ?? null;
		if ( null !== $block ) {
			$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $block );
			if ( ! $block_type ) {
				$names = array_map( static fn( WP_Block_Type $type ): array => array_merge( array( $type->title ), $type->keywords ), WP_Block_Type_Registry::get_instance()->get_all_registered() );
				return self::get_error( 'unknown_block', __( 'There is no block with this name.' ) . WP_Block_Type_Details::suggest( $block, $names ) );
			}
			array_push( $path, 'blocks', $block );
			if ( isset( $target['variation'] ) ) {
				$variations = array_keys( WP_Block_Type_Details::get_styles( $block_type ) );
				if ( ! in_array( $target['variation'], $variations, true ) ) {
					/* translators: %s: Name of a block style. */
					return self::get_error( 'unknown_value', sprintf( __( 'This block has no style with the name "%s".' ), $target['variation'] ) . ' ' . __( 'It has:' ) . ' ' . implode( ', ', $variations ) . '.' );
				}
				array_push( $path, 'variations', $target['variation'] );
			}
		} elseif ( isset( $target['variation'] ) ) {
			return self::get_error( 'invalid_edit', __( '`variation` needs `block`.' ) );
		}
		if ( null !== $block && null !== $size ) {
			$path[] = $size;
		}
		if ( isset( $target['element'] ) ) {
			array_push( $path, 'elements', $target['element'] );
		}
		if ( null === $block && null !== $size ) {
			$path[] = $size;
		}
		if ( null !== $state ) {
			$path[] = $state;
		}
		return $path;
	}

	/**
	 * Merges a change into styles.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $styles Styles.
	 * @param array $change Change. Null removes a value.
	 * @return array Styles.
	 */
	private static function merge( $styles, array $change ): array {
		$styles = is_array( $styles ) ? $styles : array();
		foreach ( $change as $key => $value ) {
			if ( null === $value ) {
				unset( $styles[ $key ] );
			} else {
				$styles[ $key ] = is_array( $value ) ? self::merge( $styles[ $key ] ?? array(), $value ) : $value;
			}
		}
		return $styles;
	}

	/**
	 * Removes parts of the styles that have nothing in them.
	 *
	 * @since 7.3.0
	 *
	 * @param array $values Values.
	 * @return array Values.
	 */
	private static function remove_empty( array $values ): array {
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) && $value && ! wp_is_numeric_array( $value ) ) {
				$values[ $key ] = self::remove_empty( $value );
			}
			if ( array() === $values[ $key ] ) {
				unset( $values[ $key ] );
			}
		}
		return $values;
	}

	/**
	 * Returns the single values of a style, by their path.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $style  Style.
	 * @param string $prefix Optional. Start of the path. Default empty string.
	 * @return array<string, mixed> Values, such as `color.text`.
	 */
	private static function flatten( array $style, string $prefix = '' ): array {
		$values = array();
		foreach ( $style as $key => $value ) {
			$values += is_array( $value ) ? self::flatten( $value, "{$prefix}{$key}." ) : array( "{$prefix}{$key}" => $value );
		}
		return $values;
	}

	/**
	 * Finds design tokens that do not exist.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $style Style.
	 * @param string $path  Where the style is.
	 * @return string[] Messages.
	 */
	private static function find_unknown_tokens( array $style, string $path ): array {
		$messages = array();
		foreach ( self::flatten( $style ) as $key => $value ) {
			if ( ! is_string( $value ) || ! preg_match( '/^var:preset\|([^|]+)\|([^|]+)$/', $value, $matches ) || WP_Block_Design_Tokens::exists( $matches[1], $matches[2] ) ) {
				continue;
			}
			$types      = WP_Block_Design_Tokens::get_types();
			$names      = isset( $types[ $matches[1] ] ) ? array_keys( WP_Block_Design_Tokens::get( $matches[1] ) ) : array_keys( $types );
			$messages[] = "{$path}.{$key}: " . ( isset( $types[ $matches[1] ] )
				/* translators: 1: Type of a design token, such as "color". 2: Slug of a design token. */
				? sprintf( __( 'This site has no %1$s with the slug "%2$s".' ), $matches[1], $matches[2] )
				/* translators: %s: Type of a design token. */
				: sprintf( __( 'There are no design tokens with the type "%s".' ), $matches[1] ) ) . ' ' . __( 'There are:' ) . ' ' . implode( ', ', $names ) . '.';
		}
		return $messages;
	}

	/**
	 * Says if there is a token with the same value, which would follow the design.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $changes Changes.
	 * @return string Hint, or an empty string.
	 */
	private static function find_equal_tokens( array $changes ): string {
		$tokens = array();
		foreach ( array( 'color', 'font-size', 'spacing' ) as $type ) {
			$value_key = WP_Block_Design_Tokens::get_types()[ $type ]['value_key'];
			foreach ( WP_Block_Design_Tokens::get( $type ) as $slug => $token ) {
				$tokens += is_string( $token[ $value_key ] ?? null ) ? array( strtolower( $token[ $value_key ] ) => "var:preset|{$type}|{$slug}" ) : array();
			}
		}
		$found = array();
		foreach ( $changes as $change ) {
			foreach ( self::flatten( $change['style'] ) as $value ) {
				$token = is_string( $value ) ? $tokens[ strtolower( $value ) ] ?? null : null;
				if ( $token ) {
					$found[] = "`{$value}` = `{$token}`";
				}
			}
		}
		/* translators: %s: List of values with their tokens. */
		return $found ? sprintf( __( 'The theme has tokens with the same values: %s. Use them instead, so that they follow a change of the design.' ), implode( ', ', array_unique( $found ) ) ) : '';
	}

	/**
	 * Finds where a change does not show, because something has a value of its own.
	 *
	 * That is a narrower rule in the styles, such as the one for a section in another color, or a block in content.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $changes Changes.
	 * @return array[] Places. In the styles, with the target. In content, with how many blocks there are, and in which items.
	 */
	private static function find_exceptions( array $changes ): array {
		$exceptions = array();
		$styles     = WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data()['styles'] ?? array();
		foreach ( $changes as $change ) {
			$element    = $change['element'] ?? null;
			$block      = $change['block'] ?? null;
			$properties = array_keys( array_filter( self::flatten( $change['style'] ), static fn( $value ) => null !== $value ) );
			if ( ! $properties || ( ! $element && ! $block ) ) {
				// Everything on the page can have something else than the page.
				continue;
			}
			$names  = $element && ! $block ? self::BLOCKS_OF_ELEMENTS[ $element ] ?? array() : ( $element ? array() : array( $block ) );
			$places = array();
			foreach ( self::find_rules( $styles, $element, $names, (string) $block ) as $place => $rule ) {
				$own = array_intersect( $properties, array_keys( self::flatten( $rule ) ) );
				// The same target is the change itself.
				if ( $own ) {
					$places[] = $place;
				}
			}
			if ( $places ) {
				$exceptions[] = array(
					'change'    => self::describe( $change ),
					'in_styles' => array_slice( $places, 0, 2 * self::MAX_PLACES ),
				);
			}
			$in_content = self::find_blocks( $names, $element, $properties );
			if ( $in_content ) {
				$exceptions[] = array( 'change' => self::describe( $change ) ) + $in_content;
			}
		}
		return $exceptions;
	}

	/**
	 * Finds rules in the styles that are for fewer places than the target of a change.
	 *
	 * @since 7.3.0
	 *
	 * @param array       $styles  Styles of the site.
	 * @param string|null $element Element of the change.
	 * @param string[]    $names   Blocks that show it.
	 * @param string      $block   Block of the change, or an empty string.
	 * @return array<string, array> Styles by the name of the place.
	 */
	private static function find_rules( array $styles, ?string $element, array $names, string $block ): array {
		$elements = 'heading' === $element ? array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) : array();
		$rules    = array();
		foreach ( $block ? array() : $elements as $name ) {
			$rules[ $name ] = $styles['elements'][ $name ] ?? array();
		}
		foreach ( $styles['blocks'] ?? array() as $name => $rule ) {
			$places = array( $name => $rule );
			foreach ( $rule['variations'] ?? array() as $variation => $styles_of_variation ) {
				$places[ "{$name}, {$variation}" ] = $styles_of_variation;
			}
			foreach ( $places as $place => $values ) {
				$is_target = $block === $name && ! str_contains( $place, ', ' );
				if ( in_array( $name, $names, true ) && ! $is_target ) {
					$rules[ $place ] = array_diff_key( $values, array_flip( array( 'elements', 'variations', 'blocks' ) ) );
				}
				foreach ( $element && ( ! $block || $block === $name ) && ! $is_target ? array_merge( array( $element ), $elements ) : array() as $inner ) {
					if ( isset( $values['elements'][ $inner ] ) ) {
						$rules[ "{$place}: {$inner}" ] = $values['elements'][ $inner ];
					}
				}
			}
		}
		return $rules;
	}

	/**
	 * Finds blocks in content that have a value of their own.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string[]    $names      Names of the blocks that a change is about.
	 * @param string|null $element    Element that a change is about, which the blocks around it can also set.
	 * @param string[]    $properties Paths of the values, such as `color.text`.
	 * @return array{blocks?: int, items?: array[]} How many blocks there are, and the first items with one. Empty if there are none.
	 */
	private static function find_blocks( array $names, ?string $element, array $properties ): array {
		global $wpdb;

		$conditions = array();
		foreach ( $names as $name ) {
			$conditions[] = $wpdb->prepare( 'post_content LIKE %s', '%<!-- wp:' . $wpdb->esc_like( str_replace( 'core/', '', $name ) ) . ' {%' );
		}
		if ( $element ) {
			$conditions[] = $wpdb->prepare( 'post_content LIKE %s', '%"elements":{%"' . $wpdb->esc_like( $element ) . '":{%' );
		}
		if ( ! $conditions ) {
			return array();
		}
		$types = array_merge( get_post_types( array( 'public' => true ) ), WP_Abilities_Design_Content::without_templates( WP_Abilities_Design_Content::TYPES ) );
		$types = implode( ', ', array_map( static fn( string $type ): string => $wpdb->prepare( '%s', $type ), array_diff( $types, array( 'attachment' ) ) ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Each part is prepared.
		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( {$types} ) AND post_status NOT IN ( 'trash', 'auto-draft' ) AND ( " . implode( ' OR ', $conditions ) . ' ) ORDER BY ID DESC LIMIT ' . self::MAX_POSTS );

		$count = static function ( array $blocks ) use ( &$count, $names, $element, $properties ): int {
			$found = 0;
			foreach ( $blocks as $block ) {
				$style = $block['attrs']['style'] ?? array();
				$own   = in_array( $block['blockName'], $names, true ) ? $style : array();
				$inner = $element ? $style['elements'][ $element ] ?? array() : array();
				foreach ( $properties as $property ) {
					$path       = explode( '.', $property );
					$attributes = $own || in_array( $block['blockName'], $names, true ) ? array_filter( array_intersect_key( $block['attrs'], array_flip( self::ATTRIBUTES[ $property ] ?? array() ) ) ) : array();
					if ( $attributes || null !== _wp_array_get( $own, $path ) || null !== _wp_array_get( $inner, $path ) ) {
						++$found;
						break;
					}
				}
				$found += $count( $block['innerBlocks'] );
			}
			return $found;
		};

		_prime_post_caches( $ids, false, false );
		$posts = array_filter( array_merge( array_map( 'get_post', $ids ), WP_Abilities_Design_Content::get_all( array( 'wp_template', 'wp_template_part' ) ) ) );
		$all   = 0;
		$items = array();
		foreach ( $posts as $post ) {
			$found = $count( parse_blocks( $post->post_content ) );
			$all  += $found;
			// The number has everything, but names are only for people who can read the item.
			if ( $found && count( $items ) < self::MAX_PLACES && WP_Abilities_Design_Content::can_edit( $post ) ) {
				$items[] = array(
					'type'  => $post->post_type,
					'id'    => WP_Abilities_Design_Content::get_id( $post ),
					'title' => $post->post_title,
				);
			}
		}
		return $all ? array(
			'blocks' => $all,
			'items'  => $items,
		) : array();
	}

	/**
	 * Finds where people can hardly read a text after a change of colors.
	 *
	 * Sections with a background of their own are the usual case: a color for all headings also counts there.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $changes Changes.
	 * @return string[] Places, with the contrast.
	 */
	private static function find_low_contrast( array $changes ): array {
		$styles = WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data()['styles'] ?? array();
		$places = array();
		foreach ( $changes as $change ) {
			$path = self::get_path( $change );
			if ( empty( $change['style']['color'] ) || is_wp_error( $path ) ) {
				continue;
			}
			$element = $change['element'] ?? null;
			$rule    = _wp_array_get( $styles, $path, array() );
			$base    = isset( $change['state'] ) ? _wp_array_get( $styles, array_slice( $path, 0, -1 ), array() ) : array();
			$text    = $rule['color']['text'] ?? $base['color']['text'] ?? $styles['color']['text'] ?? null;
			$own     = $rule['color']['background'] ?? $base['color']['background'] ?? null;
			// What is around it: the section or the block that the target is in, or the page.
			$block   = $styles['blocks'][ $change['block'] ?? '' ] ?? array();
			$section = $block['variations'][ $change['variation'] ?? '' ]['color']['background'] ?? $block['color']['background'] ?? $styles['color']['background'] ?? null;
			// Large texts need less. The numbers are from WCAG 2.
			$needed = in_array( $element, array( 'heading', 'h1', 'h2', 'h3', 'button' ), true ) ? 3 : 4.5;
			$add    = static function ( string $place, $color, $background ) use ( &$places, $needed ): void {
				$contrast = self::get_contrast( $color, $background );
				if ( null !== $contrast && $contrast < $needed ) {
					/* translators: 1: Place, such as "heading in section-4 (core/group)". 2: Contrast. 3: Contrast that is needed. */
					$places[] = sprintf( __( '%1$s: the contrast is %2$s, and should be at least %3$s' ), $place, number_format( $contrast, 1 ), $needed );
				}
			};
			$add( self::describe( array_replace( $change, array( 'style' => array() ) ) ), $text, $own ?? $section );
			if ( null !== $own || ! $element || isset( $change['block'] ) ) {
				continue;
			}
			// Several blocks usually have the same style.
			$sections = array();
			foreach ( $styles['blocks'] ?? array() as $name => $block ) {
				foreach ( $block['variations'] ?? array() as $variation => $section ) {
					$background = $section['color']['background'] ?? null;
					if ( is_string( $background ) && ! isset( $section['elements'][ $element ]['color']['text'] ) ) {
						$sections[ $variation ][ $background ][] = $name;
					}
				}
			}
			foreach ( $sections as $variation => $backgrounds ) {
				foreach ( $backgrounds as $background => $names ) {
					$add( "{$element} in {$variation} (" . implode( ', ', $names ) . ')', $text, $background );
				}
			}
		}
		return array_slice( array_values( array_unique( $places ) ), 0, 2 * self::MAX_PLACES );
	}

	/**
	 * Returns the contrast of two colors.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $first  Color, or a design token.
	 * @param mixed $second Color, or a design token.
	 * @return float|null Contrast from 1 to 21, or null if one of them is not a hex color.
	 */
	private static function get_contrast( $first, $second ): ?float {
		$luminances = array();
		foreach ( array( $first, $second ) as $color ) {
			if ( is_string( $color ) && preg_match( '/^(?:var:preset\|color\||var\(--wp--preset--color--)([^|)]+)\)?$/', $color, $matches ) ) {
				$color = WP_Block_Design_Tokens::get( 'color' )[ $matches[1] ]['color'] ?? null;
			}
			if ( ! is_string( $color ) || ! preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $color ) ) {
				return null;
			}
			$hex          = substr( $color, 1 );
			$channels     = str_split( 3 === strlen( $hex ) ? preg_replace( '/./', '$0$0', $hex ) : $hex, 2 );
			$channels     = array_map(
				static function ( string $channel ): float {
					$value = hexdec( $channel ) / 255;
					return $value <= 0.04045 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
				},
				$channels
			);
			$luminances[] = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
		}
		return ( max( $luminances ) + 0.05 ) / ( min( $luminances ) + 0.05 );
	}

	/**
	 * Says in a few words what a change is about.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $change Change.
	 * @return string Text, such as "button :hover: color.background".
	 */
	private static function describe( array $change ): string {
		$target = implode( ' ', array_intersect_key( $change, array_flip( array( 'block', 'variation', 'element', 'size', 'state' ) ) ) );
		$target = $target ? $target : __( 'Page' );
		$style  = implode( ', ', array_keys( self::flatten( $change['style'] ) ) );
		return $style ? "{$target}: {$style}" : $target;
	}

	/**
	 * Returns an error.
	 *
	 * @since 7.3.0
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return WP_Error Error.
	 */
	private static function get_error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => 400 ) );
	}
}
