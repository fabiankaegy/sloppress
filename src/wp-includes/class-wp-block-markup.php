<?php
/**
 * Blocks API: WP_Block_Markup class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Creates and checks the markup of blocks.
 *
 * The created markup is what the block editor saves for the same blocks, so it loads there
 * without validation errors.
 *
 * @since 7.3.0
 */
final class WP_Block_Markup {

	/**
	 * Creates the markup of a list of blocks.
	 *
	 * Problems with the blocks are never ignored or repaired, except for unclosed tags and
	 * unescaped characters in rich text.
	 *
	 * @since 7.3.0
	 *
	 * @param array $blocks {
	 *     List of blocks.
	 *
	 *     @type string $name        Block name, including the namespace.
	 *     @type array  $attributes  Optional. Block attributes, including the ones that are stored in the
	 *                               HTML, such as the `content` of a paragraph. Default empty array.
	 *     @type array  $innerBlocks Optional. List of blocks inside of this block. Default empty array.
	 * }
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public static function create( array $blocks ) {
		self::load();

		$errors = new WP_Error();
		$markup = self::create_blocks( $blocks, 'blocks', $errors );
		return $errors->has_errors() ? $errors : $markup;
	}

	/**
	 * Checks block markup like the block editor does when it loads a post.
	 *
	 * The codes of the problems are:
	 *
	 * - `invalid_markup`: The editor shows an error instead of the block.
	 * - `outdated_markup`: The editor reads the block as an older version, and changes its markup.
	 * - `ignored_attribute`: The editor removes the attribute from the block comment.
	 * - `unknown_block`: The block is not registered.
	 * - `html_outside_blocks`: The editor shows the HTML in a Classic block.
	 * - `not_checked`: PHP cannot tell if the block is valid.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @return array[] {
	 *     List of problems, or an empty array if there are none.
	 *
	 *     @type string $path     Where the block or attribute is, in the format of the errors of `create()`.
	 *     @type string $code     Problem code.
	 *     @type string $message  Description.
	 *     @type string $expected Only for `invalid_markup`. The HTML that the block should have, without its inner blocks.
	 * }
	 */
	public static function validate( string $content ): array {
		self::load();
		require_once ABSPATH . WPINC . '/class-wp-block-markup-validator.php';

		return ( new WP_Block_Markup_Validator() )->validate( $content );
	}

	/**
	 * Loads the code that saves blocks.
	 *
	 * @since 7.3.0
	 */
	private static function load(): void {
		require_once ABSPATH . WPINC . '/class-wp-block-html-node.php';
		require_once ABSPATH . WPINC . '/class-wp-block-save-runtime.php';
		// Written by the build.
		require_once ABSPATH . WPINC . '/blocks/save.php';
	}

	/**
	 * Creates the markup of a list of blocks, and adds the problems to an error.
	 *
	 * @since 7.3.0
	 *
	 * @param array    $blocks List of blocks.
	 * @param string   $path   Where the list is, for error messages.
	 * @param WP_Error $errors Error to add problems to.
	 * @return string Block markup.
	 */
	private static function create_blocks( array $blocks, string $path, WP_Error $errors ): string {
		$markup = array();
		foreach ( array_values( $blocks ) as $index => $block ) {
			$markup[] = self::create_block( $block, "{$path}[{$index}]", $errors );
		}
		return implode( "\n\n", $markup );
	}

	/**
	 * Creates the markup of a block, and adds the problems to an error.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $block  Block.
	 * @param string   $path   Where the block is, for error messages.
	 * @param WP_Error $errors Error to add problems to.
	 * @return string Block markup, or an empty string if there is a problem.
	 */
	private static function create_block( $block, string $path, WP_Error $errors ): string {
		$name         = $block['name'] ?? null;
		$attributes   = $block['attributes'] ?? array();
		$inner_blocks = $block['innerBlocks'] ?? array();
		if ( ! is_string( $name ) || ! is_array( $attributes ) || ! is_array( $inner_blocks ) ) {
			$errors->add( 'invalid_block', "{$path}: " . __( 'A block needs a `name`, and can have `attributes` and `innerBlocks`.' ) );
			return '';
		}

		$path      .= " ({$name})";
		$inner_html = self::create_blocks( $inner_blocks, "{$path}.innerBlocks", $errors );

		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( ! $block_type ) {
			$errors->add( 'unknown_block', "{$path}: " . __( 'There is no block with this name.' ) );
			return '';
		}
		if ( ! array_key_exists( $name, WP_Block_Save_Functions::BLOCKS ) ) {
			$errors->add( 'unsupported_block', "{$path}: " . __( 'The markup of this block can only be created in the editor.' ) );
			return '';
		}

		if ( false === json_encode( $attributes ) ) {
			$errors->add( 'invalid_attributes', "{$path}: " . __( 'The attributes cannot be stored as JSON.' ) . ' ' . json_last_error_msg() );
			return '';
		}

		$schemas = array_filter(
			$block_type->get_attributes(),
			static function ( $schema ) {
				// The editor does not save local attributes.
				return 'local' !== ( $schema['role'] ?? null );
			}
		);

		$attributes = self::prepare_attributes( $attributes, $schemas, $path, $errors );
		if ( null === $attributes ) {
			return '';
		}

		try {
			$html = WP_Block_Save_Functions::save( WP_Block_Save_Functions::get_version( $block_type ), $attributes, $inner_html );
		} catch ( Throwable $error ) {
			// The schemas do not describe the values inside of objects and arrays. Messages from PHP can have file paths.
			$reason = $error instanceof Exception ? ' ' . $error->getMessage() : '';
			$errors->add( 'invalid_attributes', "{$path}: " . __( 'The block cannot be saved with these attributes.' ) . $reason );
			return '';
		}

		if ( '' !== $inner_html && ! str_contains( $html, $inner_html ) ) {
			$errors->add( 'invalid_inner_blocks', "{$path}: " . __( 'This block cannot have inner blocks.' ) );
			return '';
		}

		$own_html = '' === $inner_html ? $html : str_replace( $inner_html, '', $html );
		if ( self::get_tags( $own_html ) !== self::get_tags( self::normalize_html( $own_html ) ) ) {
			$errors->add( 'invalid_nesting', "{$path}: " . __( 'The HTML in the attributes is not allowed inside of this block.' ) );
			return '';
		}

		return get_comment_delimited_block_content(
			$name,
			self::get_comment_attributes( $attributes, $schemas ),
			'' === $html ? '' : "\n{$html}\n"
		);
	}

	/**
	 * Validates attributes, and adds default values.
	 *
	 * @since 7.3.0
	 *
	 * @param array                $attributes Attributes.
	 * @param array<string, array> $schemas    Attribute schemas of the block type.
	 * @param string               $path       Where the block is, for error messages.
	 * @param WP_Error             $errors     Error to add problems to.
	 * @return array|null Attributes in the order of the schemas, or null if there is a problem.
	 */
	private static function prepare_attributes( array $attributes, array $schemas, string $path, WP_Error $errors ): ?array {
		$is_valid = true;

		foreach ( array_keys( array_diff_key( $attributes, $schemas ) ) as $name ) {
			$errors->add(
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
			if ( 'rich-text' === ( $value_schema['type'] ?? null ) ) {
				$value_schema['type'] = 'string';
			}
			if ( isset( $value_schema['type'] ) ) {
				$result = rest_validate_value_from_schema( $value, $value_schema, "{$path}.attributes.{$name}" );
				if ( is_wp_error( $result ) ) {
					$errors->add( 'invalid_attribute', $result->get_error_message() );
					$is_valid = false;
					continue;
				}
				$value = rest_sanitize_value_from_schema( $value, $value_schema );
			}

			if ( is_string( $value ) && in_array( $schema['source'] ?? null, array( 'rich-text', 'html' ), true ) ) {
				$value = self::normalize_html( $value );
				if ( null === $value ) {
					$errors->add( 'invalid_attribute', "{$path}.attributes.{$name}: " . __( 'This is not valid HTML.' ) );
					$is_valid = false;
					continue;
				}
			}
			$prepared[ $name ] = $value;
		}
		return $is_valid ? $prepared : null;
	}

	/**
	 * Returns the attributes that are stored in the block comment, instead of in the HTML.
	 *
	 * @since 7.3.0
	 *
	 * @param array                $attributes Attributes.
	 * @param array<string, array> $schemas    Attribute schemas of the block type.
	 * @return array Attributes.
	 */
	private static function get_comment_attributes( array $attributes, array $schemas ): array {
		$comment_attributes = array();
		foreach ( $attributes as $name => $value ) {
			$schema = $schemas[ $name ];
			if ( isset( $schema['source'] ) || ( isset( $schema['default'] ) && wp_json_encode( $schema['default'] ) === wp_json_encode( $value ) ) ) {
				continue;
			}
			// An empty PHP array would become a list.
			$comment_attributes[ $name ] = array() === $value && 'object' === $schema['type'] ? new stdClass() : $value;
		}
		return $comment_attributes;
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

	/**
	 * Lists the opening and closing tags in HTML, in their order.
	 *
	 * @since 7.3.0
	 *
	 * @param string|null $html HTML.
	 * @return string[]|null Tags, or null without HTML.
	 */
	private static function get_tags( ?string $html ): ?array {
		if ( null === $html ) {
			return null;
		}
		$processor = new WP_HTML_Tag_Processor( $html );
		$tags      = array();
		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tags[] = ( $processor->is_tag_closer() ? '/' : '' ) . $processor->get_tag();
		}
		return $tags;
	}
}
