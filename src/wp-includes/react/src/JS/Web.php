<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** The global functions, and the parts of the web platform that also make sense on a server. */
final class Web {
	private const URI_RESERVED = array(
		'%3B' => ';',
		'%2F' => '/',
		'%3F' => '?',
		'%3A' => ':',
		'%40' => '@',
		'%26' => '&',
		'%3D' => '=',
		'%2B' => '+',
		'%24' => '$',
		'%2C' => ',',
		'%23' => '#',
	);
	private const URI_UNESCAPED = array(
		'%21' => '!',
		'%27' => "'",
		'%28' => '(',
		'%29' => ')',
		'%2A' => '*',
	);

	public static function encodeComponent( string $value ): string {
		if ( ! mb_check_encoding( $value, 'UTF-8' ) ) {
			Rt::fail( 'URIError', 'URI malformed' );
		}
		return strtr( rawurlencode( $value ), self::URI_UNESCAPED );
	}

	private static function decode( string $value, string $keep = '' ): string {
		if ( preg_match( '/%(?![\da-f]{2})/i', $value ) ) {
			Rt::fail( 'URIError', 'URI malformed' );
		}
		if ( '' !== $keep ) {
			$value = preg_replace( "/%(?=$keep)/i", '%25', $value );
		}
		$value = rawurldecode( $value );
		return mb_check_encoding( $value, 'UTF-8' ) ? $value : Rt::fail( 'URIError', 'URI malformed' );
	}

	/** @var array<string, class-string<Builtin>> */
	private const CLASSES = array(
		'Blob'        => BlobProto::class,
		'File'        => FileProto::class,
		'FormData'    => FormDataProto::class,
		'TextDecoder' => TextDecoderProto::class,
		'TextEncoder' => TextEncoderProto::class,
	);

	private const NAMES = array( 'URL', 'URLSearchParams', 'atob', 'btoa', 'clearInterval', 'clearTimeout', 'console', 'crypto', 'decodeURI', 'decodeURIComponent', 'encodeURI', 'encodeURIComponent', 'fetch', 'isFinite', 'isNaN', 'parseFloat', 'parseInt', 'performance', 'queueMicrotask', 'setInterval', 'setTimeout', 'structuredClone' );

	/** @return class-string<Builtin>|null */
	public static function classOf( string $name ): ?string {
		return self::CLASSES[ $name ] ?? null;
	}

	public static function has( string $name ): bool {
		return isset( self::CLASSES[ $name ] ) || in_array( $name, self::NAMES, true );
	}

	/** @return list<string> */
	public static function names(): array {
		return array( ...array_keys( self::CLASSES ), ...self::NAMES );
	}

	public static function create( string $name ): mixed {
		$function = static fn ( \Closure $call, int $length = 1 ): Func => new Func( static fn ( mixed $self, mixed ...$arguments ): mixed => $call( ...$arguments ), $name, $length, is_arrow: true );

		return match ( $name ) {
			'parseInt' => new Func( NumberProto::parseInt( ... ), $name, 2, is_arrow: true ),
			'parseFloat' => new Func( NumberProto::parseFloat( ... ), $name, 1, is_arrow: true ),
			'URL' => self::URL(),
			'URLSearchParams' => self::URLSearchParams(),
			'isNaN' => $function( static fn ( mixed $value = null ): bool => is_nan( (float) Rt::num( $value ) ) ),
			'isFinite' => $function( static fn ( mixed $value = null ): bool => is_finite( (float) Rt::num( $value ) ) ),
			'encodeURIComponent' => $function( static fn ( mixed $value = null ): string => self::encodeComponent( Rt::str( $value ) ) ),
			'encodeURI' => $function( static fn ( mixed $value = null ): string => strtr( self::encodeComponent( Rt::str( $value ) ), self::URI_RESERVED ) ),
			'decodeURIComponent' => $function( static fn ( mixed $value = null ): string => self::decode( Rt::str( $value ) ) ),
			'decodeURI' => $function( static fn ( mixed $value = null ): string => self::decode( Rt::str( $value ), '3B|2F|3F|3A|40|26|3D|2B|24|2C|23' ) ),
			'queueMicrotask' => $function(
				static function ( mixed $callback = null ): void {
					Loop::enqueue( static fn () => Rt::call( $callback ) );
				}
			),
			'setTimeout', 'setInterval' => $function( static fn ( mixed $callback = null, mixed $delay = null, mixed ...$arguments ): int => Loop::timer( static fn () => Rt::call( $callback, null, ...$arguments ), (float) Rt::int( $delay ), 'setInterval' === $name ), 2 ),
			'clearTimeout', 'clearInterval' => $function( static fn ( mixed $timer = null ) => Loop::clear( Rt::int( $timer ) ) ),
			'btoa' => $function( static fn ( mixed $value = null ): string => base64_encode( mb_convert_encoding( Rt::str( $value ), 'ISO-8859-1', 'UTF-8' ) ) ),
			'atob' => $function( static fn ( mixed $value = null ): string => mb_convert_encoding( base64_decode( Rt::str( $value ) ), 'UTF-8', 'ISO-8859-1' ) ),
			'structuredClone' => $function( static fn ( mixed $value = null ): mixed => self::clone( $value ) ),
			'console' => self::console(),
			'performance' => new Obj( array( 'now' => new Func( static fn (): float => ( hrtime( true ) - ( self::$start ??= hrtime( true ) ) ) / 1e6, 'now' ) ) ),
			'crypto' => new Obj(
				array(
					'randomUUID' => new Func(
						static function (): string {
							$bytes    = random_bytes( 16 );
							$bytes[6] = chr( ord( $bytes[6] ) & 0x0F | 0x40 );
							$bytes[8] = chr( ord( $bytes[8] ) & 0x3F | 0x80 );
							return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
						}
					),
					'getRandomValues' => new Func(
						static function ( mixed $self, TypedArray $array ): TypedArray {
							$size = $array->size();
							if ( $size > 65536 ) {
								Rt::fail( 'QuotaExceededError', 'This is more than the 65536 bytes that getRandomValues() returns' );
							}
							$array->write( 0, $size ? random_bytes( $size ) : '' );
							return $array;
						}
					),
				)
			),
			'fetch' => $function( Fetch::fetch( ... ) ),
			default => null,
		};
	}

	private static ?int $start = null;

	private static function clone( mixed $value, ?\SplObjectStorage $seen = null ): mixed {
		if ( ! $value instanceof Obj ) {
			return $value;
		}
		$seen ??= new \SplObjectStorage();
		if ( isset( $seen[ $value ] ) ) {
			return $seen[ $value ];
		}
		if ( $value instanceof Func ) {
			Rt::fail( 'DataCloneError', $value->name . ' could not be cloned.' );
		}
		if ( $value instanceof Arr ) {
			$copy           = new Arr();
			$seen[ $value ] = $copy;
			$copy->list     = array_map( static fn ( mixed $item ): mixed => self::clone( $item, $seen ), $value->items() );
			return $copy;
		}
		if ( $value instanceof MapObj ) {
			$copy           = new MapObj();
			$seen[ $value ] = $copy;
			foreach ( $value->entries as [ $key, $item ] ) {
				$copy->put( self::clone( $key, $seen ), self::clone( $item, $seen ) );
			}
			return $copy;
		}
		if ( $value instanceof SetObj ) {
			$copy           = new SetObj();
			$seen[ $value ] = $copy;
			foreach ( $value->entries() as $item ) {
				$copy->put( self::clone( $item, $seen ) );
			}
			return $copy;
		}
		if ( $value instanceof DateObj ) {
			return new DateObj( $value->time );
		}
		if ( $value instanceof File ) {
			return $value;
		}
		if ( $value instanceof Buffer ) {
			return $seen[ $value ] = $value->is_detached ? Rt::fail( 'DataCloneError', 'An ArrayBuffer is detached and could not be cloned.' ) : new Buffer( $value->bytes, $value->max );
		}
		if ( $value instanceof TypedArray || $value instanceof DataViewObj ) {
			// Those that share a buffer still do.
			return $seen[ $value ] = $value->on( self::clone( $value->buffer, $seen ) );
		}
		$copy           = $value instanceof Err ? new Err( array(), $value->proto ) : new Obj();
		$seen[ $value ] = $copy;
		foreach ( $value->keys() as $key ) {
			$copy->props[ $key ] = self::clone( $value->get( $key ), $seen );
		}
		return $copy;
	}

	private static function console(): Obj {
		$console = new Obj();
		foreach ( array( 'log', 'info', 'debug', 'warn', 'error', 'trace', 'dir', 'table', 'group', 'groupEnd', 'time', 'timeEnd', 'assert' ) as $method ) {
			$console->props[ $method ] = new Func(
				static function ( mixed $self, mixed ...$values ) use ( $method ): void {
					if ( in_array( $method, array( 'log', 'info', 'debug', 'warn', 'error' ), true ) ) {
						// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- That is what this is for.
						error_log( "[$method] " . implode( ' ', array_map( self::inspect( ... ), $values ) ) );
					}
				},
				$method
			);
		}
		return $console;
	}

	private static function inspect( mixed $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( $value instanceof Err ) {
			return Rt::str( $value );
		}
		try {
			return Json::stringify( null, $value ) ?? Rt::describe( $value );
		} catch ( JsThrow ) {
			return Rt::describe( $value );
		}
	}

	// `URLSearchParams` stores a list of pairs, and `URL` its parts.

	/** @param list<array{0: string, 1: string}> $pairs */
	private static function query( array $pairs ): string {
		return implode( '&', array_map( static fn ( array $pair ): string => self::encodeForm( $pair[0] ) . '=' . self::encodeForm( $pair[1] ), $pairs ) );
	}

	private static function encodeForm( string $value ): string {
		return strtr( urlencode( $value ), array( '%2A' => '*' ) );
	}

	/** @return list<array{0: string, 1: string}> */
	private static function pairs( mixed $source ): array {
		$pairs = array();
		if ( is_string( $source ) ) {
			foreach ( array_filter( explode( '&', ltrim( $source, '?' ) ), static fn ( string $part ): bool => '' !== $part ) as $part ) {
				[ $key, $value ] = explode( '=', $part, 2 ) + array( '', '' );
				$pairs[]         = array( urldecode( $key ), urldecode( $value ) );
			}
		} elseif ( $source instanceof Obj && Obj::class === $source::class && ! isset( $source->props["\0pairs"] ) ) {
			foreach ( $source->keys() as $key ) {
				$pairs[] = array( $key, Rt::str( $source->get( $key ) ) );
			}
		} elseif ( null !== $source && Nil::Null !== $source ) {
			foreach ( Rt::iterate( $source ) as $pair ) {
				$pairs[] = array( Rt::str( Rt::get( $pair, 0 ) ), Rt::str( Rt::get( $pair, 1 ) ) );
			}
		}
		return $pairs;
	}

	public static function URLSearchParams(): Func {
		$find    = static fn ( Obj $self, mixed $name ): array => array_values( array_filter( $self->props["\0pairs"], static fn ( array $pair ): bool => Rt::str( $name ) === $pair[0] ) );
		$entries = static fn ( Obj $self ): Gen => Gen::native( 'URLSearchParams Iterator', static fn () => yield from array_map( static fn ( array $pair ): Arr => new Arr( $pair ), $self->props["\0pairs"] ) );
		$change  = static function ( Obj $self, array $pairs ): void {
			$self->props["\0pairs"] = array_values( $pairs );
			if ( isset( $self->props["\0url"] ) ) {
				$self->props["\0url"]->props["\0parts"]['query'] = self::query( $pairs );
			}
		};
		$without = static fn ( Obj $self, mixed $name ): array => array_filter( $self->props["\0pairs"], static fn ( array $pair ): bool => Rt::str( $name ) !== $pair[0] );
		$methods = array(
			'get'      => static fn ( Obj $self, mixed $name = null ): string|Nil => $find( $self, $name )[0][1] ?? Nil::Null,
			'getAll'   => static fn ( Obj $self, mixed $name = null ): Arr => new Arr( array_column( $find( $self, $name ), 1 ) ),
			'has'      => static fn ( Obj $self, mixed $name = null ): bool => (bool) $find( $self, $name ),
			'append'   => static fn ( Obj $self, mixed $name = null, mixed $value = null ) => $change( $self, array( ...$self->props["\0pairs"], array( Rt::str( $name ), Rt::str( $value ) ) ) ),
			'delete'   => static fn ( Obj $self, mixed $name = null ) => $change( $self, $without( $self, $name ) ),
			'set'      => static function ( Obj $self, mixed $name = null, mixed $value = null ) use ( $change, $without ): void {
				$pairs = $self->props["\0pairs"];
				$index = array_find_key( $pairs, static fn ( array $pair ): bool => Rt::str( $name ) === $pair[0] ) ?? count( $pairs );
				$rest  = $without( $self, $name );
				$rest[ $index ] = array( Rt::str( $name ), Rt::str( $value ) );
				ksort( $rest );
				$change( $self, $rest );
			},
			'sort'     => static function ( Obj $self ) use ( $change ): void {
				$pairs = $self->props["\0pairs"];
				usort( $pairs, static fn ( array $a, array $b ): int => Str::compare( $a[0], $b[0] ) );
				$change( $self, $pairs );
			},
			'entries'  => $entries,
			'keys'     => static fn ( Obj $self ): Gen => Gen::native( 'URLSearchParams Iterator', static fn () => yield from array_column( $self->props["\0pairs"], 0 ) ),
			'values'   => static fn ( Obj $self ): Gen => Gen::native( 'URLSearchParams Iterator', static fn () => yield from array_column( $self->props["\0pairs"], 1 ) ),
			'forEach'  => static function ( Obj $self, mixed $callback = null ): void {
				foreach ( $self->props["\0pairs"] as [ $name, $value ] ) {
					Rt::call( $callback, null, $value, $name, $self );
				}
			},
			'toString' => static fn ( Obj $self ): string => self::query( $self->props["\0pairs"] ),
		);
		$class   = self::hostClass( 'URLSearchParams', $methods, static fn ( Obj $self, mixed $source = null ) => $self->props["\0pairs"] = self::pairs( $source ) );
		$proto   = $class->prototype();
		$proto->define( Sym::wellKnown( 'iterator' )->key, new Func( $entries, 'entries' ), Obj::NOT_ENUMERABLE );
		$proto->define( 'size', new Accessor( new Func( static fn ( Obj $self ): int => count( $self->props["\0pairs"] ) ) ), Obj::NOT_ENUMERABLE );
		return $class;
	}

	/** @param array<string, \Closure> $methods */
	private static function hostClass( string $name, array $methods, \Closure $init ): Func {
		$class = new Func(
			static fn (): never => Rt::fail( 'TypeError', "Class constructor $name cannot be invoked without 'new'" ),
			$name,
			0,
			static function ( Obj $target, mixed ...$arguments ) use ( $init ): Obj {
				$self = new Obj( array(), Rt::targetPrototype( $target ) );
				$init( $self, ...$arguments );
				return $self;
			},
			true
		);
		foreach ( $methods as $method => $call ) {
			$class->prototype()->define( $method, new Func( $call, $method ), Obj::NOT_ENUMERABLE );
		}
		return $class;
	}

	private const PORTS = array(
		'http'  => 80,
		'https' => 443,
		'ws'    => 80,
		'wss'   => 443,
		'ftp'   => 21,
	);

	/** Resolves `.` and `..`. */
	private static function normalizePath( string $path ): string {
		$result = array();
		$parts  = explode( '/', $path );
		foreach ( $parts as $index => $part ) {
			$last = array_key_last( $parts ) === $index;
			if ( '..' === $part ) {
				if ( count( $result ) > 1 ) {
					array_pop( $result );
				}
				if ( $last ) {
					$result[] = '';
				}
			} elseif ( '.' !== $part ) {
				$result[] = $part;
			} elseif ( $last ) {
				$result[] = '';
			}
		}
		return preg_replace_callback( '/[^\x21\x24-\x3B\x3D\x40-\x5F\x61-\x7A\x7C\x7E]/', static fn ( array $char ): string => rawurlencode( $char[0] ), implode( '/', $result ) );
	}

	/** @return array<string, mixed>|null */
	private static function parseUrl( string $url, ?array $base = null ): ?array {
		$url = trim( $url );
		if ( ! preg_match( '~^(?:([a-z][a-z\d+.-]*):)?(//[^/?#]*)?([^?#]*)(?:\?([^#]*))?(?:#(.*))?$~is', $url, $match, PREG_UNMATCHED_AS_NULL ) ) {
			return null;
		}
		[ , $scheme, $authority, $path, $query, $fragment ] = $match + array_fill( 0, 6, null );
		if ( null === $scheme ) {
			if ( ! $base ) {
				return null;
			}
			$parts = $base;
			if ( null === $authority ) {
				if ( '' === $path ) {
					$query ??= $base['query'];
				} else {
					$parts['path'] = self::normalizePath( '/' === $path[0] ? $path : substr( $base['path'], 0, (int) strrpos( $base['path'], '/' ) + 1 ) . $path );
				}
				return array(
					'query'    => $query ?? '',
					'fragment' => $fragment ?? '',
				) + $parts;
			}
			$scheme = $base['scheme'];
		}
		$scheme = strtolower( $scheme );
		if ( null === $authority ) {
			return isset( self::PORTS[ $scheme ] ) ? null : compact( 'scheme', 'path' ) + array(
				'host'     => null,
				'port'     => '',
				'user'     => '',
				'pass'     => '',
				'query'    => $query ?? '',
				'fragment' => $fragment ?? '',
			);
		}
		if ( ! preg_match( '~^//(?:([^:@]*)(?::([^@]*))?@)?(\[[^\]]+\]|[^:]*)(?::(\d*))?$~', $authority, $match, PREG_UNMATCHED_AS_NULL ) || ( '' === $match[3] && 'file' !== $scheme ) ) {
			return null;
		}
		$port = $match[4] ?? '';
		return array(
			'scheme'   => $scheme,
			'user'     => $match[1] ?? '',
			'pass'     => $match[2] ?? '',
			'host'     => strtolower( $match[3] ),
			'port'     => (string) ( self::PORTS[ $scheme ] ?? '' ) === $port ? '' : $port,
			'path'     => self::normalizePath( '' === $path ? '/' : $path ),
			'query'    => $query ?? '',
			'fragment' => $fragment ?? '',
		);
	}

	public static function URL(): Func {
		$read = array(
			'protocol' => static fn ( array $url ): string => $url['scheme'] . ':',
			'hostname' => static fn ( array $url ): string => (string) $url['host'],
			'port'     => static fn ( array $url ): string => $url['port'],
			'host'     => static fn ( array $url ): string => $url['host'] . ( '' === $url['port'] ? '' : ':' . $url['port'] ),
			'origin'   => static fn ( array $url ): string => null === $url['host'] ? 'null' : "$url[scheme]://$url[host]" . ( '' === $url['port'] ? '' : ':' . $url['port'] ),
			'username' => static fn ( array $url ): string => $url['user'],
			'password' => static fn ( array $url ): string => $url['pass'],
			'pathname' => static fn ( array $url ): string => $url['path'],
			'search'   => static fn ( array $url ): string => '' === $url['query'] ? '' : '?' . $url['query'],
			'hash'     => static fn ( array $url ): string => '' === $url['fragment'] ? '' : '#' . $url['fragment'],
			'href'     => static fn ( array $url ): string => $url['scheme'] . ':' . ( null === $url['host'] ? '' : '//' )
				. ( '' === $url['user'] ? '' : $url['user'] . ( '' === $url['pass'] ? '' : ':' . $url['pass'] ) . '@' )
				. $url['host'] . ( '' === $url['port'] ? '' : ':' . $url['port'] ) . $url['path']
				. ( '' === $url['query'] ? '' : '?' . $url['query'] ) . ( '' === $url['fragment'] ? '' : '#' . $url['fragment'] ),
		);
		$keys = array(
			'protocol' => 'scheme',
			'hostname' => 'host',
			'port'     => 'port',
			'username' => 'user',
			'password' => 'pass',
			'pathname' => 'path',
			'search'   => 'query',
			'hash'     => 'fragment',
		);
		$href  = static fn ( Obj $self ): string => $read['href']( $self->props["\0parts"] );
		$class = self::hostClass(
			'URL',
			array(
				'toString' => $href,
				'toJSON'   => $href,
			),
			static function ( Obj $self, mixed $url = null, mixed $base = null ): void {
				$base  = null === $base ? null : self::parseUrl( Rt::str( $base ) );
				$parts = self::parseUrl( Rt::str( $url ), $base );
				if ( ! $parts ) {
					Rt::fail( 'TypeError', 'Invalid URL' );
				}
				$self->props["\0parts"] = $parts;
			}
		);
		$proto = $class->prototype();
		foreach ( $read as $name => $get ) {
			$key = $keys[ $name ] ?? null;
			$proto->define(
				$name,
				new Accessor(
					new Func( static fn ( Obj $self ): string => $get( $self->props["\0parts"] ), $name ),
					$key ? new Func(
						static function ( Obj $self, mixed $value = null ) use ( $key ): void {
							$self->props["\0parts"][ $key ] = match ( $key ) {
								'scheme' => rtrim( Rt::str( $value ), ':' ),
								'query' => ltrim( Rt::str( $value ), '?' ),
								'fragment' => ltrim( Rt::str( $value ), '#' ),
								'path' => self::normalizePath( '/' . ltrim( Rt::str( $value ), '/' ) ),
								default => Rt::str( $value ),
							};
							unset( $self->props["\0params"] );
						},
						$name
					) : null
				),
				Obj::NOT_ENUMERABLE
			);
		}
		$proto->define(
			'searchParams',
			new Accessor(
				new Func(
					static function ( Obj $self ): Obj {
						if ( ! isset( $self->props["\0params"] ) ) {
							$params                  = Rt::construct( Realm::intrinsic( 'URLSearchParams' ), array( $self->props["\0parts"]['query'] ) );
							$params->props["\0url"]  = $self;
							$self->props["\0params"] = $params;
						}
						return $self->props["\0params"];
					}
				)
			),
			Obj::NOT_ENUMERABLE
		);
		$class->define( 'canParse', new Func( static fn ( mixed $_, mixed $url = null, mixed $base = null ): bool => null !== self::parseUrl( Rt::str( $url ), null === $base ? null : self::parseUrl( Rt::str( $base ) ) ) ), Obj::NOT_ENUMERABLE );
		return $class;
	}
}
