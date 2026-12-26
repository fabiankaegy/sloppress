<?php
/**
 * Blocks API: WP_Block_Markup_Site_Checker class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Finds what people could not do in the editor, but what it opens without an error.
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
	 * Blocks that are a text. Others can have controls of their own, such as a search.
	 *
	 * @since 7.3.0
	 */
	private const TEXT_BLOCKS = array( 'core/heading', 'core/list-item', 'core/paragraph', 'core/preformatted', 'core/pullquote', 'core/verse' );

	/**
	 * What to use in place of some tags.
	 *
	 * @since 7.3.0
	 */
	private const BLOCKS_FOR_TAGS = array(
		'BLOCKQUOTE' => 'core/quote',
		'DETAILS'    => 'core/details',
		'DIV'        => 'core/group',
		'H1'         => 'core/heading',
		'H2'         => 'core/heading',
		'H3'         => 'core/heading',
		'H4'         => 'core/heading',
		'H5'         => 'core/heading',
		'H6'         => 'core/heading',
		'IMG'        => 'core/image',
		'OL'         => 'core/list',
		'P'          => 'core/paragraph',
		'SECTION'    => 'core/group',
		'TABLE'      => 'core/table',
		'UL'         => 'core/list',
		'VIDEO'      => 'core/video',
	);

	/**
	 * Attributes that have the slug of a design token, with its type, the block support that adds the
	 * attribute, and the end of the CSS class for it.
	 *
	 * @since 7.3.0
	 * @var array<string, string[]>
	 */
	const TOKEN_ATTRIBUTES = array(
		'backgroundColor'        => array( 'color', 'color', 'background-color' ),
		'textColor'              => array( 'color', 'color', 'color' ),
		'gradient'               => array( 'gradient', 'color', 'gradient-background' ),
		'borderColor'            => array( 'color', '__experimentalBorder', 'border-color' ),
		'fontSize'               => array( 'font-size', 'typography', 'font-size' ),
		'fontFamily'             => array( 'font-family', 'typography', 'font-family' ),
		'textShadow'             => array( 'text-shadow', 'typography', 'text-shadow' ),
		// Only core blocks have these.
		'iconColor'              => array( 'color', '', 'color' ),
		'iconBackgroundColor'    => array( 'color', '', 'background-color' ),
		'overlayColor'           => array( 'color', '', 'background-color' ),
		'overlayBackgroundColor' => array( 'color', '', 'background-color' ),
		'overlayTextColor'       => array( 'color', '', 'color' ),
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
	 * Post type of the content, or an empty string.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private $post_type = '';

	/**
	 * Names of the blocks that are allowed in the post type, or null if all of them are.
	 *
	 * @since 7.3.0
	 * @var string[]|null
	 */
	private $allowed_blocks = null;

	/**
	 * CSS that can have names which are not registered, or null if it is not loaded yet.
	 *
	 * @since 7.3.0
	 * @var string|null
	 */
	private $css = null;

	/**
	 * Checks block markup.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_Block_Markup::validate()
	 *
	 * @param string $content   Block markup.
	 * @param string $post_type Post type of the content, or an empty string.
	 * @return array[] Problems.
	 */
	public function check( string $content, string $post_type ): array {
		$this->problems       = array();
		$this->single_blocks  = array();
		$this->post_type      = $post_type;
		$this->allowed_blocks = null;
		if ( post_type_exists( $post_type ) ) {
			$post           = new WP_Post( (object) array( 'post_type' => $post_type ) );
			$allowed_blocks = get_allowed_block_types( new WP_Block_Editor_Context( array( 'post' => $post ) ) );
			if ( true !== $allowed_blocks ) {
				$this->allowed_blocks = $allowed_blocks ? array_values( $allowed_blocks ) : array();
			}
		}
		// The content of a menu is what is inside of the block that shows it.
		$menu = 'wp_navigation' === $post_type ? WP_Block_Type_Registry::get_instance()->get_registered( 'core/navigation' ) : null;
		$this->check_blocks(
			parse_blocks( $content ),
			'blocks',
			$menu ? array(
				'type'       => $menu,
				'attributes' => array(),
			) : array(),
			$menu ? array( $menu->name ) : array()
		);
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
			$has_html = '' !== trim( $block['innerHTML'] );
			$this->check_attributes( $block_type, $attributes, $has_html, $block_path );
			$this->check_scripts( $name, $attributes, $block['innerHTML'], $block_path );
			$this->check_raw_html( $name, $block['innerHTML'], $block_path );
			$this->check_hidden( $block['attrs']['style'] ?? null, $block_path );
			$this->check_bits( $block['innerHTML'], $block_path );
			if ( 'core/block' === $name ) {
				$this->check_instance( $attributes, $block['innerBlocks'], $block_path, $ancestors );
				continue;
			}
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
		if ( null !== $this->allowed_blocks && ! in_array( $name, $this->allowed_blocks, true ) ) {
			$this->add_problem( $path, 'wrong_nesting', __( 'This post type does not allow this block. It allows:' ), $this->allowed_blocks );
			return;
		}
		if (
			'' !== $this->post_type && ! in_array( $this->post_type, array( 'wp_block', 'wp_template', 'wp_template_part' ), true ) &&
			( 'core/template-part' === $name || ( 'core/post-content' === $name && ! in_array( 'core/query', $ancestors, true ) ) )
		) {
			// From `useHideBlocksFromInserter()` in the editor.
			$this->add_problem( $path, 'wrong_nesting', __( 'This block is only allowed in templates.' ) );
			return;
		}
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
	 * @param bool          $has_html   Whether the markup of the block has HTML.
	 * @param string        $path       Where the block is.
	 */
	private function check_attributes( WP_Block_Type $block_type, array $attributes, bool $has_html, string $path ): void {
		foreach ( self::TOKEN_ATTRIBUTES as $attribute => list( $type, $support, $css_class ) ) {
			// The attributes of other blocks can have the same name, and another meaning.
			$is_token = isset( $block_type->supports[ $support ] ) || str_starts_with( $block_type->name, 'core/' );
			// core/social-links also has the color itself, such as in `iconColorValue`, and uses that.
			if ( $is_token && is_string( $attributes[ $attribute ] ?? null ) && ! isset( $attributes[ "{$attribute}Value" ] ) ) {
				$css_class = '.has-' . _wp_to_kebab_case( $attributes[ $attribute ] ) . "-{$css_class}";
				$this->check_token( $type, $attributes[ $attribute ], $css_class, "{$path}.attributes.{$attribute}" );
			}
		}
		$this->check_token_references( $attributes, "{$path}.attributes" );
		if ( is_array( $attributes['style'] ?? null ) ) {
			$this->check_style( $attributes['style'], $block_type, $has_html, '', "{$path}.attributes.style" );
		}
		$visible_in = $attributes['metadata']['blockVisibility']['states'] ?? null;
		if ( is_array( $visible_in ) ) {
			$this->check_visibility_in_states( $visible_in, "{$path}.attributes.metadata.blockVisibility.states" );
		}

		if ( is_string( $attributes['className'] ?? null ) && preg_match_all( '/(?<!\S)is-style-(\S+)/', $attributes['className'], $matches ) ) {
			$styles = WP_Block_Type_Details::get_styles( $block_type );
			foreach ( $matches[1] as $style ) {
				// The editor adds a default style to every list of styles.
				if ( 'default' !== $style && ! isset( $styles[ $style ] ) && ! $this->has_css( ".is-style-{$style}" ) ) {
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
			$this->add_problem( "{$path}.attributes.slug", 'unknown_value', __( 'There is no pattern with this name.' ) . self::suggest_pattern( $attributes['slug'] ?? '', false ) );
		}
	}

	/**
	 * Suggests patterns for a name that does not exist.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $name      Name.
	 * @param bool  $is_synced Whether only synced patterns fit.
	 * @return string See `WP_Block_Type_Details::suggest()`.
	 */
	private static function suggest_pattern( $name, bool $is_synced ): string {
		$names = array();
		foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			if ( ! $is_synced || ! empty( $pattern['synced'] ) ) {
				$names[ $pattern['name'] ] = array( $pattern['title'] );
			}
		}
		return is_string( $name ) ? WP_Block_Type_Details::suggest( $name, $names ) : '';
	}

	/**
	 * Checks if a synced pattern has everything that an instance of it changes.
	 *
	 * An instance keeps what its pattern has no place for, but it does not show anywhere.
	 *
	 * @since 7.3.0
	 *
	 * @param array    $attributes   Attributes of the instance.
	 * @param array[]  $inner_blocks Parsed blocks of the instance.
	 * @param string   $path         Where the instance is.
	 * @param string[] $ancestors    Names of all blocks around the instance.
	 */
	private function check_instance( array $attributes, array $inner_blocks, string $path, array $ancestors ): void {
		$ref   = $attributes['ref'] ?? 0;
		$parts = WP_Block_Pattern_Parts::get( $ref );
		if ( ! $parts ) {
			$this->add_problem( "{$path}.attributes.ref", 'unknown_value', is_numeric( $ref ) ? __( 'There is no published synced pattern with this ID.' ) : __( 'There is no synced pattern with this name.' ) . self::suggest_pattern( $ref, true ) );
			return;
		}

		foreach ( (array) ( $attributes['content'] ?? array() ) as $name => $values ) {
			$content = $parts['content'][ $name ] ?? null;
			// Older markup has the attributes in `values`.
			$values = is_array( $values['values'] ?? null ) ? $values['values'] : (array) $values;
			if ( ! $content && array_filter( $values ) ) {
				/* translators: %s: Name of a block in a pattern. */
				$this->add_problem( "{$path}.attributes.content.{$name}", 'unknown_value', sprintf( __( 'This pattern has no content with the name "%s", so nobody would see it.' ), $name ) . ' ' . __( 'It has:' ), array_keys( $parts['content'] ) );
			}
			foreach ( $content ? array_diff( array_keys( $values ), $content['attributes'] ) : array() as $attribute ) {
				/* translators: 1: Name of an attribute. 2: Name of a block. */
				$this->add_problem( "{$path}.attributes.content.{$name}.{$attribute}", 'unknown_value', sprintf( __( 'The pattern does not take "%1$s" for this %2$s.' ), $attribute, $content['block'] ) . ' ' . __( 'It takes:' ), $content['attributes'] );
			}
		}

		foreach ( (array) ( $attributes['options'] ?? array() ) as $name => $value ) {
			$option = $parts['options'][ $name ] ?? null;
			if ( null === $option ) {
				/* translators: %s: Name of an option. */
				$this->add_problem( "{$path}.attributes.options.{$name}", 'unknown_value', sprintf( __( 'This pattern has no option with the name "%s".' ), $name ) . ' ' . __( 'It has:' ), array_keys( $parts['options'] ) );
			} elseif ( isset( $option['choices'] ) && ! ( is_scalar( $value ) && isset( $option['choices'][ $value ] ) ) ) {
				/* translators: %s: Value of an option. */
				$this->add_problem( "{$path}.attributes.options.{$name}", 'unknown_value', sprintf( __( 'This option has no choice with the value "%s".' ), is_scalar( $value ) ? $value : gettype( $value ) ) . ' ' . __( 'It has:' ), array_keys( $option['choices'] ) );
			}
		}

		$index = 0;
		foreach ( $inner_blocks as $block ) {
			if ( null === $block['blockName'] ) {
				$index += '' === trim( $block['innerHTML'] ) ? 0 : 1;
				continue;
			}
			$block_path = "{$path}.innerBlocks[{$index}] ({$block['blockName']})";
			++$index;
			if ( 'core/slot' !== $block['blockName'] ) {
				$this->add_problem( $block_path, 'wrong_nesting', __( 'Blocks in a pattern must be inside of a `core/slot` block that has the `name` of a slot, so nobody would see this one.' ) . ' ' . __( 'The pattern has these slots:' ), array_keys( $parts['slots'] ) );
				continue;
			}
			$name = $block['attrs']['name'] ?? '';
			$slot = is_string( $name ) ? $parts['slots'][ $name ] ?? null : null;
			if ( $slot ) {
				$this->check_slot( $slot, $block['innerBlocks'], $block_path, $ancestors );
			} elseif ( $block['innerBlocks'] ) {
				/* translators: %s: Name of a slot. */
				$this->add_problem( "{$block_path}.attributes.name", 'unknown_value', sprintf( __( 'This pattern has no slot with the name "%s", so nobody would see the blocks in it.' ), is_string( $name ) ? $name : '' ) . ' ' . __( 'It has:' ), array_keys( $parts['slots'] ) );
			}
		}
	}

	/**
	 * Checks the blocks that an instance has in a slot of its pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param array    $slot      Slot, from `WP_Block_Pattern_Parts::get()`.
	 * @param array[]  $blocks    Parsed blocks in the slot.
	 * @param string   $path      Where the slot is.
	 * @param string[] $ancestors Names of all blocks around the instance.
	 */
	private function check_slot( array $slot, array $blocks, string $path, array $ancestors ): void {
		$container = $slot['block'];
		$type      = WP_Block_Type_Registry::get_instance()->get_registered( $container['blockName'] );
		// They take the place of the blocks that the container has in the pattern.
		$this->check_blocks(
			$blocks,
			"{$path}.innerBlocks",
			$type ? array(
				'type'       => $type,
				'attributes' => $container['attrs'],
			) : array(),
			array_merge( $ancestors, array( 'core/block', $container['blockName'] ) )
		);

		$count = 0;
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] ) {
				continue;
			}
			$alternatives = WP_Block_Pattern_Parts::get_alternatives( $slot, $block['blockName'], $block['attrs'] );
			if ( null !== $alternatives ) {
				$this->add_problem( "{$path}.innerBlocks[{$count}] ({$block['blockName']})", 'wrong_nesting', __( 'This slot does not accept this block.' ) . ' ' . __( 'Allowed are:' ), $alternatives );
			}
			++$count;
		}
		if ( 'repeat' !== $slot['type'] || ( 0 === $count && ! empty( $slot['optional'] ) ) ) {
			return;
		}
		$min = (int) ( $slot['min'] ?? 1 );
		$max = (int) ( $slot['max'] ?? PHP_INT_MAX );
		if ( $count < $min ) {
			/* translators: 1: Number of blocks that a slot needs. 2: Number of blocks that it has. */
			$this->add_problem( $path, 'wrong_nesting', sprintf( __( 'This slot needs %1$d or more blocks, but has %2$d.' ), $min, $count ) );
		} elseif ( $count > $max ) {
			/* translators: 1: Number of blocks that a slot accepts. 2: Number of blocks that it has. */
			$this->add_problem( $path, 'wrong_nesting', sprintf( __( 'This slot accepts no more than %1$d, but has %2$d blocks.' ), $max, $count ) );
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
				$property = "--wp--preset--{$matches[1]}--" . _wp_to_kebab_case( $matches[2] );
				$this->check_token( $matches[1], $matches[2], $property, "{$path}.{$key}" );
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
	 * @param string $css  CSS class or custom property that applies the token.
	 * @param string $path Where the token is used.
	 */
	private function check_token( string $type, string $slug, string $css, string $path ): void {
		if ( WP_Block_Design_Tokens::exists( $type, $slug ) || $this->has_css( $css ) ) {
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
	 * Checks if a class or custom property is in the CSS of WordPress, the theme, or a block.
	 *
	 * Content can use names that were registered in the past, or that a theme only has in its CSS.
	 * This only looks at files that are certainly loaded, and not at the ones that plugins enqueue.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Selector of the class, or name of the custom property.
	 * @return bool Whether it is there.
	 */
	private function has_css( string $name ): bool {
		if ( null === $this->css ) {
			$files = array( ABSPATH . WPINC . '/css/dist/block-library/style.css', get_theme_file_path( 'style.css' ), get_template_directory() . '/style.css' );
			foreach ( (array) ( $GLOBALS['editor_styles'] ?? array() ) as $file ) {
				if ( is_string( $file ) && ! preg_match( '~^(?:https?:)?//~', $file ) ) {
					$files[] = get_theme_file_path( $file );
				}
			}
			$css = array( wp_get_global_stylesheet( array( 'custom-css' ) ) );
			foreach ( wp_styles()->registered as $style ) {
				// From `wp_enqueue_block_style()`, and other styles that can be inlined.
				$files[] = $style->extra['path'] ?? '';
				array_push( $css, ...( $style->extra['after'] ?? array() ) );
			}
			foreach ( array_unique( array_filter( $files, 'is_file' ) ) as $file ) {
				$css[] = file_get_contents( $file );
			}
			$this->css = implode( "\n", array_filter( $css, 'is_string' ) );
		}
		// Not only the start of a longer name. A custom property also needs its value.
		return 1 === preg_match( '/' . preg_quote( $name, '/' ) . ( str_starts_with( $name, '--' ) ? '\s*:' : '(?![\w-])' ) . '/', $this->css );
	}

	/**
	 * Checks if a block uses the parts of its `style` attribute.
	 *
	 * The JavaScript that saves a block writes most styles into its HTML, also the ones that the
	 * block does not support. PHP only adds the ones that it supports.
	 *
	 * @since 7.3.0
	 *
	 * @param array         $style      The attribute, or a part of it.
	 * @param WP_Block_Type $block_type Block type.
	 * @param bool          $has_html   Whether the styles can be in the HTML of the block.
	 * @param string        $prefix     Path of the part, with a dot at the end, or an empty string.
	 * @param string        $path       Where the part is.
	 */
	private function check_style( array $style, WP_Block_Type $block_type, bool $has_html, string $prefix, string $path ): void {
		$properties = WP_Block_Type_Details::get_style_properties( $block_type );
		foreach ( $style as $key => $value ) {
			$property = $prefix . $key;
			// The place in a parent with a flex or grid layout does not depend on the block, and PHP adds the styles of
			// elements to every block.
			if ( in_array( $property, array( 'layout', 'elements' ), true ) || null === $value || '' === $value || array() === $value ) {
				continue;
			}
			if ( '' === $prefix && preg_match( '/^[:@]/', (string) $key ) && is_array( $value ) ) {
				$sizes = array_keys( WP_Theme_JSON::get_viewport_media_queries( wp_get_global_settings( array( 'viewport' ) ) ) );
				if ( str_starts_with( $key, '@' ) && ! in_array( $key, $sizes, true ) ) {
					/* translators: %s: Name of a screen size, such as "@mobile". */
					$this->add_problem( "{$path}.{$key}", 'unknown_value', sprintf( __( 'This site has no screen size with the name "%s".' ), $key ) . ' ' . __( 'It has:' ), $sizes );
					continue;
				}
				// Styles for a state or screen size are never in the HTML.
				$this->check_style( $value, $block_type, false, '', "{$path}.{$key}" );
				continue;
			}
			if ( '' === $prefix && str_starts_with( (string) $key, '-' ) ) {
				// Styles for a state that the block declares, such as `-open`, or for one of the post, such as `-no-image`.
				if ( ! isset( _wp_get_states_of_single_block( $block_type, array( $key => array() ) )[ $key ] ) || ! _wp_has_terms_of_content_state( $key ) ) {
					$states = array_keys( wp_get_block_custom_states( $block_type ) + wp_get_content_states() );
					/* translators: %s: Name of a state, such as "-open". */
					$this->add_problem( "{$path}.{$key}", 'unknown_value', sprintf( __( 'This block has no state with the name "%s".' ), $key ) . ' ' . __( 'It has:' ), $states );
				} elseif ( is_array( $value ) ) {
					$this->check_style( $value, $block_type, false, '', "{$path}.{$key}" );
				}
				continue;
			}

			$is_parent = false;
			foreach ( $properties as $supported ) {
				if ( $supported === $property || str_starts_with( $property, "{$supported}." ) ) {
					continue 2;
				}
				$is_parent = $is_parent || str_starts_with( $supported, "{$property}." );
			}
			if ( $is_parent && is_array( $value ) ) {
				$this->check_style( $value, $block_type, $has_html, "{$property}.", "{$path}.{$key}" );
			} elseif ( ! $has_html || ( WP_Block_Type_Details::can_create( $block_type->name ) && ! WP_Block_Save_Functions::saves_style( $block_type, $property, $value ) ) ) {
				// The same part of the attribute has the closest alternatives.
				$group   = strtok( $property, '.' );
				$related = array_filter( $properties, static fn( $supported ) => str_starts_with( $supported, "{$group}." ) );
				$this->add_problem( "{$path}.{$key}", 'unsupported_style', __( 'This block does not support this style. It supports:' ), $related ? $related : $properties );
			}
		}
	}

	/**
	 * Checks the states in which a block shows or not.
	 *
	 * With a wrong name, `true` hides the block for good, and `false` never does.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $config The states, by the name of the block that has them, or `post`.
	 * @param string $path   Where they are.
	 */
	private function check_visibility_in_states( array $config, string $path ): void {
		foreach ( $config as $owner => $states ) {
			$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $owner );
			if ( 'post' !== $owner && ! $block_type ) {
				/* translators: %s: Name of a block, such as "core/query". */
				$this->add_problem( "{$path}.{$owner}", 'unknown_value', sprintf( __( 'There is no block with the name "%s".' ), $owner ) . ' ' . __( 'The states of the post are in `post`.' ) );
				continue;
			}

			// A state of an element in a block, such as a tab, is not around any other block.
			$known = 'post' === $owner
				? wp_get_content_states()
				: array_filter( wp_get_block_custom_states( $block_type ), static fn( $state ) => ! $state['is_inner'] );
			foreach ( is_array( $states ) ? $states : array() as $key => $shows ) {
				$is_known = isset( $known[ $key ] ) || ( 'post' === $owner && _wp_get_content_state( (string) $key ) && _wp_has_terms_of_content_state( (string) $key ) );
				if ( ! $is_known ) {
					$message = 'post' === $owner
						/* translators: %s: Name of a state, such as "-no-image". */
						? sprintf( __( 'Posts have no state with the name "%s".' ), $key )
						/* translators: 1: Name of a block, 2: Name of a state, such as "-open". */
						: sprintf( __( '%1$s has no state with the name "%2$s" that can hide a block in it.' ), $owner, $key );
					$this->add_problem( "{$path}.{$owner}.{$key}", 'unknown_value', $message . ' ' . __( 'It has:' ), array_keys( $known ) );
				} elseif ( ! is_bool( $shows ) ) {
					$this->add_problem( "{$path}.{$owner}.{$key}", 'unknown_value', __( 'This has to be `false`, which hides the block in the state, or `true`, which shows it only there.' ) );
				}
			}
		}
	}

	/**
	 * Finds links and event handlers that run a script.
	 *
	 * WordPress removes them when someone saves a post who is not allowed to use them. An agent can
	 * have more rights than the person whose text it adds.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name       Block name.
	 * @param array  $attributes Attributes in the block comment.
	 * @param string $html       HTML of the block, without its inner blocks.
	 * @param string $path       Where the block is.
	 */
	private function check_scripts( string $name, array $attributes, string $html, string $path ): void {
		array_walk_recursive(
			$attributes,
			function ( $value, $key ) use ( $path ) {
				if ( is_string( $value ) && preg_match( '/(?:href|link|src|url)$/i', (string) $key ) && self::is_script( $value ) ) {
					$this->add_problem( "{$path}.attributes", 'unsafe_html', __( 'A link runs a script.' ) );
				}
			}
		);
		if ( in_array( $name, WP_Block_Save_Functions::SPECIAL_BLOCKS, true ) ) {
			// People use these for their own HTML.
			return;
		}

		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			if ( 'SCRIPT' === $processor->get_tag() ) {
				$this->add_problem( $path, 'unsafe_html', __( 'The HTML has a script.' ) );
			} elseif ( in_array( $processor->get_tag(), array( 'BASE', 'STYLE', 'IFRAME' ), true ) ) {
				// These belong into a block for HTML: a frame can run a script, and the others change the whole page.
				/* translators: %s: Name of an HTML element. */
				$this->add_problem( $path, 'unsafe_html', sprintf( __( 'The HTML has the element `%s`, which this block does not use.' ), strtolower( $processor->get_tag() ) ) );
			}
			foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $attribute ) {
				if ( str_starts_with( $attribute, 'on' ) || 'srcdoc' === $attribute ) {
					/* translators: %s: Name of an HTML attribute. */
					$this->add_problem( $path, 'unsafe_html', sprintf( __( 'The HTML attribute `%s` runs a script.' ), $attribute ) );
				} elseif ( in_array( $attribute, wp_kses_uri_attributes(), true ) && self::is_script( (string) $processor->get_attribute( $attribute ) ) ) {
					$this->add_problem( $path, 'unsafe_html', __( 'A link runs a script.' ) );
				}
			}
		}
	}

	/**
	 * Finds HTML in place of blocks. It works, but people can not change it without knowing HTML, and it does not follow
	 * the design of the site.
	 *
	 * A Custom HTML block is right for something from another service, such as a frame or a script.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name.
	 * @param string $html HTML of the block, without its inner blocks.
	 * @param string $path Where the block is.
	 */
	private function check_raw_html( string $name, string $html, string $path ): void {
		$is_html_block = 'core/html' === $name;
		if ( ! $is_html_block && ! in_array( $name, self::TEXT_BLOCKS, true ) ) {
			return;
		}

		$controls  = array();
		$blocks    = array();
		$has_text  = false;
		$has_embed = false;
		$has_style = false;
		$processor = new WP_HTML_Tag_Processor( $html );
		$is_first  = true;
		while ( $processor->next_token() ) {
			if ( '#text' === $processor->get_token_name() ) {
				$has_text = $has_text || '' !== trim( $processor->get_modifiable_text() );
				continue;
			}
			if ( '#tag' !== $processor->get_token_type() || $processor->is_tag_closer() ) {
				continue;
			}
			$tag = $processor->get_tag();
			if ( in_array( $tag, array( 'BUTTON', 'FORM', 'INPUT', 'SELECT', 'TEXTAREA' ), true ) ) {
				$controls[] = '<' . strtolower( $tag ) . '>';
			}
			if ( isset( self::BLOCKS_FOR_TAGS[ $tag ] ) ) {
				$blocks[] = self::BLOCKS_FOR_TAGS[ $tag ];
			}
			$has_embed = $has_embed || in_array( $tag, array( 'CANVAS', 'IFRAME', 'SCRIPT', 'STYLE', 'SVG' ), true );
			// The first tag is the block itself.
			$has_style = $has_style || ( ! $is_first && ! self::is_style_of_editor( $tag, $processor->get_attribute( 'style' ) ) );
			$is_first  = false;
		}

		$advice = function_exists( 'wp_create_gap' )
			? __( 'If no block, pattern, or style can do this, say so, and use `core/gap-record` if the person wants it.' )
			: __( 'If no block, pattern, or style can do this, say so.' );
		if ( $controls ) {
			/* translators: %s: HTML tags. */
			$this->add_problem( $path, 'raw_html', sprintf( __( 'This has controls in raw HTML (%s), which nobody can change in the editor.' ), implode( ', ', array_unique( $controls ) ) ) . ' ' . $advice );
		} elseif ( $is_html_block && ( $has_text || ( $blocks && ! $has_embed ) ) ) {
			$this->add_problem( $path, 'raw_html', __( 'People can only change this as code, and it does not follow the design of the site. Blocks for it:' ), $blocks ? array_values( array_unique( $blocks ) ) : array( 'core/paragraph' ) );
		} elseif ( ! $is_html_block && $has_style ) {
			$this->add_problem( $path, 'raw_html', __( 'The text has a tag with inline styles, which nobody can change in the editor. Use the attributes of the block, or its styles.' ) . ' ' . $advice );
		}
	}

	/**
	 * Checks if the toolbar of a text writes a style, so that people can also change it there.
	 *
	 * @since 7.3.0
	 *
	 * @param string           $tag   Name of the tag, in upper case.
	 * @param string|true|null $style Its `style` attribute.
	 * @return bool Whether it is a color, an underline, or the width of an image in the text, or there is no style.
	 */
	private static function is_style_of_editor( string $tag, $style ): bool {
		$patterns = array(
			'IMG'  => '/^width:[\d.]+px;?$/',
			'MARK' => '/^((background-)?color:[^;]+(;|$))+$/',
			'SPAN' => '/^text-decoration:underline;?$/',
		);
		$style    = is_string( $style ) ? preg_replace( '/\s+/', '', $style ) : '';
		return '' === $style || ( isset( $patterns[ $tag ] ) && preg_match( $patterns[ $tag ], $style ) );
	}

	/**
	 * Finds CSS of a block that hides something. Visitors still get it, and everybody can find it.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $style The `style` attribute, or a part of it.
	 * @param string $path  Where the block is.
	 */
	private function check_hidden( $style, string $path ): void {
		if ( ! is_array( $style ) ) {
			return;
		}
		array_walk_recursive(
			$style,
			function ( $value, $key ) use ( $path ): void {
				if ( 'css' === $key && is_string( $value ) && preg_match( '/display\s*:\s*none|visibility\s*:\s*hidden/i', $value ) ) {
					$this->add_problem( $path, 'hidden_with_css', __( 'CSS only hides this. It is still on the page, and everybody can find it. To hide a block at a screen size, use `blockVisibility` in its `metadata`. If only some people may see something, such as prices for members, no style can do that, so say so.' ) );
				}
			}
		);
	}

	/**
	 * Finds live values that do not exist, so that visitors only see the text that was saved for them.
	 *
	 * @since 7.3.0
	 *
	 * @param string $html HTML of the block, without its inner blocks.
	 * @param string $path Where the block is.
	 */
	private function check_bits( string $html, string $path ): void {
		if ( ! str_contains( $html, 'wp-bit' ) ) {
			return;
		}

		$processor = new WP_Bits_Processor( $html );
		while ( $bit = $processor->next_bit() ) {
			if ( null === self::get_bit_type( $bit['name'], $bit['attributes'] ) ) {
				/* translators: 1: Name of a block bindings source. 2: The text that is shown instead of the value. */
				$this->add_problem( $path, 'unknown_value', sprintf( __( 'The site has no such value of "%1$s", so visitors see "%2$s". `core/bits-query` lists all values.' ), $bit['name'], $bit['fallback'] ) );
			}
		}

		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( 'A' ) ) {
			$url = explode( '#wp-bit=', (string) $processor->get_attribute( 'href' ), 2 );
			if ( ! isset( $url[1] ) ) {
				continue;
			}
			wp_parse_str( "name={$url[1]}", $attributes );
			$attributes = array_filter( $attributes, 'is_string' );
			$name       = $attributes['name'] ?? '';
			if ( 'url' !== self::get_bit_type( $name, array_diff_key( $attributes, array( 'name' => true ) ) ) ) {
				/* translators: 1: Name of a block bindings source. 2: URL. */
				$this->add_problem( $path, 'unknown_value', sprintf( __( 'The site has no such address of "%1$s", so the link goes to "%2$s". `core/bits-query` lists all values.' ), $name, $url[0] ) );
			}
		}
	}

	/**
	 * Returns the type of a live value.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $name       Name of a block bindings source.
	 * @param string[] $attributes Attributes that select a field of the source.
	 * @return string|null Type of the field, or null if it does not exist. `url` if the source does not say.
	 */
	private static function get_bit_type( string $name, array $attributes ): ?string {
		$source = get_block_bindings_source( $name );
		if ( ! $source ) {
			return null;
		}
		return ! $source->has_fields() ? 'url' : _wp_parse_bit( $source, $attributes )['type'] ?? null;
	}

	/**
	 * Checks if a URL runs a script when someone opens it.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param string $url URL.
	 * @return bool Whether it does.
	 */
	public static function is_script( string $url ): bool {
		// Browsers ignore spaces and control characters in the scheme.
		return 1 === preg_match( '~^(?:javascript:|vbscript:|data:(?!(?:audio|font|image|video)/))~i', preg_replace( '/[\x00-\x20]+/', '', $url ) );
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
