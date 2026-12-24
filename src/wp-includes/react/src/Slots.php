<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Flight\{ClientReference, LocalReference};
use WordPress\React\JS\{Arr, Func, Nil, Obj, Promise, Rt, Sym};
use WordPress\React\Server\{FormatContext, Html as Tags, Request, Segment, Task, TreeContext};

use function in_array, is_bool, is_scalar, is_string, preg_match, preg_replace, sprintf, str_contains, str_ends_with, str_replace, strlen, strpos, substr;

/**
 * Writes React nodes as HTML that filters can change, and reads the result.
 *
 * What HTML cannot have is remembered: client components, functions, keys. Their places in the HTML are "slots".
 * A client component is an element with its attributes, around the children that it gets. Everything
 * else that is not an HTML element is between two comments.
 *
 *     <section class="wp-block-example">
 *         <h2>Title</h2>
 *         <wp-react-block data-wp-react="…" class="tabs"><p>Text</p></wp-react-block>
 *     </section>
 *
 * When the HTML of a slot is still the same in the end, the original element takes its place, with
 * everything that it had. Otherwise, its new attributes and children replace the previous ones.
 */
final class Slots {
	private const COMMENTS = '~<!--(/?)wp-react-(?:slot|html)(?::(\w+))?-->~';

	/** The props of client components that filters can see. */
	private const VISIBLE = '/^(?:className|id|style|role|(?:data|aria)-.+)$/D';

	/** Props that work differently than the attribute with the same name. */
	private const VALUES = array( 'value', 'checked', 'defaultValue', 'defaultChecked' );

	/** React can move these elements to `<head>`. */
	private const HOISTED = array( 'link', 'meta', 'noscript', 'script', 'style', 'template', 'title' );

	/** What these elements contain is not only HTML. */
	private const TEXTS = array( 'listing', 'option', 'pre', 'style', 'textarea', 'title' );

	/** @var array<string, array{element: Element, tag: string, html: string, is_protected: bool}> */
	private static array $slots = array();

	private static int $count = 0;

	/** Keeps content from referring to a slot, which could be of a block that a filter removed. */
	private static string $secret = '';

	private static ?Request $request = null;
	private static ?Task $task       = null;

	/** Creates an element for HTML that can have slots. */
	public static function html( string $html ): Element {
		return new Element( new LocalReference( static fn (): Arr => self::read( $html ), $html ) );
	}

	/** Whether HTML has something that needs React. */
	public static function needs_react( string $html ): bool {
		return str_contains( $html, '<!--wp-react-slot:' ) || str_contains( $html, ' data-wp-react="' );
	}

	/** Removes the slots from HTML that does not need React. */
	public static function remove( string $html ): string {
		return (string) preg_replace( self::COMMENTS, '', $html );
	}

	/** Forgets everything. */
	public static function reset(): void {
		self::$slots = array();
	}

	/**
	 * Puts HTML into a slot, so that the original nodes take its place unless something changes it.
	 *
	 * Filters for text do not change it anymore.
	 *
	 * @param string $html What `write()` returned for them.
	 */
	public static function wrap( mixed $node, string $html ): string {
		return self::add( self::fragment( $node ), '', Page::protect( $html ), self::needs_react( $html ) );
	}

	/** Returns the same as `read()` for HTML from `wrap()`. */
	public static function original( mixed $node ): Arr {
		return new Arr( array( self::fragment( $node, ':0' ) ) );
	}

	private static function fragment( mixed $node, ?string $key = null ): Element {
		return new Element( Sym::for( 'react.fragment' ), array( 'children' => $node ), $key );
	}

	/** @param bool $needs_react Otherwise, it is only better if React has the original element. */
	private static function add( Element $element, string $attributes, string $content, bool $needs_react = true ): string {
		$id   = self::id();
		$name = $needs_react ? 'wp-react-slot' : 'wp-react-html';
		$html = '' === $attributes ? "<!--$name:$id-->$content<!--/$name-->" : sprintf( '<%1$s data-wp-react="%2$s"%3$s>%4$s</%1$s>', Html::SLOT, $id, $attributes, $content );
		self::remember( $id, $element, "<div$attributes>", $html );
		return $html;
	}

	private static function id(): string {
		self::$secret = self::$secret ?: bin2hex( random_bytes( 8 ) );
		return self::$secret . ++self::$count;
	}

	private static function remember( string $id, Element $element, string $tag, string $html ): void {
		self::$slots[ $id ] = array(
			'element'      => $element,
			'tag'          => $tag,
			'html'         => $html,
			'is_protected' => false,
		);
	}

	// Writing.

	/** Returns the HTML of what `App::evaluate()` returned. */
	public static function write( mixed $node ): string {
		if ( ! self::$request ) {
			$format        = new FormatContext( FormatContext::HTML );
			self::$request = new Request( null );
			self::$task    = new Task( null, -1, null, new Segment( 0, null, $format ), null, null, null, null, $format, null, new TreeContext(), null );
		}
		return self::node( $node, new FormatContext( FormatContext::HTML ) );
	}

	private static function node( mixed $node, FormatContext $format ): string {
		if ( is_string( $node ) ) {
			return Tags::escape( $node );
		}
		if ( null === $node || Nil::Null === $node || is_bool( $node ) ) {
			return '';
		}
		if ( $node instanceof Element ) {
			return self::element( $node, $format );
		}
		if ( $node instanceof Arr ) {
			$html = '';
			foreach ( $node->items() as $child ) {
				$html .= self::node( $child, $format );
			}
			return $html;
		}
		if ( $node instanceof Lazy ) {
			return self::node( $node->read(), $format );
		}
		if ( $node instanceof Obj && ! $node instanceof Func && $node->get( 'then' ) instanceof Func ) {
			$promise = Promise::adopt( $node );
			return self::node( Promise::FULFILLED === $promise->state ? $promise->value : throw Rt::throwable( $promise->value ), $format );
		}
		return $node instanceof Obj ? self::add( self::fragment( $node ), '', '' ) : Rt::str( $node );
	}

	private static function element( Element $element, FormatContext $format ): string {
		$type  = $element->type;
		$props = $element->props;
		if ( $type instanceof LocalReference && null !== $type->html ) {
			return $type->html;
		}
		if ( ! is_string( $type ) ) {
			return self::component( $element, $format );
		}
		if ( FormatContext::SVG !== $format->mode && in_array( $type, self::HOISTED, true ) ) {
			return self::add( $element, '', '' );
		}

		$has_functions = false;
		foreach ( array( 'action', 'formAction' ) as $name ) {
			if ( Tags::is_function( $props[ $name ] ?? null ) ) {
				$has_functions = true;
				unset( $props[ $name ] );
			}
		}
		$children = null;
		if ( ! in_array( $type, self::TEXTS, true ) ) {
			$children = $props['children'] ?? null;
			unset( $props['children'] );
		}
		$segment            = self::$task->segment;
		$segment->html      = '';
		self::$task->format = $format;
		$rest               = Tags::start( self::$request, self::$task, $segment, $type, $props );
		$start              = $segment->html;
		$content            = self::node( $children ?? $rest, $format->child( $type, $props ) );
		$html               = $start . $content . ( isset( Tags::CLOSED[ $type ] ) ? '' : "</$type>" );
		$has_value          = in_array( $type, array( 'input', 'select' ), true ) && array_intersect_key( $props, array_flip( self::VALUES ) );
		$has_key            = null !== $element->key && self::needs_react( $content );
		if ( ! $has_functions && ! $has_value && ! $has_key ) {
			return $html;
		}
		$id   = self::id();
		$html = "<$type data-wp-react=\"$id\"" . substr( $html, strlen( $type ) + 1 );
		self::remember( $id, $element, $start, $html );
		return $html;
	}

	/** Writes a client component, or something else that only React knows, such as `<Suspense>`. */
	private static function component( Element $element, FormatContext $format ): string {
		$attributes = '';
		if ( $element->type instanceof ClientReference ) {
			foreach ( self::visible( $element )->props as $name => $value ) {
				if ( preg_match( self::VISIBLE, (string) $name ) && ( is_scalar( $value ) || 'style' === $name && $value instanceof Obj ) ) {
					$attributes .= Tags::attribute( (string) $name, $value );
				}
			}
		}
		try {
			$children = self::node( $element->props['children'] ?? null, $format );
		} catch ( \Throwable ) {
			// React decides what to do about the error, when it renders the original children.
			$children = '';
		}
		return self::add( $element, $attributes, $children, Sym::for( 'react.fragment' ) !== $element->type || self::needs_react( $children ) );
	}

	/** Returns the object with the attributes of a client component. */
	private static function visible( Element $element ): Obj {
		$block_props = $element->props['blockProps'] ?? null;
		return $block_props instanceof Obj ? $block_props : $element->object();
	}

	// Reading.

	/** Converts HTML to nodes, with the original elements for its slots. */
	public static function read( string $html ): Arr {
		return Html::nodes( self::restore( $html ), self::merge( ... ) );
	}

	/**
	 * Replaces what did not change with empty slots, and all slots with `<template>`.
	 *
	 * That is the only element that can be anywhere in HTML, even between the rows of a table.
	 */
	private static function restore( string $html ): string {
		$result = '';
		$offset = 0;
		while ( preg_match( '~<!--wp-react-(?:slot|html):(\w+)-->|<[a-z][\w:.-]*\s(?:[^>]*?\s)?data-wp-react="(\w+)"[^>]*>~i', $html, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			[ $tag, $start ] = $match[0];
			$id              = $match[2][0] ?? $match[1][0];
			$result         .= substr( $html, $offset, $start - $offset );
			$offset          = $start + strlen( $tag );
			if ( isset( self::$slots[ $id ] ) ) {
				$slot = &self::$slots[ $id ];
				if ( ! $slot['is_protected'] ) {
					$slot['is_protected'] = true;
					$slot['html']         = Page::protect( $slot['html'] );
				}
				if ( 0 === substr_compare( $html, $slot['html'], $start, strlen( $slot['html'] ) ) ) {
					$result .= Html::slot( $id, Html::ORIGINAL );
					$offset  = $start + strlen( $slot['html'] );
					continue;
				}
				$content = substr( $slot['html'], strpos( $slot['html'], '>' ) + 1 );
				if ( str_ends_with( $content, '</' . Html::SLOT . '>' ) && 0 === substr_compare( $html, $content, $offset, strlen( $content ) ) ) {
					$offset += strlen( $content ) - strlen( '</' . Html::SLOT . '>' );
					$tag    .= Html::ORIGINAL_CONTENT;
				}
			}
			$result .= $tag;
		}
		$result .= substr( $html, $offset );
		$result  = preg_replace_callback( self::COMMENTS, static fn ( array $comment ): string => $comment[1] ? '</template>' : "<template data-wp-react=\"$comment[2]\">", $result );
		return str_replace( array( '<' . Html::SLOT, '</' . Html::SLOT ), array( '<template', '</template' ), $result );
	}

	/**
	 * Returns the element for a slot, with what filters changed.
	 *
	 * @param array<string, mixed>|null $attributes The attributes that it has now, as props. Null if nothing changed.
	 * @param array<string, mixed>      $content    The props for its new content, if that changed.
	 */
	private static function merge( string $id, ?array $attributes = null, array $content = array() ): ?Element {
		$slot = self::$slots[ $id ] ?? null;
		if ( ! $slot || null === $attributes ) {
			return $slot['element'] ?? null;
		}
		$element = $slot['element'];
		$props   = $element->props;
		$changes = array();
		$before  = Html::attribute_props( $slot['tag'] );
		foreach ( $before + $attributes as $name => $_ ) {
			$value    = $attributes[ $name ] ?? null;
			$previous = $before[ $name ] ?? null;
			if ( $value === $previous || $value instanceof Obj && $value->props === $previous?->props ) {
				continue;
			}
			if ( in_array( $name, array( 'value', 'checked' ), true ) && ! isset( $props[ $name ] ) ) {
				$name = 'default' . ucfirst( $name );
			}
			$changes[ $name ] = $value;
		}
		if ( ( $props['blockProps'] ?? null ) instanceof Obj && ! is_string( $element->type ) ) {
			$props['blockProps'] = new Obj( self::change( $props['blockProps']->props, $changes ) );
		} else {
			$props = self::change( $props, $changes );
		}
		if ( is_string( $element->type ) ) {
			unset( $props['children'], $props['dangerouslySetInnerHTML'] );
			$props['suppressHydrationWarning'] = true;
		} elseif ( isset( $content['children'] ) && ! ( $props['children'] ?? null ) instanceof Arr && $content['children']->length() < 2 ) {
			// A component that gets one child may not expect an array.
			$content['children'] = $content['children']->list[0] ?? null;
		}
		return new Element( $element->type, $content + $props, $element->key );
	}

	private static function change( array $props, array $changes ): array {
		return array_filter( $changes, static fn ( mixed $value ): bool => null !== $value ) + array_diff_key( $props, $changes );
	}
}
