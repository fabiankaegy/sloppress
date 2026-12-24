<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

use WordPress\React\Hints;
use WordPress\React\JS\{Json, Nil, Rt};

use function count, implode, in_array, is_array, is_string, preg_match, strtr;

/** What goes into the `<head>`, wherever components render it: styles, scripts, metadata and preloads. */
final class Resources implements Hints {
	/** Marks something that is in the HTML already, so that it is not added again. */
	private const DONE = true;

	public string $charset   = '';
	public string $viewport  = '';
	public string $hoistable = '';

	public readonly Preamble $preamble;

	/** The start of a `<script>` that React adds. */
	public readonly string $script;
	private readonly string $style;

	private readonly ?string $script_nonce;
	private readonly ?string $style_nonce;

	private string $import_map = '';
	private string $bootstrap  = '';

	/** Whether the boundary that is written needs stylesheets before it can appear. */
	private bool $needs_styles = false;

	/** @var array<string, StyleQueue> By precedence. */
	private array $styles = array();

	/** @var array<string, true|list<mixed>> What is known about each file: done, or the credentials of its preload. */
	private array $known = array();

	/** @var array<string, Resource> Preloads that something else can replace. */
	private array $preloads = array();

	/** @var list<Resource> */
	private array $preconnects = array();
	/** @var list<Resource> */
	private array $fonts = array();
	/** @var list<Resource> */
	private array $important_images = array();
	/** @var list<Resource> */
	private array $bootstrap_preloads = array();
	/** @var list<Resource> */
	private array $scripts = array();
	/** @var list<Resource> */
	private array $other_preloads = array();

	/** @param array{script?: string, style?: string}|string|null $nonce */
	public function __construct( private readonly Request $request, array|string|null $nonce, mixed $import_map ) {
		$this->preamble     = new Preamble();
		$this->script_nonce = is_array( $nonce ) ? $nonce['script'] ?? null : $nonce;
		$this->style_nonce  = is_array( $nonce ) ? $nonce['style'] ?? null : null;
		$this->script       = '<script' . $this->nonce( $this->script_nonce );
		$this->style        = '<style' . $this->nonce( $this->style_nonce );
		if ( null !== $import_map ) {
			$this->import_map = '<script type="importmap"' . $this->nonce( $this->script_nonce ) . '>' . Html::escape_script( json_encode( $import_map, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ) ) . '</script>';
		}
	}

	private function nonce( ?string $nonce ): string {
		return null === $nonce ? '' : ' nonce="' . Html::escape( $nonce ) . '"';
	}

	// The scripts that start React in the browser.

	/** @param list<string|array{src: string, integrity?: string, crossOrigin?: string}> $scripts */
	public function bootstrap( ?string $content, array $scripts, array $modules ): void {
		if ( null !== $content ) {
			$this->bootstrap .= $this->script . $this->shell_id() . '>' . Html::escape_script( $content ) . '</script>';
		}
		foreach ( $scripts as $script ) {
			$this->bootstrap_script( $script, false );
		}
		foreach ( $modules as $module ) {
			$this->bootstrap_script( $module, true );
		}
	}

	private function bootstrap_script( string|array $script, bool $is_module ): void {
		$src          = is_array( $script ) ? $script['src'] : $script;
		$integrity    = is_array( $script ) ? $script['integrity'] ?? null : null;
		$cross_origin = is_array( $script ) ? $script['crossOrigin'] ?? null : null;
		$cross_origin = null === $cross_origin || 'use-credentials' === $cross_origin ? $cross_origin : '';

		$this->known[ "script $src" ] = self::DONE;
		$this->known[ "module $src" ] = self::DONE;

		$props = ( $is_module ? array( 'rel' => 'modulepreload' ) : array(
			'rel' => 'preload',
			'as'  => 'script',
		) ) + array(
			'fetchPriority' => 'low',
			'nonce'         => $this->script_nonce,
			'href'          => $src,
			'integrity'     => $integrity,
			'crossOrigin'   => $cross_origin,
		);

		$this->bootstrap_preloads[] = new Resource( Html::link( $props ) );
		$this->bootstrap           .= ( $is_module ? '<script type="module" src="' : '<script src="' ) . Html::escape( $src ) . '"'
			. $this->nonce( $this->script_nonce )
			. ( null === $integrity ? '' : ' integrity="' . Html::escape( $integrity ) . '"' )
			. ( null === $cross_origin ? '' : " crossorigin=\"$cross_origin\"" )
			. $this->shell_id() . ' async=""></script>';
	}

	/** The id by which the browser finds the end of the shell. The first script has it. */
	public function shell_id(): string {
		return $this->request->first( Request::SENT_SHELL_ID ) ? ' id="' . Html::escape( '_' . $this->request->prefix . 'R_' ) . '"' : '';
	}

	/** Adds the script that keeps forms working until React runs. */
	public function replay_forms(): void {
		if ( $this->request->first( Request::SENT_FORM_REPLAYING ) ) {
			$this->bootstrap = $this->script . '>' . Runtime::FORM_REPLAYING . '</script>' . $this->bootstrap;
		}
	}

	public function take_bootstrap(): string {
		$html            = $this->bootstrap;
		$this->bootstrap = '';
		return $html;
	}

	// Tags that components render.

	private static function is_nullish( mixed $value ): bool {
		return null === $value || Nil::Null === $value;
	}

	private static function stays( Task $task, array $props ): bool {
		return FormatContext::SVG === $task->format->mode || ( $task->format->scope & FormatContext::NOSCRIPT ) || ! self::is_nullish( $props['itemProp'] ?? null );
	}

	private static function has_events( array $props ): bool {
		return Rt::truthy( $props['onLoad'] ?? null ) || Rt::truthy( $props['onError'] ?? null );
	}

	private static function is_name( mixed $value ): bool {
		return is_string( $value ) && '' !== $value;
	}

	/** Uses the credentials of a preload, because the browser would load the file again without them. */
	private function adopt( string $key, array &$props ): void {
		if ( is_array( $this->known[ $key ] ?? null ) && $this->known[ $key ] ) {
			$props['crossOrigin'] = self::is_nullish( $props['crossOrigin'] ?? null ) ? $this->known[ $key ][0] : $props['crossOrigin'];
			$props['integrity']   = self::is_nullish( $props['integrity'] ?? null ) ? $this->known[ $key ][1] : $props['integrity'];
		}
	}

	/** Handles a `<link>`. Returns whether it is somewhere else now. */
	public function link( Task $task, Segment $segment, array $props ): bool {
		$rel  = $props['rel'] ?? null;
		$href = $props['href'] ?? null;
		if ( self::stays( $task, $props ) || ! is_string( $rel ) || ! self::is_name( $href ) || self::has_events( $props ) ) {
			$segment->html .= Html::link( $props );
			return false;
		}
		if ( 'stylesheet' !== $rel ) {
			if ( ! ( $task->format->scope & FormatContext::FALLBACK ) ) {
				$this->hoistable .= Html::link( $props );
			}
			return true;
		}
		$precedence = $props['precedence'] ?? null;
		if ( ! is_string( $precedence ) || ! self::is_nullish( $props['disabled'] ?? null ) ) {
			$segment->html .= Html::link( $props );
			return false;
		}
		$sheet = $this->stylesheet( $href, $precedence, array( 'precedence' => null ) + $props + array( 'data-precedence' => $precedence ) )
			?? ( $this->styles[ $precedence ] ?? null )?->sheets[ $href ] ?? null;
		if ( $sheet && $task->hoistables ) {
			$task->hoistables->stylesheets[ spl_object_id( $sheet ) ] = $sheet;
		}
		return true;
	}

	/** Adds a stylesheet unless it is there already. */
	private function stylesheet( string $href, string $precedence, array $props ): ?Stylesheet {
		$key = "style $href";
		if ( self::DONE === ( $this->known[ $key ] ?? null ) ) {
			return null;
		}
		$queue = $this->styles[ $precedence ] ??= new StyleQueue( Html::escape( $precedence ) );
		$sheet = new Stylesheet( $props );
		if ( isset( $this->known[ $key ] ) ) {
			$this->adopt( $key, $sheet->props );
			$preload = $this->preloads[ $key ] ?? null;
			if ( $preload && '' !== $preload->html ) {
				$preload->html = '';
			} else {
				$sheet->state = Stylesheet::PRELOADED;
			}
		}
		$this->known[ $key ]    = self::DONE;
		$queue->sheets[ $href ] = $sheet;
		return $sheet;
	}

	public function script( Task $task, Segment $segment, array $props ): bool {
		$src   = $props['src'] ?? null;
		$async = $props['async'] ?? null;
		if ( ! self::is_name( $src ) || ! Rt::truthy( $async ) || in_array( Rt::typeof( $async ), array( 'function', 'symbol' ), true ) || self::has_events( $props ) || self::stays( $task, $props ) ) {
			$segment->html .= Html::script( $props );
			return false;
		}
		$this->add_script( $src, 'module' === ( $props['type'] ?? null ) ? 'module' : 'script', $props );
		return true;
	}

	private function add_script( string $src, string $type, array $props ): bool {
		$key = "$type $src";
		if ( self::DONE === ( $this->known[ $key ] ?? null ) ) {
			return false;
		}
		$this->adopt( $key, $props );
		( $this->preloads[ $key ] ?? null )?->take();
		$this->known[ $key ] = self::DONE;
		$this->scripts[]     = new Resource( Html::script( $props ) );
		return true;
	}

	/** Handles a `<style>`, which stays where it is unless it has `href` and `precedence`. */
	public function style( Task $task, array $props ): bool {
		$precedence = $props['precedence'] ?? null;
		$href       = $props['href'] ?? null;
		if ( self::stays( $task, $props ) || ! is_string( $precedence ) || ! self::is_name( $href ) ) {
			return false;
		}
		if ( self::DONE !== ( $this->known[ "style $href" ] ?? null ) ) {
			$this->known[ "style $href" ] = self::DONE;

			$queue = $this->styles[ $precedence ] ??= new StyleQueue( Html::escape( $precedence ) );
			if ( ! $this->style_nonce || $this->style_nonce === ( $props['nonce'] ?? null ) ) {
				$queue->hrefs[] = Html::escape( $href );
				$queue->rules  .= Html::rules( array_filter( $props, static fn ( mixed $value ): bool => ! self::is_nullish( $value ) ) );
			}
		}
		$queue = $this->styles[ $precedence ] ?? null;
		if ( $queue && $task->hoistables ) {
			$task->hoistables->styles[ spl_object_id( $queue ) ] = $queue;
		}
		return true;
	}

	/** Preloads the first images, because they are probably visible. */
	public function image( Task $task, array $props ): void {
		$src      = $props['src'] ?? null;
		$srcset   = $props['srcSet'] ?? null;
		$priority = $props['fetchPriority'] ?? null;
		if ( 'lazy' === ( $props['loading'] ?? null ) || 'low' === $priority || ! Rt::truthy( $src ) && ! Rt::truthy( $srcset ) || ( $task->format->scope & ( FormatContext::NOSCRIPT | FormatContext::PICTURE ) ) ) {
			return;
		}
		foreach ( array( $src, $srcset ) as $url ) {
			if ( ! self::is_nullish( $url ) && ( ! is_string( $url ) || 0 === strncasecmp( $url, 'data:', 5 ) ) ) {
				return;
			}
		}
		if ( $task->hoistables && ( $task->format->scope & FormatContext::APPEARING ) ) {
			$task->hoistables->has_images = true;
		}
		$sizes   = is_string( $props['sizes'] ?? null ) ? $props['sizes'] : null;
		$key     = 'image ' . ( $srcset ? "$srcset\n$sizes" : $src );
		$is_high = 'high' === $priority || count( $this->important_images ) < 10;
		if ( isset( $this->preloads[ $key ] ) ) {
			if ( $is_high ) {
				$this->important_images[] = $this->preloads[ $key ];
				unset( $this->preloads[ $key ] );
			}
			return;
		}
		if ( isset( $this->known[ $key ] ) ) {
			return;
		}
		$this->known[ $key ] = array();
		$cross_origin        = $props['crossOrigin'] ?? null;
		$resource            = new Resource(
			Html::link(
				array(
					'rel'            => 'preload',
					'as'             => 'image',
					'href'           => $srcset ? null : $src,
					'imageSrcSet'    => $srcset,
					'imageSizes'     => $sizes,
					'crossOrigin'    => is_string( $cross_origin ) && 'use-credentials' !== $cross_origin ? '' : ( is_string( $cross_origin ) ? $cross_origin : null ),
					'integrity'      => $props['integrity'] ?? null,
					'type'           => $props['type'] ?? null,
					'fetchPriority'  => $priority,
					'referrerPolicy' => $props['referrerPolicy'] ?? null,
				)
			)
		);
		if ( $is_high ) {
			$this->important_images[] = $resource;
		} else {
			$this->other_preloads[] = $this->preloads[ $key ] = $resource;
		}
	}

	// `preload()` and its siblings from `react-dom`.

	/** @return list<mixed> */
	private static function credentials( array $options ): array {
		return is_string( $options['crossOrigin'] ?? null ) || is_string( $options['integrity'] ?? null ) ? array( $options['crossOrigin'] ?? null, $options['integrity'] ?? null ) : array();
	}

	public function connect( string $rel, string $href, ?string $cross_origin = null ): void {
		$key = "$rel " . ( null === $cross_origin || 'use-credentials' === $cross_origin ? $cross_origin : 'anonymous' ) . " $href";
		if ( '' === $href || isset( $this->known[ $key ] ) ) {
			return;
		}
		$this->known[ $key ] = self::DONE;
		$this->preconnects[] = new Resource( Html::link( 'preconnect' === $rel ? array(
			'rel'         => $rel,
			'href'        => $href,
			'crossOrigin' => $cross_origin,
		) : array(
			'href' => $href,
			'rel'  => $rel,
		) ) );
		$this->request->enqueue_flush();
	}

	public function preload( string $href, string $as, array $options ): void {
		$srcset = $options['imageSrcSet'] ?? null;
		$key    = "$as " . ( 'image' === $as && Rt::truthy( $srcset ) ? "$srcset\n" . ( $options['imageSizes'] ?? '' ) : $href );
		if ( isset( $this->known[ $key ] ) ) {
			return;
		}
		$resource            = new Resource( Html::link( array_replace( array(
			'rel'  => 'preload',
			'href' => 'image' === $as && Rt::truthy( $srcset ) ? null : $href,
			'as'   => $as,
		), $options ) ) );
		$this->known[ $key ] = 'style' === $as || 'script' === $as ? self::credentials( $options ) : array();
		if ( 'image' === $as && 'high' === ( $options['fetchPriority'] ?? null ) ) {
			$this->important_images[] = $resource;
		} elseif ( 'font' === $as ) {
			$this->fonts[] = $resource;
		} else {
			$this->other_preloads[] = $resource;
			if ( in_array( $as, array( 'image', 'style', 'script' ), true ) ) {
				$this->preloads[ $key ] = $resource;
			}
		}
		$this->request->enqueue_flush();
	}

	public function preload_module( string $href, array $options ): void {
		$as  = is_string( $options['as'] ?? null ) ? $options['as'] : 'script';
		$key = ( 'script' === $as ? 'module' : "module-$as" ) . " $href";
		if ( isset( $this->known[ $key ] ) ) {
			return;
		}
		$this->known[ $key ]    = 'script' === $as ? self::credentials( $options ) : array();
		$this->other_preloads[] = $this->preloads[ $key ] = new Resource( Html::link( array_replace( array(
			'rel'  => 'modulepreload',
			'href' => $href,
		), $options ) ) );
		$this->request->enqueue_flush();
	}

	public function preinit_style( string $href, ?string $precedence, array $options ): void {
		$precedence = $precedence ?: 'default';
		$props      = array_replace( array(
			'rel'             => 'stylesheet',
			'href'            => $href,
			'data-precedence' => $precedence,
		), $options );
		if ( $this->stylesheet( $href, $precedence, $props ) ) {
			$this->request->enqueue_flush();
		}
	}

	public function preinit_script( string $src, array $options, bool $is_module = false ): void {
		$props = array_replace( array( 'src' => $src ) + ( $is_module ? array( 'type' => 'module' ) : array() ) + array( 'async' => true ), $options );
		if ( $this->add_script( $src, $is_module ? 'module' : 'script', $props ) ) {
			$this->request->enqueue_flush();
		}
	}

	// Writing.

	/** @param list<Resource> $resources */
	private static function take_all( array &$resources ): string {
		$html = '';
		foreach ( $resources as $resource ) {
			$html .= $resource->take();
		}
		$resources = array();
		return $html;
	}

	private function take_text( string $name ): string {
		$html          = $this->$name;
		$this->$name = '';
		return $html;
	}

	/** The content of `<head>` that is known when the shell is complete. */
	public function take_head(): string {
		$html = $this->take_text( 'charset' ) . self::take_all( $this->preconnects ) . $this->take_text( 'viewport' ) . self::take_all( $this->fonts ) . self::take_all( $this->important_images );
		foreach ( $this->styles as $queue ) {
			$has_sheets = (bool) $queue->sheets;
			foreach ( $queue->sheets as $sheet ) {
				$html        .= Html::link( $sheet->props );
				$sheet->state = Stylesheet::IN_HEAD;
			}
			$queue->sheets = array();
			if ( ! $has_sheets || $queue->hrefs ) {
				$html .= "$this->style data-precedence=\"$queue->precedence" . ( $queue->hrefs ? '" data-href="' . implode( ' ', $queue->hrefs ) : '' ) . "\">$queue->rules</style>";

				$queue->rules = '';
				$queue->hrefs = array();
			}
		}
		return $html . $this->take_text( 'import_map' ) . self::take_all( $this->bootstrap_preloads ) . self::take_all( $this->scripts ) . self::take_all( $this->other_preloads );
	}

	/** What components rendered into `<head>` after the shell. */
	public function take_late(): string {
		$html = $this->take_text( 'viewport' ) . self::take_all( $this->preconnects ) . self::take_all( $this->fonts ) . self::take_all( $this->important_images );
		foreach ( $this->styles as $queue ) {
			foreach ( $queue->sheets as $sheet ) {
				if ( Stylesheet::PENDING === $sheet->state ) {
					$sheet->state = Stylesheet::PRELOADED;
					$html        .= Html::link( array(
						'rel' => 'preload',
						'as'  => 'style',
					) + array_intersect_key( array_replace( array_fill_keys( array( 'href', 'crossOrigin', 'fetchPriority', 'integrity', 'media', 'hrefLang', 'referrerPolicy' ), null ), $sheet->props ), array_flip( array( 'href', 'crossOrigin', 'fetchPriority', 'integrity', 'media', 'hrefLang', 'referrerPolicy' ) ) ) );
				}
			}
			$queue->sheets = array();
		}
		return $html . self::take_all( $this->scripts ) . self::take_all( $this->other_preloads ) . $this->take_text( 'hoistable' );
	}

	/** The `<style>` tags that a boundary needs, which the script of the boundary moves into `<head>`. */
	public function take_styles( Hoistables $hoistables ): string {
		$html = '';
		foreach ( $hoistables->styles as $queue ) {
			if ( $queue->hrefs ) {
				$html .= "$this->style media=\"not all\" data-precedence=\"$queue->precedence\" data-href=\"" . implode( ' ', $queue->hrefs ) . "\">$queue->rules</style>";

				$queue->rules       = '';
				$queue->hrefs       = array();
				$this->needs_styles = true;
			}
		}
		foreach ( $hoistables->stylesheets as $sheet ) {
			$this->needs_styles = $this->needs_styles || Stylesheet::IN_HEAD !== $sheet->state;
		}
		return $html;
	}

	public function take_needs_styles(): bool {
		$needs_styles       = $this->needs_styles;
		$this->needs_styles = false;
		return $needs_styles;
	}

	public static function json( mixed $value ): string {
		return strtr( Json::stringify( null, $value ), array(
			'&'        => '\u0026',
			'>'        => '\u003e',
			'<'        => '\u003c',
			"\u{2028}" => '\u2028',
			"\u{2029}" => '\u2029',
		) );
	}

	/** The stylesheets of a boundary, for the script that waits for them. */
	public static function dependencies( Hoistables $hoistables ): string {
		$sheets = array();
		foreach ( $hoistables->stylesheets as $sheet ) {
			if ( Stylesheet::IN_HEAD === $sheet->state ) {
				continue;
			}
			$href = Rt::str( $sheet->props['href'] );
			if ( Stylesheet::LATE === $sheet->state ) {
				$sheets[] = '[' . self::json( $href ) . ']';
				continue;
			}
			$sheet->state = Stylesheet::LATE;
			$parts        = array( Html::sanitize_url( $href ), Rt::str( $sheet->props['data-precedence'] ) );
			foreach ( $sheet->props as $name => $value ) {
				$name = (string) $name;
				if ( in_array( $name, array( 'href', 'rel', 'precedence', 'data-precedence' ), true ) || self::is_nullish( $value ) ) {
					continue;
				}
				if ( 'children' === $name || 'dangerouslySetInnerHTML' === $name ) {
					throw new RenderError( 'link is a self-closing tag and must neither have `children` nor use `dangerouslySetInnerHTML`.' );
				}
				if ( in_array( $name, array( 'innerHTML', 'suppressContentEditableWarning', 'suppressHydrationWarning', 'style', 'ref' ), true )
					|| in_array( Rt::typeof( $value ), array( 'function', 'symbol' ), true )
					|| ( 'hidden' === $name && false === $value )
					|| preg_match( '/^on./i', $name ) || ! Html::is_safe_name( $name ) ) {
					continue;
				}
				$parts[] = 'className' === $name ? 'class' : strtolower( $name );
				$parts[] = match ( $name ) {
					'hidden' => '',
					'src' => Html::sanitize_url( Rt::str( $value ) ),
					default => Rt::str( $value ),
				};
			}
			$sheets[] = '[' . implode( ',', array_map( self::json( ... ), $parts ) ) . ']';
		}
		return '[' . implode( ',', $sheets ) . ']';
	}
}
