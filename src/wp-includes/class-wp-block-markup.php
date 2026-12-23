<?php
/**
 * Blocks API: WP_Block_Markup class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Creates, checks, and updates the markup of blocks.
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
	 * Checks if blocks fit together, and if what they refer to exists on this site.
	 *
	 * The editor opens such content without an error, but a block may not be allowed where it is, or
	 * miss its color, style, or content. `validate()` finds the other problems.
	 *
	 * The codes of the problems are:
	 *
	 * - `wrong_nesting`: The editor does not let people insert the block there.
	 * - `unknown_value`: The site does not have the design token, block style, layout type, or pattern.
	 *
	 * Rules and block styles that only exist in JavaScript are not known here.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @return array[] List of problems, in the format of `validate()`.
	 */
	public static function validate_for_site( string $content ): array {
		self::load();
		require_once ABSPATH . WPINC . '/class-wp-block-design-tokens.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-site-checker.php';

		return ( new WP_Block_Markup_Site_Checker() )->check( $content );
	}

	/**
	 * Updates blocks with older markup, like the block editor does when someone opens and saves a post.
	 *
	 * Repeats this until nothing changes, because some blocks need several steps.
	 *
	 * Everything else stays as it is, including blocks that are not valid, and blocks that only the
	 * editor can check. `validate()` finds these.
	 *
	 * The result differs from the editor in three ways, so that nothing is lost and escaped HTML is
	 * safe: Attributes that no older version of the block knows stay in the block comment, blocks stay
	 * as they are if the new markup would not be valid or would have incorrectly nested HTML, and
	 * escaped HTML in old lists stays escaped.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @return string Block markup. The same string if there is nothing to update.
	 */
	public static function update( string $content ): string {
		self::load();
		require_once ABSPATH . WPINC . '/class-wp-block-markup-validator.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-updater.php';

		return ( new WP_Block_Markup_Updater() )->update( $content );
	}

	/**
	 * Checks if `create()` supports a block.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name, including the namespace.
	 * @return bool Whether it supports the block.
	 */
	public static function can_create( string $name ): bool {
		self::load();

		return array_key_exists( $name, WP_Block_Save_Functions::BLOCKS );
	}

	/**
	 * Describes what `create()` accepts for a block.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @return array {
	 *     Description of the block.
	 *
	 *     @type bool                 $accepts_inner_blocks Whether the block can have inner blocks. Only for blocks
	 *                                                      that `create()` supports.
	 *     @type array<string, array> $attributes           Attributes, with the `type`, `enum`, and `default` of each
	 *                                                      one. Lists of objects also have `items`.
	 *     @type string[]             $style_properties     Paths that the block supports in its `style` attribute,
	 *                                                      such as `spacing.padding`.
	 * }
	 */
	public static function describe( WP_Block_Type $block_type ): array {
		self::load();

		$schemas     = self::get_attribute_schemas( $block_type );
		$description = array(
			'attributes'       => array_map( array( self::class, 'describe_attribute' ), $schemas ),
			'style_properties' => isset( $schemas['style'] ) ? self::get_style_properties( $block_type->supports ?? array() ) : array(),
		);
		if ( self::can_create( $block_type->name ) ) {
			$description['accepts_inner_blocks'] = self::accepts_inner_blocks( $block_type, $schemas );
		}
		return $description;
	}

	/**
	 * Returns the styles of a block, from `block.json` and `register_block_style()`.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @return array<string, string> Labels by name.
	 */
	public static function get_styles( WP_Block_Type $block_type ): array {
		$styles = array_column( $block_type->styles, 'label', 'name' );
		foreach ( WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( $block_type->name ) as $style ) {
			$styles[ $style['name'] ] = $style['label'] ?? $style['name'];
		}
		return $styles;
	}

	/**
	 * Checks if the markup of a block has a place for inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type        $block_type Block type.
	 * @param array<string, array> $schemas    Attribute schemas of the block type.
	 * @return bool Whether the block can have inner blocks.
	 */
	private static function accepts_inner_blocks( WP_Block_Type $block_type, array $schemas ): bool {
		$inner_html = '<!-- wp:inner-blocks /-->';
		$attributes = self::prepare_attributes( array(), $schemas, '', new WP_Error() );
		try {
			$html = WP_Block_Save_Functions::save( WP_Block_Save_Functions::get_version( $block_type ), $attributes, $inner_html );
		} catch ( Throwable $error ) {
			// Some blocks with text cannot be saved without it, such as core/code.
			return false;
		}
		return str_contains( $html, $inner_html );
	}

	/**
	 * Describes an attribute without the details of how it is stored.
	 *
	 * @since 7.3.0
	 *
	 * @param array $schema Attribute schema of a block type.
	 * @return array Description.
	 */
	private static function describe_attribute( array $schema ): array {
		$description = array_intersect_key( $schema, array_flip( array( 'type', 'enum', 'default', 'description' ) ) );
		if ( 'query' === ( $schema['source'] ?? null ) ) {
			$description['items'] = array(
				'type'       => 'object',
				'properties' => array_map( array( self::class, 'describe_attribute' ), $schema['query'] ),
			);
		}
		if ( 'object' === ( $schema['type'] ?? null ) && array() === ( $schema['default'] ?? null ) ) {
			$description['default'] = new stdClass();
		}
		return $description;
	}

	/**
	 * Returns the paths that a block supports in its `style` attribute.
	 *
	 * This is `getSupportedStyles()` in `gutenberg/packages/blocks/src/store/private-selectors.ts`.
	 *
	 * @since 7.3.0
	 *
	 * @param array $supports Block supports.
	 * @return string[] Paths.
	 */
	private static function get_style_properties( array $supports ): array {
		$properties = array_filter(
			array(
				'spacing.blockGap' => ! empty( $supports['spacing']['blockGap'] ),
				'shadow'           => ! empty( $supports['shadow'] ),
			)
		);
		foreach ( WP_Block_Save_Functions::STYLE_PROPERTIES as $property => list( $support, $is_opt_out ) ) {
			$default = $is_opt_out && isset( $supports[ $support[0] ] );
			if ( _wp_array_get( $supports, $support, $default ) ) {
				// Blocks store this in another place than `theme.json`.
				$properties[ 'filter.duotone' === $property ? 'color.duotone' : $property ] = true;
			}
		}
		return array_keys( $properties );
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
		if ( ! self::can_create( $name ) ) {
			$errors->add( 'unsupported_block', "{$path}: " . __( 'The markup of this block can only be created in the editor.' ) );
			return '';
		}

		if ( false === json_encode( $attributes ) ) {
			$errors->add( 'invalid_attributes', "{$path}: " . __( 'The attributes cannot be stored as JSON.' ) . ' ' . json_last_error_msg() );
			return '';
		}

		$schemas    = self::get_attribute_schemas( $block_type );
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

		if ( ! WP_Block_HTML_Node::is_nested_correctly( '' === $inner_html ? $html : str_replace( $inner_html, '', $html ) ) ) {
			$errors->add( 'invalid_nesting', "{$path}: " . __( 'The HTML in the attributes is not allowed inside of this block.' ) );
			return '';
		}

		return get_comment_delimited_block_content(
			$name,
			WP_Block_Save_Functions::get_comment_attributes( $attributes, $schemas ),
			'' === $html ? '' : "\n{$html}\n"
		);
	}

	/**
	 * Returns the attributes that are saved with a block.
	 *
	 * Some block supports only add their attributes in JavaScript, so PHP does not have all of them.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @return array<string, array> Attribute schemas.
	 */
	private static function get_attribute_schemas( WP_Block_Type $block_type ): array {
		$schemas = self::can_create( $block_type->name )
			? WP_Block_Save_Functions::get_version( $block_type )['attributes']
			: $block_type->get_attributes();
		return array_filter(
			$schemas,
			static function ( $schema ) {
				// The editor does not save local attributes.
				return 'local' !== ( $schema['role'] ?? null );
			}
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
