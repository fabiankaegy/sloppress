<?php
/**
 * Blocks API: WP_Block_Component_Details class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Describes and checks the attributes of blocks that only save attributes and inner blocks, but no HTML.
 *
 * These are blocks with a React component, and blocks that PHP registers in the editor. Their markup
 * needs no JavaScript. The build of a component adds the `primitive` that edits an attribute to its
 * definition, such as `RichText`, so that PHP knows which attributes have HTML, an image, or a link.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Component_Details {

	/**
	 * What the values of primitives have. These are the types in `tools/slopfork/react/types/`.
	 *
	 * @since 7.3.0
	 * @var array<string, array<string, array>>
	 */
	const VALUES = array(
		'Audio'      => self::MEDIA,
		'Image'      => self::MEDIA + array(
			'alt'        => array( 'type' => 'string' ),
			'width'      => array( 'type' => 'integer' ),
			'height'     => array( 'type' => 'integer' ),
			'focalPoint' => array(
				'type'       => 'object',
				'properties' => array(
					'x' => array( 'type' => 'number' ),
					'y' => array( 'type' => 'number' ),
				),
			),
		),
		'Link'       => array(
			'url'          => array( 'type' => 'string' ),
			'opensInNewTab' => array( 'type' => 'boolean' ),
		),
		'Pagination' => self::QUERY,
		'Query'      => self::QUERY,
		'Video'      => self::MEDIA,
	);

	const MEDIA = array(
		'id'  => array( 'type' => 'integer' ),
		'url' => array( 'type' => 'string' ),
	);

	const QUERY = array(
		'postType'    => array( 'type' => 'string' ),
		'perPage'     => array( 'type' => 'integer' ),
		'offset'      => array( 'type' => 'integer' ),
		'order'       => array(
			'type' => 'string',
			'enum' => array( 'asc', 'desc' ),
		),
		'orderBy'     => array( 'type' => 'string' ),
		'author'      => array( 'type' => 'integer' ),
		'search'      => array( 'type' => 'string' ),
		'categoryIds' => self::IDS,
		'tagIds'      => self::IDS,
		'exclude'     => self::IDS,
	);

	const IDS = array(
		'type'  => 'array',
		'items' => array( 'type' => 'integer' ),
	);

	/**
	 * The HTML elements of the formats that a text can be limited to.
	 *
	 * @since 7.3.0
	 * @var array<string, string[]>
	 */
	const FORMATS = array(
		'core/bold'               => array( 'strong', 'b' ),
		'core/code'               => array( 'code' ),
		'core/image'              => array( 'img' ),
		'core/italic'             => array( 'em', 'i' ),
		'core/keyboard'           => array( 'kbd' ),
		'core/language'           => array( 'bdo' ),
		'core/link'               => array( 'a' ),
		'core/non-breaking-space' => array(),
		'core/strikethrough'      => array( 's', 'del' ),
		'core/subscript'          => array( 'sub' ),
		'core/superscript'        => array( 'sup' ),
		'core/text-color'         => array( 'mark' ),
		'core/underline'          => array( 'span' ),
	);

	/**
	 * Checks if a block saves no HTML of its own.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name.
	 * @return bool Whether PHP can write its markup without the JavaScript of the block.
	 */
	public static function is_supported( string $name ): bool {
		return self::is_component( $name ) || self::is_auto_registered( $name );
	}

	/**
	 * Checks if the component of a block is also what people edit.
	 *
	 * The editor then keeps attributes that the block does not know.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name.
	 * @return bool Whether it is.
	 */
	public static function is_component( string $name ): bool {
		return wp_supports_react_server() && WordPress\React\Blocks::is_edited_in_place( $name );
	}

	/**
	 * Checks if PHP registers a block in the editor, like `_wp_enqueue_auto_register_blocks()`.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name.
	 * @return bool Whether it does.
	 */
	private static function is_auto_registered( string $name ): bool {
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		return $block_type && ! empty( $block_type->supports['autoRegister'] ) && ! empty( $block_type->render_callback );
	}

	/**
	 * Checks if a block shows inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name.
	 * @return bool Whether it does. Also true if the build of the component cannot tell.
	 */
	public static function accepts_inner_blocks( string $name ): bool {
		return self::is_component( $name ) && WordPress\React\Blocks::has_place_for_blocks( $name );
	}

	/**
	 * Returns the JSON schema for an attribute.
	 *
	 * @since 7.3.0
	 *
	 * @param array $definition Definition of the attribute.
	 * @return array|null Schema, or null if the definition has no type.
	 */
	public static function get_schema( array $definition ): ?array {
		if ( ! isset( $definition['type'] ) ) {
			return null;
		}
		$schema         = array_intersect_key( $definition, array_flip( array( 'type', 'enum', 'minimum', 'maximum' ) ) );
		$schema['type'] = str_replace( 'rich-text', 'string', $schema['type'] );
		$parts          = self::get_parts( $definition );
		if ( isset( $parts['items'] ) ) {
			$schema['items'] = self::get_schema( $parts['items'] );
		}
		if ( isset( $parts['properties'] ) ) {
			$schema['properties'] = array_filter( array_map( array( self::class, 'get_schema' ), $parts['properties'] ) );
		}
		return array_filter( $schema, static fn( $value ) => null !== $value );
	}

	/**
	 * Describes an attribute for someone who wants to set it.
	 *
	 * @since 7.3.0
	 *
	 * @param array $definition Definition of the attribute.
	 * @return array Description.
	 */
	public static function describe( array $definition ): array {
		$description = array_intersect_key( $definition, array_flip( array( 'type', 'enum', 'minimum', 'maximum', 'default', 'description' ) ) );
		if ( ! isset( $description['description'] ) && is_string( $definition['label'] ?? null ) ) {
			$description['description'] = $definition['label'];
		}
		if ( 'RichText' === ( $definition['primitive'] ?? null ) ) {
			$description['type'] = 'rich-text';
			$tags                = self::get_allowed_tags( $definition );
			if ( null !== $tags ) {
				$description['allowed_tags'] = $tags;
			}
		}
		$parts = self::get_parts( $definition );
		if ( isset( $parts['items'] ) ) {
			$description['items'] = self::describe( $parts['items'] );
		}
		if ( isset( $parts['properties'] ) ) {
			$description['properties'] = array_map( array( self::class, 'describe' ), $parts['properties'] );
		}
		if ( 'Image' === ( $definition['primitive'] ?? null ) ) {
			/* translators: %s: A URL that stands for the featured image. */
			$description['properties']['url']['description'] = sprintf( __( 'Address of the file. With only `%s`, and nothing else in the object, this is always the featured image of the post.' ), WordPress\React\Blocks::FEATURED_IMAGE );
		}
		return $description;
	}

	/**
	 * Checks the texts in an attribute, and closes open tags.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $value      Value.
	 * @param array    $definition Definition of the attribute.
	 * @param string   $path       Where the attribute is, for error messages.
	 * @param WP_Error $errors     Gets the problems.
	 * @return mixed Value.
	 */
	public static function prepare_texts( $value, array $definition, string $path, WP_Error $errors ) {
		return self::map(
			$value,
			$definition,
			$path,
			static function ( $text, array $definition, string $path ) use ( $errors ) {
				if ( 'RichText' !== $definition['primitive'] || ! is_string( $text ) ) {
					return $text;
				}
				$root = WP_Block_HTML_Node::parse( $text );
				if ( ! $root ) {
					$errors->add( 'invalid_attribute', "{$path}: " . __( 'This is not valid HTML.' ) );
					return $text;
				}
				$text = $root->get_inner_html();
				// Elements such as headings end a paragraph.
				if ( ! WP_Block_HTML_Node::can_be_saved( "<p>{$text}</p>" ) ) {
					$errors->add( 'invalid_nesting', "{$path}: " . __( 'This can only have text and inline HTML, such as `<strong>` or `<a>`.' ) );
					return $text;
				}

				$allowed   = self::get_allowed_tags( $definition );
				$processor = new WP_HTML_Tag_Processor( $text );
				$refused   = array();
				while ( $processor->next_tag() ) {
					$tag = strtolower( $processor->get_tag() );
					// A link can have a text, but not another link.
					if ( null === $allowed ? 'a' === $tag && ! empty( $definition['isInLink'] ) : 'br' !== $tag && ! in_array( $tag, $allowed, true ) ) {
						$refused[ $tag ] = "`<{$tag}>`";
					}
				}
				if ( $refused ) {
					$message = null === $allowed
						? __( 'This text is in a link, so it cannot have a link itself.' )
						: sprintf(
							/* translators: 1: List of HTML tags. 2: List of HTML tags, or "none". */
							__( 'This text cannot have %1$s. Allowed tags: %2$s.' ),
							implode( ', ', $refused ),
							$allowed ? '`<' . implode( '>`, `<', $allowed ) . '>`' : __( 'none' )
						);
					$errors->add( 'invalid_attribute', "{$path}: {$message}" );
				}
				return $text;
			}
		);
	}

	/**
	 * Returns the texts of a block, as HTML.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @param array         $attributes Attributes.
	 * @return string[] Texts, or the alternative texts of its images if it has none.
	 */
	public static function get_texts( WP_Block_Type $block_type, array $attributes ): array {
		$texts        = array();
		$alternatives = array();
		$collect      = static function ( $value, array $definition ) use ( &$texts, &$alternatives ) {
			if ( 'RichText' === $definition['primitive'] && is_string( $value ) && '' !== $value ) {
				$texts[] = $value;
			} elseif ( 'Image' === $definition['primitive'] && is_string( $value['alt'] ?? null ) && '' !== $value['alt'] ) {
				$alternatives[] = esc_html( $value['alt'] );
			}
			return $value;
		};
		foreach ( $block_type->get_attributes() as $name => $definition ) {
			self::map( $attributes[ $name ] ?? null, $definition, '', $collect );
		}
		return $texts ? $texts : $alternatives;
	}

	/**
	 * Returns the HTML in the attributes of a block, with an element for each link, and for each live address of an image.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @param array         $attributes Attributes.
	 * @return string HTML.
	 */
	public static function get_html( WP_Block_Type $block_type, array $attributes ): string {
		$html    = '';
		$collect = static function ( $value, array $definition ) use ( &$html ) {
			if ( 'RichText' === $definition['primitive'] && is_string( $value ) ) {
				$html .= "{$value}\n";
			} elseif ( 'Link' === $definition['primitive'] && is_string( $value['url'] ?? null ) ) {
				$html .= '<a href="' . esc_attr( $value['url'] ) . "\"></a>\n";
			} elseif ( 'Image' === $definition['primitive'] && is_string( $value['url'] ?? null ) && str_contains( $value['url'], '#wp-bit=' ) && WordPress\React\Blocks::FEATURED_IMAGE !== $value['url'] ) {
				// The featured image is no field of its source, but every other live value is one.
				$html .= '<a href="' . esc_attr( $value['url'] ) . "\"></a>\n";
			}
			return $value;
		};
		foreach ( $block_type->get_attributes() as $name => $definition ) {
			self::map( $attributes[ $name ] ?? null, $definition, '', $collect );
		}
		return $html;
	}

	/**
	 * Calls a function for each value that a primitive edits, also in lists.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $value      Value.
	 * @param array    $definition Definition of the value.
	 * @param string   $path       Where the value is.
	 * @param callable $callback   Gets the value, its definition, and the path, and returns the new value.
	 * @return mixed Value.
	 */
	private static function map( $value, array $definition, string $path, callable $callback ) {
		if ( null === $value ) {
			return null;
		}
		if ( isset( $definition['primitive'] ) ) {
			$value = $callback( $value, $definition, $path );
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( isset( $definition['items'] ) && array_is_list( $value ) ) {
			foreach ( $value as $index => $item ) {
				$value[ $index ] = self::map( $item, $definition['items'], "{$path}[{$index}]", $callback );
			}
		}
		foreach ( $definition['properties'] ?? array() as $name => $property ) {
			if ( isset( $value[ $name ] ) ) {
				$value[ $name ] = self::map( $value[ $name ], $property, "{$path}.{$name}", $callback );
			}
		}
		return $value;
	}

	/**
	 * Returns the definitions of what is inside of a list or an object.
	 *
	 * @since 7.3.0
	 *
	 * @param array $definition Definition of an attribute.
	 * @return array{items?: array, properties?: array<string, array>} Definitions.
	 */
	private static function get_parts( array $definition ): array {
		$primitive = 'query' === ( $definition['control'] ?? null ) ? 'Query' : $definition['primitive'] ?? '';
		if ( isset( self::VALUES[ $primitive ] ) ) {
			return array( 'properties' => self::VALUES[ $primitive ] );
		}
		return array_filter( array_intersect_key( $definition, array_flip( array( 'items', 'properties' ) ) ), 'is_array' );
	}

	/**
	 * Returns the HTML elements that a text can have.
	 *
	 * @since 7.3.0
	 *
	 * @param array $definition Definition of the text.
	 * @return string[]|null Tag names, or null if all formats are allowed, or if one of them is from a plugin.
	 */
	private static function get_allowed_tags( array $definition ): ?array {
		$formats = $definition['allowedFormats'] ?? null;
		if ( ! is_array( $formats ) || array_diff( $formats, array_keys( self::FORMATS ) ) ) {
			return null;
		}
		if ( ! empty( $definition['isInLink'] ) ) {
			$formats = array_diff( $formats, array( 'core/link' ) );
		}
		return array_merge( array(), ...array_values( array_intersect_key( self::FORMATS, array_flip( $formats ) ) ) );
	}
}
