<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Api\Interactivity;
use WordPress\React\JS\{Arr, Obj};

use function in_array, preg_match, preg_replace, str_contains, str_starts_with, trim;

/** Reads HTML that did not come from React: what blocks render in PHP, and what they saved in a post. */
final class Html {
	/** The tag for a client component in HTML that filters can change. See `Slots`. */
	public const SLOT = 'wp-react-block';

	/** What a slot contains when nothing changed, and when only its attributes did. */
	public const ORIGINAL         = '<!--=-->';
	public const ORIGINAL_CONTENT = '<!--=content-->';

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
	 * Only elements at the top, and those around slots and interactive elements, become elements. The rest stays HTML.
	 *
	 * @param string   $html
	 * @param \Closure $slot `Slots::merge()`
	 */
	public static function nodes( string $html, \Closure $slot ): Arr {
		return self::children( self::parse( trim( $html ) ), $slot );
	}

	private static function children( \Dom\Element $parent, \Closure $slot, bool $is_interactive = false ): Arr {
		$nodes = array();
		$keys  = array();
		foreach ( $parent->childNodes as $index => $node ) {
			if ( $node instanceof \Dom\Text ) {
				$nodes[] = $node->data;
			} elseif ( $node instanceof \Dom\Element ) {
				$key     = $node->getAttribute( 'data-wp-key' );
				$element = self::element( $node, $slot, $is_interactive );
				if ( $element ) {
					$key = $element->key ?? ( null === $key ? null : ".$key" );
					if ( null === $key || isset( $keys[ $key ] ) ) {
						$key = ":$index";
					}
					$keys[ $key ] = true;
					$nodes[]      = new Element( $element->type, $element->props, $key );
				}
			}
		}
		return new Arr( $nodes );
	}

	/** @param bool $is_interactive Whether the Interactivity API is responsible for an element around this one. */
	private static function element( \Dom\Element $element, \Closure $slot, bool $is_interactive ): ?Element {
		$id = $element->getAttribute( 'data-wp-react' );
		if ( self::SLOT === $element->localName || null !== $id && 'template' === $element->localName ) {
			$html      = $element->innerHTML;
			$component = match ( $html ) {
				self::ORIGINAL => $slot( $id ),
				self::ORIGINAL_CONTENT => $slot( $id, self::props( $element ) ),
				default => $slot( (string) $id, self::props( $element ), array( 'children' => self::children( self::parse( $html ), $slot ) ) ),
			};
			return $component && $is_interactive ? Interactivity::wrap_component( $component ) : $component;
		}
		$has_slots = null !== $element->querySelector( '[data-wp-react]' );
		$is_open   = $has_slots;
		$is_safe   = $has_slots || null !== $id || self::is_safe( $element );
		$html      = $is_interactive ? '' : self::$document->saveHtml( $element );
		if ( str_contains( $html, ' data-wp-' ) ) {
			// Safe elements around interactive ones are not interactive themselves.
			if ( ! $is_safe || self::has_directives( $element ) ) {
				return Interactivity::wrap( self::element( $element, $slot, true ), self::version( $element ) );
			}
			foreach ( $element->querySelectorAll( '*' ) as $inner ) {
				if ( self::has_directives( $inner ) ) {
					$is_open = true;
					break;
				}
			}
		}
		if ( $is_interactive && $is_safe && null !== $element->querySelector( '[data-wp-key]' ) ) {
			// An element with a key stays when its content changes, so that it keeps the focus.
			$is_open = true;
		}
		if ( ! $is_safe ) {
			return new Element(
				'div',
				array(
					'style'                    => new Obj( array( 'display' => 'contents' ) ),
					'suppressHydrationWarning' => true,
					'dangerouslySetInnerHTML'  => new Obj( array( '__html' => self::$document->saveHtml( $element ) ) ),
				)
			);
		}
		$props   = self::props( $element );
		$content = array();
		if ( 'textarea' === $element->localName ) {
			$content['defaultValue'] = $element->textContent;
		} elseif ( $is_open ) {
			$content['children'] = self::children( $element, $slot, $is_interactive );
		} elseif ( $element->firstChild ) {
			$content['dangerouslySetInnerHTML'] = new Obj( array( '__html' => self::inner( $element ) ) );
		}
		$original = null === $id ? null : $slot( $id, $props, $content );
		if ( $original ) {
			return $original;
		}
		// Other plugins can change this HTML before React starts.
		$props['suppressHydrationWarning'] = true;
		foreach ( 'input' === $element->localName ? array( 'value', 'checked' ) : array() as $name ) {
			if ( isset( $props[ $name ] ) ) {
				$props[ 'default' . ucfirst( $name ) ] = $props[ $name ];
				unset( $props[ $name ] );
			}
		}
		return new Element( $element->localName, $content + $props );
	}

	/** Returns something that is different when the HTML of an element is, apart from what is in slots. */
	private static function version( \Dom\Element $element ): string {
		$copy = $element->cloneNode( true );
		foreach ( $copy->querySelectorAll( '[data-wp-react]' ) as $slot ) {
			$slot->setAttribute( 'data-wp-react', '' );
			if ( 'template' === $slot->localName ) {
				$slot->innerHTML = '';
			}
		}
		return hash( 'crc32b', self::$document->saveHtml( $copy ) );
	}

	/**
	 * Returns the attributes of a tag as props.
	 *
	 * @return array<string, mixed>
	 */
	public static function attribute_props( string $tag ): array {
		return self::props( self::parse( $tag )->firstElementChild );
	}

	/** Returns a slot. */
	public static function slot( string $id, string $content ): string {
		return "<template data-wp-react=\"$id\">$content</template>";
	}

	/** Tells whether the Interactivity API has something to do for an element. Keys alone do nothing. */
	private static function has_directives( \Dom\Element $element ): bool {
		foreach ( $element->attributes as $attribute ) {
			if ( str_starts_with( $attribute->name, 'data-wp-' ) && ! in_array( $attribute->name, array( 'data-wp-key', 'data-wp-react' ), true ) ) {
				return true;
			}
		}
		return false;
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
			if ( 'data-wp-react' === $name ) {
				continue;
			}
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
