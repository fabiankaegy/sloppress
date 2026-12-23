<?php
/**
 * Blocks API: WP_Block_Markup_Site_Checker class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Checks if blocks fit together, and if what they refer to exists on this site.
 *
 * The rules for inner blocks are the ones of `canInsertBlockTypeUnmemoized()` and
 * `isBlockVisibleInTheInserter()` in `gutenberg/packages/block-editor/src/store/selectors.ts`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Markup_Site_Checker {

	/**
	 * Attributes that have the slug of a design token, with its type and the block support that adds
	 * the attribute.
	 *
	 * @since 7.3.0
	 * @var array<string, string[]>
	 */
	const TOKEN_ATTRIBUTES = array(
		'backgroundColor'        => array( 'color', 'color' ),
		'textColor'              => array( 'color', 'color' ),
		'gradient'               => array( 'gradient', 'color' ),
		'borderColor'            => array( 'color', '__experimentalBorder' ),
		'fontSize'               => array( 'font-size', 'typography' ),
		'fontFamily'             => array( 'font-family', 'typography' ),
		'textShadow'             => array( 'text-shadow', 'typography' ),
		// Only core blocks have these.
		'iconColor'              => array( 'color', '' ),
		'iconBackgroundColor'    => array( 'color', '' ),
		'overlayColor'           => array( 'color', '' ),
		'overlayBackgroundColor' => array( 'color', '' ),
		'overlayTextColor'       => array( 'color', '' ),
	);

	/**
	 * Problems that were found.
	 *
	 * @since 7.3.0
	 * @var array[]
	 */
	private $problems = array();

	/**
	 * Names of the blocks before the current one that can only be used once.
	 *
	 * @since 7.3.0
	 * @var array<string, true>
	 */
	private $single_blocks = array();

	/**
	 * Checks block markup.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::validate_for_site()
	 *
	 * @param string $content Block markup.
	 * @return array[] Problems.
	 */
	public function check( string $content ): array {
		$this->problems      = array();
		$this->single_blocks = array();
		$this->check_blocks( parse_blocks( $content ), 'blocks' );
		return $this->problems;
	}

	/**
	 * Checks a list of blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array[]  $blocks    Parsed blocks.
	 * @param string   $path      Where the list is.
	 * @param array    $container Optional. The block that the list is in. Default empty array.
	 * @param string[] $ancestors Optional. Names of the blocks that the list is in. Default empty array.
	 */
	private function check_blocks( array $blocks, string $path, array $container = array(), array $ancestors = array() ): void {
		$index = 0;
		foreach ( $blocks as $block ) {
			// The paths must be the same as in `WP_Block_Markup_Validator`.
			if ( null === $block['blockName'] ) {
				$index += '' === trim( $block['innerHTML'] ) ? 0 : 1;
				continue;
			}
			$block_path = "{$path}[{$index}] ({$block['blockName']})";
			++$index;

			list( $name, $attributes ) = WP_Block_Save_Functions::convert_legacy_block( $block['blockName'], $block['attrs'] ?? array() );

			$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
			if ( ! $block_type ) {
				// Nothing is known about this block, and the editor does not show the ones inside of it.
				continue;
			}

			$this->check_nesting( $block_type, $block_path, $container, $ancestors );
			$this->check_attributes( $block_type, $attributes, $block_path );
			$this->check_blocks(
				$block['innerBlocks'],
				"{$block_path}.innerBlocks",
				array(
					'type'       => $block_type,
					'attributes' => $attributes,
				),
				array_merge( $ancestors, array( $name ) )
			);
		}
	}

	/**
	 * Checks if a block is allowed where it is.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @param string        $path       Where the block is.
	 * @param array         $container  The `type` and `attributes` of the parent, or an empty array.
	 * @param string[]      $ancestors  Names of all blocks around the block.
	 */
	private function check_nesting( WP_Block_Type $block_type, string $path, array $container, array $ancestors ): void {
		$name = $block_type->name;
		if ( ! block_has_support( $block_type, 'multiple', true ) ) {
			if ( isset( $this->single_blocks[ $name ] ) ) {
				$this->add_problem( $path, 'wrong_nesting', __( 'This block can only be used once.' ) );
			}
			$this->single_blocks[ $name ] = true;
		}

		if ( 'core/pattern' === $name ) {
			// The blocks of the pattern replace it.
			return;
		}

		if ( null !== $block_type->ancestor && ! array_filter( $ancestors ? $ancestors : array( null ), static fn( $ancestor ) => self::is_in_list( $block_type->ancestor, $ancestor ) ) ) {
			$this->add_problem( $path, 'wrong_nesting', __( 'This block must be somewhere inside one of these blocks:' ), $block_type->ancestor );
			return;
		}

		$allowed_blocks = null;
		if ( $container ) {
			$allowed_blocks = $container['type']->allowed_blocks;
			// People can also limit the blocks of a container.
			if ( is_array( $container['attributes']['allowedBlocks'] ?? null ) && block_has_support( $container['type'], 'allowedBlocks' ) && false !== self::is_in_list( $allowed_blocks, $name ) ) {
				$allowed_blocks = array_filter( $container['attributes']['allowedBlocks'], 'is_string' );
			}
		}
		$parent_allows_block = self::is_in_list( $allowed_blocks, $name );
		$block_allows_parent = self::is_in_list( $block_type->parent, $container ? $container['type']->name : null );
		if ( $parent_allows_block && $block_type->parent && null === $block_type->ancestor && ! in_array( 'core/post-content', $block_type->parent, true ) ) {
			// The block still needs one of its own parents somewhere above.
			$parent_allows_block = array() !== array_intersect( $block_type->parent, $ancestors );
		}

		// It is enough if one of them allows the other.
		if ( $parent_allows_block || $block_allows_parent || ( null === $parent_allows_block && null === $block_allows_parent ) ) {
			return;
		}
		if ( false === $block_allows_parent ) {
			$this->add_problem( $path, 'wrong_nesting', __( 'This block must be directly inside one of these blocks:' ), $block_type->parent );
		} else {
			/* translators: %s: List of block names. */
			$this->add_problem( $path, 'wrong_nesting', sprintf( __( 'This block is not allowed directly inside %s.' ), $container['type']->name ) . ' ' . __( 'Allowed are:' ), $allowed_blocks );
		}
	}

	/**
	 * Checks a list of block names, like `checkAllowList()` in the editor.
	 *
	 * @since 7.3.0
	 *
	 * @param string[]|null $names Block names, or null if there is no rule.
	 * @param string|null   $name  Block name, or null for blocks that are not inside of another one.
	 * @return bool|null Whether the name is in the list, or null if there is no rule.
	 */
	private static function is_in_list( ?array $names, ?string $name ): ?bool {
		return null === $names ? null : in_array( $name ?? 'core/post-content', $names, true );
	}

	/**
	 * Checks if the things exist that the attributes of a block refer to.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @param array         $attributes Attributes in the block comment.
	 * @param string        $path       Where the block is.
	 */
	private function check_attributes( WP_Block_Type $block_type, array $attributes, string $path ): void {
		foreach ( self::TOKEN_ATTRIBUTES as $attribute => list( $type, $support ) ) {
			// The attributes of other blocks can have the same name, and another meaning.
			$is_token = isset( $block_type->supports[ $support ] ) || str_starts_with( $block_type->name, 'core/' );
			// core/social-links also has the color itself, such as in `iconColorValue`, and uses that.
			if ( $is_token && is_string( $attributes[ $attribute ] ?? null ) && ! isset( $attributes[ "{$attribute}Value" ] ) ) {
				$this->check_token( $type, $attributes[ $attribute ], "{$path}.attributes.{$attribute}" );
			}
		}
		$this->check_token_references( $attributes, "{$path}.attributes" );

		if ( is_string( $attributes['className'] ?? null ) && preg_match_all( '/(?<!\S)is-style-(\S+)/', $attributes['className'], $matches ) ) {
			$styles = WP_Block_Markup::get_styles( $block_type );
			foreach ( $matches[1] as $style ) {
				// The editor adds a default style to every list of styles.
				if ( 'default' !== $style && ! isset( $styles[ $style ] ) ) {
					/* translators: %s: Name of a block style. */
					$this->add_problem( "{$path}.attributes.className", 'unknown_value', sprintf( __( 'This block has no style with the name "%s".' ), $style ) . ' ' . __( 'It has:' ), array_keys( $styles ) );
				}
			}
		}

		$layout_type = $attributes['layout']['type'] ?? null;
		if ( is_string( $layout_type ) && ( block_has_support( $block_type, 'layout' ) || block_has_support( $block_type, '__experimentalLayout' ) ) ) {
			$layout_types = array_keys( wp_get_layout_definitions() );
			if ( ! in_array( $layout_type, $layout_types, true ) ) {
				/* translators: %s: Type of a layout. */
				$this->add_problem( "{$path}.attributes.layout.type", 'unknown_value', sprintf( __( 'There is no layout with the type "%s".' ), $layout_type ) . ' ' . __( 'There are:' ), $layout_types );
			}
		}

		if ( 'core/pattern' === $block_type->name && ( ! is_string( $attributes['slug'] ?? null ) || ! WP_Block_Patterns_Registry::get_instance()->is_registered( $attributes['slug'] ) ) ) {
			$this->add_problem( "{$path}.attributes.slug", 'unknown_value', __( 'There is no pattern with this name.' ) );
		}
		if ( 'core/block' === $block_type->name && is_numeric( $attributes['ref'] ?? 0 ) ) {
			$pattern = get_post( (int) ( $attributes['ref'] ?? 0 ) );
			// The same rules as in `render_block_core_block()`.
			if ( empty( $attributes['ref'] ) || ! $pattern || 'wp_block' !== $pattern->post_type || 'publish' !== $pattern->post_status || ! empty( $pattern->post_password ) ) {
				$this->add_problem( "{$path}.attributes.ref", 'unknown_value', __( 'There is no published synced pattern with this ID.' ) );
			}
		}
	}

	/**
	 * Checks the design tokens in values such as `var:preset|spacing|40`.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $values Attributes, or a part of them.
	 * @param string $path   Where the values are.
	 */
	private function check_token_references( array $values, string $path ): void {
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$this->check_token_references( $value, "{$path}.{$key}" );
			} elseif ( is_string( $value ) && preg_match( '/^var:preset\|([^|]+)\|([^|]+)$/', $value, $matches ) ) {
				$this->check_token( $matches[1], $matches[2], "{$path}.{$key}" );
			}
		}
	}

	/**
	 * Checks if a design token exists.
	 *
	 * @since 7.3.0
	 *
	 * @param string $type Type of the token.
	 * @param string $slug Slug of the token.
	 * @param string $path Where the token is used.
	 */
	private function check_token( string $type, string $slug, string $path ): void {
		if ( WP_Block_Design_Tokens::exists( $type, $slug ) ) {
			return;
		}
		$types = WP_Block_Design_Tokens::get_types();
		if ( isset( $types[ $type ] ) ) {
			/* translators: 1: Type of a design token, such as "color". 2: Slug of a design token. */
			$this->add_problem( $path, 'unknown_value', sprintf( __( 'This site has no %1$s with the slug "%2$s".' ), $type, $slug ) . ' ' . __( 'It has:' ), array_keys( WP_Block_Design_Tokens::get( $type ) ) );
		} else {
			/* translators: %s: Type of a design token. */
			$this->add_problem( $path, 'unknown_value', sprintf( __( 'There are no design tokens with the type "%s".' ), $type ) . ' ' . __( 'There are:' ), array_keys( $types ) );
		}
	}

	/**
	 * Adds a problem.
	 *
	 * @since 7.3.0
	 *
	 * @param string        $path    Where the problem is.
	 * @param string        $code    Problem code.
	 * @param string        $message Description. Ends with a colon if there are names.
	 * @param string[]|null $names   Optional. Names that would be correct. Default null.
	 */
	private function add_problem( string $path, string $code, string $message, ?array $names = null ): void {
		$this->problems[] = array(
			'path'    => $path,
			'code'    => $code,
			'message' => null === $names ? $message : $message . ' ' . ( $names ? implode( ', ', $names ) : __( 'none' ) ) . '.',
		);
	}
}
