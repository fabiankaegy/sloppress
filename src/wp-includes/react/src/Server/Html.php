<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

use WordPress\React\JS\{Arr, Func, Nil, Obj, Promise, Rt, Sym};
use WordPress\React\Suspend;

use function array_key_exists, array_slice, count, in_array, is_array, is_bool, is_float, is_int, is_nan, is_object, is_string, preg_match, preg_replace, str_contains, str_replace, str_starts_with, strlen, substr;

/** Writes tags like React DOM does, so that the browser can take over the HTML. */
final class Html {
	// How attributes treat their values.
	private const OTHER     = -1;
	private const STRING    = 0;
	private const URL       = 1;
	private const SOURCE    = 2;
	private const SKIP      = 3;
	private const BOOLEAN   = 4;
	private const ENUM      = 5;
	private const OPTIONAL  = 6;
	private const POSITIVE  = 7;
	private const NUMBER    = 8;
	private const STYLE     = 9;

	/** @var array<string, array{0: int, 1: string}> */
	private const ATTRIBUTES = array(
		'className'                      => array( self::STRING, 'class' ),
		'tabIndex'                       => array( self::STRING, 'tabindex' ),
		'dir'                            => array( self::STRING, 'dir' ),
		'role'                           => array( self::STRING, 'role' ),
		'viewBox'                        => array( self::STRING, 'viewBox' ),
		'width'                          => array( self::STRING, 'width' ),
		'height'                         => array( self::STRING, 'height' ),
		'xlinkActuate'                   => array( self::STRING, 'xlink:actuate' ),
		'xlinkArcrole'                   => array( self::STRING, 'xlink:arcrole' ),
		'xlinkRole'                      => array( self::STRING, 'xlink:role' ),
		'xlinkShow'                      => array( self::STRING, 'xlink:show' ),
		'xlinkTitle'                     => array( self::STRING, 'xlink:title' ),
		'xlinkType'                      => array( self::STRING, 'xlink:type' ),
		'xmlBase'                        => array( self::STRING, 'xml:base' ),
		'xmlLang'                        => array( self::STRING, 'xml:lang' ),
		'xmlSpace'                       => array( self::STRING, 'xml:space' ),
		'style'                          => array( self::STYLE, 'style' ),
		'src'                            => array( self::SOURCE, 'src' ),
		'href'                           => array( self::SOURCE, 'href' ),
		'action'                         => array( self::URL, 'action' ),
		'formAction'                     => array( self::URL, 'formAction' ),
		'xlinkHref'                      => array( self::URL, 'xlink:href' ),
		'defaultValue'                   => array( self::SKIP, '' ),
		'defaultChecked'                 => array( self::SKIP, '' ),
		'innerHTML'                      => array( self::SKIP, '' ),
		'suppressContentEditableWarning' => array( self::SKIP, '' ),
		'suppressHydrationWarning'       => array( self::SKIP, '' ),
		'ref'                            => array( self::SKIP, '' ),
		'autoFocus'                      => array( self::BOOLEAN, 'autofocus' ),
		'multiple'                       => array( self::BOOLEAN, 'multiple' ),
		'muted'                          => array( self::BOOLEAN, 'muted' ),
		'inert'                          => array( self::BOOLEAN, 'inert' ),
		'allowFullScreen'                => array( self::BOOLEAN, 'allowFullScreen' ),
		'async'                          => array( self::BOOLEAN, 'async' ),
		'autoPlay'                       => array( self::BOOLEAN, 'autoPlay' ),
		'controls'                       => array( self::BOOLEAN, 'controls' ),
		'credentialless'                 => array( self::BOOLEAN, 'credentialless' ),
		'default'                        => array( self::BOOLEAN, 'default' ),
		'defer'                          => array( self::BOOLEAN, 'defer' ),
		'disabled'                       => array( self::BOOLEAN, 'disabled' ),
		'disablePictureInPicture'        => array( self::BOOLEAN, 'disablePictureInPicture' ),
		'disableRemotePlayback'          => array( self::BOOLEAN, 'disableRemotePlayback' ),
		'formNoValidate'                 => array( self::BOOLEAN, 'formNoValidate' ),
		'hidden'                         => array( self::BOOLEAN, 'hidden' ),
		'loop'                           => array( self::BOOLEAN, 'loop' ),
		'noModule'                       => array( self::BOOLEAN, 'noModule' ),
		'noValidate'                     => array( self::BOOLEAN, 'noValidate' ),
		'open'                           => array( self::BOOLEAN, 'open' ),
		'playsInline'                    => array( self::BOOLEAN, 'playsInline' ),
		'readOnly'                       => array( self::BOOLEAN, 'readOnly' ),
		'required'                       => array( self::BOOLEAN, 'required' ),
		'reversed'                       => array( self::BOOLEAN, 'reversed' ),
		'scoped'                         => array( self::BOOLEAN, 'scoped' ),
		'seamless'                       => array( self::BOOLEAN, 'seamless' ),
		'itemScope'                      => array( self::BOOLEAN, 'itemScope' ),
		'contentEditable'                => array( self::ENUM, 'contentEditable' ),
		'spellCheck'                     => array( self::ENUM, 'spellCheck' ),
		'draggable'                      => array( self::ENUM, 'draggable' ),
		'value'                          => array( self::ENUM, 'value' ),
		'autoReverse'                    => array( self::ENUM, 'autoReverse' ),
		'externalResourcesRequired'      => array( self::ENUM, 'externalResourcesRequired' ),
		'focusable'                      => array( self::ENUM, 'focusable' ),
		'preserveAlpha'                  => array( self::ENUM, 'preserveAlpha' ),
		'capture'                        => array( self::OPTIONAL, 'capture' ),
		'download'                       => array( self::OPTIONAL, 'download' ),
		'cols'                           => array( self::POSITIVE, 'cols' ),
		'rows'                           => array( self::POSITIVE, 'rows' ),
		'size'                           => array( self::POSITIVE, 'size' ),
		'span'                           => array( self::POSITIVE, 'span' ),
		'rowSpan'                        => array( self::NUMBER, 'rowSpan' ),
		'start'                          => array( self::NUMBER, 'start' ),
	);

	private const CONTENT = array(
		'children'                => true,
		'dangerouslySetInnerHTML' => true,
	);
	private const SUBMIT  = self::CONTENT + array(
		'name'        => true,
		'formAction'  => true,
		'formEncType' => true,
		'formMethod'  => true,
		'formTarget'  => true,
	);
	private const INPUT   = self::SUBMIT + array(
		'defaultChecked' => true,
		'defaultValue'   => true,
		'checked'        => true,
		'value'          => true,
	);

	private const FORM = self::CONTENT + array(
		'action'  => true,
		'encType' => true,
		'method'  => true,
		'target'  => true,
	);

	public const VOID = array(
		'area'   => true,
		'base'   => true,
		'br'     => true,
		'col'    => true,
		'embed'  => true,
		'hr'     => true,
		'img'    => true,
		'keygen' => true,
		'param'  => true,
		'source' => true,
		'track'  => true,
		'wbr'    => true,
	);

	/** Tags for which `start()` writes the end tag, or that have none. */
	public const CLOSED = self::VOID + array(
		'title'    => true,
		'style'    => true,
		'script'   => true,
		'input'    => true,
		'link'     => true,
		'meta'     => true,
	);

	private const FORM_ACTION_URL = 'javascript:throw new Error(&#x27;React form unexpectedly submitted.&#x27;)';

	private const NAME_START = ':A-Z_a-z\x{C0}-\x{D6}\x{D8}-\x{F6}\x{F8}-\x{2FF}\x{370}-\x{37D}\x{37F}-\x{1FFF}\x{200C}-\x{200D}\x{2070}-\x{218F}\x{2C00}-\x{2FEF}\x{3001}-\x{D7FF}\x{F900}-\x{FDCF}\x{FDF0}-\x{FFFD}';

	/** @var array<string, string> The names of CSS properties. */
	private static array $style_names = array();

	/** @var array<string, bool> */
	private static array $safe_names = array();

	/** @var array<string, true> */
	private static array $valid_tags = array();

	public static function escape( string $text ): string {
		if ( strcspn( $text, "&\"'<>\xED" ) === strlen( $text ) ) {
			return $text;
		}
		return self::well_formed( str_replace( array( '&', '"', "'", '<', '>' ), array( '&amp;', '&quot;', '&#x27;', '&lt;', '&gt;' ), $text ) );
	}

	/** Replaces halves of surrogate pairs, which UTF-8 cannot have. */
	public static function well_formed( string $text ): string {
		return str_contains( $text, "\xED" ) ? preg_replace( '/\xED[\xA0-\xBF][\x80-\xBF]/', "\u{FFFD}", $text ) : $text;
	}

	private static function is_nullish( mixed $value ): bool {
		return null === $value || Nil::Null === $value;
	}

	public static function is_function( mixed $value ): bool {
		return $value instanceof Func || $value instanceof \Closure;
	}

	private static function is_opaque( mixed $value ): bool {
		return $value instanceof Func || $value instanceof \Closure || $value instanceof Sym;
	}

	public static function sanitize_url( string $url ): string {
		return preg_match( '/^[\x00-\x1F ]*j[\r\n\t]*a[\r\n\t]*v[\r\n\t]*a[\r\n\t]*s[\r\n\t]*c[\r\n\t]*r[\r\n\t]*i[\r\n\t]*p[\r\n\t]*t[\r\n\t]*:/i', $url )
			? "javascript:throw new Error('React has blocked a javascript: URL as a security precaution.')"
			: $url;
	}

	public static function is_safe_name( string $name ): bool {
		return self::$safe_names[ $name ] ??= 1 === preg_match( '/^[' . self::NAME_START . '][' . self::NAME_START . '\-.0-9\x{B7}\x{300}-\x{36F}\x{203F}-\x{2040}]*$/uD', $name );
	}

	private static function string( string $name, mixed $value ): string {
		return is_bool( $value ) || self::is_opaque( $value ) ? '' : " $name=\"" . self::escape( Rt::str( $value ) ) . '"';
	}

	/** Returns the HTML for one prop, with a space before it. */
	public static function attribute( string $name, mixed $value ): string {
		[ $type, $attribute ] = self::ATTRIBUTES[ $name ] ?? array( self::OTHER, $name );

		switch ( $type ) {
			case self::STRING:
				return self::string( $attribute, $value );

			case self::STYLE:
				return self::style( $value );

			case self::SOURCE:
				if ( '' === $value ) {
					return '';
				}
				// Continue with the other URLs.
			case self::URL:
				return self::is_nullish( $value ) || is_bool( $value ) || self::is_opaque( $value ) ? '' : " $attribute=\"" . self::escape( self::sanitize_url( Rt::str( $value ) ) ) . '"';

			case self::SKIP:
				return '';

			case self::BOOLEAN:
				return Rt::truthy( $value ) && ! self::is_opaque( $value ) ? " $attribute=\"\"" : '';

			case self::OPTIONAL:
				if ( is_bool( $value ) ) {
					return $value ? " $attribute=\"\"" : '';
				}
				// Other values are written as they are.
			case self::ENUM:
				return self::is_opaque( $value ) ? '' : " $attribute=\"" . self::escape( Rt::str( $value ) ) . '"';

			case self::POSITIVE:
			case self::NUMBER:
				if ( self::is_opaque( $value ) ) {
					return '';
				}
				$number = Rt::num( $value );
				return is_nan( (float) $number ) || ( self::POSITIVE === $type && $number < 1 ) ? '' : " $attribute=\"" . self::escape( Rt::str( $value ) ) . '"';
		}

		// Event handlers have no attributes.
		if ( isset( $name[2] ) && ( 'o' === $name[0] || 'O' === $name[0] ) && ( 'n' === $name[1] || 'N' === $name[1] ) ) {
			return '';
		}
		$name = Runtime::ALIASES[ $name ] ?? $name;
		if ( self::is_opaque( $value ) || ! self::is_safe_name( $name ) ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			$prefix = strtolower( substr( $name, 0, 5 ) );
			if ( 'data-' !== $prefix && 'aria-' !== $prefix ) {
				return '';
			}
		}
		return " $name=\"" . self::escape( Rt::str( $value ) ) . '"';
	}

	private static function style( mixed $style ): string {
		if ( $style instanceof Obj && ! $style instanceof Func ) {
			$style = Rt::merge( $style );
		} elseif ( ! is_array( $style ) ) {
			throw new RenderError( "The `style` prop expects a mapping from style properties to values, not a string. For example, style={{marginRight: spacing + 'em'}} when using JSX." );
		}
		$css = '';
		foreach ( $style as $name => $value ) {
			if ( null === $value || Nil::Null === $value || is_bool( $value ) || '' === $value ) {
				continue;
			}
			$name = (string) $name;
			if ( str_starts_with( $name, '--' ) ) {
				$css .= ( '' === $css ? '' : ';' ) . self::escape( $name ) . ':' . self::escape( self::trim( $value ) );
				continue;
			}
			$property = self::$style_names[ $name ] ??= self::escape( preg_replace( '/^ms-/', '-ms-', strtolower( preg_replace( '/[A-Z]/', '-$0', $name ) ) ) );
			if ( is_int( $value ) || is_float( $value ) ) {
				$value = Rt::str( $value ) . ( 0 == $value || isset( Runtime::UNITLESS[ $name ] ) ? '' : 'px' );
			} else {
				$value = self::escape( self::trim( $value ) );
			}
			$css .= ( '' === $css ? '' : ';' ) . "$property:$value";
		}
		return '' === $css ? '' : " style=\"$css\"";
	}

	private static function trim( mixed $value ): string {
		return \WordPress\React\JS\Str::trim( Rt::str( $value ) );
	}

	private static function tag( string $tag ): string {
		if ( ! isset( self::$valid_tags[ $tag ] ) ) {
			if ( ! preg_match( '/^[a-zA-Z][a-zA-Z:_.\-\d]*$/D', $tag ) ) {
				throw new RenderError( "Invalid tag: $tag" );
			}
			self::$valid_tags[ $tag ] = true;
		}
		return "<$tag";
	}

	/**
	 * Returns the start of a tag with its attributes, without `>`.
	 *
	 * @param array<int|string, mixed> $props
	 * @param array<string, mixed>|null $other  Gets the props that are no attributes.
	 * @param array<string, true>      $except The names of these props.
	 */
	private static function open( string $tag, array $props, ?array &$other = null, array $except = self::CONTENT ): string {
		$other ??= array();
		$html = self::tag( $tag );
		foreach ( $props as $name => $value ) {
			if ( null === $value || Nil::Null === $value ) {
				continue;
			}
			if ( isset( $except[ $name ] ) ) {
				$other[ $name ] = $value;
			} else {
				$html .= self::attribute( (string) $name, $value );
			}
		}
		return $html;
	}

	private static function void( string $tag, array $props, ?FormatContext $context = null ): string {
		$html = self::open( $tag, $props, $other );
		if ( $other ) {
			throw new RenderError( "$tag is a self-closing tag and must neither have `children` nor use `dangerouslySetInnerHTML`." );
		}
		return $html . $context?->transition?->attributes() . '/>';
	}

	public static function link( array $props ): string {
		return self::void( 'link', $props );
	}

	private static function inner_html( array $content ): string {
		$html = $content['dangerouslySetInnerHTML'] ?? null;
		if ( null === $html ) {
			return '';
		}
		if ( isset( $content['children'] ) ) {
			throw new RenderError( 'Can only set one of `children` or `props.dangerouslySetInnerHTML`.' );
		}
		if ( $html instanceof Obj ? ! $html->has( '__html' ) : ! is_array( $html ) || ! array_key_exists( '__html', $html ) ) {
			throw new RenderError( '`props.dangerouslySetInnerHTML` must be in the form `{__html: ...}`. Please visit https://react.dev/link/dangerously-set-inner-html for more information.' );
		}
		$html = is_array( $html ) ? $html['__html'] : $html->get( '__html' );
		return self::is_nullish( $html ) ? '' : self::well_formed( Rt::str( $html ) );
	}

	/** Returns the only child of a tag that can contain nothing but text. */
	private static function only_child( mixed $children ): ?string {
		$list  = $children instanceof Arr ? $children->items() : ( is_array( $children ) ? array_values( $children ) : array( $children ) );
		$child = count( $list ) < 2 ? $list[0] ?? null : null;
		return self::is_nullish( $child ) || self::is_opaque( $child ) ? null : Rt::str( $child );
	}

	private static function title( array $props ): string {
		$html = self::open( 'title', $props, $content ) . '>';
		return $html . self::escape( self::only_child( $content['children'] ?? null ) ?? '' ) . self::inner_html( $content ) . '</title>';
	}

	/** Makes sure that text cannot end the script that it is in. */
	public static function escape_script( string $script ): string {
		return self::well_formed( preg_replace_callback( '/(<\/|<)(s)(cript)/i', static fn ( array $part ): string => $part[1] . ( 's' === $part[2] ? '\u0073' : '\u0053' ) . $part[3], $script ) );
	}

	private static function escape_style( string $css ): string {
		return self::well_formed( preg_replace_callback( '/(<\/|<)(s)(tyle)/i', static fn ( array $part ): string => $part[1] . ( 's' === $part[2] ? '\73 ' : '\53 ' ) . $part[3], $css ) );
	}

	public static function script( array $props ): string {
		$html     = self::open( 'script', $props, $content ) . '>' . self::inner_html( $content );
		$children = $content['children'] ?? null;
		return $html . ( is_string( $children ) ? self::escape_script( $children ) : '' ) . '</script>';
	}

	private static function flatten( mixed $children ): string {
		$text = '';
		if ( $children instanceof Arr || is_array( $children ) ) {
			foreach ( $children instanceof Arr ? $children->items() : $children as $child ) {
				$text .= self::flatten( $child );
			}
			return $text;
		}
		return self::is_nullish( $children ) || is_bool( $children ) ? '' : Rt::str( $children );
	}

	/** Writes text, or returns what the caller has to render. */
	private static function text( Segment $segment, array $content ): mixed {
		$segment->html .= self::inner_html( $content );
		$children       = $content['children'] ?? null;
		if ( is_string( $children ) ) {
			$segment->html .= self::escape( $children );
			return null;
		}
		return $children;
	}

	private static function separate( Segment $segment ): null {
		if ( $segment->last_pushed_text ) {
			$segment->html .= '<!-- -->';
		}
		return null;
	}

	/**
	 * Writes the start tag of an element, and returns the children that are left to render.
	 *
	 * @param array<int|string, mixed> $props
	 */
	public static function start( Request $request, Task $task, Segment $segment, string $type, array $props ): mixed {
		$context = $task->format;
		$content = array();

		switch ( $type ) {
			case 'div':
			case 'span':
			case 'svg':
			case 'path':
			case 'g':
			case 'p':
			case 'li':
				break;

			case 'a':
				$html = self::open( 'a', $props, $content );
				if ( '' === ( $props['href'] ?? null ) ) {
					// Links to the page itself.
					$html = self::open( 'a', array_slice( $props, 0, array_search( 'href', array_keys( $props ), true ) ) ) . ' href=""';
					foreach ( array_slice( $props, array_search( 'href', array_keys( $props ), true ) + 1 ) as $name => $value ) {
						$html .= self::is_nullish( $value ) || isset( self::CONTENT[ $name ] ) ? '' : self::attribute( (string) $name, $value );
					}
				}
				$segment->html .= $html . $context->transition?->attributes() . '>';
				return self::text( $segment, $content );

			case 'select':
				$segment->html .= self::open(
					'select',
					$props,
					$content,
					self::CONTENT + array(
						'defaultValue' => true,
						'value'        => true,
					)
				) . $context->transition?->attributes() . '>' . self::inner_html( $content );
				return $content['children'] ?? null;

			case 'option':
				return self::option( $segment, $props, $context );

			case 'textarea':
				return self::textarea( $segment, $props, $context );

			case 'input':
				$segment->html .= self::open( 'input', $props, $content, self::INPUT );
				if ( isset( $content['children'] ) || isset( $content['dangerouslySetInnerHTML'] ) ) {
					throw new RenderError( 'input is a self-closing tag and must neither have `children` nor use `dangerouslySetInnerHTML`.' );
				}
				$data    = self::submit( $request, $segment, $content );
				$checked = $content['checked'] ?? $content['defaultChecked'] ?? null;
				$value   = $content['value'] ?? $content['defaultValue'] ?? null;
				if ( Rt::truthy( $checked ) && ! self::is_opaque( $checked ) ) {
					$segment->html .= ' checked=""';
				}
				if ( null !== $value ) {
					$segment->html .= self::attribute( 'value', $value );
				}
				$segment->html .= $context->transition?->attributes() . '/>' . $data;
				return null;

			case 'button':
				$segment->html .= self::open( 'button', $props, $content, self::SUBMIT );
				$data           = self::submit( $request, $segment, $content );
				$segment->html .= $context->transition?->attributes() . '>' . $data;
				return self::text( $segment, $content );

			case 'form':
				return self::form( $request, $segment, $props, $context );

			case 'menuitem':
				$segment->html .= self::open( 'menuitem', $props, $content ) . $context->transition?->attributes() . '>';
				if ( $content ) {
					throw new RenderError( 'menuitems cannot have `children` nor `dangerouslySetInnerHTML`.' );
				}
				return null;

			case 'object':
				$data = $props['data'] ?? null;
				if ( ! self::is_nullish( $data ) ) {
					$props['data'] = self::sanitize_url( Rt::str( $data ) );
					if ( '' === $props['data'] ) {
						unset( $props['data'] );
					}
				}
				break;

			case 'title':
				if ( FormatContext::SVG === $context->mode || $context->scope & FormatContext::NOSCRIPT || ! self::is_nullish( $props['itemProp'] ?? null ) ) {
					$segment->html .= self::title( $props );
				} elseif ( ! ( $context->scope & FormatContext::FALLBACK ) ) {
					$request->resources->hoistable .= self::title( $props );
				}
				return null;

			case 'link':
				return $request->resources->link( $task, $segment, $props ) ? self::separate( $segment ) : null;

			case 'script':
				return $request->resources->script( $task, $segment, $props ) ? self::separate( $segment ) : null;

			case 'style':
				if ( $request->resources->style( $task, $props ) ) {
					return self::separate( $segment );
				}
				$segment->html .= self::open( 'style', $props, $content ) . '>' . self::rules( $content ) . '</style>';
				return null;

			case 'meta':
				if ( FormatContext::SVG === $context->mode || $context->scope & FormatContext::NOSCRIPT || ! self::is_nullish( $props['itemProp'] ?? null ) ) {
					$segment->html .= self::void( 'meta', $props, $context );
					return null;
				}
				self::separate( $segment );
				if ( ! ( $context->scope & FormatContext::FALLBACK ) ) {
					$tag = self::void( 'meta', $props, $context );
					if ( is_string( $props['charSet'] ?? null ) ) {
						$request->resources->charset .= $tag;
					} elseif ( 'viewport' === ( $props['name'] ?? null ) ) {
						$request->resources->viewport .= $tag;
					} else {
						$request->resources->hoistable .= $tag;
					}
				}
				return null;

			case 'listing':
			case 'pre':
				$segment->html .= self::open( $type, $props, $content ) . $context->transition?->attributes() . '>';
				$children       = $content['children'] ?? null;
				$html           = self::inner_html( $content );
				// Browsers drop the first line break.
				if ( str_starts_with( $html, "\n" ) || ( is_string( $children ) && str_starts_with( $children, "\n" ) ) ) {
					$segment->html .= "\n";
				}
				$segment->html .= $html;
				return $children;

			case 'img':
				$request->resources->image( $task, $props );
				$segment->html .= self::void( 'img', $props, $context );
				return null;

			case 'head':
			case 'body':
			case 'html':
				if ( 'html' === $type ? FormatContext::ROOT === $context->mode : $context->mode < FormatContext::HTML ) {
					$preamble = $task->preamble ?? $request->resources->preamble;
					if ( null !== $preamble->$type ) {
						throw new RenderError( "The `<$type>` tag may only be rendered once." );
					}
					if ( $task->preamble ) {
						$segment->html .= "<!--$type-->";
					}
					$preamble->$type = ( 'html' === $type && ! $request->is_string ? '<!DOCTYPE html>' : '' ) . self::open( $type, $props, $content ) . $context->transition?->attributes() . '>' . self::inner_html( $content );
					return $content['children'] ?? null;
				}
				break;

			default:
				if ( isset( self::VOID[ $type ] ) ) {
					$segment->html .= self::void( $type, $props, $context );
					return null;
				}
				if ( str_contains( $type, '-' ) && ! in_array( $type, array( 'annotation-xml', 'color-profile', 'font-face', 'font-face-src', 'font-face-uri', 'font-face-format', 'font-face-name', 'missing-glyph' ), true ) ) {
					$segment->html .= self::tag( $type ) . self::custom_attributes( $props, $content ) . $context->transition?->attributes() . '>' . self::inner_html( $content );
					return $content['children'] ?? null;
				}
		}

		$segment->html .= self::open( $type, $props, $content ) . $context->transition?->attributes() . '>';
		return $content ? self::text( $segment, $content ) : null;
	}

	/** The attributes of a custom element, which are the props as they are. */
	private static function custom_attributes( array $props, array &$content ): string {
		$html = '';
		foreach ( $props as $name => $value ) {
			if ( self::is_nullish( $value ) ) {
				continue;
			}
			$name = (string) $name;
			if ( isset( self::CONTENT[ $name ] ) ) {
				$content[ $name ] = $value;
			} elseif ( 'style' === $name ) {
				$html .= self::style( $value );
			} elseif ( ! in_array( $name, array( 'suppressContentEditableWarning', 'suppressHydrationWarning', 'ref' ), true ) && self::is_safe_name( $name ) && false !== $value && ! is_array( $value ) && ! is_object( $value ) ) {
				$html .= ' ' . ( 'className' === $name ? 'class' : $name ) . '="' . ( true === $value ? '' : self::escape( Rt::str( $value ) ) ) . '"';
			}
		}
		return $html;
	}

	private static function option( Segment $segment, array $props, FormatContext $context ): mixed {
		$content        = array();
		$segment->html .= self::open( 'option', $props, $content, self::CONTENT + array( 'selected' => true ) );
		$selected       = $context->selected;
		if ( null !== $selected ) {
			$value = $props['value'] ?? null;
			$value = self::is_nullish( $value ) ? self::flatten( $content['children'] ?? null ) : Rt::str( $value );
			foreach ( $selected instanceof Arr ? $selected->items() : ( is_array( $selected ) ? $selected : array( $selected ) ) as $item ) {
				if ( Rt::str( $item ) === $value ) {
					$segment->html .= ' selected=""';
					break;
				}
			}
		} elseif ( Rt::truthy( $content['selected'] ?? null ) ) {
			$segment->html .= ' selected=""';
		}
		$segment->html .= '>' . self::inner_html( $content );
		return $content['children'] ?? null;
	}

	private static function textarea( Segment $segment, array $props, FormatContext $context ): null {
		$content        = array();
		$segment->html .= self::open(
			'textarea',
			$props,
			$content,
			self::CONTENT + array(
				'value'        => true,
				'defaultValue' => true,
			)
		) . $context->transition?->attributes() . '>';
		if ( isset( $content['dangerouslySetInnerHTML'] ) ) {
			throw new RenderError( '`dangerouslySetInnerHTML` does not make sense on <textarea>.' );
		}
		$value    = $content['value'] ?? $content['defaultValue'] ?? null;
		$children = $content['children'] ?? null;
		if ( null !== $children ) {
			if ( null !== $value ) {
				throw new RenderError( 'If you supply `defaultValue` on a <textarea>, do not pass children.' );
			}
			if ( $children instanceof Arr && $children->length() > 1 ) {
				throw new RenderError( '<textarea> can only have at most one child.' );
			}
			$value = Rt::str( $children );
		}
		if ( null !== $value ) {
			$value          = Rt::str( $value );
			$segment->html .= ( str_starts_with( $value, "\n" ) ? "\n" : '' ) . self::escape( $value );
		}
		return null;
	}

	/** The content of a `<style>`. */
	public static function rules( array $content ): string {
		return self::escape_style( self::only_child( $content['children'] ?? null ) ?? '' ) . self::inner_html( $content );
	}

	// Forms.

	/** Returns the fields that a server action needs to work without JavaScript. */
	private static function action_fields( Request $request, mixed $action ): ?Obj {
		$create = $action instanceof Func ? $action->get( '$$FORM_ACTION' ) : null;
		if ( ! $create instanceof Func ) {
			return null;
		}
		try {
			$fields = ( $create->call )( $action, $request->prefix . $request->next_form_id++ );
			return $fields instanceof Obj && null !== self::hidden_fields( $fields->get( 'data' ) ) ? $fields : null;
		} catch ( \Throwable $error ) {
			if ( $error instanceof Suspend || Request::thenable( $error ) ) {
				throw $error;
			}
			return null;
		}
	}

	private static function hidden_fields( mixed $data ): ?string {
		if ( self::is_nullish( $data ) ) {
			return '';
		}
		$html = '';
		foreach ( $data->entries as [ $name, $value ] ) {
			if ( ! is_string( $value ) ) {
				return null;
			}
			$html .= '<input type="hidden"' . self::string( 'name', $name ) . self::string( 'value', $value ) . '/>';
		}
		return $html;
	}

	/** Writes the attributes of something that submits a form, and returns hidden fields. */
	private static function submit( Request $request, Segment $segment, array $props ): string {
		$data   = '';
		$action = $props['formAction'] ?? null;
		if ( self::is_function( $action ) ) {
			$fields = self::action_fields( $request, $action );
			if ( $fields ) {
				$data  = self::hidden_fields( $fields->get( 'data' ) );
				$props = array(
					'name'        => $fields->get( 'name' ),
					'formAction'  => $fields->get( 'action' ) ?? '',
					'formEncType' => $fields->get( 'encType' ),
					'formMethod'  => $fields->get( 'method' ),
					'formTarget'  => $fields->get( 'target' ),
				);
			} else {
				$segment->html .= ' formAction="' . self::FORM_ACTION_URL . '"';
				$props          = array();
				$request->resources->replay_forms();
			}
		}
		foreach ( array( 'name', 'formAction', 'formEncType', 'formMethod', 'formTarget' ) as $name ) {
			if ( ! self::is_nullish( $props[ $name ] ?? null ) ) {
				$segment->html .= self::attribute( $name, $props[ $name ] );
			}
		}
		return $data;
	}

	private static function form( Request $request, Segment $segment, array $props, FormatContext $context ): mixed {
		$content        = array();
		$segment->html .= self::open( 'form', $props, $content, self::FORM );
		$action         = $content['action'] ?? null;
		$data           = '';
		$attributes     = $content;
		if ( self::is_function( $action ) ) {
			$fields = self::action_fields( $request, $action );
			if ( $fields ) {
				$attributes = array(
					'action'  => $fields->get( 'action' ) ?? '',
					'encType' => $fields->get( 'encType' ),
					'method'  => $fields->get( 'method' ),
					'target'  => $fields->get( 'target' ),
				);
				$name       = $fields->get( 'name' );
				$data       = Nil::Null === $name ? '' : '<input type="hidden"' . ( null === $name ? '' : self::string( 'name', $name ) ) . '/>' . self::hidden_fields( $fields->get( 'data' ) );
			} else {
				$segment->html .= ' action="' . self::FORM_ACTION_URL . '"';
				$attributes     = array();
				$request->resources->replay_forms();
			}
		}
		foreach ( array( 'action', 'encType', 'method', 'target' ) as $name ) {
			if ( ! self::is_nullish( $attributes[ $name ] ?? null ) ) {
				$segment->html .= self::attribute( $name, $attributes[ $name ] );
			}
		}
		$segment->html .= $context->transition?->attributes() . '>' . $data;
		return self::text( $segment, $content );
	}
}
