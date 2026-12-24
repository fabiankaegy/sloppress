<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Api\React;
use WordPress\React\Flight\{ClientReference, Hooks};
use WordPress\React\JS\{Arr, Func, Interop, Obj, Sym};

/**
 * Renders blocks with React components.
 *
 * WordPress puts pages together from strings, but nested components have to be in one tree to share
 * context and state. So a block with a component returns an empty element as long as there is a
 * component around it: a slot. When the HTML of the blocks around it is complete, it is converted to
 * React nodes, and slots become the elements that they stand for. Filters see slots like any other
 * block, and what they add to the attributes goes to the component as `blockProps`.
 */
final class Blocks {
	/** How the router regions for pages of a query start. */
	public const REGION = 'react-';

	/** @var array<string, array{0: string, 1: string}> The app and the export by the name of the block. */
	private static array $components = array();

	/** @var array<string, array{0: string, 1: ?string}> The handles of the script and the style for the editor, for blocks whose component is also there. */
	private static array $editors = array();

	/** How many components are around what WordPress renders now. */
	private static int $depth = 0;

	/** @var array<string, \Closure(Obj): Element> Creates the elements of slots, from their attributes. */
	private static array $slots = array();

	private static int $slot_count = 0;

	/** Keeps content from referring to a slot, which could be of a block that a filter removed. */
	private static string $secret = '';

	/** @var array<string, true> The apps of the slots. */
	private static array $apps = array();

	/** @var list<array{0: int, 1: array<string, true>}> The depths and the apps around excerpts. */
	private static array $outer = array();

	/** Whether to render what was in the content of a post again. */
	private static bool $was_in_content = false;

	/** @var \WeakMap<Obj, \WP_Block> The blocks by the attributes that their components got, to render inner blocks again. */
	private static \WeakMap $blocks;

	/** @var \WeakMap<\WP_Block, array> What blocks were before they became a slot. */
	private static \WeakMap $parsed;

	/**
	 * Lets components render blocks, no matter whether these are registered already.
	 *
	 * @param string                $app        The app that exports the components.
	 * @param array<string, string> $components The names of the exports by the name of the block.
	 * @param array<string, array{0: string, 1: ?string}> $editors See `$editors`.
	 */
	public static function register( string $app, array $components, array $editors = array() ): void {
		self::$parsed ??= new \WeakMap();
		self::$blocks ??= new \WeakMap();
		self::$editors  = $editors + self::$editors;
		add_filter( 'register_block_type_args', array( self::class, 'args' ), PHP_INT_MAX, 2 );
		add_filter( 'get_the_excerpt', array( self::class, 'start_excerpt' ), PHP_INT_MIN );
		add_filter( 'get_the_excerpt', array( self::class, 'end_excerpt' ), PHP_INT_MAX );
		foreach ( $components as $name => $export ) {
			self::$components[ $name ] = array( $app, $export );
			add_filter( "render_block_$name", array( self::class, 'finish' ), PHP_INT_MAX, 3 );
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
			if ( $type ) {
				$args = array(
					'attributes'            => $type->attributes,
					'editor_script_handles' => $type->editor_script_handles,
					'editor_style_handles'  => $type->editor_style_handles,
					'supports'              => $type->supports,
				);
				foreach ( self::args( $args, $name ) as $key => $value ) {
					$type->$key = $value;
				}
			}
		}
	}

	/** The component replaces everything that the block did on the site before. */
	public static function args( array $args, string $name ): array {
		if ( isset( self::$components[ $name ] ) ) {
			unset( $args['supports']['interactivity'] );
			$args = array(
				'render_callback'        => self::render( ... ),
				'skip_inner_blocks'      => true,
				'view_script_handles'    => array(),
				'view_script_module_ids' => array(),
			) + $args;
		}
		if ( isset( self::$editors[ $name ] ) ) {
			[ $script, $style ]              = self::$editors[ $name ];
			$args['editor_script_handles'][] = $script;
			if ( $style ) {
				$args['editor_style_handles'][] = $style;
			}
			// What people cannot edit in place gets a control in the sidebar, if it has a label.
			foreach ( $args['attributes'] ?? array() as $key => $attribute ) {
				if ( isset( $attribute['label'] ) && ! isset( $attribute['control'] ) && in_array( $attribute['type'] ?? null, array( 'string', 'number', 'integer', 'boolean' ), true ) ) {
					$args['attributes'][ $key ]['autoGenerateControl'] = true;
				}
			}
		}
		return $args;
	}

	/** Excerpts are text, which slots do not have. */
	public static function start_excerpt( mixed $excerpt ): mixed {
		self::$outer[] = array( self::$depth, self::$apps );
		self::$depth   = 0;
		self::$apps    = array();
		return $excerpt;
	}

	public static function end_excerpt( mixed $excerpt ): mixed {
		[ self::$depth, self::$apps ] = array_pop( self::$outer ) ?? array( 0, array() );
		return $excerpt;
	}

	/** Whether there is a component around what WordPress renders now, so that it needs a slot. */
	public static function is_inside(): bool {
		return self::$depth > 0;
	}

	/**
	 * Returns HTML that stands for an element.
	 *
	 * @param string                 $app        The app that the element needs.
	 * @param \Closure(Obj): Element $create     Gets the attributes that the slot has in the end.
	 * @param string                 $attributes The attributes that it starts with, as HTML.
	 */
	public static function slot( string $app, \Closure $create, string $attributes = '' ): string {
		self::$secret       = self::$secret ?: bin2hex( random_bytes( 8 ) );
		$id                 = self::$secret . ++self::$slot_count;
		self::$apps[ $app ] = true;
		self::$slots[ $id ] = $create;
		return sprintf( '<%1$s data-wp-react="%2$s" %3$s></%1$s>', Html::SLOT, $id, $attributes );
	}

	/** Converts HTML with slots to React nodes. */
	private static function nodes( string $html ): Arr {
		$nodes = Html::nodes( $html, static fn ( string $id, Obj $attributes ): ?Element => isset( self::$slots[ $id ] ) ? self::$slots[ $id ]( $attributes ) : null );
		if ( ! self::$depth && ! self::$outer ) {
			self::$slots = array();
		}
		return $nodes;
	}

	/**
	 * Renders something in PHP as a part of the tree of a component.
	 *
	 * @param \Closure(): string $render
	 */
	private static function inside( \Closure $render ): Arr {
		++self::$depth;
		try {
			$html = self::text( $render() );
		} finally {
			--self::$depth;
		}
		return self::nodes( $html );
	}

	/**
	 * What `<Blocks>` renders.
	 *
	 * @param string|null $content The default is the content of the post.
	 * @param int         $post    The post that the content is about. The default is the current one.
	 */
	public static function content( ?string $content, int $post = 0 ): Arr {
		$previous = $GLOBALS['post'] ?? null;
		$post     = get_post( $post ?: null );
		self::set_post( $post );
		$nodes = self::inside( static fn (): string => (string) apply_filters( 'the_content', $content ?? $post->post_content ?? '' ) );
		self::set_post( $previous );
		return $nodes;
	}

	/** Applies the filters for text that WordPress otherwise applies to the whole page. */
	private static function text( string $html ): string {
		$is_content = self::$was_in_content || doing_filter( 'the_content' );
		foreach ( array( 'capital_P_dangit', 'wptexturize', 'convert_smilies', ...( $is_content ? array( 'shortcode_unautop', 'do_shortcode' ) : array() ) ) as $filter ) {
			if ( false !== has_filter( 'the_content', $filter ) ) {
				$html = $filter( $html );
			}
		}
		return $html;
	}

	/** Returns the slot for a block. */
	private static function render( array $attributes, string $content, \WP_Block $block ): string {
		$children    = array();
		$inner       = array();
		$inner_props = self::inner_props( $block );
		foreach ( $block->inner_blocks as $index => $inner_block ) {
			$nodes = self::inside( static fn (): string => self::render_inner( $inner_block, $block ) );
			if ( $nodes->list ) {
				$children[] = new Element( Sym::for( 'react.fragment' ), array( 'children' => $nodes ), (string) $index );
				// Other blocks do not expect that their attributes are public.
				$has_component = isset( self::$components[ $inner_block->name ] );
				$inner[]       = array( 'name' => $inner_block->name ) + ( $has_component ? array( 'attributes' => (object) self::attributes( $inner_block, $inner_block->attributes ) ) : array() );
			}
		}

		$attributes = self::attributes( $block, $attributes );
		if ( isset( $attributes['anchor'] ) ) {
			\WP_Block_Supports::$block_to_render['attrs']['anchor'] = $attributes['anchor'];
		}

		// The HTML that the block saved is gone, so filters must not look for it.
		self::$parsed[ $block ]              = $block->parsed_block;
		$block->parsed_block['innerHTML']    = '';
		$block->parsed_block['innerContent'] = array_fill( 0, count( $block->inner_blocks ), null );

		[ $app, $export ] = self::$components[ $block->name ];
		$component        = Page::component( $app, $export );
		$props            = array(
			'attributes'  => Interop::toJs( (object) $attributes ),
			'context'     => Interop::toJs( (object) $block->context ),
			'innerBlocks' => Interop::toJs( $inner ),
			'children'    => new Arr( $children ),
		);
		$icons            = $component instanceof ClientReference ? self::icons( array( $attributes, $inner ) ) : array();
		if ( $icons ) {
			$props['icons'] = Interop::toJs( (object) $icons );
		}
		self::$blocks[ $props['attributes'] ] = $block;

		$post = $GLOBALS['post'] ?? null;
		return self::slot(
			$app,
			static function ( Obj $block_props ) use ( $component, $props, $post, $inner_props, $block ): Element {
				if ( wp_should_skip_block_supports_serialization( $block->block_type, 'layout' ) ) {
					self::move_layout( $block_props, $inner_props );
				}
				return self::element(
					$component,
					array(
						'blockProps' => $block_props,
						'innerProps' => $inner_props,
					) + $props,
					$post
				);
			},
			get_block_wrapper_attributes()
		);
	}

	/**
	 * Returns what the supports of a block add to an element inside of it, instead of the outermost one.
	 *
	 * These are the supports with `__experimentalSkipSerialization`. WordPress leaves them to the block.
	 */
	private static function inner_props( \WP_Block $block ): Obj {
		$type     = $block->block_type;
		$original = $type->supports;
		$skipped  = array();
		foreach ( $original ?? array() as $name => $support ) {
			$skip = $support['__experimentalSkipSerialization'] ?? false;
			if ( $skip ) {
				$features         = is_array( $skip ) ? $skip : array_keys( $support );
				$skipped[ $name ] = array( '__experimentalSkipSerialization' => array_values( array_diff( array_keys( $support ), $features ) ) ) + $support;
			}
		}
		if ( ! $skipped ) {
			return new Obj();
		}
		$type->supports = $skipped + array_fill_keys( array( 'className', 'customClassName' ), false );
		try {
			return Html::to_props( get_block_wrapper_attributes() );
		} finally {
			$type->supports = $original;
		}
	}

	/** Moves the classes that `wp_render_layout_support_flag()` added, for blocks with another element around inner blocks. */
	private static function move_layout( Obj $from, Obj $to ): void {
		$classes = explode( ' ', (string) $from->get( 'className' ) );
		$layout  = preg_grep( '/^(is-layout-|wp-container-|wp-block-.+-is-layout-|has-global-padding$|is-nowrap$|is-content-justification-|is-(?:horizontal|vertical)$)/', $classes );
		$from->set( 'className', implode( ' ', array_diff( $classes, $layout ) ) );
		$to->set( 'className', trim( $to->get( 'className' ) . ' ' . implode( ' ', $layout ) ) );
	}

	/** Returns the name of the block that a component got its attributes from. */
	public static function name( Obj $attributes ): string {
		return self::$blocks[ $attributes ]->name ?? '';
	}

	/**
	 * Renders the inner blocks of a component again, for example for each post of a query.
	 *
	 * @param Obj   $attributes What the component got.
	 * @param array $context    The context to add.
	 */
	public static function inner_blocks( Obj $attributes, array $context ): Arr {
		$block     = self::$blocks[ $attributes ];
		$available = \Closure::bind( static fn (): array => $block->available_context, null, \WP_Block::class )();
		return self::inside( static fn (): string => implode( '', array_map( static fn ( array $inner ): string => ( new \WP_Block( $inner, $context + $available ) )->render(), $block->parsed_block['innerBlocks'] ) ) );
	}

	/** Returns the SVG of an icon that people can choose. */
	public static function icon( string $name ): string {
		$icon       = \WP_Icons_Registry::get_instance()->get_registered_icon( $name );
		$collection = $icon ? \WP_Icon_Collections_Registry::get_instance()->get_registered( $icon['collection'] ) : null;
		return $collection && ! $collection['public'] ? '' : wp_get_icon( $name, array( 'size' => null ) );
	}

	/**
	 * Finds the icons in attributes, so that a component in the browser can show them later.
	 *
	 * @return array<string, string> The SVGs by the names of the icons.
	 */
	private static function icons( array|\stdClass $values ): array {
		$icons = array();
		foreach ( (array) $values as $value ) {
			if ( is_array( $value ) || $value instanceof \stdClass ) {
				$icons += self::icons( $value );
			} elseif ( wp_is_valid_icon_name( $value ) ) {
				$icons[ $value ] = self::icon( $value );
			}
		}
		return array_filter( $icons );
	}

	/** Creates the element for a block. When its component runs, the loop with the post can be over. */
	private static function element( mixed $component, array $props, ?\WP_Post $post ): Element {
		$element = new Element( $component, $props );
		if ( $component instanceof ClientReference ) {
			return $element;
		}
		// Unlike a component from PHP, a function from JavaScript needs no `Fiber`, which WordPress Playground does not have.
		return new Element(
			new Func(
				static function () use ( $element, $props, $post ): Element {
					self::set_post( $post );
					if ( React::$dispatcher instanceof Hooks ) {
						React::$dispatcher->attributes = $props['attributes'];
					}
					return $element;
				}
			)
		);
	}

	private static function set_post( ?\WP_Post $post ): void {
		if ( $post && $post !== ( $GLOBALS['post'] ?? null ) ) {
			$GLOBALS['post'] = $post;
			setup_postdata( $post );
		}
	}

	/** Renders the components when the outermost block with one is complete. */
	public static function finish( string $html, array $parsed_block, \WP_Block $block ): string {
		if ( ! isset( self::$parsed[ $block ] ) ) {
			return $html;
		}
		$block->parsed_block = self::$parsed[ $block ];
		unset( self::$parsed[ $block ] );
		if ( self::$depth || ! str_contains( $html, '<' . Html::SLOT ) ) {
			return $html;
		}
		$post = $GLOBALS['post'] ?? null;
		try {
			$html = Page::island(
				self::nodes( $html ),
				// Inner blocks get everything that the blocks around them provide.
				array( 'blocks', $block->parsed_block, \Closure::bind( static fn (): array => $block->available_context, null, \WP_Block::class )(), self::$was_in_content || doing_filter( 'the_content' ) )
			);
		} catch ( \Throwable $error ) {
			// The rest of the page still works.
			$html = Page::error_html( $error, $block->name );
		}
		self::set_post( $post );
		return self::add_region( $html, $block->parsed_block );
	}

	/**
	 * Lets the router of the Interactivity API replace the block, if `Pagination` wants that.
	 *
	 * Its element only names the region, which has to be around the posts, too. A block that runs in the
	 * browser belongs to React, and one with others that cannot start again needs a new page. The links
	 * have no effect other than those of a link then.
	 */
	private static function add_region( string $html, array $parsed_block ): string {
		if ( ! str_contains( $html, 'data-wp-router-region="' . self::REGION ) || str_starts_with( $html, '<!--' ) ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		$tags->next_tag();
		$tags->set_bookmark( 'root' );
		$region = null;
		while ( $tags->next_tag( 'NAV' ) ) {
			$name = (string) $tags->get_attribute( 'data-wp-router-region' );
			if ( str_starts_with( $name, self::REGION ) ) {
				$region ??= $name;
				$tags->remove_attribute( 'data-wp-router-region' );
			}
		}
		if ( $region && self::can_navigate( $parsed_block['innerBlocks'] ) && $tags->seek( 'root' ) ) {
			wp_enqueue_script_module( '@wordpress/block-library/query/view' );
			$tags->set_attribute( 'data-wp-interactive', 'core/query' );
			$tags->set_attribute( 'data-wp-router-region', $region );
			$tags->set_attribute( 'data-wp-context', '{}' );
			$tags->set_attribute( 'data-wp-key', $region );
		}
		return $tags->get_updated_html();
	}

	/** Whether all blocks still work when the browser replaces them. The query loop has the same rule. */
	private static function can_navigate( array $parsed_blocks ): bool {
		return array_all(
			$parsed_blocks,
			static function ( array $block ): bool {
				$type    = \WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] );
				$support = $type->supports['interactivity'] ?? null;
				return ( isset( self::$components[ $block['blockName'] ] ) || true === $support || true === ( $support['clientNavigation'] ?? null ) ) && self::can_navigate( $block['innerBlocks'] );
			}
		);
	}

	/**
	 * Returns the apps of the slots since the last call.
	 *
	 * @return list<string>
	 */
	public static function take_apps(): array {
		$apps       = array_keys( self::$apps );
		self::$apps = array();
		return $apps;
	}

	/** Renders a block again that `finish()` rendered. */
	public static function tree( array $parsed_block, array $context, bool $is_content ): Arr {
		self::$was_in_content = $is_content;
		return self::inside( static fn (): string => new \WP_Block( $parsed_block, $context )->render() );
	}

	/** Does what `WP_Block::render()` does for inner blocks. */
	private static function render_inner( \WP_Block $block, \WP_Block $parent_block ): string {
		/** This filter is documented in wp-includes/blocks.php */
		$html = apply_filters( 'pre_render_block', null, $block->parsed_block, $parent_block );
		if ( null !== $html ) {
			return (string) $html;
		}
		$parsed  = $block->parsed_block;
		$context = $block->context;

		/** This filter is documented in wp-includes/blocks.php */
		$block->parsed_block = apply_filters( 'render_block_data', $parsed, $parsed, $parent_block );

		/** This filter is documented in wp-includes/blocks.php */
		$block->context = apply_filters( 'render_block_context', $context, $block->parsed_block, $parent_block );

		if ( $block->context !== $context ) {
			$block->refresh_context_dependents();
		} elseif ( $block->parsed_block !== $parsed ) {
			$block->refresh_parsed_block_dependents();
		}
		return $block->render();
	}

	/**
	 * Returns the HTML that has attributes of a block, without its inner blocks.
	 *
	 * Those of a synced pattern come from the pattern. Blocks in the content are the source of an attribute instead.
	 */
	public static function saved_html( array $parsed_block ): string {
		$inner_blocks = $parsed_block['innerBlocks'] ?? array();
		return 'core/block' === $parsed_block['blockName'] && $inner_blocks ? serialize_blocks( $inner_blocks ) : $parsed_block['innerHTML'] ?? '';
	}

	/** Adds the attributes that are only in the HTML of the block. */
	private static function attributes( \WP_Block $block, array $attributes ): array {
		$all    = $block->block_type->attributes ?? array();
		$schema = $all;
		if ( block_has_support( $block->block_type, 'anchor' ) && ! isset( $attributes['anchor'] ) ) {
			$schema['anchor'] = array(
				'source'    => 'attribute',
				'attribute' => 'id',
				'selector'  => '*',
			);
		}
		foreach ( $attributes['metadata']['bindings'] ?? array() as $name => $binding ) {
			if ( isset( $attributes[ $name ] ) && ( $schema[ $name ]['default'] ?? null ) !== $attributes[ $name ] ) {
				unset( $schema[ $name ] );
			}
		}
		$attributes = Html::attributes( self::saved_html( $block->parsed_block ), $schema, self::text( ... ) ) + $attributes;
		foreach ( $attributes as $name => $value ) {
			// PHP does not know whether an empty array was an object.
			if ( array() === $value && 'object' === ( $all[ $name ]['type'] ?? null ) ) {
				$attributes[ $name ] = new \stdClass();
			}
		}
		return function_exists( '_wp_render_block_bits' ) ? self::bits( $attributes, $block ) : $attributes;
	}

	/**
	 * Puts the current values into texts and links, see `bits.php`. The text of a component is not in the HTML that its filter gets.
	 *
	 * @param mixed $value An attribute, or a part of one.
	 */
	private static function bits( mixed $value, \WP_Block $block ): mixed {
		if ( is_array( $value ) || $value instanceof \stdClass ) {
			$values = array_map( static fn ( mixed $item ): mixed => self::bits( $item, $block ), (array) $value );
			return is_array( $value ) ? $values : (object) $values;
		}
		if ( ! is_string( $value ) || ! str_contains( $value, 'wp-bit' ) ) {
			return $value;
		}
		return str_contains( $value, '<' ) ? _wp_render_block_bits( $value, $block->parsed_block, $block ) : ( function_exists( '_wp_render_url_bit' ) ? _wp_render_url_bit( $value, $block ) : $value );
	}
}
