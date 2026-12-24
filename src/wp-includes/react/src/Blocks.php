<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Api\{Interactivity, React};
use WordPress\React\Flight\{ClientReference, Hooks, LocalReference};
use WordPress\React\JS\{Arr, Interop, Obj, Promise, Sym};

use function count, in_array, is_array, is_string, sprintf, trim;

/**
 * Renders blocks with React components, and puts components around blocks.
 *
 * WordPress puts pages together from strings, and lets plugins change each of them. But nested components
 * have to be in one tree to share context and state. So a block with a component returns its HTML with
 * slots for what only React knows. When the outermost block with a component is complete, its HTML
 * becomes one tree again. See `Slots`.
 */
final class Blocks {
	private const LAYOUT_CLASS = 'wp-react-layout';

	/** Stands for the HTML around the inner blocks, when `wp_render_layout_support_flag()` looks for it. */
	private const LAYOUT = '<div><div class="' . self::LAYOUT_CLASS . '">';

	/** The URL that an `Image` has when people choose the featured image of the post. The editor has the same in `media.jsx`. */
	private const FEATURED_IMAGE = '#wp-bit=core/post-data&field=image';

	/** How the router regions for pages of a query start. */
	public const REGION = 'react-';

	/** @var array<string, array{0: string, 1: string}> The app and the export by the name of the block. */
	private static array $components = array();

	/**
	 * The blocks whose component is also in the editor.
	 *
	 * Each has the handles of the script and the style, whether the app defines the whole block and not only
	 * its `edit`, and whether the component shows inner blocks.
	 *
	 * @var array<string, array{0: string, 1: ?string, 2: bool, 3: bool}>
	 */
	private static array $editors = array();

	/** @var array<string, list<array{0: string, 1: string}>> The components around a block, from the inside to the outside. */
	private static array $filters = array();

	/** How many components are around what WordPress renders now. */
	private static int $depth = 0;

	/** Starts all ids in the current tree. */
	private static string $prefix = '';

	/** How many components for blocks the current tree had. */
	private static int $count = 0;

	/** @var array<string, true> The apps in the current tree. */
	private static array $apps = array();

	/** @var list<array{0: int, 1: string, 2: int, 3: array<string, true>}> The states of the trees around this one. */
	private static array $outer = array();

	/** The outermost block of a tree that the browser already has. */
	private static ?\WP_Block $root = null;

	/** @var \WeakMap<\WP_Block, array{0: array, 1: array}> What `attributes()` returned, after what it was for. */
	private static \WeakMap $attributes;

	/** Whether to render what was in the content of a post again. */
	private static bool $was_in_content = false;

	/** @var \WeakMap<\WP_Block, array{parsed?: array, node?: mixed, html?: string}> The blocks that are not finished, and what their components rendered. */
	private static \WeakMap $open;

	/** What `cache()` in server components remembers for the whole page. */
	private static \WeakMap $cache;

	/** @var \WeakMap<Obj, \WP_Block> The blocks by the attributes that their components got, to render inner blocks again. */
	private static \WeakMap $blocks;

	/**
	 * Lets components render blocks, and adds others around blocks. It does not matter whether the blocks are registered already.
	 *
	 * @param string                $app        The app that exports the components.
	 * @param array<string, string> $components The names of the exports by the name of the block.
	 * @param list<array{0: string, 1: string}> $filters The name of the block and of the export, for components around blocks.
	 * @param array<string, array{0: string, 1: ?string, 2: bool, 3: bool}> $editors See `$editors`.
	 */
	public static function register( string $app, array $components, array $filters, array $editors = array() ): void {
		self::$open    ??= new \WeakMap();
		self::$cache   ??= new \WeakMap();
		self::$blocks  ??= new \WeakMap();
		self::$editors   = $editors + self::$editors;
		add_filter( 'register_block_type_args', array( self::class, 'args' ), PHP_INT_MAX, 2 );
		add_filter( 'get_the_excerpt', array( self::class, 'start_excerpt' ), PHP_INT_MIN );
		add_filter( 'get_the_excerpt', array( self::class, 'end_excerpt' ), PHP_INT_MAX );
		if ( $filters ) {
			add_filter( 'pre_render_block', array( self::class, 'before_inner' ), PHP_INT_MIN, 3 );
		}
		foreach ( $filters as [ $name, $export ] ) {
			self::$filters[ $name ][] = array( $app, $export );
		}
		foreach ( $components as $name => $export ) {
			self::$components[ $name ] = array( $app, $export );
		}
		foreach ( array_unique( array( ...array_keys( $components ), ...array_column( $filters, 0 ) ) ) as $name ) {
			add_filter( "render_block_$name", array( self::class, 'finish' ), PHP_INT_MAX, 3 );
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
			if ( $type ) {
				$args = array(
					'attributes'            => $type->attributes,
					'editor_script_handles' => $type->editor_script_handles,
					'editor_style_handles'  => $type->editor_style_handles,
					'supports'              => $type->supports,
					'render_callback'       => $type->render_callback,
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
			$args['supports']['interactivity'] = array( 'clientNavigation' => $args['supports']['interactivity']['clientNavigation'] ?? true );
			$args                              = array(
				'render_callback'        => self::render( ... ),
				'skip_inner_blocks'      => true,
				'view_script_handles'    => array(),
				'view_script_module_ids' => array(),
			) + $args;
		} elseif ( isset( self::$filters[ $name ], $args['render_callback'] ) ) {
			// Some blocks render others themselves, which are in the component around this one then.
			$callback                = $args['render_callback'];
			$args['render_callback'] = static function ( array $attributes, string $content, \WP_Block $block ) use ( $callback ): string {
				self::enter( $block );
				return (string) $callback( $attributes, $content, $block );
			};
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

	/** Whether the component is all of a block, so that its markup only has attributes and inner blocks. */
	public static function is_edited_in_place( string $name ): bool {
		return isset( self::$components[ $name ] ) && ( self::$editors[ $name ][2] ?? false );
	}

	/** Whether the component shows inner blocks, as far as the build can tell. */
	public static function has_place_for_blocks( string $name ): bool {
		return self::$editors[ $name ][3] ?? true;
	}

	/** Tells inner blocks about the component that comes around their parent when it is complete. */
	public static function before_inner( mixed $html, array $parsed_block, ?\WP_Block $parent_block = null ): mixed {
		if ( $parent_block && isset( self::$filters[ $parent_block->name ] ) ) {
			self::enter( $parent_block );
		}
		return $html;
	}

	// The current tree.

	/** Goes into the component of a block. */
	private static function enter( \WP_Block $block ): void {
		if ( ! isset( self::$open[ $block ] ) ) {
			self::$open[ $block ] = array();
			if ( ! self::$depth ) {
				self::start_tree( Page::prefix( $block->name ) );
			}
			++self::$depth;
		}
	}

	private static function leave( \WP_Block $block ): void {
		unset( self::$open[ $block ] );
		if ( ! --self::$depth ) {
			self::end_tree();
		}
	}

	/** Starts a tree that has nothing to do with the current one. */
	public static function start_tree( string $prefix ): void {
		self::$outer[] = array( self::$depth, self::$prefix, self::$count, self::$apps );
		self::$depth   = 0;
		self::$prefix  = $prefix;
		self::$count   = 0;
		self::$apps    = array();
	}

	public static function end_tree(): void {
		[ self::$depth, self::$prefix, self::$count, self::$apps ] = array_pop( self::$outer ) ?? array( 0, '', 0, array() );
	}

	/** Excerpts are text, which slots are not. */
	public static function start_excerpt( mixed $excerpt ): mixed {
		self::start_tree( '' );
		return $excerpt;
	}

	public static function end_excerpt( mixed $excerpt ): mixed {
		self::end_tree();
		return $excerpt;
	}

	/** Whether there is a component around what WordPress renders now. */
	public static function is_inside(): bool {
		return self::$depth > 0;
	}

	/**
	 * Returns the apps in the current tree since the last call.
	 *
	 * @return list<string>
	 */
	public static function take_apps(): array {
		$apps       = array_keys( self::$apps );
		self::$apps = array();
		return $apps;
	}

	/**
	 * Runs a component of an app, until there are only HTML and client components.
	 *
	 * @return array{0: mixed, 1: string} What it rendered, as nodes and as HTML with slots.
	 */
	private static function evaluate( string $app, Element $element ): array {
		self::$apps[ $app ] = true;
		$node               = $element;
		if ( ! $element->type instanceof ClientReference ) {
			$hints  = array();
			$prefix = self::$prefix . ++self::$count . '-';
			// What the component does with other blocks is its own business, unless it uses `<Blocks>`.
			self::start_tree( $prefix );
			try {
				$node = App::evaluate(
					$element,
					array(
						'identifierPrefix' => $prefix,
						'cache'            => self::$cache,
						// `Page::island()` has the reason.
						'preloadImages'    => false,
					),
					$hints
				);
			} finally {
				$apps = self::$apps;
				self::end_tree();
				self::$apps += $apps;
			}
			if ( $hints ) {
				$repeat = static function () use ( $hints ): void {
					array_map( static fn ( \Closure $hint ) => $hint( Promise::$context->hints ), $hints );
				};
				$node   = new Arr( array( $node, new Element( new LocalReference( $repeat ) ) ) );
			}
		}
		return array( $node, Slots::write( $node ) );
	}

	/** Renders an app in the tree of the component around it. */
	public static function app( string $name, Element $element ): string {
		return self::part( $name, ...self::evaluate( $name, $element ) );
	}

	/**
	 * Returns the HTML for something in the tree of another component.
	 *
	 * @param string $name The block or app.
	 */
	private static function part( string $name, mixed $node, string $html ): string {
		if ( Slots::needs_react( $html ) ) {
			$id   = self::$prefix . ++self::$count;
			$node = Interactivity::wrap_block( $node, $id );
			Page::prepare_note( $id, $name );
		}
		return Slots::wrap( $node, $html );
	}

	/**
	 * Renders something in PHP as a part of the tree of a component.
	 *
	 * @param \Closure(): string $render
	 */
	private static function inside( \Closure $render ): string {
		++self::$depth;
		try {
			return $render();
		} finally {
			--self::$depth;
		}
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

	/**
	 * What `<Blocks>` renders.
	 *
	 * @param string|null $content The default is the content of the post.
	 * @param int         $post    The post that the content is about. The default is the current one.
	 */
	public static function content( ?string $content, int $post = 0 ): Element {
		$previous = $GLOBALS['post'] ?? null;
		$post     = get_post( $post ?: null );
		self::set_post( $post );
		$html = self::text( self::inside( static fn (): string => (string) apply_filters( 'the_content', $content ?? $post->post_content ?? '' ) ) );
		self::set_post( $previous );
		return Slots::html( $html );
	}

	private static function set_post( ?\WP_Post $post ): void {
		if ( $post && $post !== ( $GLOBALS['post'] ?? null ) ) {
			$GLOBALS['post'] = $post;
			setup_postdata( $post );
		}
	}

	// Blocks.

	/** Returns the HTML of the component for a block. */
	private static function render( array $attributes, string $content, \WP_Block $block ): string {
		self::enter( $block );
		try {
			[ $node, $html ] = self::evaluate_block( $block, $attributes );
		} catch ( \Throwable $error ) {
			self::leave( $block );
			throw $error;
		}
		self::$open[ $block ] = array(
			'parsed' => $block->parsed_block,
			'node'   => $node,
			'html'   => $html,
		);
		// The HTML that the block saved is gone, so filters must not look for it.
		$block->parsed_block['innerHTML']    = '';
		$block->parsed_block['innerContent'] = array_fill( 0, count( $block->inner_blocks ), null );
		if ( wp_should_skip_block_supports_serialization( $block->block_type, 'layout' ) ) {
			// The component has the classes of the layout already, so they must not go to the outermost element.
			$block->parsed_block['innerContent'] = array( self::LAYOUT, null );
		}
		return $html;
	}

	/** Returns the HTML of an inner block. Components decide about their text themselves. */
	private static function inner_html( ?string $name, \Closure $render ): string {
		$html = trim( self::inside( $render ) );
		return isset( self::$components[ $name ] ) || isset( self::$filters[ $name ] ) ? $html : self::text( $html );
	}

	/** @return array{0: mixed, 1: string} */
	private static function evaluate_block( \WP_Block $block, array $attributes ): array {
		$children = array();
		$inner    = array();
		foreach ( $block->inner_blocks as $index => $inner_block ) {
			$html = self::inner_html( $inner_block->name, static fn (): string => self::render_inner( $inner_block, $block ) );
			if ( '' !== $html ) {
				$children[] = new Element( Sym::for( 'react.fragment' ), array( 'children' => Slots::html( $html ) ), (string) $index );
				// Other blocks do not expect that their attributes are public.
				$has_component = isset( self::$components[ $inner_block->name ] );
				$inner[]       = array( 'name' => $inner_block->name ) + ( $has_component ? array( 'attributes' => (object) self::attributes( $inner_block, $inner_block->attributes ) ) : array() );
			}
		}

		$attributes = self::attributes( $block, $attributes );
		if ( isset( $attributes['anchor'] ) ) {
			\WP_Block_Supports::$block_to_render['attrs']['anchor'] = $attributes['anchor'];
		}

		[ $app, $export ] = self::$components[ $block->name ];
		$props            = array(
			'blockProps'  => new Obj( Html::attribute_props( '<div ' . get_block_wrapper_attributes() . '>' ) ),
			'innerProps'  => self::inner_props( $block ),
			'attributes'  => Interop::toJs( (object) $attributes ),
			'context'     => Interop::toJs( (object) $block->context ),
			'innerBlocks' => Interop::toJs( $inner ),
			'children'    => new Arr( $children ),
		);
		$component        = Page::component( $app, $export );
		$icons            = $component instanceof ClientReference ? self::icons( array( $attributes, $inner ) ) : array();
		if ( $icons ) {
			$props['icons'] = Interop::toJs( (object) $icons );
		}
		self::$blocks[ $props['attributes'] ] = $block;
		if ( ! $component instanceof ClientReference ) {
			$attributes = $props['attributes'];
			$element    = new Element( $component, $props );
			$component  = static function () use ( $element, $attributes ): Element {
				// For primitives, which only know their block from what is around them.
				if ( React::$dispatcher instanceof Hooks ) {
					React::$dispatcher->attributes = $attributes;
				}
				return $element;
			};
			$props      = array();
		}
		$post = $GLOBALS['post'] ?? null;
		try {
			$result = self::attempt( $block, static fn (): array => self::evaluate( $app, new Element( $component, $props ) ), $error );
		} finally {
			self::set_post( $post );
		}
		if ( $error ) {
			$note   = Page::note( $block->name, $error->getMessage() );
			$result = array( $note ? Slots::html( $note ) : null, $note );
		}
		return $result;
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
			$props = Html::attribute_props( '<div ' . get_block_wrapper_attributes() . '>' );
		} finally {
			$type->supports = $original;
		}
		if ( wp_should_skip_block_supports_serialization( $type, 'layout' ) ) {
			// WordPress finds the element around inner blocks by its class, and adds those of the layout to it.
			$tags = new \WP_HTML_Tag_Processor( wp_render_layout_support_flag( self::LAYOUT . '</div></div>', array( 'innerContent' => array( self::LAYOUT, null ) ) + $block->parsed_block ) );
			$tags->next_tag( array( 'class_name' => self::LAYOUT_CLASS ) );
			$tags->remove_class( self::LAYOUT_CLASS );
			$tags->get_updated_html();
			$props['className'] = trim( ( $props['className'] ?? '' ) . ' ' . $tags->get_attribute( 'class' ) );
		}
		return new Obj( $props );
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
	public static function inner_blocks( Obj $attributes, array $context ): Element {
		$block     = self::$blocks[ $attributes ];
		$available = \Closure::bind( static fn (): array => $block->available_context, null, \WP_Block::class )();
		$html      = '';
		foreach ( $block->parsed_block['innerBlocks'] as $inner ) {
			$html .= self::inner_html( $inner['blockName'], static fn (): string => ( new \WP_Block( $inner, $context + $available ) )->render() );
		}
		return Slots::html( $html );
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
	 * Adds the components around a block when all filters in PHP are done.
	 *
	 * If this is the outermost block with a component, its HTML also becomes a tree that the browser can continue with.
	 */
	public static function finish( string $html, array $parsed_block, \WP_Block $block ): string {
		$filters = '' === trim( $html ) ? array() : self::$filters[ $block->name ] ?? array();
		if ( ! $filters && ! isset( self::$open[ $block ] ) ) {
			return $html;
		}
		self::enter( $block );
		try {
			return self::complete( $html, $filters, $block );
		} finally {
			self::leave( $block );
			if ( ! self::$outer ) {
				Slots::reset();
			}
		}
	}

	/** @param list<array{0: string, 1: string}> $filters */
	private static function complete( string $html, array $filters, \WP_Block $block ): string {
		$rendered = self::$open[ $block ];
		$has_node = $rendered && $html === $rendered['html'];
		$node     = $rendered['node'] ?? null;
		if ( $rendered ) {
			$block->parsed_block = $rendered['parsed'];
		}
		foreach ( $filters as [ $app, $export ] ) {
			$component       = Page::component( $app, $export );
			$is_public       = $component instanceof ClientReference && ! $rendered;
			$props           = array(
				'name'       => $block->name,
				'attributes' => Interop::toJs( (object) ( $is_public ? array() : self::attributes( $block, $block->attributes ) ) ),
				'context'    => Interop::toJs( (object) ( $is_public ? array() : $block->context ) ),
				'children'   => Slots::html( $has_node ? Slots::wrap( $node, $html ) : ( $rendered ? Page::protect( $html ) : self::text( $html ) ) ),
			);
			$result          = self::attempt( $block, static fn (): array => self::evaluate( $app, new Element( $component, $props ) ), $error );
			if ( $result ) {
				[ $node, $html ] = $result;
				$has_node        = true;
				continue;
			}
			$note     = Page::note( $app, "The component around \"$block->name\" failed: " . $error->getMessage() );
			$has_node = $has_node && '' === $note;
			$html    .= $note;
		}
		if ( 1 < self::$depth ) {
			if ( ! $has_node ) {
				$html = Page::protect( $html );
				$node = Slots::html( $html );
			}
			return $block === self::$root ? Slots::wrap( $node, $html ) : self::part( $block->name, $node, $html );
		}
		// Inner blocks get everything that the blocks around them provide.
		$context = \Closure::bind( static fn (): array => $block->available_context, null, \WP_Block::class )();
		$source  = array( 'blocks', $block->parsed_block, $context, self::$was_in_content || doing_filter( 'the_content' ) );
		if ( Slots::needs_react( $html ) ) {
			$nodes = $has_node ? Slots::original( $node ) : Slots::read( Page::protect( $html ) );
		}
		$nodes ??= Slots::remove( $html );
		Page::prepare_note( self::$prefix, $block->name );
		// Some components only work in the browser, which renders them then.
		return self::attempt( $block, static fn (): string => self::add_region( Page::island( $nodes, self::$prefix, $source ), $block->parsed_block ) ) ?? Page::island( $nodes, self::$prefix, $source, has_html: false );
	}

	/** Calls a function that runs components. If one fails, only this block is missing, and not the rest of the page. */
	private static function attempt( \WP_Block $block, \Closure $run, ?\Throwable &$error = null ): mixed {
		try {
			return $run();
		} catch ( \Throwable $error ) {
			if ( Page::is_response() ) {
				throw $error; // The browser keeps what it has.
			}
			wp_trigger_error( '', sprintf( 'A React component of the block "%s" failed: %s', $block->name, $error->getMessage() ), E_USER_WARNING );
			return null;
		}
	}

	/** Renders a block again that `finish()` rendered. */
	public static function tree( array $parsed_block, array $context, bool $is_content ): Arr {
		self::$was_in_content = $is_content;
		self::$root           = new \WP_Block( $parsed_block, $context );
		return Slots::read( self::inside( self::$root->render( ... ) ) );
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
		self::$attributes ??= new \WeakMap();
		// The block needs them, and the one around it for `innerBlocks`.
		[ $previous, $result ] = self::$attributes[ $block ] ?? array( null, null );
		if ( $previous !== $attributes ) {
			$result                     = self::read_attributes( $block, $attributes );
			self::$attributes[ $block ] = array( $attributes, $result );
		}
		return $result;
	}

	private static function read_attributes( \WP_Block $block, array $attributes ): array {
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

	/** Returns the featured image of the current post, as the value of an `Image`. */
	private static function featured_image( \WP_Block $block ): ?array {
		$source = get_block_bindings_source( 'core/post-data' );
		$id     = (int) $block->get_block_bindings_source_value( $source, array( 'field' => 'image' ) );
		$file   = $id ? wp_get_attachment_image_src( $id, 'large' ) : false;
		return $file ? array(
			'id'     => $id,
			'url'    => $file[0],
			'alt'    => trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ),
			'width'  => $file[1],
			'height' => $file[2],
		) : null;
	}

	/**
	 * Puts the current values into texts, links and images, see `bits.php`. The text of a component is not in the HTML that its filter gets.
	 *
	 * @param mixed $value An attribute, or a part of one.
	 */
	private static function bits( mixed $value, \WP_Block $block ): mixed {
		if ( is_array( $value ) && self::FEATURED_IMAGE === ( $value['url'] ?? null ) ) {
			return self::featured_image( $block );
		}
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
