<?php
/**
 * Blocks API: WP_Block_Markup_Creator class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Creates the markup of blocks from their names, attributes, and inner blocks.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Markup_Creator {

	/**
	 * Problems that were found.
	 *
	 * @since 7.3.0
	 * @var WP_Error
	 */
	private $errors;

	/**
	 * Creates the markup of a list of blocks.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::create()
	 *
	 * @param array  $blocks List of blocks.
	 * @param string $path   Optional. Where the list is, for error messages. Default 'blocks'.
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public function create( array $blocks, string $path = 'blocks' ) {
		$this->errors = new WP_Error();

		$markup = $this->create_blocks( $blocks, $path );
		return $this->errors->has_errors() ? $this->errors : $markup;
	}

	/**
	 * Checks the attributes of a block, and adds default values.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @param array         $attributes Attributes.
	 * @param string        $path       Where the block is, for error messages.
	 * @param string[]|null $changed    Optional. Names of the attributes that someone changes, or null for all. What is
	 *                                  already there may have values that the block allowed before. Default null.
	 * @return array|WP_Error Attributes, or an error with a message for each problem.
	 */
	public function get_attributes( WP_Block_Type $block_type, array $attributes, string $path, ?array $changed = null ) {
		$this->errors = new WP_Error();

		$attributes = $this->prepare_attributes( $block_type, $attributes, WP_Block_Type_Details::get_attribute_schemas( $block_type ), $path, $changed );
		return $attributes ?? $this->errors;
	}

	/**
	 * Creates the markup of a list of blocks, and adds the problems to an error.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $blocks List of blocks.
	 * @param string $path   Where the list is, for error messages.
	 * @return string Block markup.
	 */
	private function create_blocks( array $blocks, string $path ): string {
		$markup = array();
		foreach ( array_values( $blocks ) as $index => $block ) {
			$markup[] = $this->create_block( $block, "{$path}[{$index}]" );
		}
		return implode( "\n\n", $markup );
	}

	/**
	 * Creates the markup of a block, and adds the problems to an error.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $block Block.
	 * @param string $path  Where the block is, for error messages.
	 * @return string Block markup, or an empty string if there is a problem.
	 */
	private function create_block( $block, string $path ): string {
		$name         = $block['name'] ?? null;
		$attributes   = $block['attributes'] ?? array();
		$inner_blocks = $block['innerBlocks'] ?? array();
		if ( ! is_string( $name ) || ! is_array( $attributes ) || ! is_array( $inner_blocks ) ) {
			$this->errors->add( 'invalid_block', "{$path}: " . __( 'A block needs a `name`, and can have `attributes` and `innerBlocks`.' ) );
			return '';
		}

		$path      .= " ({$name})";
		$inner_html = $this->create_blocks( $inner_blocks, "{$path}.innerBlocks" );

		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( ! $block_type ) {
			$this->errors->add( 'unknown_block', "{$path}: " . __( 'There is no block with this name.' ) );
			return '';
		}
		if ( ! WP_Block_Type_Details::can_create( $name ) ) {
			$this->errors->add( 'unsupported_block', "{$path}: " . __( 'The markup of this block can only be created in the editor.' ) );
			return '';
		}

		$schemas    = WP_Block_Type_Details::get_attribute_schemas( $block_type );
		$attributes = $this->prepare_attributes( $block_type, $attributes, $schemas, $path );
		if ( null === $attributes ) {
			return '';
		}

		// The slots of a pattern instance are the only attribute that has blocks. They must not end the block.
		if ( 'core/block' === $name && '' !== trim( $attributes['slots'] ?? '' ) ) {
			$slots = parse_blocks( $attributes['slots'] );
			if ( '' !== $inner_html || array_filter( $slots, static fn( $slot ) => null === $slot['blockName'] && '' !== trim( $slot['innerHTML'] ) ) ) {
				$this->errors->add( 'invalid_attribute', "{$path}.attributes.slots: " . __( 'This can only have blocks. Use `innerBlocks` instead.' ) );
				return '';
			}
			$inner_html = trim( serialize_blocks( $slots ) );
		}

		try {
			$html = WP_Block_Save_Functions::save( WP_Block_Save_Functions::get_version( $block_type ), $attributes, $inner_html );
		} catch ( Throwable $error ) {
			// The schemas do not describe the values inside of objects and arrays. Messages from PHP can have file paths.
			$reason = $error instanceof Exception ? ' ' . $error->getMessage() : '';
			$this->errors->add( 'invalid_attributes', "{$path}: " . __( 'The block cannot be saved with these attributes.' ) . $reason );
			return '';
		}

		if ( '' !== $inner_html && ( ! str_contains( $html, $inner_html ) || ! WP_Block_Type_Details::has_place_for_blocks( $name ) ) ) {
			$this->errors->add( 'invalid_inner_blocks', "{$path}: " . __( 'This block cannot have inner blocks.' ) );
			return '';
		}

		if ( ! WP_Block_HTML_Node::can_be_saved( '' === $inner_html ? $html : str_replace( $inner_html, '', $html ) ) ) {
			$this->errors->add( 'invalid_nesting', "{$path}: " . __( 'The HTML in the attributes is not allowed inside of this block.' ) );
			return '';
		}

		return get_comment_delimited_block_content(
			$name,
			WP_Block_Save_Functions::get_comment_attributes( $attributes, $schemas ),
			'' === $html ? '' : "\n{$html}\n"
		);
	}

	/**
	 * Validates attributes, and adds default values.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type        $block_type Block type.
	 * @param array                $attributes Attributes.
	 * @param array<string, array> $schemas    Attribute schemas of the block type.
	 * @param string               $path       Where the block is, for error messages.
	 * @param string[]|null        $changed    Optional. See `get_attributes()`. Default null.
	 * @return array|null Attributes in the order of the schemas, or null if there is a problem.
	 */
	private function prepare_attributes( WP_Block_Type $block_type, array $attributes, array $schemas, string $path, ?array $changed = null ): ?array {
		if ( false === json_encode( $attributes ) ) {
			$this->errors->add( 'invalid_attributes', "{$path}: " . __( 'The attributes cannot be stored as JSON.' ) . ' ' . json_last_error_msg() );
			return null;
		}

		$is_valid      = true;
		$saves_no_html = WP_Block_Type_Details::saves_no_html( $block_type->name );

		foreach ( array_keys( array_diff_key( $attributes, $schemas ) ) as $name ) {
			$this->errors->add(
				'unknown_attribute',
				"{$path}.attributes.{$name}: " . sprintf(
					/* translators: %s: List of attribute names. */
					__( 'This block has no such attribute. It has: %s.' ),
					implode( ', ', array_keys( $schemas ) )
				)
			);
			$is_valid = false;
		}

		$prepared = array();
		foreach ( $schemas as $name => $schema ) {
			$value = $attributes[ $name ] ?? null;
			if ( null === $value ) {
				$value = $schema['default'] ?? null;
				if ( null !== $value ) {
					$prepared[ $name ] = $value;
				}
				continue;
			}

			// The other keys have a different meaning in block attributes than in a JSON schema.
			$value_schema = array_intersect_key( $schema, array_flip( array( 'type', 'enum' ) ) );
			$is_checked   = $saves_no_html && ( null === $changed || in_array( $name, $changed, true ) );
			if ( $is_checked ) {
				$value_schema = WP_Block_Component_Details::get_schema( $schema ) ?? array();
			}
			if ( 'rich-text' === ( $value_schema['type'] ?? null ) ) {
				$value_schema['type'] = 'string';
			}
			if ( isset( $value_schema['type'] ) ) {
				$result = rest_validate_value_from_schema( $value, $value_schema, "{$path}.attributes.{$name}" );
				if ( is_wp_error( $result ) ) {
					$message = $result->get_error_message();
					if ( is_scalar( $value ) && 'rest_not_in_enum' === $result->get_error_code() ) {
						$message = "{$path}.attributes.{$name}: " . sprintf(
							/* translators: 1: Name of an attribute, such as "size". 2: Title of a block. 3: A value that is not allowed. 4: List of allowed values. */
							__( '"%1$s" of %2$s cannot be %3$s. It can be: %4$s.' ),
							$name,
							$block_type->title ? $block_type->title : $block_type->name,
							wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
							implode( ', ', array_map( static fn( $option ) => is_string( $option ) ? $option : wp_json_encode( $option ), $schema['enum'] ) )
						);
					}
					$this->errors->add( 'invalid_attribute', $message );
					$is_valid = false;
					continue;
				}
				$value = rest_sanitize_value_from_schema( $value, $value_schema );
			}

			if ( is_string( $value ) && in_array( $schema['source'] ?? null, array( 'rich-text', 'html' ), true ) ) {
				$value = self::normalize_html( $value );
				if ( null === $value ) {
					$this->errors->add( 'invalid_attribute', "{$path}.attributes.{$name}: " . __( 'This is not valid HTML.' ) );
					$is_valid = false;
					continue;
				}
			}
			if ( $is_checked ) {
				$count = count( $this->errors->get_error_messages() );
				$value = WP_Block_Component_Details::prepare_texts( $value, $schema, "{$path}.attributes.{$name}", $this->errors );
				if ( count( $this->errors->get_error_messages() ) > $count ) {
					$is_valid = false;
					continue;
				}
			}
			if ( isset( $schema['query'] ) && is_array( $value ) ) {
				$value = self::add_item_defaults( $value, $schema['query'] );
			}
			$prepared[ $name ] = $value;
		}
		return $is_valid ? $prepared : null;
	}

	/**
	 * Adds default values to the items of an array, such as the tag of a table cell.
	 *
	 * The editor reads them from the HTML, so they are always there when it saves a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array                $items   Items.
	 * @param array<string, array> $schemas Attribute schemas of an item.
	 * @return array Items with default values.
	 */
	private static function add_item_defaults( array $items, array $schemas ): array {
		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			foreach ( $schemas as $name => $schema ) {
				if ( ! isset( $item[ $name ] ) && isset( $schema['default'] ) ) {
					$item[ $name ] = $schema['default'];
				}
				if ( isset( $schema['query'], $item[ $name ] ) && is_array( $item[ $name ] ) ) {
					$item[ $name ] = self::add_item_defaults( $item[ $name ], $schema['query'] );
				}
			}
			$items[ $index ] = $item;
		}
		return $items;
	}

	/**
	 * Closes open tags, and escapes characters.
	 *
	 * The result is what a browser returns as `innerHTML`, so that the markup stays the same
	 * when the editor loads and saves it.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html HTML.
	 * @return string|null HTML, or null if it is not supported.
	 */
	private static function normalize_html( string $html ): ?string {
		$root = WP_Block_HTML_Node::parse( $html );
		return $root ? $root->get_inner_html() : null;
	}
}
