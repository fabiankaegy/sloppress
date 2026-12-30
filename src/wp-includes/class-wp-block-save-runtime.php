<?php
/**
 * Blocks API: WP_Block_Save_Runtime class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Runs the `save` functions of blocks on the server.
 *
 * The functions themselves are compiled from their JavaScript source when WordPress is
 * built. The result is `WP_Block_Save_Functions` in `wp-includes/blocks/save.php`, which
 * extends this class. See `tools/slopfork/block-save/` for the compiler.
 *
 * This class provides what the compiled code needs: the parts of the block and element
 * packages that depend on the browser, and the parts of JavaScript that work differently in
 * PHP. Methods that are named after a JavaScript function or method behave like it.
 *
 * @since 7.3.0
 *
 * @access private
 */
abstract class WP_Block_Save_Runtime {

	/**
	 * Name of the `save` method for each block, or null for blocks that do not save markup.
	 *
	 * @since 7.3.0
	 * @var array<string, string|null>
	 */
	const BLOCKS = array();

	/**
	 * Blocks that the editor does not save with a `save` function. Their markup is always valid.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	const SPECIAL_BLOCKS = array();

	/**
	 * Methods that return the older versions of each block, or null for ones that are not supported.
	 *
	 * @since 7.3.0
	 * @var array<string, array<string|null>>
	 */
	const DEPRECATED = array();

	/**
	 * Paths in the `style` attribute, with the path of the block support that each one needs, and
	 * whether blocks with the parent of that support have it unless they turn it off.
	 *
	 * @since 7.3.0
	 * @var array<string, array{0: string[], 1: bool}>
	 */
	const STYLE_PROPERTIES = array();

	/**
	 * Tags in a list that the editor does not change when it turns the list into blocks.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	const LIST_TAGS = array( 'a', 'abbr', 'b', 'br', 'cite', 'code', 'del', 'em', 'i', 'ins', 'kbd', 'li', 'mark', 'ol', 'p', 'q', 's', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'ul', 'var' );

	/**
	 * Callbacks added with `addFilter()`, by hook name and priority.
	 *
	 * @since 7.3.0
	 * @var array<string, array<int, callable[]>>|null
	 */
	private static $filters = null;

	/**
	 * The block that is being saved.
	 *
	 * @since 7.3.0
	 * @var array{type: array<string, mixed>, attributes: array<string, mixed>, inner_html: string}
	 */
	private static $block;

	/**
	 * Adds the compiled filters.
	 *
	 * @since 7.3.0
	 */
	abstract protected static function add_filters();

	/**
	 * Renders an HTML element.
	 *
	 * @since 7.3.0
	 *
	 * @param string|null          $type  Tag name, or null to render only the content.
	 * @param array<string, mixed> $props Element properties.
	 * @return string HTML.
	 */
	abstract protected static function render_native_component( $type = null, $props = null );

	/**
	 * Escapes text.
	 *
	 * @since 7.3.0
	 *
	 * @param string $value Text.
	 * @return string HTML.
	 */
	abstract protected static function escape_html( $value = null );

	/**
	 * Returns the current version of a block.
	 *
	 * The attributes are the ones that the block has in the editor. These can be more than in
	 * PHP, because some block supports only add them in JavaScript.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type. Its name has to be a key of `BLOCKS`.
	 * @return array{name: string, attributes: array, supports: array, apiVersion: int, save: Closure|null} Version.
	 */
	public static function get_version( WP_Block_Type $block_type ): array {
		$method = static::BLOCKS[ $block_type->name ] ?? null;
		return self::filter_block_type(
			array(
				'name'       => $block_type->name,
				'attributes' => $block_type->get_attributes(),
				'supports'   => $block_type->supports ?? array(),
				'apiVersion' => $block_type->api_version,
				'save'       => null === $method ? null : self::closure( $method ),
			)
		);
	}

	/**
	 * Checks if a style changes the HTML that a block saves.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type. Its name has to be a key of `BLOCKS`.
	 * @param string        $property   Path in the `style` attribute, such as `spacing.margin`.
	 * @param mixed         $value      Value.
	 * @return bool Whether the outer HTML element gets the style.
	 */
	public static function saves_style( WP_Block_Type $block_type, string $property, $value ): bool {
		foreach ( array_reverse( explode( '.', $property ) ) as $key ) {
			$value = array( $key => $value );
		}
		self::$block = array(
			'type'       => self::get_version( $block_type ),
			'attributes' => array( 'style' => $value ),
			'inner_html' => '',
		);
		return array() !== self::object( self::get_block_props()['style'] ?? null );
	}

	/**
	 * Returns the older versions of a block that the editor recognizes and updates.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type. Its name has to be a key of `BLOCKS`.
	 * @return array[] Versions, in the format of `get_version()`. Can also have `isEligible`, a closure that
	 *                 returns whether the editor updates a block that is also valid in the current version,
	 *                 and `migrate`, a closure for `migrate()`.
	 */
	public static function get_deprecated_versions( WP_Block_Type $block_type ): array {
		$versions = array();
		foreach ( static::DEPRECATED[ $block_type->name ] ?? array() as $method ) {
			if ( null === $method ) {
				continue;
			}
			$versions[] = self::filter_block_type(
				array_replace(
					array(
						'name'       => $block_type->name,
						'attributes' => array(),
						'supports'   => array(),
						'apiVersion' => 1,
						'save'       => null,
					),
					static::$method()
				)
			);
		}
		return $versions;
	}

	/**
	 * Adds the attributes of block supports.
	 *
	 * @since 7.3.0
	 *
	 * @param array $version Version of a block.
	 * @return array Version of a block.
	 */
	private static function filter_block_type( array $version ): array {
		foreach ( self::get_filters( 'blocks.registerBlockType' ) as $callback ) {
			$version = $callback( $version );
		}
		return $version;
	}

	/**
	 * Returns the callbacks of a JavaScript filter, in their order.
	 *
	 * @since 7.3.0
	 *
	 * @param string $hook_name Name of the filter.
	 * @return Closure[] Callbacks.
	 */
	private static function get_filters( string $hook_name ): array {
		if ( null === self::$filters ) {
			self::$filters = array();
			static::add_filters();
		}
		return array_merge( ...self::$filters[ $hook_name ] );
	}

	/**
	 * Returns the markup that a block's JavaScript `save` function returns.
	 *
	 * @since 7.3.0
	 *
	 * @param array                $version    Version of a block, from `get_version()`.
	 * @param array<string, mixed> $attributes Block attributes, including default values.
	 * @param string               $inner_html Optional. Serialized inner blocks. Default empty string.
	 * @return string HTML.
	 */
	public static function save( array $version, array $attributes, string $inner_html = '' ): string {
		if ( null === $version['save'] ) {
			return '';
		}

		// The blocks inside of a pattern instance fill its slots, which are an attribute. See `parseRawBlock()`.
		if ( '' !== $inner_html && 'core/block' === $version['name'] ) {
			$attributes['slots'] = $inner_html;
		}

		self::$block = array(
			'type'       => $version,
			'attributes' => $attributes,
			'inner_html' => $inner_html,
		);

		$element = $version['save']( array( 'attributes' => $attributes ) );

		// Blocks with an older API version do not call `useBlockProps.save()`.
		if ( $version['apiVersion'] < 2 && $element instanceof stdClass ) {
			$element->props = self::get_block_props( $element->props );
		}

		return self::render( $element );
	}

	/**
	 * Updates the attributes and inner blocks of an older version of a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array                $version      Older version, from `get_deprecated_versions()`.
	 * @param array<string, mixed> $attributes   Block attributes, including default values.
	 * @param array[]              $inner_blocks Inner blocks, each with a `name`, `attributes`, `innerBlocks`, and
	 *                                           `originalContent`.
	 * @return array{0: array<string, mixed>, 1: array[]} Attributes and inner blocks.
	 */
	public static function migrate( array $version, array $attributes, array $inner_blocks ): array {
		if ( ! isset( $version['migrate'] ) ) {
			return array( $attributes, $inner_blocks );
		}

		$migrated = $version['migrate']( $attributes, $inner_blocks );
		// Either the attributes, or a list with the attributes and inner blocks.
		if ( array() === $migrated || ! self::is_array( $migrated ) ) {
			$migrated = array( $migrated );
		}
		return array( self::remove_undefined( $migrated[0], $attributes ), $migrated[1] ?? $inner_blocks );
	}

	/**
	 * Removes members that are `undefined` in JavaScript, because JSON does not have them.
	 *
	 * These are `null` here. A value that was `null` before stays.
	 *
	 * @since 7.3.0
	 *
	 * @param array $value  Object or array.
	 * @param mixed $before Optional. The value before a function changed it. Default null.
	 * @return array Object or array.
	 */
	private static function remove_undefined( array $value, $before = null ): array {
		$is_list = self::is_array( $value );
		foreach ( $value as $key => $member ) {
			if ( is_array( $member ) ) {
				$value[ $key ] = self::remove_undefined( $member, $before[ $key ] ?? null );
			} elseif ( null === $member && ! $is_list && ! self::has_own_property( $before, $key ) ) {
				unset( $value[ $key ] );
			}
		}
		return $value;
	}

	/**
	 * Returns the attributes that are stored in the block comment, instead of in the HTML.
	 *
	 * @since 7.3.0
	 *
	 * @param array                $attributes Attributes.
	 * @param array<string, array> $schemas    Attribute schemas of the block.
	 * @return array Attributes, in the order of the schemas.
	 */
	public static function get_comment_attributes( array $attributes, array $schemas ): array {
		$comment_attributes = array();
		foreach ( $schemas as $name => $schema ) {
			$value = $attributes[ $name ] ?? null;
			if (
				null === $value ||
				isset( $schema['source'] ) ||
				'local' === ( $schema['role'] ?? null ) ||
				( isset( $schema['default'] ) && wp_json_encode( $schema['default'] ) === wp_json_encode( $value ) )
			) {
				continue;
			}
			// An empty PHP array would become a list.
			$comment_attributes[ $name ] = array() === $value && 'object' === ( $schema['type'] ?? null ) ? new stdClass() : $value;
		}
		return $comment_attributes;
	}

	/* Blocks: arrays with a `name`, `attributes`, and `innerBlocks`. */

	protected static function create_block( $name, $attributes = null, $inner_blocks = null ) {
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( ! $block_type || ! array_key_exists( $name, static::BLOCKS ) ) {
			throw new LogicException( "The block {$name} cannot be created on the server." );
		}

		$sanitized = array();
		foreach ( self::get_version( $block_type )['attributes'] as $key => $schema ) {
			$value = $attributes[ $key ] ?? $schema['default'] ?? null;
			if ( is_string( $value ) && 'rich-text' === ( $schema['type'] ?? null ) ) {
				$root = WP_Block_HTML_Node::parse( $value );
				if ( ! $root ) {
					throw new LogicException( 'This HTML is not supported.' );
				}
				$value = $root->get_inner_html();
			}
			if ( null !== $value ) {
				$sanitized[ $key ] = $value;
			}
		}
		return array(
			'name'        => $name,
			'attributes'  => self::remove_undefined( $sanitized ),
			'innerBlocks' => $inner_blocks ?? array(),
		);
	}

	protected static function parse_with_attribute_schema( $html, $schema ) {
		$root = WP_Block_HTML_Node::parse( self::string( $html ) );
		if ( ! $root ) {
			throw new LogicException( 'This HTML is not supported.' );
		}
		return $root->get_value( $schema );
	}

	protected static function replace_post_template_block( $inner_blocks, $replacement ) {
		foreach ( $inner_blocks as $index => $block ) {
			if ( 'core/post-template' === $block['name'] ) {
				$inner_blocks[ $index ] = $replacement;
			} else {
				$inner_blocks[ $index ]['innerBlocks'] = self::replace_post_template_block( $block['innerBlocks'], $replacement );
			}
		}
		return $inner_blocks;
	}

	/**
	 * Turns the HTML of a list into blocks.
	 *
	 * The editor converts it like pasted HTML, and repairs it. This only supports HTML that does
	 * not need that, except for consecutive nested lists.
	 */
	protected static function migrate_to_list_v2( $attributes ) {
		$html = $attributes['values'] ?? '';
		$root = WP_Block_HTML_Node::parse( "<ul>{$html}</ul>" );
		if ( ! $root || preg_match( '~<!--|\[(?:audio|caption|embed|gallery|video)\b~', $html ) ) {
			throw new LogicException( 'This list is not supported.' );
		}

		$list = self::create_list_block(
			$root->get_children()[0]->get_children(),
			array(
				'ordered'  => $attributes['ordered'] ?? null,
				'start'    => $attributes['start'] ?? null,
				'reversed' => self::truthy( $attributes['reversed'] ?? null ) ? true : null,
				'type'     => $attributes['type'] ?? null,
			)
		);
		return array(
			array_replace( self::omit( $attributes, array( 'values', 'start', 'reversed', 'ordered', 'type' ) ), $list['attributes'] ),
			$list['innerBlocks'],
		);
	}

	private static function create_list_block( $items, $attributes ) {
		$blocks = array();
		foreach ( $items as $item ) {
			if ( null === $item->get_tag() ) {
				continue;
			}

			$content      = '';
			$nested       = null;
			$nested_items = array();
			foreach ( $item->get_children() as $node ) {
				if ( ! in_array( $node->get_tag(), array( 'ol', 'ul' ), true ) ) {
					$is_supported = ! $nested || ( null === $node->get_tag() && '' === self::trim( $node->get_text() ) );
					// The editor does not escape text again here, so `&lt;b&gt;` becomes a tag. That is not safe.
					$content .= $node->get_outer_html();
				} else {
					$children = array_filter(
						$node->get_children(),
						static function ( $child ) {
							return null !== $child->get_tag();
						}
					);
					// The old list block made a list for each item. The editor merges these.
					$is_supported = ! $nested || ( $nested->get_tag() === $node->get_tag() && 1 === count( $children ) );
					$nested       = $nested ?? $node;
					array_push( $nested_items, ...$children );
				}
				if ( ! $is_supported ) {
					throw new LogicException( 'This list is not supported.' );
				}
			}
			$content = self::trim( $content );
			if ( 'li' !== $item->get_tag() || ( $nested && '' === $content ) || $item->has_other_tags( self::LIST_TAGS ) ) {
				throw new LogicException( 'This list is not supported.' );
			}

			$blocks[] = $nested
				? self::create_block(
					'core/list-item',
					array( 'content' => $content ),
					array(
						self::create_list_block(
							$nested_items,
							array(
								'ordered'  => 'ol' === $nested->get_tag(),
								'anchor'   => $nested->get_attribute( 'id' ),
								'start'    => $nested->get_attribute( 'start' ),
								'reversed' => null === $nested->get_attribute( 'reversed' ) ? null : true,
								'type'     => $nested->get_attribute( 'type' ),
							)
						),
					)
				)
				: self::create_block( 'core/list-item', array( 'content' => $item->get_inner_html() ) );
		}

		$attributes['start'] = self::truthy( $attributes['start'] ) ? self::parse_int( $attributes['start'] ) : null;
		$attributes['type']  = array(
			'A' => 'upper-alpha',
			'a' => 'lower-alpha',
			'I' => 'upper-roman',
			'i' => 'lower-roman',
		)[ $attributes['type'] ?? '' ] ?? null;
		return self::create_block( 'core/list', $attributes, $blocks );
	}

	/* Block editor. */

	protected static function get_block_props( $props = null ) {
		$props = $props ?? array();
		foreach ( self::get_filters( 'blocks.getSaveContent.extraProps' ) as $callback ) {
			$props = $callback( $props, self::$block['type'], self::$block['attributes'] );
		}
		return $props;
	}

	protected static function get_inner_blocks_props( $props = null ) {
		$props             = $props ?? array();
		$props['children'] = self::inner_blocks_content();
		return $props;
	}

	protected static function inner_blocks_content() {
		return self::raw_html( array( 'children' => self::$block['inner_html'] ) );
	}

	protected static function get_block_support( $block_type, $feature, $default_value = null ) {
		$path = is_array( $feature ) ? $feature : explode( '.', $feature );
		return _wp_array_get( $block_type['supports'], $path ) ?? $default_value;
	}

	protected static function has_block_support( $block_type, $feature, $default_value = null ) {
		return self::truthy( self::get_block_support( $block_type, $feature, $default_value ) );
	}

	protected static function get_block_default_class_name( $name ) {
		// Not wp_get_block_default_classname(), because its filter does not exist in the editor.
		return 'wp-block-' . preg_replace( '/^core-/', '', str_replace( '/', '-', $name ) );
	}

	protected static function add_filter( $hook_name, $callback_name, $callback, $priority = 10 ) {
		self::$filters[ $hook_name ][ $priority ][] = $callback;
		ksort( self::$filters[ $hook_name ] );
	}

	protected static function omit_style( $style, $paths ) {
		if ( ! is_array( $style ) ) {
			return $style;
		}
		foreach ( is_array( $paths ) ? $paths : array( $paths ) as $path ) {
			$path = is_array( $path ) ? $path : explode( '.', $path );
			$last = array_pop( $path );
			$at   = &$style;
			foreach ( $path as $key ) {
				if ( ! isset( $at[ $key ] ) || ! is_array( $at[ $key ] ) ) {
					continue 2;
				}
				$at = &$at[ $key ];
			}
			unset( $at[ $last ] );
			unset( $at );
		}
		return $style;
	}

	protected static function is_rtl() {
		return is_rtl();
	}

	protected static function get_deprecated_layout_column( $html ) {
		$processor = new WP_HTML_Tag_Processor( (string) $html );
		if ( $processor->next_tag() && preg_match( '~(?:^|\s)layout-column-(\d+)(?:\s|$)~', (string) $processor->get_attribute( 'class' ), $matches ) ) {
			return $matches[1] - 1;
		}
		return null;
	}

	protected static function translate( $text ) {
		// The strings are in the JavaScript source.
		return __( $text ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
	}

	protected static function sprintf( $format, ...$values ) {
		return sprintf( $format, ...$values );
	}

	/* Elements: an object with the type and props, a string or number, or a list of these. */

	protected static function element( $type, $props, $children = null ) {
		if ( null !== $children ) {
			$props['children'] = 1 === count( $children ) ? $children[0] : $children;
		}
		// Components are functions that return an element.
		return is_string( $type ) ? (object) array(
			'type'  => $type,
			'props' => $props,
		) : self::call( $type, $props );
	}

	protected static function raw_html( $props ) {
		return (object) array(
			'type'  => null,
			'props' => array( 'dangerouslySetInnerHTML' => array( '__html' => $props['children'] ?? '' ) ),
		);
	}

	protected static function render( $element ) {
		if ( is_array( $element ) ) {
			return implode( '', array_map( self::closure( 'render' ), $element ) );
		}
		if ( $element instanceof stdClass ) {
			// Browsers refuse these names too.
			if ( null !== $element->type && ! preg_match( '/^[a-z][a-z0-9-]*$/iD', $element->type ) ) {
				throw new UnexpectedValueException( 'Invalid tag name.' );
			}
			return static::render_native_component( $element->type, $element->props );
		}
		if ( null === $element || is_bool( $element ) ) {
			return '';
		}
		return static::escape_html( self::string( $element ) );
	}

	/* Packages. */

	protected static function clsx( ...$values ) {
		$classes = array();
		foreach ( $values as $value ) {
			if ( ! is_array( $value ) ) {
				$classes[] = self::truthy( $value ) && true !== $value ? self::string( $value ) : '';
			} elseif ( self::is_array( $value ) ) {
				$classes[] = self::clsx( ...$value );
			} else {
				$classes[] = implode( ' ', array_keys( array_filter( $value, self::closure( 'truthy' ) ) ) );
			}
		}
		return implode( ' ', array_filter( $classes, 'strlen' ) );
	}

	protected static function param_case( $input, $options = null ) {
		$split = $options['splitRegexp'] ?? array(
			array( 'regex' => '~([a-z0-9])([A-Z])~u' ),
			array( 'regex' => '~([A-Z])([A-Z][a-z])~u' ),
		);
		foreach ( $split as $pattern ) {
			$input = preg_replace( $pattern['regex'], "$1\0$2", $input );
		}
		$words = preg_split( '~[^A-Z0-9]+~i', $input, -1, PREG_SPLIT_NO_EMPTY );
		return strtolower( implode( '-', $words ) );
	}

	protected static function token_list( $value = null ) {
		$unique = static function ( $tokens ) {
			return implode( ' ', array_unique( preg_split( '~\s+~', $tokens, -1, PREG_SPLIT_NO_EMPTY ) ) );
		};

		$items        = new ArrayObject( array( 'value' => $unique( $value ?? '' ) ) );
		$items['add'] = static function ( ...$tokens ) use ( $items, $unique ) {
			$items['value'] = $unique( $items['value'] . ' ' . implode( ' ', $tokens ) );
		};
		return $items;
	}

	protected static function safe_decode_uri( $uri ) {
		$decoded = preg_replace_callback(
			'~%([0-9a-f]{2})~i',
			static function ( $matches ) {
				$byte = chr( hexdec( $matches[1] ) );
				return str_contains( ';/?:@&=+$,#', $byte ) ? $matches[0] : $byte;
			},
			$uri
		);
		return preg_match( '~%(?![0-9a-f]{2})~i', $uri ) || ! wp_is_valid_utf8( $decoded ) ? $uri : $decoded;
	}

	protected static function noop() {}

	protected static function unavailable() {
		throw new LogicException( 'This value cannot be saved on the server.' );
	}

	/* JavaScript. */

	protected static function closure( $method ) {
		return Closure::fromCallable( array( static::class, $method ) );
	}

	/**
	 * Calls a function that is not known at build time.
	 *
	 * Only closures are allowed. PHP can also call strings and arrays, and these may be
	 * attributes that a user controls.
	 */
	protected static function call( Closure $callback, ...$arguments ) {
		return $callback( ...$arguments );
	}

	protected static function truthy( $value ) {
		return is_array( $value ) || '0' === $value || (bool) $value;
	}

	protected static function boolean( $value = null ) {
		return self::truthy( $value );
	}

	protected static function type_of( $value ) {
		if ( null === $value ) {
			return 'undefined';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return 'number';
		}
		if ( is_bool( $value ) ) {
			return 'boolean';
		}
		if ( $value instanceof Closure ) {
			return 'function';
		}
		return is_string( $value ) ? 'string' : 'object';
	}

	protected static function is_same( $a, $b ) {
		return $a === $b || ( 'number' === self::type_of( $a ) && 'number' === self::type_of( $b ) && (float) $a === (float) $b );
	}

	protected static function string( $value = null ) {
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( null === $value ) {
			return 'undefined';
		}
		if ( is_array( $value ) ) {
			return self::is_array( $value ) ? self::join( $value, ',' ) : '[object Object]';
		}
		if ( is_float( $value ) && is_nan( $value ) ) {
			return 'NaN';
		}
		return str_replace( '.0e', 'e', (string) json_encode( $value ) );
	}

	protected static function to_string( $value ) {
		return self::string( $value );
	}

	protected static function number( $value = null ) {
		if ( is_string( $value ) ) {
			$value = trim( $value );
			return '' === $value ? 0 : ( is_numeric( $value ) ? $value + 0 : NAN );
		}
		return is_bool( $value ) ? (int) $value : ( $value ?? NAN );
	}

	protected static function number_is_finite( $value = null ) {
		return is_int( $value ) || ( is_float( $value ) && is_finite( $value ) );
	}

	protected static function number_is_integer( $value = null ) {
		return self::number_is_finite( $value ) && floor( $value ) === (float) $value;
	}

	protected static function parse_float( $value ) {
		return preg_match( '~^\s*[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?~i', self::string( $value ), $matches ) ? trim( $matches[0] ) + 0 : NAN;
	}

	protected static function number_parse_float( $value ) {
		return self::parse_float( $value );
	}

	protected static function parse_int( $value ) {
		return preg_match( '~^\s*[+-]?\d+~', self::string( $value ), $matches ) ? (int) $matches[0] : NAN;
	}

	protected static function is_finite( $value = null ) {
		return self::number_is_finite( self::number( $value ) );
	}

	protected static function is_na_n( $value ) {
		return is_nan( (float) self::number( $value ) );
	}

	protected static function math_min( ...$values ) {
		$numbers = array_map( self::closure( 'number' ), $values );
		return array_filter( $numbers, self::closure( 'is_na_n' ) ) ? NAN : min( $numbers );
	}

	protected static function math_round( $value ) {
		return floor( self::number( $value ) + 0.5 );
	}

	protected static function encode_uri( $uri ) {
		return preg_replace_callback(
			'~[^A-Za-z0-9;,/?:@&=+$\-_.!\~*\'()#]~',
			static function ( $matches ) {
				return rawurlencode( $matches[0] );
			},
			$uri
		);
	}

	protected static function add( $a, $b ) {
		if ( is_string( $a ) || is_string( $b ) || is_array( $a ) || is_array( $b ) ) {
			return self::string( $a ) . self::string( $b );
		}
		return self::number( $a ) + self::number( $b );
	}

	protected static function length( $value ) {
		if ( is_string( $value ) ) {
			// Characters outside of the basic multilingual plane count twice.
			return count( self::iterate( $value ) ) + preg_match_all( '~[\x{10000}-\x{10FFFF}]~u', $value );
		}
		return is_array( $value ) ? ( $value['length'] ?? ( self::is_array( $value ) ? count( $value ) : null ) ) : null;
	}

	// An empty array can be either. The code that is compiled treats both the same.
	protected static function is_array( $value ) {
		return is_array( $value ) && array_is_list( $value );
	}

	protected static function array_from( $value ) {
		if ( ! isset( $value['length'] ) ) {
			return self::iterate( $value );
		}
		// The length can be an attribute, such as a number of columns.
		if ( $value['length'] > 1000 ) {
			throw new UnexpectedValueException( 'The number is too high.' );
		}
		return $value['length'] >= 1 ? array_fill( 0, (int) $value['length'], null ) : array();
	}

	protected static function array_is_array( $value ) {
		return self::is_array( $value );
	}

	protected static function is_plain_object( $value ) {
		return is_array( $value ) && ( ! $value || ! array_is_list( $value ) );
	}

	protected static function object( $value ) {
		return is_array( $value ) ? $value : array();
	}

	protected static function omit( $value, $keys ) {
		return array_diff_key( self::object( $value ), array_flip( $keys ) );
	}

	protected static function object_keys( $value ) {
		return array_map( 'strval', array_keys( self::object( $value ) ) );
	}

	protected static function object_values( $value ) {
		return array_values( self::object( $value ) );
	}

	protected static function object_entries( $value ) {
		return array_map( null, self::object_keys( $value ), self::object_values( $value ) );
	}

	protected static function get_responsive_media_queries( $settings = null ) {
		return WP_Theme_JSON::get_viewport_media_queries( $settings );
	}

	protected static function process_css_nesting( $css, $selector ) {
		return WP_Theme_JSON::process_blocks_custom_css( $css, $selector );
	}

	protected static function object_from_entries( $entries ) {
		return array_column( $entries, 1, 0 );
	}

	protected static function has_own_property( $value, $key ) {
		return is_array( $value ) && array_key_exists( self::string( $key ), $value );
	}

	protected static function iterate( $value ) {
		if ( is_string( $value ) ) {
			return preg_split( '~~u', $value, -1, PREG_SPLIT_NO_EMPTY );
		}
		return array_values( $value ?? array() );
	}

	protected static function unique( $value = null ) {
		return array_values( array_unique( self::iterate( $value ), SORT_REGULAR ) );
	}

	protected static function map( $items, Closure $callback ) {
		// Someone may have assigned the items in another order.
		if ( ! array_is_list( $items ) ) {
			ksort( $items );
		}
		return array_map( $callback, $items, array_keys( $items ) );
	}

	protected static function filter( $items, Closure $callback ) {
		$result = array();
		foreach ( $items as $index => $item ) {
			if ( self::truthy( $callback( $item, $index ) ) ) {
				$result[] = $item;
			}
		}
		return $result;
	}

	protected static function find( $items, Closure $callback ) {
		return self::filter( $items, $callback )[0] ?? null;
	}

	protected static function every( $items, Closure $callback ) {
		return count( self::filter( $items, $callback ) ) === count( $items );
	}

	protected static function some( $items, Closure $callback ) {
		return (bool) self::filter( $items, $callback );
	}

	protected static function for_each( $items, Closure $callback ) {
		foreach ( $items as $index => $item ) {
			$callback( $item, $index );
		}
	}

	protected static function reduce( $items, Closure $callback, ...$initial ) {
		$result = $initial ? $initial[0] : array_shift( $items );
		foreach ( $items as $index => $item ) {
			$result = $callback( $result, $item, $index );
		}
		return $result;
	}

	protected static function concat( $value, ...$others ) {
		if ( is_string( $value ) ) {
			return $value . implode( '', array_map( self::closure( 'string' ), $others ) );
		}
		foreach ( $others as $other ) {
			$value = array_merge( $value, self::is_array( $other ) ? $other : array( $other ) );
		}
		return $value;
	}

	protected static function flat( $items ) {
		return self::concat( array(), ...$items );
	}

	protected static function flat_map( $items, Closure $callback ) {
		return self::flat( self::map( $items, $callback ) );
	}

	protected static function has( $set, $value ) {
		return self::includes( $set, $value );
	}

	protected static function includes( $value, $search = null ) {
		return is_string( $value ) ? str_contains( $value, self::string( $search ) ) : in_array( $search, $value, true );
	}

	protected static function index_of( $value, $search ) {
		$index = is_string( $value ) ? strpos( $value, $search ) : array_search( $search, $value, true );
		return false === $index ? -1 : $index;
	}

	protected static function join( $items, $separator = ',' ) {
		$strings = array();
		foreach ( $items as $item ) {
			$strings[] = null === $item ? '' : self::string( $item );
		}
		return implode( $separator, $strings );
	}

	protected static function slice( $value, $start = 0, $end = null ) {
		$characters = self::iterate( $value );
		$end        = null === $end || $end < 0 ? count( $characters ) + (int) $end : $end;
		$start      = $start < 0 ? max( 0, count( $characters ) + $start ) : $start;
		$slice      = array_slice( $characters, $start, max( 0, $end - $start ) );
		return is_string( $value ) ? implode( '', $slice ) : $slice;
	}

	protected static function substring( $value, $start, $end = null ) {
		return self::slice( $value, $start, $end );
	}

	protected static function split( $value, $separator ) {
		if ( is_array( $separator ) ) {
			return preg_split( $separator['regex'], $value );
		}
		return '' === $separator ? self::iterate( $value ) : explode( $separator, $value );
	}

	protected static function starts_with( $value, $prefix ) {
		return str_starts_with( $value, $prefix );
	}

	protected static function ends_with( $value, $suffix ) {
		return str_ends_with( $value, $suffix );
	}

	protected static function to_lower_case( $value ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	protected static function to_upper_case( $value ) {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $value, 'UTF-8' ) : strtoupper( $value );
	}

	protected static function trim( $value ) {
		return preg_replace( '~^[\s\x{FEFF}\pZ]+|[\s\x{FEFF}\pZ]+$~uD', '', $value );
	}

	protected static function reg_exp( $pattern, $flags = '' ) {
		return array(
			'regex'  => '~' . str_replace( '~', '\\~', $pattern ) . '~uD',
			'global' => str_contains( $flags, 'g' ),
		);
	}

	protected static function test( $pattern, $value ) {
		return 1 === preg_match( $pattern['regex'], self::string( $value ) );
	}

	protected static function match( $value, $pattern ) {
		if ( $pattern['global'] ) {
			return preg_match_all( $pattern['regex'], $value, $matches ) ? $matches[0] : null;
		}
		return preg_match( $pattern['regex'], $value, $matches ) ? $matches : null;
	}

	protected static function replace( $value, $pattern, $replacement ) {
		if ( ! is_array( $pattern ) ) {
			$pattern = array(
				'regex'  => '~' . preg_quote( $pattern, '~' ) . '~u',
				'global' => false,
			);
		}
		$limit = $pattern['global'] ? -1 : 1;
		if ( is_string( $replacement ) ) {
			return preg_replace( $pattern['regex'], $replacement, $value, $limit );
		}
		return preg_replace_callback(
			$pattern['regex'],
			static function ( $matches ) use ( $replacement ) {
				return self::string( self::call( $replacement, ...$matches ) );
			},
			$value,
			$limit
		);
	}
}
