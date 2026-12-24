<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** The prototypes and constructors that the language has, created when something uses them. */
final class Realm {
	public static ?Obj $object          = null;
	public static ?Obj $array           = null;
	public static ?Obj $function        = null;
	public static ?Obj $string          = null;
	public static ?Obj $number          = null;
	public static ?Obj $boolean         = null;
	public static ?Obj $symbol          = null;
	public static ?Obj $bigint          = null;
	public static ?Obj $regexp          = null;
	public static ?Obj $promise         = null;
	public static ?Obj $generator       = null;
	public static ?Obj $async_generator = null;
	public static ?Obj $map             = null;
	public static ?Obj $form_data             = null;
	public static ?Obj $set             = null;
	public static ?Obj $date            = null;

	public static ?string $iterator     = null;
	public static ?string $to_primitive = null;
	public static ?string $has_instance = null;

	/** @var array<string, Obj> */
	private static array $errors = array();

	/** @var array<string, mixed> */
	private static array $globals = array();

	private static function native( string $class_name, array $methods, array $props = array(), ?string $constructor = null ): Native {
		return new Native( $class_name, $methods, $props, self::$object ??= self::object(), $constructor );
	}

	public static function object(): Obj {
		// This one has to exist before the functions it contains.
		self::$object = new Native( ObjectApi::class, ObjectApi::METHODS, constructor: 'Object' );
		self::$object->define(
			'__proto__',
			new Accessor(
				new Func( static fn ( mixed $self ): mixed => ObjectApi::getPrototypeOf( null, $self ) ),
				new Func( static fn ( mixed $self, mixed $proto = null ): mixed => ObjectApi::setPrototypeOf( null, $self, $proto ) )
			),
			Obj::NOT_ENUMERABLE
		);
		return self::$object;
	}

	public static function function(): Obj {
		return self::$function = self::native( Primitives::class, Primitives::FUNCTION_METHODS, constructor: 'Function' );
	}

	/** Makes the method also the default iterator. */
	private static function iterable( Obj $proto, string $method ): Obj {
		$proto->define( Sym::wellKnown( 'iterator' )->key, $proto->get( $method ), Obj::NOT_ENUMERABLE );
		return $proto;
	}

	public static function array(): Obj {
		return self::$array = self::iterable( self::native( ArrayProto::class, ArrayProto::METHODS, constructor: 'Array' ), 'values' );
	}

	public static function string(): Obj {
		$proto = self::native( StringProto::class, StringProto::METHODS, constructor: 'String' );
		$proto->define( Sym::wellKnown( 'iterator' )->key, new Func( static fn ( mixed $self ): Gen => Gen::from( ( static fn () => yield from Rt::list( $self ) )() ) ), Obj::NOT_ENUMERABLE );
		return self::$string = $proto;
	}

	public static function number(): Obj {
		return self::native( Primitives::class, Primitives::NUMBER_METHODS, constructor: 'Number' );
	}

	public static function boolean(): Obj {
		return self::native( Primitives::class, Primitives::PLAIN_METHODS, constructor: 'Boolean' );
	}

	public static function bigint(): Obj {
		return self::native( Primitives::class, Primitives::PLAIN_METHODS, constructor: 'BigInt' );
	}

	private static function getter( Obj $proto, string $name, \Closure $get ): void {
		$proto->define( $name, new Accessor( new Func( $get, $name ) ), Obj::NOT_ENUMERABLE );
	}

	public static function symbol(): Obj {
		$proto = self::native( Primitives::class, Primitives::PLAIN_METHODS, constructor: 'Symbol' );
		self::getter( $proto, 'description', static fn ( Sym $self ): ?string => $self->description );
		return $proto;
	}

	public static function regexp(): Obj {
		$proto = self::native( Primitives::class, Primitives::REGEXP_METHODS, constructor: 'RegExp' );
		self::getter( $proto, 'source', static fn ( RegExp $self ): string => $self->source );
		self::getter( $proto, 'flags', static fn ( RegExp $self ): string => $self->flags );
		foreach (
			array(
				'global'     => 'g',
				'ignoreCase' => 'i',
				'multiline'  => 'm',
				'sticky'     => 'y',
				'unicode'    => 'u',
				'dotAll'     => 's',
			) as $name => $flag
		) {
			self::getter( $proto, $name, static fn ( RegExp $self ): bool => str_contains( $self->flags, $flag ) );
		}
		return $proto;
	}

	public static function promise(): Obj {
		return self::native( PromiseProto::class, PromiseProto::METHODS, constructor: 'Promise' );
	}

	private static function self( Obj $proto, string $symbol ): Obj {
		$proto->define( Sym::wellKnown( $symbol )->key, new Func( static fn ( mixed $self ): mixed => $self ), Obj::NOT_ENUMERABLE );
		return $proto;
	}

	private static ?Obj $iterator_proto = null;

	private static function iteratorProto(): Obj {
		return self::$iterator_proto ??= self::self( self::native( Gen::class, Gen::ITERATOR_METHODS ), 'iterator' );
	}

	public static function generator(): Obj {
		$proto        = self::native( Gen::class, Gen::METHODS );
		$proto->proto = self::iteratorProto();
		return $proto;
	}

	public static function asyncGenerator(): Obj {
		return self::self( self::native( AsyncGen::class, AsyncGen::METHODS ), 'asyncIterator' );
	}

	public static function map(): Obj {
		$proto = self::iterable( self::native( MapProto::class, MapProto::METHODS, constructor: 'Map' ), 'entries' );
		self::getter( $proto, 'size', static fn ( MapObj $self ): int => count( $self->entries ) );
		return $proto;
	}

	public static function formData(): Obj {
		return self::iterable( self::native( FormDataProto::class, FormDataProto::METHODS, constructor: 'FormData' ), 'entries' );
	}

	public static function set(): Obj {
		$proto = self::iterable( self::native( SetProto::class, SetProto::METHODS, constructor: 'Set' ), 'values' );
		self::getter( $proto, 'size', static fn ( SetObj $self ): int => count( $self->entries ) );
		return $proto;
	}

	public static function date(): Obj {
		return self::native( DateProto::class, DateProto::methods(), constructor: 'Date' );
	}

	public static function errorPrototype( string $type ): Obj {
		if ( ! isset( self::$errors[ $type ] ) ) {
			$proto = self::native(
				Primitives::class,
				'Error' === $type ? array( 'toString' => 0 ) : array(),
				array(
					'name'    => $type,
					'message' => '',
				)
			);
			if ( 'Error' !== $type ) {
				$proto->proto = self::errorPrototype( 'Error' );
			}
			self::$errors[ $type ] = $proto;
			// Sets `constructor`.
			self::global( $type );
		}
		return self::$errors[ $type ];
	}

	/**
	 * Creates a constructor.
	 *
	 * @param array<string, int> $static_methods
	 */
	private static function constructor( string $name, int $length, ?Obj $proto, ?\Closure $construct, ?\Closure $call = null, string $class_name = '', array $static_methods = array() ): Func {
		$function = new Func(
			$call ?? static fn (): never => Rt::fail( 'TypeError', "Class constructor $name cannot be invoked without 'new'" ),
			$name,
			$length,
			$construct
		);
		if ( $proto ) {
			$function->props['prototype']      = $proto;
			$function->attributes['prototype'] = Obj::NOT_ENUMERABLE | Obj::NOT_CONFIGURABLE | Obj::NOT_WRITABLE;
			$proto->define( 'constructor', $function, Obj::NOT_ENUMERABLE );
		}
		foreach ( $static_methods as $method => $arguments ) {
			$function->define( $method, new Func( $class_name::$method( ... ), $method, $arguments ), Obj::NOT_ENUMERABLE );
		}
		return $function;
	}

	private static function error( string $type ): Func {
		$construct = static function ( Obj $target, mixed ...$arguments ) use ( $type ): Err {
			$error = new Err( array(), Rt::targetPrototype( $target ) );
			if ( 'AggregateError' === $type ) {
				$error->define( 'errors', new Arr( Rt::list( array_shift( $arguments ) ) ), Obj::NOT_ENUMERABLE );
			}
			[ $message, $options ] = $arguments + array( null, null );
			if ( null !== $message ) {
				$error->define( 'message', Rt::str( $message ), Obj::NOT_ENUMERABLE );
			}
			if ( $options instanceof Obj && $options->has( 'cause' ) ) {
				$error->define( 'cause', $options->get( 'cause' ), Obj::NOT_ENUMERABLE );
			}
			return $error;
		};

		$function = self::constructor( $type, 1, self::errorPrototype( $type ), $construct );
		$function->call = static fn ( mixed $self, mixed ...$arguments ): Err => $construct( $function, ...$arguments );
		if ( 'Error' === $type ) {
			$function->define( 'captureStackTrace', new Func( static fn (): mixed => null ), Obj::NOT_ENUMERABLE );
		} else {
			$function->proto = self::global( 'Error' );
		}
		return $function;
	}

	/** Creates `Map`, `Set`, `WeakMap` or `WeakSet`. */
	private static function collection( string $name, Obj $proto, \Closure $create, string $method ): Func {
		return self::constructor(
			$name,
			0,
			$proto,
			static function ( Obj $target, mixed $values = null ) use ( $create, $method ): Obj {
				$collection = $create( Rt::targetPrototype( $target ) );
				if ( null !== $values && Nil::Null !== $values ) {
					foreach ( Rt::iterate( $values ) as $value ) {
						if ( 'set' === $method ) {
							Rt::invoke( $collection, 'set', Rt::get( $value, 0 ), Rt::get( $value, 1 ) );
						} else {
							Rt::invoke( $collection, 'add', $value );
						}
					}
				}
				return $collection;
			}
		);
	}

	public static function has( string $name ): bool {
		return isset( self::$globals[ $name ] ) || ( isset( self::NAMES[ $name ] ) && null !== self::global( $name ) );
	}

	/** Reads a global variable that code does not declare. */
	public static function read( string $name ): mixed {
		return self::has( $name ) ? self::global( $name ) : Rt::fail( 'ReferenceError', "$name is not defined" );
	}

	public static function define( string $name, mixed $value ): void {
		self::$globals[ $name ] = $value;
	}

	/** Assigns to a global variable, which has to exist, because modules run in strict mode. */
	public static function assign( string $name, mixed $value ): mixed {
		if ( ! self::has( $name ) ) {
			Rt::fail( 'ReferenceError', "$name is not defined" );
		}
		return self::$globals[ $name ] = $value;
	}

	public static function global( string $name ): mixed {
		return self::$globals[ $name ] ??= self::create( $name );
	}

	private const NAMES = array(
		'AggregateError'     => 1,
		'Array'              => 1,
		'BigInt'             => 1,
		'Boolean'            => 1,
		'Date'               => 1,
		'Error'              => 1,
		'EvalError'          => 1,
		'FormData'           => 1,
		'Function'           => 1,
		'Infinity'           => 1,
		'Intl'               => 1,
		'Iterator'           => 1,
		'JSON'               => 1,
		'Map'                => 1,
		'Math'               => 1,
		'NaN'                => 1,
		'Number'             => 1,
		'Object'             => 1,
		'Promise'            => 1,
		'Proxy'              => 1,
		'RangeError'         => 1,
		'ReferenceError'     => 1,
		'Reflect'            => 1,
		'RegExp'             => 1,
		'Set'                => 1,
		'String'             => 1,
		'Symbol'             => 1,
		'SyntaxError'        => 1,
		'TypeError'          => 1,
		'URIError'           => 1,
		'WeakMap'            => 1,
		'WeakRef'            => 1,
		'WeakSet'            => 1,
		'atob'               => 1,
		'btoa'               => 1,
		'clearInterval'      => 1,
		'clearTimeout'       => 1,
		'console'            => 1,
		'crypto'             => 1,
		'decodeURI'          => 1,
		'decodeURIComponent' => 1,
		'encodeURI'          => 1,
		'encodeURIComponent' => 1,
		'fetch'              => 1,
		'globalThis'         => 1,
		'isFinite'           => 1,
		'isNaN'              => 1,
		'parseFloat'         => 1,
		'parseInt'           => 1,
		'performance'        => 1,
		'queueMicrotask'     => 1,
		'setInterval'        => 1,
		'setTimeout'         => 1,
		'structuredClone'    => 1,
		'URL'                => 1,
		'URLSearchParams'    => 1,
	);

	private static function create( string $name ): mixed {
		if ( str_ends_with( $name, 'Error' ) ) {
			return self::error( $name );
		}
		$number = static fn ( mixed ...$value ): int|float => $value ? ( ( $first = Rt::primitive( $value[0], 'number' ) ) instanceof BigInt ? Rt::norm( (float) $first->digits ) : Rt::num( $first ) ) : 0;

		switch ( $name ) {
			case 'Object':
				$create = static fn ( mixed $_, mixed $value = null ): Obj => $value instanceof Obj ? $value : ( null === $value || Nil::Null === $value ? new Obj() : new Boxed( $value ) );
				return self::constructor(
					'Object',
					1,
					self::$object ??= self::object(),
					static fn ( Obj $target, mixed $value = null ): Obj => $target instanceof Func && 'Object' === $target->name ? $create( null, $value ) : new Obj( array(), Rt::targetPrototype( $target ) ),
					$create,
					ObjectApi::class,
					ObjectApi::STATIC_METHODS
				);

			case 'Function':
				$fail = static fn (): never => Rt::fail( 'EvalError', 'Code generation from strings is not supported' );
				return self::constructor( 'Function', 1, self::$function ??= self::function(), $fail, $fail );

			case 'Array':
				$create = static function ( mixed $target, mixed ...$items ): Arr {
					$array = 1 === count( $items ) && ( is_int( $items[0] ) || is_float( $items[0] ) )
						? new Arr( $items[0] >= 0 && Primitives::isInteger( null, $items[0] ) ? array_fill( 0, (int) $items[0], null ) : Rt::fail( 'RangeError', 'Invalid array length' ) )
						: new Arr( $items );
					if ( $target instanceof Obj ) {
						$array->proto = Rt::targetPrototype( $target );
					}
					return $array;
				};
				return self::constructor( 'Array', 1, self::$array ??= self::array(), $create, static fn ( mixed $_, mixed ...$items ): Arr => $create( null, ...$items ), Primitives::class, Primitives::ARRAY_STATIC );

			case 'String':
				return self::constructor(
					'String',
					1,
					self::$string ??= self::string(),
					static fn ( Obj $target, mixed ...$value ): Boxed => new Boxed( $value ? Rt::str( $value[0] ) : '', Rt::targetPrototype( $target ) ),
					static fn ( mixed $_, mixed ...$value ): string => $value ? Rt::display( $value[0] ) : '',
					Primitives::class,
					Primitives::STRING_STATIC
				);

			case 'Number':
				$function = self::constructor(
					'Number',
					1,
					self::$number ??= self::number(),
					static fn ( Obj $target, mixed ...$value ): Boxed => new Boxed( $number( ...$value ), Rt::targetPrototype( $target ) ),
					static fn ( mixed $_, mixed ...$value ): int|float => $number( ...$value ),
					Primitives::class,
					Primitives::NUMBER_STATIC
				);
				foreach (
					array(
						'MAX_SAFE_INTEGER'  => 9007199254740991,
						'MIN_SAFE_INTEGER'  => -9007199254740991,
						'MAX_VALUE'         => PHP_FLOAT_MAX,
						'MIN_VALUE'         => 4.9E-324,
						'EPSILON'           => PHP_FLOAT_EPSILON,
						'POSITIVE_INFINITY' => INF,
						'NEGATIVE_INFINITY' => -INF,
						'NaN'               => NAN,
					) as $constant => $value
				) {
					$function->define( $constant, $value, Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE );
				}
				return $function;

			case 'Boolean':
				return self::constructor( 'Boolean', 1, self::$boolean ??= self::boolean(), static fn ( Obj $target, mixed $value = null ): Boxed => new Boxed( Rt::truthy( $value ), Rt::targetPrototype( $target ) ), static fn ( mixed $_, mixed $value = null ): bool => Rt::truthy( $value ) );

			case 'BigInt':
				return self::constructor(
					'BigInt',
					1,
					self::$bigint ??= self::bigint(),
					null,
					static function ( mixed $_, mixed $value = null ): BigInt {
						if ( $value instanceof BigInt ) {
							return $value;
						}
						if ( is_float( $value ) && ! Primitives::isInteger( null, $value ) ) {
							Rt::fail( 'RangeError', 'The number ' . Rt::str( $value ) . ' cannot be converted to a BigInt because it is not an integer' );
						}
						$text = is_float( $value ) ? sprintf( '%.0F', $value ) : ( is_bool( $value ) ? (string) (int) $value : trim( Rt::str( $value ) ) );
						return preg_match( '/^-?\d*$/D', $text ) ? new BigInt( $text ) : Rt::fail( 'SyntaxError', "Cannot convert $text to a BigInt" );
					}
				);

			case 'Symbol':
				$function = self::constructor( 'Symbol', 0, self::$symbol ??= self::symbol(), null, static fn ( mixed $_, mixed $description = null ): Sym => new Sym( null === $description ? null : Rt::str( $description ) ) );
				foreach ( array( 'iterator', 'asyncIterator', 'hasInstance', 'toPrimitive', 'toStringTag', 'species', 'isConcatSpreadable', 'unscopables', 'match', 'matchAll', 'replace', 'search', 'split', 'dispose', 'asyncDispose' ) as $symbol ) {
					$function->define( $symbol, Sym::wellKnown( $symbol ), Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE );
				}
				$function->define( 'for', new Func( static fn ( mixed $_, mixed $key = null ): Sym => Sym::for( Rt::str( $key ) ), 'for', 1 ), Obj::NOT_ENUMERABLE );
				$function->define( 'keyFor', new Func( static fn ( mixed $_, Sym $symbol ): ?string => $symbol->registered ? $symbol->description : null, 'keyFor', 1 ), Obj::NOT_ENUMERABLE );
				return $function;

			case 'RegExp':
				$create = static fn ( mixed $target, mixed $pattern = null, mixed $flags = null ): RegExp => $pattern instanceof RegExp
					? new RegExp( $pattern->source, null === $flags ? $pattern->flags : Rt::str( $flags ) )
					: new RegExp( null === $pattern ? '' : Rt::str( $pattern ), null === $flags ? '' : Rt::str( $flags ) );
				return self::constructor( 'RegExp', 2, self::$regexp ??= self::regexp(), $create, $create );

			case 'Promise':
				return self::constructor(
					'Promise',
					1,
					self::$promise ??= self::promise(),
					static function ( Obj $target, mixed $executor = null ): Promise {
						$promise              = new Promise( Rt::targetPrototype( $target ) );
						[ $resolve, $reject ] = $promise->resolvers();
						try {
							Rt::call( $executor, null, $resolve, $reject );
						} catch ( \Throwable $error ) {
							$promise->reject( Rt::caught( $error ) );
						}
						return $promise;
					},
					null,
					PromiseProto::class,
					PromiseProto::STATIC_METHODS
				);

			case 'FormData':
				return self::collection( 'FormData', self::$form_data ??= self::formData(), static fn ( Obj $proto ): FormData => new FormData( array(), $proto ), 'append' );

			case 'Map':
				$map = self::collection( 'Map', self::$map ??= self::map(), static fn ( Obj $proto ): MapObj => new MapObj( $proto ), 'set' );
				$map->define( 'groupBy', new Func( MapProto::groupBy( ... ), 'groupBy', 2 ), Obj::NOT_ENUMERABLE );
				return $map;

			case 'Set':
				return self::collection( 'Set', self::$set ??= self::set(), static fn ( Obj $proto ): SetObj => new SetObj( $proto ), 'add' );

			case 'WeakMap':
				return self::collection( 'WeakMap', self::native( WeakMapProto::class, WeakMapProto::METHODS ), static fn ( Obj $proto ): WeakMapObj => new WeakMapObj( $proto ), 'set' );

			case 'WeakSet':
				return self::collection( 'WeakSet', self::native( WeakMapProto::class, WeakMapProto::SET_METHODS ), static fn ( Obj $proto ): WeakMapObj => new WeakMapObj( $proto ), 'add' );

			case 'WeakRef':
				return new Func(
					static fn (): mixed => null,
					'WeakRef',
					1,
					static fn ( Obj $target, mixed $value = null ): Obj => new Obj( array( 'deref' => new Func( static fn (): mixed => $value ) ) )
				);

			case 'Date':
				return self::constructor(
					'Date',
					7,
					self::$date ??= self::date(),
					DateProto::construct( ... ),
					static fn (): string => DateProto::toString( new DateObj( DateObj::now() ) ),
					DateProto::class,
					DateProto::STATIC_METHODS
				);

			case 'Proxy':
				return self::constructor(
					'Proxy',
					2,
					null,
					static fn ( Obj $target, mixed $object = null, mixed $handler = null ): Proxy => $object instanceof Obj && $handler instanceof Obj
						? new Proxy( $object, $handler )
						: Rt::fail( 'TypeError', 'Cannot create proxy with a non-object as target or handler' )
				);

			case 'Iterator':
				$function = self::constructor( 'Iterator', 0, self::iteratorProto(), static fn ( Obj $target ): Obj => new Obj( array(), Rt::targetPrototype( $target ) ) );
				$function->define( 'from', new Func( static fn ( mixed $_, mixed $value = null ): Gen => Gen::from( Gen::delegate( $value ) ) ), Obj::NOT_ENUMERABLE );
				return $function;

			case 'Reflect':
				return self::native( ObjectApi::class, ObjectApi::REFLECT_METHODS );

			case 'JSON':
				return self::native( Json::class, Json::METHODS );

			case 'Math':
				return self::native(
					MathApi::class,
					MathApi::METHODS,
					array(
						'E'       => M_E,
						'LN10'    => M_LN10,
						'LN2'     => M_LN2,
						'LOG10E'  => M_LOG10E,
						'LOG2E'   => M_LOG2E,
						'PI'      => M_PI,
						'SQRT1_2' => M_SQRT1_2,
						'SQRT2'   => M_SQRT2,
					)
				);

			case 'Intl':
				return Intl::create();

			case 'import.meta':
				return new Obj();

			case 'NaN':
				return NAN;

			case 'Infinity':
				return INF;

			case 'globalThis':
				return new GlobalObj();

			case 'URL':
			case 'URLSearchParams':
				return Web::$name();

			default:
				return isset( self::NAMES[ $name ] ) ? Web::create( $name ) : null;
		}
	}
}
