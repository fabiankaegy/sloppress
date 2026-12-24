<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\{Arr, Obj};

/** Reads HTML that did not come from React: what blocks render in PHP, and what they saved in a post. */
final class Html {
	/** The tag that stands for an element in HTML. See `Blocks`. */
	public const SLOT = 'wp-react-block';

	/** The names of props that differ from those of attributes. React only needs the first two, and warns about the others. */
	private const NAMES = array(
		'class'           => 'className',
		'for'             => 'htmlFor',
		'accept-charset'  => 'acceptCharset',
		'accesskey'       => 'accessKey',
		'allowfullscreen' => 'allowFullScreen',
		'autocomplete'    => 'autoComplete',
		'autofocus'       => 'autoFocus',
		'autoplay'        => 'autoPlay',
		'colspan'         => 'colSpan',
		'contenteditable' => 'contentEditable',
		'crossorigin'     => 'crossOrigin',
		'datetime'        => 'dateTime',
		'enctype'         => 'encType',
		'enterkeyhint'    => 'enterKeyHint',
		'fetchpriority'   => 'fetchPriority',
		'formaction'      => 'formAction',
		'formnovalidate'  => 'formNoValidate',
		'frameborder'     => 'frameBorder',
		'hreflang'        => 'hrefLang',
		'http-equiv'      => 'httpEquiv',
		'inputmode'       => 'inputMode',
		'itemid'          => 'itemID',
		'itemprop'        => 'itemProp',
		'itemref'         => 'itemRef',
		'itemscope'       => 'itemScope',
		'itemtype'        => 'itemType',
		'maxlength'       => 'maxLength',
		'minlength'       => 'minLength',
		'novalidate'      => 'noValidate',
		'playsinline'     => 'playsInline',
		'readonly'        => 'readOnly',
		'referrerpolicy'  => 'referrerPolicy',
		'rowspan'         => 'rowSpan',
		'spellcheck'      => 'spellCheck',
		'srcdoc'          => 'srcDoc',
		'srclang'         => 'srcLang',
		'srcset'          => 'srcSet',
		'tabindex'        => 'tabIndex',
		'usemap'          => 'useMap',
	);

	/** Attributes that are on whenever they exist. */
	private const BOOLEANS = array( 'allowfullscreen', 'async', 'autofocus', 'autoplay', 'checked', 'controls', 'default', 'defer', 'disabled', 'download', 'formnovalidate', 'hidden', 'inert', 'itemscope', 'loop', 'multiple', 'muted', 'nomodule', 'novalidate', 'open', 'playsinline', 'readonly', 'required', 'reversed', 'selected' );

	/** Elements that React moves to `<head>`, or whose content it ignores. */
	private const SPECIAL = array( 'link', 'meta', 'noscript', 'script', 'style', 'template', 'title' );

	/** What an element needs around it, or the parser drops it. */
	private const PARENTS = array(
		'caption'  => 'table',
		'col'      => 'colgroup',
		'colgroup' => 'table',
		'tbody'    => 'table',
		'td'       => 'tr',
		'tfoot'    => 'table',
		'th'       => 'tr',
		'thead'    => 'table',
		'tr'       => 'tbody',
	);

	private static ?\Dom\HTMLDocument $document = null;

	private static function parse( string $html ): \Dom\Element {
		self::$document ??= \Dom\HTMLDocument::createEmpty();
		preg_match( '~^(?:\s+|<!--.*?-->)*<([a-z]+)~is', $html, $tag );
		$root            = self::$document->createElement( self::PARENTS[ strtolower( $tag[1] ?? '' ) ] ?? 'div' );
		$root->innerHTML = $html;
		return $root;
	}

	/** Undoes that the parser drops the first line break in these elements. */
	private static function inner( \Dom\Element $element ): string {
		foreach ( $element->querySelectorAll( 'pre, textarea, listing' ) as $preformatted ) {
			if ( $preformatted->firstChild instanceof \Dom\Text && str_starts_with( $preformatted->firstChild->data, "\n" ) ) {
				$preformatted->firstChild->data = "\n" . $preformatted->firstChild->data;
			}
		}
		return $element->innerHTML;
	}

	/**
	 * Converts HTML to what a component can render.
	 *
	 * Only elements at the top, and those around slots, become elements. The rest stays HTML.
	 *
	 * @param string                        $html
	 * @param \Closure(string, Obj): ?Element $slot Returns the element for a slot, from the value of its `data-wp-react`
	 *                                            and its other attributes as props.
	 */
	public static function nodes( string $html, \Closure $slot ): Arr {
		return self::children( self::parse( trim( $html ) ), $slot );
	}

	private static function children( \Dom\Element $parent, \Closure $slot ): Arr {
		$nodes = array();
		foreach ( $parent->childNodes as $index => $node ) {
			if ( $node instanceof \Dom\Text ) {
				$nodes[] = $node->data;
			} elseif ( $node instanceof \Dom\Element ) {
				$element = self::element( $node, $slot );
				if ( $element ) {
					$nodes[] = new Element( $element->type, $element->props, (string) $index );
				}
			}
		}
		return new Arr( $nodes );
	}

	private static function element( \Dom\Element $element, \Closure $slot ): ?Element {
		if ( self::SLOT === $element->localName ) {
			$id = (string) $element->getAttribute( 'data-wp-react' );
			$element->removeAttribute( 'data-wp-react' );
			return $slot( $id, new Obj( self::props( $element ) ) );
		}
		$has_slots = null !== $element->querySelector( self::SLOT );
		if ( ! $has_slots && ! self::is_safe( $element ) ) {
			return new Element(
				'div',
				array(
					'style'                    => new Obj( array( 'display' => 'contents' ) ),
					'suppressHydrationWarning' => true,
					'dangerouslySetInnerHTML'  => new Obj( array( '__html' => self::$document->saveHtml( $element ) ) ),
				)
			);
		}
		$props = self::props( $element );
		// Other plugins can change this HTML before React starts.
		$props['suppressHydrationWarning'] = true;
		foreach ( 'input' === $element->localName ? array( 'value', 'checked' ) : array() as $name ) {
			if ( isset( $props[ $name ] ) ) {
				$props[ 'default' . ucfirst( $name ) ] = $props[ $name ];
				unset( $props[ $name ] );
			}
		}
		if ( 'textarea' === $element->localName ) {
			$props['defaultValue'] = $element->textContent;
		} elseif ( $has_slots ) {
			$props['children'] = self::children( $element, $slot );
		} elseif ( $element->firstChild ) {
			$props['dangerouslySetInnerHTML'] = new Obj( array( '__html' => self::inner( $element ) ) );
		}
		return new Element( $element->localName, $props );
	}

	/** Tells whether React would keep the element as it is. */
	private static function is_safe( \Dom\Element $element ): bool {
		if ( in_array( $element->localName, self::SPECIAL, true ) ) {
			return false;
		}
		foreach ( $element->attributes as $attribute ) {
			if ( preg_match( '/^on|^(?:key|ref|children)$|[^\w:.-]|^[^a-z_:]/i', $attribute->name )
				|| preg_match( '/^\s*javascript\s*:/i', $attribute->value )
				|| ( 'src' === $attribute->name && '' === $attribute->value ) ) {
				return false;
			}
		}
		return true;
	}

	/** @return array<string, mixed> */
	private static function props( \Dom\Element $element ): array {
		$props     = array();
		$is_custom = str_contains( $element->localName, '-' ) && self::SLOT !== $element->localName;
		foreach ( $element->attributes as $attribute ) {
			$name  = $attribute->name;
			$value = $attribute->value;
			if ( 'style' === $name ) {
				$props['style'] = self::style( $value );
			} elseif ( $is_custom ) {
				$props[ 'class' === $name ? 'className' : $name ] = $value;
			} else {
				$props[ self::NAMES[ $name ] ?? $name ] = in_array( $name, self::BOOLEANS, true ) && ( '' === $value || 'download' !== $name ) ? true : $value;
			}
		}
		return $props;
	}

	/** Converts attributes in HTML to props. */
	public static function to_props( string $attributes ): Obj {
		return new Obj( $attributes ? self::props( self::parse( "<div $attributes></div>" )->firstElementChild ) : array() );
	}

	/** Converts the value of a `style` attribute to the object that React expects. */
	public static function style( string $css ): Obj {
		$style = array();
		preg_match_all( '~\s*([-\w]+)\s*:((?:[^;"\'(]|"[^"]*"|\'[^\']*\'|(\((?:[^()"\']|"[^"]*"|\'[^\']*\'|(?3))*\)))*)~', $css, $declarations, PREG_SET_ORDER );
		foreach ( $declarations as [ , $name, $value ] ) {
			if ( ! str_starts_with( $name, '--' ) ) {
				$name = (string) preg_replace_callback( '/-([a-z])/', static fn ( array $letter ): string => strtoupper( $letter[1] ), preg_replace( '/^-ms-/', 'ms-', strtolower( $name ) ) );
			}
			$style[ $name ] = trim( $value );
		}
		return new Obj( $style );
	}

	/**
	 * Reads the attributes of a block that are only in its HTML, like `getBlockAttributes()` in JavaScript.
	 *
	 * @param string               $html   What `Blocks::saved_html()` returned.
	 * @param array<string, array> $schema The attributes of the block type.
	 * @param \Closure(string): string $filter Changes HTML in the attributes.
	 * @return array<string, mixed> The attributes that have a `source` and that are in the HTML.
	 */
	public static function attributes( string $html, array $schema, \Closure $filter ): array {
		$schema = array_filter( $schema, static fn ( mixed $attribute ): bool => isset( $attribute['source'] ) );
		if ( ! $schema ) {
			return array();
		}
		$html = trim( $html );
		$raw  = array_filter( $schema, static fn ( array $attribute ): bool => 'raw' === $attribute['source'] );
		return array_fill_keys( array_keys( $raw ), $html ) + self::read( self::parse( $html ), array_diff_key( $schema, $raw ), $filter );
	}

	private static function read( \Dom\Element $root, array $schema, \Closure $filter ): array {
		$attributes = array();
		foreach ( $schema as $name => $attribute ) {
			$selector = $attribute['selector'] ?? null;
			if ( 'query' === $attribute['source'] ) {
				$attributes[ $name ] = array();
				foreach ( $selector ? $root->querySelectorAll( $selector ) : array( $root ) as $match ) {
					$attributes[ $name ][] = self::read( $match, $attribute['query'] ?? array(), $filter );
				}
				continue;
			}
			$match = $selector ? $root->querySelector( $selector ) : $root;
			$value = $match ? self::value( $match, $attribute ) : null;
			if ( 'boolean' === ( $attribute['type'] ?? '' ) && 'attribute' === $attribute['source'] ) {
				$value = null !== $value;
			}
			if ( null !== $value ) {
				$attributes[ $name ] = in_array( $attribute['source'], array( 'html', 'rich-text' ), true ) ? $filter( $value ) : $value;
			}
		}
		return $attributes;
	}

	private static function value( \Dom\Element $element, array $attribute ): ?string {
		return match ( $attribute['source'] ) {
			'attribute' => $element->getAttribute( $attribute['attribute'] ),
			'text' => $element->textContent,
			'tag' => $element->localName,
			'html', 'rich-text', 'children' => isset( $attribute['multiline'] ) ? self::lines( $element, $attribute['multiline'] ) : self::inner( $element ),
			default => null,
		};
	}

	private static function lines( \Dom\Element $element, string $tag ): string {
		$html = '';
		foreach ( $element->childNodes as $child ) {
			$html .= $child instanceof \Dom\Element && $child->localName === $tag ? self::$document->saveHtml( $child ) : '';
		}
		return $html;
	}
}
